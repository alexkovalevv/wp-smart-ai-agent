<?php
namespace WCSAA\Admin\Services\Generation\Interfaces;

if ( ! defined( 'ABSPATH' ) ) { exit; }

interface ReviewRepositoryInterface {
    /** @return int[] */
    public function get_products_needing_reviews( int $limit ): array;
    /** @return array */
    public function get_wp_reviews( int $product_id ): array;
    /** @return string[] */
    public function get_db_review_texts( int $product_id ): array;
    /** @return int inserted id */
    public function insert_generated( array $data ): int;
}
