<?php
namespace WCSAA\Admin\Services\Generation;

use WCSAA\Admin\Services\Generation\Interfaces\GenerationLoggerInterface;
use WCSAA\Admin\Services\Generation\Interfaces\ReviewPersisterInterface;
use WCSAA\Admin\Services\Generation\Interfaces\ReviewRepositoryInterface;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Persists reviews to WordPress and plugin DB, including error handling.
 */
class ReviewPersister implements ReviewPersisterInterface {
    public function __construct(
        private ReviewRepositoryInterface $repo,
        private GenerationLoggerInterface $logger
    ) {}

    public function persist_success( int $product_id, string $author_name, string $review_text, int $rating, string $provider, string $model ): void {
        // Prepare synthetic email for compatibility
        $email_local = sanitize_title( remove_accents( strtolower( (string) $author_name ) ) );
        if ( empty( $email_local ) ) { $email_local = 'customer'; }
        $comment_email = $email_local . '+' . $product_id . '_' . wp_rand(1000,9999) . '@example.com';

        $commentdata = [
            'comment_post_ID'      => $product_id,
            'comment_author'       => $author_name,
            'comment_author_email' => $comment_email,
            'comment_content'      => $review_text,
            'comment_type'         => 'review',
            'comment_agent'        => 'WooCommerce Smart AI Agent',
            'comment_parent'       => 0,
            'comment_approved'     => 1,
            'user_id'              => 0,
        ];
        $comment_id = wp_insert_comment( $commentdata );
        if ( $comment_id && ! is_wp_error( $comment_id ) ) {
            add_comment_meta( $comment_id, 'rating', $rating );
            add_comment_meta( $comment_id, 'verified', 0 );
            add_comment_meta( $comment_id, 'wcsaa_generated', 1 );
            if ( function_exists( 'wc_update_product_rating_counts' ) ) { wc_update_product_rating_counts( $product_id ); }
            if ( function_exists( 'wc_update_product_review_count' ) ) { wc_update_product_review_count( $product_id ); }
            if ( function_exists( 'wc_delete_product_transients' ) ) { wc_delete_product_transients( $product_id ); }

            $this->repo->insert_generated( [
                'comment_id'   => $comment_id,
                'product_id'   => $product_id,
                'provider'     => $provider,
                'model'        => $model,
                'rating'       => $rating,
                'status'       => 'success',
                'error_message'=> null,
                'author_name'  => $author_name,
                'review_text'  => $review_text,
            ] );
            return;
        }

        // On failure, log detailed reasons and store error row
        $reason_text = $this->build_failure_reason( $product_id, $author_name, $review_text );
        $this->repo->insert_generated( [
            'comment_id'   => null,
            'product_id'   => $product_id,
            'provider'     => $provider,
            'model'        => $model,
            'rating'       => $rating,
            'status'       => 'error',
            'error_message'=> $reason_text,
            'author_name'  => $author_name,
            'review_text'  => $review_text,
        ] );
    }

    public function persist_error( int $product_id, ?string $author_name, ?string $review_text, string $provider, string $model, string $error_message, ?int $rating = null ): void {
        $this->repo->insert_generated( [
            'comment_id'   => null,
            'product_id'   => $product_id,
            'provider'     => $provider,
            'model'        => $model,
            'rating'       => $rating,
            'status'       => 'error',
            'error_message'=> $error_message,
            'author_name'  => $author_name,
            'review_text'  => $review_text,
        ] );
    }

    private function build_failure_reason( int $product_id, string $author_name, string $review_text ): string {
        global $wpdb;
        $reasons = [];
        $post_type   = get_post_type( $product_id );
        $post_status = get_post_status( $product_id );
        $comments_ok = comments_open( $product_id ) ? 'yes' : 'no';
        $wc_reviews_enabled = get_option( 'woocommerce_enable_reviews', 'yes' );
        $wpdb_error = isset( $wpdb->last_error ) && $wpdb->last_error ? $wpdb->last_error : '';
        if ( $post_status !== 'publish' ) { $reasons[] = 'Post status is ' . $post_status; }
        if ( $post_type !== 'product' ) { $reasons[] = 'Post type is ' . $post_type; }
        if ( $comments_ok !== 'yes' ) { $reasons[] = 'Comments are closed for product'; }
        if ( $wc_reviews_enabled !== 'yes' ) { $reasons[] = 'WooCommerce reviews are disabled'; }
        if ( $wpdb_error ) { $reasons[] = 'DB error: ' . $wpdb_error; }
        if ( empty( $reasons ) ) { $reasons[] = 'Unknown reason'; }

        $this->logger->error( 'Failed to insert comment', [
            'product_id' => $product_id,
            'post_type'  => $post_type,
            'post_status'=> $post_status,
            'comments_open' => $comments_ok,
            'wc_reviews_enabled' => $wc_reviews_enabled,
            'commentdata_lengths' => [
                'author_len'  => strlen( (string) $author_name ),
                'content_len' => strlen( wp_strip_all_tags( (string) $review_text ) ),
            ],
            'wpdb_last_error' => $wpdb_error,
        ] );

        return implode('; ', $reasons);
    }
}
