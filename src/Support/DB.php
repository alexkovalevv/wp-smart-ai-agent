<?php
namespace WCSAA\Support;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class DB {
    public static function table_name() {
        global $wpdb;
        return $wpdb->prefix . 'wcsaa_generated_reviews';
    }

    public static function insert_generated( $args ) {
        global $wpdb;
        $defaults = array(
            'comment_id'   => null,
            'product_id'   => 0,
            'provider'     => '',
            'model'        => '',
            'rating'       => null,
            'status'       => 'success',
            'error_message'=> null,
            'author_name'  => null,
            'review_text'  => null,
            'created_at'   => current_time( 'mysql' ),
        );
        $data = wp_parse_args( $args, $defaults );
        $wpdb->insert( self::table_name(), $data, array( '%d','%d','%s','%s','%d','%s','%s','%s','%s','%s' ) );
        return (int) $wpdb->insert_id;
    }

    public static function get_last_reviews( $limit = 100 ) {
        global $wpdb;
        $table = self::table_name();
        $limit = intval( $limit );
        $sql = $wpdb->prepare(
            "SELECT t.id as row_id, t.comment_id, t.product_id, t.provider, t.model, t.rating, t.status, t.error_message, t.author_name, t.review_text, t.created_at,
                    c.comment_content, c.comment_author
             FROM {$table} t
             LEFT JOIN {$wpdb->comments} c ON c.comment_ID = t.comment_id
             ORDER BY t.id DESC
             LIMIT %d",
            $limit
        );
        return $wpdb->get_results( $sql, ARRAY_A );
    }

    public static function delete_by_comment_id( $comment_id ) {
        global $wpdb;
        $comment_id = intval( $comment_id );
        $product_id = 0;
        if ( $comment_id > 0 ) {
            // Try get product from WP comment first
            $c = get_comment( $comment_id );
            if ( $c && isset( $c->comment_post_ID ) ) {
                $product_id = intval( $c->comment_post_ID );
            } else {
                // Fallback: read from our table
                $table = self::table_name();
                $product_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT product_id FROM {$table} WHERE comment_id=%d LIMIT 1", $comment_id ) );
            }
            wp_delete_comment( $comment_id, true );
        }
        $deleted = (bool) $wpdb->delete( self::table_name(), array( 'comment_id' => $comment_id ), array( '%d' ) );
        if ( $product_id > 0 ) {
            if ( function_exists( 'wc_update_product_rating_counts' ) ) { wc_update_product_rating_counts( $product_id ); }
            if ( function_exists( 'wc_update_product_review_count' ) ) { wc_update_product_review_count( $product_id ); }
            if ( function_exists( 'wc_delete_product_transients' ) ) { wc_delete_product_transients( $product_id ); }
        }
        return $deleted;
    }

    public static function rollback_all() {
        global $wpdb;
        $table = self::table_name();
        // Delete comments first
        $ids = $wpdb->get_col( "SELECT comment_id FROM {$table} WHERE comment_id IS NOT NULL" );
        foreach ( $ids as $cid ) {
            wp_delete_comment( (int) $cid, true );
        }
        // Clear table
        $wpdb->query( "TRUNCATE TABLE {$table}" );
        return true;
    }

    public static function get_stats() {
        global $wpdb;
        $table = self::table_name();
        $totals = $wpdb->get_results( "SELECT status, COUNT(*) as cnt FROM {$table} GROUP BY status", OBJECT_K );
        $total_reviews = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
        $total_products = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT product_id) FROM {$table} WHERE status='success'" );
        return array(
            'total'    => $total_reviews,
            'success'  => isset( $totals['success']->cnt ) ? (int) $totals['success']->cnt : 0,
            'error'    => isset( $totals['error']->cnt ) ? (int) $totals['error']->cnt : 0,
            'products' => $total_products,
        );
    }

    public static function count_generated_for_product( $product_id ) {
        global $wpdb;
        $table = self::table_name();
        return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE product_id=%d AND status='success'", $product_id ) );
    }

    public static function get_products_needing_reviews( $limit = 5 ) {
        // Simple selection: fetch recent products and filter by our counts
        $limit = max( 1, intval( $limit ) );
        $args = array(
            'post_type'      => 'product',
            'post_status'    => 'publish',
            'posts_per_page' => $limit * 10, // fetch more to filter and to allow language filtering
            'fields'         => 'ids',
        );
        $ids = get_posts( $args );

        // WPML handling: if option says only default language, filter non-default language products out
        $wpml_all = get_option( 'wcsaia_wpml_all_languages', 'no' );
        $use_wpml_filter = ($wpml_all !== 'yes') && ( class_exists('SitePress') || defined('ICL_SITEPRESS_VERSION') );
        $default_lang = null;
        if ( $use_wpml_filter && function_exists('apply_filters') ) {
            $default_lang = apply_filters( 'wpml_default_language', null );
        }

        $result = array();
        $per_product = intval( get_option( 'wcsaia_reviews_per_product', 5 ) );
        foreach ( $ids as $pid ) {
            // Skip non-default language products if required
            if ( $use_wpml_filter ) {
                $lang_code = null;
                if ( function_exists('apply_filters') ) {
                    $det = apply_filters( 'wpml_post_language_details', null, $pid );
                    if ( is_array( $det ) && ! empty( $det['language_code'] ) ) {
                        $lang_code = $det['language_code'];
                    } else {
                        $det2 = apply_filters( 'wpml_element_language_details', null, array( 'element_id' => $pid, 'element_type' => 'post_product' ) );
                        if ( is_array( $det2 ) && ! empty( $det2['language_code'] ) ) {
                            $lang_code = $det2['language_code'];
                        }
                    }
                }
                if ( $default_lang && $lang_code && $lang_code !== $default_lang ) {
                    continue; // skip non-default language
                }
            }

            $cnt = self::count_generated_for_product( $pid );
            if ( $cnt < $per_product ) {
                $result[] = $pid;
                if ( count( $result ) >= $limit ) {
                    break;
                }
            }
        }
        return $result;
    }
}
