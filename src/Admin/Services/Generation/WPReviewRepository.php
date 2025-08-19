<?php
namespace WCSAA\Admin\Services\Generation;

if ( ! defined( 'ABSPATH' ) ) { exit; }

use WCSAA\Admin\Services\Generation\Interfaces\ReviewRepositoryInterface;
use WCSAA\Support\DB;

/**
 * Repository implementation around WordPress + plugin DB.
 */
class WPReviewRepository implements ReviewRepositoryInterface {
    public function get_products_needing_reviews( int $limit ): array {
        return array_map('intval', DB::get_products_needing_reviews( max(1, $limit) ));
    }

    public function get_wp_reviews( int $product_id ): array {
        return get_comments( [
            'post_id' => $product_id,
            'type'    => 'review',
            'status'  => 'all',
            'number'  => 0,
        ] );
    }

    public function get_db_review_texts( int $product_id ): array {
        global $wpdb;
        $table = DB::table_name();
        $rows = (array) $wpdb->get_col( $wpdb->prepare( "SELECT review_text FROM {$table} WHERE product_id=%d AND review_text IS NOT NULL ORDER BY id DESC LIMIT 20", $product_id ) );
        $texts = [];
        foreach ( $rows as $t ) {
            $t = trim( (string) $t );
            if ( $t !== '' ) { $texts[] = $t; }
        }
        return $texts;
    }

    public function insert_generated( array $data ): int {
        return DB::insert_generated( $data );
    }
}
