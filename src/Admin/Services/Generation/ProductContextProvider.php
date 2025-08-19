<?php

namespace WCSAA\Admin\Services\Generation;

use WCSAA\Admin\Services\Generation\Interfaces\ProductContextProviderInterface;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Provides WooCommerce product context (title, description, post).
 */
class ProductContextProvider implements ProductContextProviderInterface {
	public function get_context( int $product_id ): ?array {
		$post = get_post( $product_id );

		if ( ! $post ) {
			return null;
		}

		$title       = get_the_title( $product_id );
		$description = $this->build_product_description( $post );

		return [ 'title' => (string) $title, 'description' => (string) $description, 'post' => $post ];
	}

	/**
	 * Build a normalized product description text preserving paragraphs with a 1000 char policy.
	 * - Prefer post_content; if empty, fallback to post_excerpt.
	 * - If length <= 1000, return full text.
	 * - If length > 1000, return the first 2–3 paragraphs within ~1000 chars.
	 *
	 * @param \WP_Post $post
	 * @return string
	 */
	private function build_product_description( \WP_Post $post ): string {
		$source_html = '';
		if ( ! empty( $post->post_content ) ) {
			$source_html = (string) $post->post_content;
		} elseif ( ! empty( $post->post_excerpt ) ) {
			$source_html = (string) $post->post_excerpt;
		}
		$text = $this->extract_plain_text_with_paragraphs( $source_html );
		if ( $text === '' ) {
			return '';
		}
		$len = function_exists('mb_strlen') ? mb_strlen( $text, 'UTF-8' ) : strlen( $text );
		if ( $len <= 1000 ) {
			return $text;
		}
		return $this->limit_paragraphs( $text, 1000 );
	}

	/**
	 * Convert HTML to plain text while preserving paragraph/newline structure.
	 * - Replace <p>,</p>,<br> variations with newlines.
	 * - Strip remaining HTML.
	 * - Normalize multiple newlines/spaces; keep single blank lines between paragraphs.
	 *
	 * @param string $html
	 * @return string
	 */
	private function extract_plain_text_with_paragraphs( string $html ): string {
		$h = (string) $html;
		if ( $h === '' ) { return ''; }
		// Normalize common paragraph/line break tags to newlines
		$h = preg_replace( '/<\/(p|div)>/i', "\n\n", $h );
		$h = preg_replace( '/<(br|br\/)>/i', "\n", $h );
		$h = preg_replace( '/<p[^>]*>/i', '', $h );
		$h = preg_replace( '/<div[^>]*>/i', '', $h );
		// Strip remaining HTML tags
		$t = wp_strip_all_tags( $h );
		// Normalize line endings and collapse whitespace
		$t = str_replace(["\r\n","\r"], "\n", $t );
		// Trim spaces on each line
		$lines = array_map( 'trim', explode( "\n", $t ) );
		// Remove duplicate empty lines, keep single blank line as paragraph separator
		$out_lines = [];
		$empty_streak = 0;
		foreach ( $lines as $ln ) {
			$ln = preg_replace( '/\s+/u', ' ', $ln );
			if ( $ln === '' ) {
				$empty_streak++;
				if ( $empty_streak <= 1 ) { $out_lines[] = ''; }
				continue;
			}
			$empty_streak = 0;
			$out_lines[] = $ln;
		}
		// Trim leading/trailing empty lines
		while ( !empty($out_lines) && $out_lines[0] === '' ) { array_shift($out_lines); }
		while ( !empty($out_lines) && end($out_lines) === '' ) { array_pop($out_lines); }
		return implode( "\n", $out_lines );
	}

	/**
	 * Limit text to first 2–3 paragraphs within max chars, preserving paragraph breaks.
	 *
	 * @param string $text
	 * @param int $max_chars
	 * @return string
	 */
	private function limit_paragraphs( string $text, int $max_chars ): string {
		$parts = preg_split( "/\n{2,}/", $text );
		$parts = array_values( array_filter( array_map( 'trim', (array) $parts ) ) );
		if ( empty( $parts ) ) { return wp_html_excerpt( $text, $max_chars, '…' ); }
		$acc = '';
		$count = 0;
		foreach ( $parts as $p ) {
			$next = $acc === '' ? $p : ($acc . "\n\n" . $p);
			$len = function_exists('mb_strlen') ? mb_strlen( $next, 'UTF-8' ) : strlen( $next );
			if ( $len > $max_chars ) {
				break;
			}
			$acc = $next;
			$count++;
			if ( $count >= 3 ) { break; }
		}
		// Ensure at least 2 paragraphs if possible
		if ( $count < 2 && count($parts) >= 2 ) {
			$acc = $parts[0];
			$second = $parts[1];
			$combined = $acc . "\n\n" . $second;
			$len2 = function_exists('mb_strlen') ? mb_strlen( $combined, 'UTF-8' ) : strlen( $combined );
			$acc = $len2 <= $max_chars ? $combined : wp_html_excerpt( $combined, $max_chars, '…' );
		}
		return $acc !== '' ? $acc : wp_html_excerpt( $text, $max_chars, '…' );
	}
}
