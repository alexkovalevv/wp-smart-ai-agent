<?php

namespace WCSAA\Admin\Services\Generation;

use WCSAA\Admin\Services\Generation\Interfaces\DuplicateValidatorInterface;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Checks duplicate review content against WP comments and our DB.
 */
class DuplicateValidator implements DuplicateValidatorInterface {
	public function is_duplicate( int $product_id, string $review_text, array $wp_reviews, array $db_texts ): array {
		$normalize = function ( $txt ) {
			$text = trim( (string) $txt );
			$text = wp_strip_all_tags( $text );
			$text = preg_replace( '/\s+/u', ' ', $text );
			$text = trim( $text );

			return function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
		};
		$new_norm  = $normalize( $review_text );
		if ( $new_norm !== '' ) {
			foreach ( (array) $wp_reviews as $cmt ) {
				if ( $normalize( (string) ( $cmt->comment_content ?? '' ) ) === $new_norm ) {
					return [ 'duplicate' => true, 'source' => 'wp_comment' ];
				}
			}
			foreach ( (array) $db_texts as $t ) {
				if ( $normalize( (string) $t ) === $new_norm ) {
					return [ 'duplicate' => true, 'source' => 'db' ];
				}
			}
		}

		return [ 'duplicate' => false, 'source' => '' ];
	}
}
