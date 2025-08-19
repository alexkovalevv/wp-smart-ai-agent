<?php

namespace WCSAA\Admin\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WCSAA\Support\DB;

/**
 * Dashboard
 *
 * Builds the payload and HTML for the admin dashboard list table and stats.
 */
class Dashboard {
	/**
	 * Compose payload for dashboard AJAX responses.
	 *
	 * @return array
	 */
	public static function compose_payload() {
		$stats = DB::get_stats();
		$rows  = DB::get_last_reviews( 100 );

		return [
			'running'   => get_option( 'wcsaa_generation_running', 'no' ),
			'stats'     => $stats,
			'rows_html' => self::render_rows_html( $rows ),
		];
	}

	/**
	 * Render HTML rows for the Generated Reviews table.
	 *
	 * @param array $rows
	 *
	 * @return string
	 */
	public static function render_rows_html( $rows ) {
		if ( empty( $rows ) ) {
			return '<tr><td colspan="7">' . esc_html__( 'No generated reviews yet.', 'wc-smart-ai-agent' ) . '</td></tr>';
		}
		$html = '';
		foreach ( $rows as $r ) {
			$rating_text = $r['rating'] ? str_repeat( '⭐', (int) $r['rating'] ) . ' (' . intval( $r['rating'] ) . '/5)' : '-';
			$content     = '';
			if ( ! empty( $r['comment_content'] ) ) {
				$content = $r['comment_content'];
			} elseif ( ! empty( $r['review_text'] ) ) {
				$content = $r['review_text'];
			}
			$author         = ! empty( $r['comment_author'] ) ? $r['comment_author'] : ( ! empty( $r['author_name'] ) ? $r['author_name'] : '-' );
			$provider_model = trim( $r['provider'] . ' — ' . $r['model'] );
			$comment_id     = (int) $r['comment_id'];
			$error_badge    = '';
			if ( isset( $r['status'] ) && $r['status'] === 'error' ) {
				$err         = isset( $r['error_message'] ) ? $r['error_message'] : '';
				$error_badge = '<div class="wcsaa-error-reason"><span class="wcsaa-badge-error">' . esc_html__( 'Error', 'wc-smart-ai-agent' ) . '</span> ' . esc_html( $err ) . '</div>';
			}
			$html .= '<tr>'
			         . '<td>' . intval( $r['product_id'] ) . '</td>'
			         . '<td>' . esc_html( get_the_title( $r['product_id'] ) ) . '</td>'
			         . '<td>' . esc_html( $author ) . '</td>'
			         . '<td>' . $rating_text . '</td>'
			         . '<td class="wcsaa-review-text">' . esc_html( wp_trim_words( wp_strip_all_tags( (string) $content ), 50 ) ) . $error_badge . '</td>'
			         . '<td>' . esc_html( $provider_model ) . '</td>'
			         . '<td>' . ( $comment_id ? '<a href="#" class="button button-small wcsaa-delete" data-comment-id="' . $comment_id . '">' . esc_html__( 'Delete', 'wc-smart-ai-agent' ) . '</a>' : '-' ) . '</td>'
			         . '</tr>';
		}

		return $html;
	}
}
