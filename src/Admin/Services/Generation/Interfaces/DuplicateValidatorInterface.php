<?php
namespace WCSAA\Admin\Services\Generation\Interfaces;

if ( ! defined( 'ABSPATH' ) ) { exit; }

interface DuplicateValidatorInterface {
    /**
     * Check if review text duplicates existing for product.
     * @param int $product_id
     * @param string $review_text
     * @param array $wp_reviews Array of WP_Comment
     * @param string[] $db_texts
     * @return array{duplicate:bool,source:string}
     */
    public function is_duplicate( int $product_id, string $review_text, array $wp_reviews, array $db_texts ): array;
}
