<?php

namespace WCSAA\Admin\Services\Generation;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WCSAA\Admin\Services\Generation\Interfaces\AIProviderStrategyInterface;
use WCSAA\Admin\Services\Generation\Interfaces\ReviewContentGeneratorInterface;
use WCSAA\Admin\Services\TextCleaner;
use WCSAA\Support\DB;
use WCSAA\Support\Logger;

/**
 * ReviewContentGenerator
 *
 * Generates AI review content using a multilingual system prompt, DB-backed
 * context and a global uniqueness check with retries and anti-examples.
 * All helpers are small, documented, and use snake_case naming.
 */
class ReviewContentGenerator implements ReviewContentGeneratorInterface {
	/** @var AIProviderStrategyInterface */
	public function __construct( private AIProviderStrategyInterface $ai ) {
	}

	/**
	 * Generate review text with retries and global similarity checks.
	 *
	 * @param string $prompt_template Template may contain {product_title},{product_description},{author_name},{lang}
	 * @param array $vars {product_title, product_description, author_name, lang?}
	 * @param string $provider AI provider key
	 * @param string $model AI model key
	 * @param array $previous_texts Additional previous texts for context/uniqueness
	 *
	 * @return array|\WP_Error       { text:string }
	 */
	public function generate_review( string $prompt_template, array $vars, string $provider, string $model, array $previous_texts ) {
		$lang = $this->resolve_language( $vars );

		if ( trim( (string) $prompt_template ) === '' ) {
			$prompt_template = (string) get_option( 'wcsaia_review_prompt', '' );
		}

		$review_prompt = $this->build_review_prompt( $prompt_template, $vars, $lang );
		$system_text   = $this->build_system_instruction( $lang );

		// Build context examples from DB and merge with provided previous texts
		$db_examples     = $this->get_context_examples_from_db( 15 );
		$merged_examples = $this->merge_context_examples( $db_examples, $previous_texts, 20 );
		$context_block   = $this->make_bulleted_block(
			'ниже список последних отзывов — не повторяйте и не перефразируйте их:',
			$merged_examples
		);

		$base_user_prompt = $review_prompt . "\n\nВажно: верните только текст отзыва без кавычек и без комментариев. не повторяйте и не перефразируйте примеры выше. Язык: {$lang} (если в моём запросе указан другой — следуйте ему).";
		$messages         = $this->build_messages( $system_text, $context_block, $base_user_prompt, [] );

		// Build global corpus from our DB (last 100) and include sanitized previous texts too
		$global_corpus = $this->get_global_corpus_from_db( 100 );
		$san_prev      = $this->sanitize_shorten_list( (array) $previous_texts, 8, 250 );

		if ( ! empty( $san_prev ) ) {
			$global_corpus = array_values( array_unique( array_merge( $global_corpus, $san_prev ) ) );
		}

		$max_attempts = 4; // initial + up to 3 retries
		$attempt      = 0;

		while ( $attempt < $max_attempts ) {
			$attempt ++;
			$this->log_attempt( [
				'attempt'       => $attempt,
				'provider'      => $provider,
				'model'         => $model,
				'context_items' => is_array( $merged_examples ) ? count( $merged_examples ) : 0,
				'corpus_size'   => is_array( $global_corpus ) ? count( $global_corpus ) : 0,
			] );

			$gen = $this->generate_once( $messages, $provider, $model );
			if ( is_wp_error( $gen ) ) {
				$this->log_error( $gen, [ 'attempt' => $attempt ] );

				return $gen;
			}
			$text      = (string) ( $gen['text'] ?? '' );
			$clean     = TextCleaner::clean_review_text( $text );
			$raw_len   = function_exists( 'mb_strlen' ) ? mb_strlen( $text, 'UTF-8' ) : strlen( $text );
			$clean_len = function_exists( 'mb_strlen' ) ? mb_strlen( $clean, 'UTF-8' ) : strlen( $clean );

			if ( $clean === '' ) {
				$err = new \WP_Error( 'empty_text', __( 'Empty AI response', 'wc-smart-ai-agent' ) );
				$this->log_error( $err, [ 'attempt' => $attempt, 'raw_len' => $raw_len ] );

				return $err;
			}

			// Similarity check vs global corpus from our DB
			$similar_list = $this->find_similar_texts( $clean, $global_corpus, 0.8 );

			if ( empty( $similar_list ) ) {
				$this->log_result( [
					'attempt'   => $attempt,
					'status'    => 'success',
					'first_120' => mb_substr( $clean, 0, 120, 'UTF-8' ),
					'raw_len'   => $raw_len,
					'clean_len' => $clean_len,
					'trimmed'   => max( 0, $raw_len - $clean_len ),
				] );

				return [ 'text' => wp_kses_post( $clean ) ];
			}

			// Prepare anti-examples and retry if attempts remain
			if ( $attempt < $max_attempts ) {
				$this->log_result( [
					'attempt'       => $attempt,
					'status'        => 'retry',
					'similar_count' => count( $similar_list ),
					'top_score'     => isset( $similar_list[0]['score'] ) ? $similar_list[0]['score'] : null,
					'raw_len'       => $raw_len,
					'clean_len'     => $clean_len,
					'preview'       => mb_substr( $clean, 0, 100, 'UTF-8' ),
				] );
				$anti_block = $this->build_anti_examples_block( $similar_list, 15 );
				$postfix    = ' Используйте иной аспект опыта, другой сценарий применения и новые формулировки.';
				$messages   = $this->build_messages( $system_text, $context_block, $base_user_prompt . $postfix, [ $anti_block ] );
				continue;
			}

			// No attempts left
			$warn = new \WP_Error( 'not_unique_enough', __( 'Generated review is too similar to existing reviews', 'wc-smart-ai-agent' ) );
			$this->log_error( $warn, [ 'attempt' => $attempt, 'similar_count' => count( $similar_list ) ] );

			return $warn;
		}

		return new \WP_Error( 'generation_failed', __( 'Failed to generate review', 'wc-smart-ai-agent' ) );
	}

