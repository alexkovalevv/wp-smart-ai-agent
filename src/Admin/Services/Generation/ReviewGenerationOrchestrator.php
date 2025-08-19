<?php
namespace WCSAA\Admin\Services\Generation;

if ( ! defined( 'ABSPATH' ) ) { exit; }

use WCSAA\Admin\Services\AuthorPicker;
use WCSAA\Admin\Services\Dashboard;
use WCSAA\Admin\Services\Generation\Interfaces\DuplicateValidatorInterface;
use WCSAA\Admin\Services\Generation\Interfaces\GenerationLoggerInterface;
use WCSAA\Admin\Services\Generation\Interfaces\OrchestratorInterface;
use WCSAA\Admin\Services\Generation\Interfaces\ProductContextProviderInterface;
use WCSAA\Admin\Services\Generation\Interfaces\ReviewContentGeneratorInterface;
use WCSAA\Admin\Services\Generation\Interfaces\ReviewPersisterInterface;
use WCSAA\Admin\Services\Generation\Interfaces\ReviewRepositoryInterface;
use WCSAA\Support\DB;

/**
 * Coordinates review generation per batch and product.
 */
class ReviewGenerationOrchestrator implements OrchestratorInterface {
    public function __construct(
        private Interfaces\ConfigurationInterface $config,
        private ProductContextProviderInterface $context,
        private ReviewRepositoryInterface $repo,
        private ReviewContentGeneratorInterface $generator,
        private DuplicateValidatorInterface $duplicates,
        private ReviewPersisterInterface $persister,
        private GenerationLoggerInterface $logger
    ){}

    public function run_batch(): array {
        if ( ! $this->config->is_running() ) {
            return Dashboard::compose_payload();
        }
        $products = $this->repo->get_products_needing_reviews( $this->config->batch_size() );
        foreach ( $products as $pid ) { $this->process_product( (int) $pid ); }
        return Dashboard::compose_payload();
    }

    private function process_product( int $product_id ): void {
        $ctx = $this->context->get_context( $product_id );
        if ( $ctx === null ) { return; }
        $author = $this->pick_author( $product_id );
        if ( $author === null ) { return; }

        $previous = $this->collect_previous_texts( $product_id );

        // Pre-compute rating to pass into prompt and persist later
        $rating = wp_rand( $this->config->rating_min(), $this->config->rating_max() );

        // Build base vars
        $vars = [
            'product_title'       => $ctx['title'],
            'product_description' => $ctx['description'],
            'author_name'         => $author,
            'rating'              => $rating,
        ];

        // WPML: pass language code into generator so it can write in correct language
        if ( class_exists( 'SitePress' ) || defined( 'ICL_SITEPRESS_VERSION' ) ) {
            $all_langs = get_option( 'wcsaia_wpml_all_languages', 'no' );
            $lang_code = null;
            if ( function_exists('apply_filters') ) {
                if ( $all_langs === 'yes' ) {
                    $det = apply_filters( 'wpml_post_language_details', null, $product_id );
                    if ( is_array( $det ) && ! empty( $det['language_code'] ) ) {
                        $lang_code = $det['language_code'];
                    } else {
                        $det2 = apply_filters( 'wpml_element_language_details', null, array( 'element_id' => $product_id, 'element_type' => 'post_product' ) );
                        if ( is_array( $det2 ) && ! empty( $det2['language_code'] ) ) {
                            $lang_code = $det2['language_code'];
                        }
                    }
                } else {
                    $lang_code = apply_filters( 'wpml_default_language', null );
                }
            }
            if ( is_string( $lang_code ) && $lang_code !== '' ) {
                $vars['lang'] = strtolower( $lang_code );
            }
        }

        // Select prompt according to rules
        $main_prompt = (string) get_option( 'wcsaia_review_prompt', '' );
        $extra_prompts = get_option( 'wcsaia_review_prompts', array() );
        $prompts = array();
        if ( $main_prompt !== '' ) { $prompts[] = $main_prompt; }
        if ( is_array( $extra_prompts ) ) {
            foreach ( $extra_prompts as $p ) {
                $p = trim( (string) $p );
                if ( $p !== '' ) { $prompts[] = $p; }
            }
        }
        if ( empty( $prompts ) ) { $prompts[] = $this->config->review_prompt(); }

        $reviews_per_product = max(1, (int) get_option( 'wcsaia_reviews_per_product', 5 ) );
        $current_success = (int) DB::count_generated_for_product( $product_id );
        if ( count( $prompts ) >= $reviews_per_product ) {
            $index = min( $current_success, count( $prompts ) - 1 );
            $template = $prompts[ $index ];
        } else {
            $template = $prompts[ array_rand( $prompts ) ];
        }

        $gen = $this->generator->generate_review( $template, $vars, $this->config->provider(), $this->config->model(), $previous );
        if ( is_wp_error( $gen ) ) {
            $this->persister->persist_error( $product_id, $author, null, $this->config->provider(), $this->config->model(), $gen->get_error_message(), null );
            return;
        }
        $text = (string) ($gen['text'] ?? '');
        $dup = $this->duplicates->is_duplicate( $product_id, $text, $this->repo->get_wp_reviews( $product_id ), $this->repo->get_db_review_texts( $product_id ) );
        if ( $dup['duplicate'] ) {
            $this->logger->warning( 'Duplicate review text detected', [ 'product_id' => $product_id, 'author' => $author, 'source' => $dup['source'] ] );
            $this->persister->persist_error( $product_id, $author, $text, $this->config->provider(), $this->config->model(), __( 'Duplicate review text for this product', 'wc-smart-ai-agent' ) );
            return;
        }
        $this->persister->persist_success( $product_id, $author, $text, $rating, $this->config->provider(), $this->config->model() );
    }

    private function pick_author( int $product_id ): ?string {
        $author = AuthorPicker::pick_author_for_product( $product_id, $this->config->authors_list() );
        if ( $author !== null ) { return $author; }
        $msg = trim( (string) $this->config->authors_list() ) === '' ? __( 'Authors list is empty', 'wc-smart-ai-agent' ) : __( 'No available authors for this product', 'wc-smart-ai-agent' );
        $level = trim( (string) $this->config->authors_list() ) === '' ? 'error' : 'warning';
        $this->logger->$level( $msg, [ 'product_id' => $product_id ] );
        $this->persister->persist_error( $product_id, null, null, $this->config->provider(), $this->config->model(), $msg );
        return null;
    }

    private function collect_previous_texts( int $product_id ): array {
        $texts = [];
        foreach ( (array) $this->repo->get_wp_reviews( $product_id ) as $cmt ) {
            $t = trim( wp_strip_all_tags( (string) ($cmt->comment_content ?? '') ) );
            if ( $t !== '' ) { $texts[] = $t; }
        }
        foreach ( (array) $this->repo->get_db_review_texts( $product_id ) as $t ) {
            $t = trim( wp_strip_all_tags( (string) $t ) );
            if ( $t !== '' ) { $texts[] = $t; }
        }
        return array_slice( array_values( array_unique( $texts ) ), 0, 8 );
    }
}
