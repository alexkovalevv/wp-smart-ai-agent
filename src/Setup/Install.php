<?php
namespace WCSAA\Setup;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Install {
    public static function activate() {
        global $wpdb;
        $table_name = $wpdb->prefix . 'wcsaa_generated_reviews';
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE {$table_name} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            comment_id BIGINT(20) UNSIGNED NULL,
            product_id BIGINT(20) UNSIGNED NOT NULL,
            provider VARCHAR(50) NOT NULL,
            model VARCHAR(100) NOT NULL,
            rating TINYINT(1) NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'success',
            error_message TEXT NULL,
            author_name VARCHAR(255) NULL,
            review_text LONGTEXT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            KEY product_id (product_id),
            KEY comment_id (comment_id),
            KEY status (status),
            KEY created_at (created_at)
        ) {$charset_collate};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta( $sql );

        if ( get_option( 'wcsaa_generation_running' ) === false ) {
            add_option( 'wcsaa_generation_running', 'no' );
        }
    }

    public static function maybe_upgrade() {
        global $wpdb;
        $table = $wpdb->prefix . 'wcsaa_generated_reviews';
        $columns = $wpdb->get_col( $wpdb->prepare( "SHOW COLUMNS FROM {$table} LIKE %s", 'review_text' ) );
        if ( empty( $columns ) ) {
            $wpdb->query( "ALTER TABLE {$table} ADD COLUMN review_text LONGTEXT NULL AFTER author_name" );
        }
    }
}