	/**
	 * Resolve language from vars, defaulting to 'ru'.
	 *
	 * @param array $vars
	 *
	 * @return string
	 */
	private function resolve_language( array $vars ): string {
		$lang = isset( $vars['lang'] ) && is_string( $vars['lang'] ) ? trim( strtolower( $vars['lang'] ) ) : '';

		return $lang !== '' ? $lang : 'ru';
	}

	/**
	 * Build review prompt with placeholders replaced.
	 *
	 * @param string $template
	 * @param array $vars
	 * @param string $lang
	 *
	 * @return string
	 */
	private function build_review_prompt( string $template, array $vars, string $lang ): string {
		return strtr( $template, [
			'{product_title}'       => (string) ( $vars['product_title'] ?? '' ),
			'{product_description}' => (string) ( $vars['product_description'] ?? '' ),
			'{author_name}'         => (string) ( $vars['author_name'] ?? '' ),
			'{rating}'              => (string) ( $vars['rating'] ?? '' ),
			'{lang}'                => $lang,
		] );
	}

	/**
	 * Build multilingual system instruction without hard length requirements.
	 *
	 * @param string $lang
	 *
	 * @return string
	 */
	private function build_system_instruction( string $lang ): string {
		return "вы — помощник, который пишет правдоподобные и уникальные отзывы покупателей. требования:\n\n- верните ТОЛЬКО текст отзыва без кавычек, без пояснений, без префиксов и без метаданных.\n- отзыв должен быть уникальным: не повторяйте и не перефразируйте примеры из контекста. \n- не используй название продукта в отзыве.\n- избегайте общих клише; используйте специфические детали товара, если они даны.\n- пишите на языке: {$lang}. если пользовательский запрос требует другой язык — следуйте ему.";
	}

	/**
	 * Fetch last N generated reviews from our DB and extract plain texts.
	 *
	 * @param int $limit
	 *
	 * @return string[]
	 */
	private function get_context_examples_from_db( int $limit ): array {
		$rows = (array) DB::get_last_reviews( max( 1, $limit ) );
		$out  = [];
		foreach ( $rows as $r ) {
			$txt = (string) ( $r['comment_content'] ?? '' );
			if ( $txt === '' ) {
				$txt = (string) ( $r['review_text'] ?? '' );
			}
			$txt = trim( wp_strip_all_tags( $txt ) );
			if ( $txt !== '' ) {
				$out[] = wp_html_excerpt( $txt, 250, '…' );
			}
		}

		return $out;
	}

