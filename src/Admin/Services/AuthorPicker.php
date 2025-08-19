<?php

namespace WCSAA\Admin\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WCSAA\Support\DB;
use WCSAA\Support\Logger;

/**
 * AuthorPicker
 *
 * Picks a valid author for a given product from the settings list, ensuring:
 * - One review per author per product
 * - Proper truncation for wp_comments.comment_author column
 */
class AuthorPicker {
	/**
	 * Select an available author for product from list; returns null if none.
	 *
	 * @param int $product_id
	 * @param string $authors_list Multiline string, one author per line.
	 *
	 * @return string|null Sanitized author or null if none available.
	 */
	public static function pick_author_for_product( $product_id, $authors_list ) {
		$authors = array_values( array_unique( array_filter( array_map( 'trim', preg_split( '/\r?\n/', (string) $authors_list ) ) ) ) );
		if ( empty( $authors ) ) {
			return null;
		}

		// Collect used authors from WP comments
		$used       = [];
		$wp_reviews = get_comments( [
			'post_id' => $product_id,
			'type'    => 'review',
			'status'  => 'all',
			'number'  => 0
		] );
		foreach ( $wp_reviews as $c ) {
			if ( ! empty( $c->comment_author ) ) {
				$used[] = trim( (string) $c->comment_author );
			}
		}
		// Collect used authors from our DB (success only)
		global $wpdb;
		$table   = DB::table_name();
		$db_used = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT author_name FROM {$table} WHERE product_id=%d AND status='success' AND author_name IS NOT NULL", $product_id ) );
		if ( $db_used ) {
			foreach ( $db_used as $u ) {
				$used[] = trim( (string) $u );
			}
		}

		$used_lower = array_map( 'mb_strtolower', $used );
		$available  = [];
		foreach ( $authors as $a ) {
			if ( $a === '' ) {
				continue;
			}
			if ( ! in_array( mb_strtolower( $a ), $used_lower, true ) ) {
				$available[] = $a;
			}
		}
		if ( empty( $available ) ) {
			return null; // no free authors left for this product
		}
		$author_name = $available[ array_rand( $available ) ];

		return self::truncate_author( $author_name, $product_id );
	}

	/**
	 * Truncate and sanitize author name to fit wp_comments.comment_author column.
	 * Logs debug if truncation occurred.
	 *
	 * @param string $author_name
	 * @param int $product_id
	 *
	 * @return string
	 */
	public static function truncate_author( $author_name, $product_id ) {
		$orig_author = $author_name;
		$max_len     = 245;
		global $wpdb;
		if ( method_exists( $wpdb, 'get_col_length' ) ) {
			$len_info = $wpdb->get_col_length( $wpdb->comments, 'comment_author' );
			if ( is_array( $len_info ) && isset( $len_info['length'] ) && is_numeric( $len_info['length'] ) ) {
				$max_len = max( 1, (int) $len_info['length'] - 5 );
			}
		}
		if ( function_exists( 'mb_strcut' ) ) {
			$author_name = mb_strcut( $author_name, 0, $max_len, 'UTF-8' );
		} else {
			$author_name = substr( $author_name, 0, $max_len );
		}
		$author_name = sanitize_text_field( $author_name );
		if ( $author_name === '' ) {
			$author_name = 'Customer';
		}
		if ( strlen( $orig_author ) !== strlen( $author_name ) ) {
			Logger::log( 'Author truncated to fit DB column', [
				'before_len' => strlen( $orig_author ),
				'after_len'  => strlen( $author_name ),
				'product_id' => $product_id
			], 'debug' );
		}

		return $author_name;
	}
}