	/**
	 * Merge DB examples with previous_texts, sanitize and limit to max_items.
	 *
	 * @param string[] $db_examples
	 * @param string[] $previous_texts
	 * @param int $max_items
	 *
	 * @return string[]
	 */
	private function merge_context_examples( array $db_examples, array $previous_texts, int $max_items = 20 ): array {
		$prev   = $this->sanitize_shorten_list( (array) $previous_texts, 8, 250 );
		$merged = array_values( array_unique( array_merge( $db_examples, $prev ) ) );

		return array_slice( $merged, 0, $max_items );
	}

	/**
	 * Create a bulleted block from intro + items list.
	 *
	 * @param string $intro
	 * @param string[] $items
	 *
	 * @return string
	 */
	private function make_bulleted_block( string $intro, array $items ): string {
		if ( empty( $items ) ) {
			return '';
		}
		$lines = [];
		foreach ( $items as $t ) {
			$lines[] = '• ' . wp_html_excerpt( wp_strip_all_tags( (string) $t ), 220, '…' );
		}

		return trim( $intro ) . "\n" . implode( "\n", $lines );
	}

	/**
	 * Build chat messages: system + user(context) + user(extra...) + user(prompt).
	 *
	 * @param string $system_text
	 * @param string $context_block
	 * @param string $base_user_prompt
	 * @param string[] $extra_blocks
	 *
	 * @return array
	 */
	private function build_messages( string $system_text, string $context_block, string $base_user_prompt, array $extra_blocks = [] ): array {
		$messages   = [];
		$messages[] = [ 'role' => 'system', 'content' => $system_text ];
		if ( $context_block !== '' ) {
			$messages[] = [ 'role' => 'user', 'content' => $context_block ];
		}
		foreach ( (array) $extra_blocks as $blk ) {
			if ( is_string( $blk ) && $blk !== '' ) {
				$messages[] = [ 'role' => 'user', 'content' => $blk ];
			}
		}
		$messages[] = [ 'role' => 'user', 'content' => $base_user_prompt ];

		return $messages;
	}

	/**
	 * Get global corpus from our DB (last N), extracting sanitized text.
	 *
	 * @param int $limit
	 *
	 * @return string[]
	 */
	private function get_global_corpus_from_db( int $limit = 100 ): array {
		$rows   = (array) DB::get_last_reviews( max( 1, $limit ) );
		$corpus = [];
		foreach ( $rows as $r ) {
			$txt = (string) ( $r['comment_content'] ?? '' );
			if ( $txt === '' ) {
				$txt = (string) ( $r['review_text'] ?? '' );
			}
			$txt = trim( wp_strip_all_tags( $txt ) );
			if ( $txt !== '' ) {
				$corpus[] = $txt;
			}
		}

		return $corpus;
	}

	/**
	 * Normalize text for similarity comparison (lowercase, strip HTML, collapse spaces & punctuation).
	 *
	 * @param string $text
	 *
	 * @return string
	 */
	private function normalize_text( string $text ): string {
		$t = wp_strip_all_tags( (string) $text );
		$t = function_exists( 'mb_strtolower' ) ? mb_strtolower( $t, 'UTF-8' ) : strtolower( $t );
		// Remove punctuation and symbols
		$t = preg_replace( '/[\p{P}\p{S}]+/u', ' ', $t );
		// Collapse whitespace
		$t = preg_replace( '/\s+/u', ' ', $t );

		return trim( $t );
	}

	/**
	 * Compute simple Jaccard similarity over word tokens.
	 *
	 * @param string $a
	 * @param string $b
	 *
	 * @return float 0..1
	 */
	private function compute_similarity_score( string $a, string $b ): float {
		$an = $this->normalize_text( $a );
		$bn = $this->normalize_text( $b );
		if ( $an === '' || $bn === '' ) {
			return 0.0;
		}
		$aw = array_unique( array_filter( preg_split( '/\s+/u', $an ) ) );
		$bw = array_unique( array_filter( preg_split( '/\s+/u', $bn ) ) );
		if ( empty( $aw ) || empty( $bw ) ) {
			return 0.0;
		}
		$inter = array_intersect( $aw, $bw );
		$union = array_unique( array_merge( $aw, $bw ) );
		$u     = count( $union );

		return $u ? ( count( $inter ) / $u ) : 0.0;
	}

	/**
	 * Find similar texts above threshold; returns sorted list of [text, score] desc.
	 *
	 * @param string $candidate
	 * @param string[] $corpus
	 * @param float $threshold
	 *
	 * @return array[] {text:string, score:float}
	 */
	private function find_similar_texts( string $candidate, array $corpus, float $threshold ): array {
		$out = [];

		foreach ( $corpus as $txt ) {
			$s = $this->compute_similarity_score( $candidate, (string) $txt );

			if ( $s >= $threshold ) {
				$out[] = [ 'text' => (string) $txt, 'score' => $s ];
			}
		}

		usort( $out, function ( $a, $b ) {
			return $a['score'] <=> $b['score'];
		} );

		return array_reverse( $out );
	}

	/**
	 * Build anti-examples user block from similar list.
	 *
	 * @param array $similar_list {text,score}[]
	 * @param int $limit
	 *
	 * @return string
	 */
	private function build_anti_examples_block( array $similar_list, int $limit = 20 ): string {
		$items = [];
		$take  = min( max( 1, $limit ), count( $similar_list ) );

		for ( $i = 0; $i < $take; $i ++ ) {
			$items[] = (string) ( $similar_list[ $i ]['text'] ?? '' );
		}

		return $this->make_bulleted_block(
			'вот отзывы, на которые ваш предыдущий вариант был похож — не повторяйте и не перефразируйте их. используйте другой ракурс, детали и формулировки:',
			$items
		);
	}

	/**
	 * Run single generation call to AI provider with prepared messages.
	 *
	 * @param array $messages
	 * @param string $provider
	 * @param string $model
	 *
	 * @return array|\WP_Error { text:string }
	 */
	private function generate_once( array $messages, string $provider, string $model ) {
		$res = $this->ai->generate_text( 'ignored', $provider, $model, [ 'messages' => $messages ] );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		// Return raw model text without post-processing; final cleaning happens in generate_review().
		$text = isset( $res['text'] ) ? (string) $res['text'] : '';

		return [ 'text' => $text ];
	}

	/**
	 * Log attempt (info/debug) without long texts in logs.
	 *
	 * @param array $context
	 *
	 * @return void
	 */
	private function log_attempt( array $context ): void {
		Logger::log( 'generation attempt', $context, 'info' );
	}

	/**
	 * Log result (success/retry) with truncated preview.
	 *
	 * @param array $context
	 *
	 * @return void
	 */
	private function log_result( array $context ): void {
		Logger::log( 'generation result', $context, 'debug' );
	}

	/**
	 * Log error event.
	 *
	 * @param \WP_Error $error
	 * @param array $context
	 *
	 * @return void
	 */
	private function log_error( \WP_Error $error, array $context = [] ): void {
		$ctx            = $context;
		$ctx['code']    = $error->get_error_code();
		$ctx['message'] = $error->get_error_message();
		Logger::log( 'generation error', $ctx, 'error' );
	}

	/**
	 * Sanitize list of texts and shorten each item.
	 *
	 * @param array $list
	 * @param int $limit_items
	 * @param int $excerpt
	 *
	 * @return string[]
	 */
	private function sanitize_shorten_list( array $list, int $limit_items, int $excerpt ): array {
		$out = [];
		foreach ( $list as $t ) {
			$t = trim( (string) $t );
			if ( $t === '' ) {
				continue;
			}
			$out[] = wp_html_excerpt( wp_strip_all_tags( $t ), $excerpt, '…' );
			if ( count( $out ) >= $limit_items ) {
				break;
			}
		}

		return $out;
	}
}
