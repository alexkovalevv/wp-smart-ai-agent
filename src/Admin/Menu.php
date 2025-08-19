<?php
namespace WCSAA\Admin;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

use WCSAA\Support\Providers;

class Menu {
    public function init() {
        add_action( 'admin_menu', array( $this, 'register_admin_menu' ) );
        // Register settings at admin_init
        add_action( 'admin_init', array( $this, 'register_settings' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
    }

    public function register_admin_menu() {
        $capability = 'manage_options';

        add_menu_page(
            __( 'WooCommerce Smart AI Agent', 'wc-smart-ai-agent' ),
            __( 'Smart AI Agent', 'wc-smart-ai-agent' ),
            $capability,
            'wcsaa-dashboard',
            array( $this, 'render_dashboard' ),
            'dashicons-art',
            56
        );

        add_submenu_page(
            'wcsaa-dashboard',
            __( 'Dashboard', 'wc-smart-ai-agent' ),
            __( 'Dashboard', 'wc-smart-ai-agent' ),
            $capability,
            'wcsaa-dashboard',
            array( $this, 'render_dashboard' )
        );

        add_submenu_page(
            'wcsaa-dashboard',
            __( 'Settings', 'wc-smart-ai-agent' ),
            __( 'Settings', 'wc-smart-ai-agent' ),
            $capability,
            'wcsaa-settings',
            array( $this, 'render_settings' )
        );
    }

    public function register_settings() {
        // Register all options (copied from plugin2, refactored)
        register_setting( 'wcsaa_settings', 'wcsaia_ai_provider' );
        register_setting( 'wcsaa_settings', 'wcsaia_ai_model' );
        register_setting( 'wcsaa_settings', 'wcsaia_api_key' );
        register_setting( 'wcsaa_settings', 'wcsaia_review_prompt' );
        register_setting( 'wcsaa_settings', 'wcsaia_review_prompts' );
        register_setting( 'wcsaa_settings', 'wcsaia_author_prompt' ); // kept for backward compatibility, not used
        register_setting( 'wcsaa_settings', 'wcsaia_authors_list' );
        register_setting( 'wcsaa_settings', 'wcsaia_rating_min' );
        register_setting( 'wcsaa_settings', 'wcsaia_rating_max' );
        register_setting( 'wcsaa_settings', 'wcsaia_reviews_per_product' );
        register_setting( 'wcsaa_settings', 'wcsaia_batch_size' );
        register_setting( 'wcsaa_settings', 'wcsaia_enable_logging' );
        // WPML multilingual generation option
        register_setting( 'wcsaa_settings', 'wcsaia_wpml_all_languages' );

        // Validation filters similar to plugin2
        add_filter( 'pre_update_option_wcsaia_rating_min', array( $this, 'validate_rating_min' ), 10, 2 );
        add_filter( 'pre_update_option_wcsaia_rating_max', array( $this, 'validate_rating_max' ), 10, 2 );
        add_filter( 'pre_update_option_wcsaia_reviews_per_product', array( $this, 'validate_reviews_per_product' ), 10, 2 );
    }

    public function enqueue_assets( $hook ) {
        if ( strpos( $hook, 'wcsaa' ) === false ) {
            return;
        }
        wp_enqueue_script(
            'wcsaa-admin',
            WCSAA_PLUGIN_URL . 'assets/js/admin.js',
            array( 'jquery' ),
            WCSAA_VERSION,
            true
        );
        wp_enqueue_style(
            'wcsaa-admin',
            WCSAA_PLUGIN_URL . 'assets/css/admin.css',
            array(),
            WCSAA_VERSION
        );
        wp_localize_script( 'wcsaa-admin', 'wcsaa', array(
            'ajax_url' => admin_url( 'admin-ajax.php' ),
            'nonce'    => wp_create_nonce( 'wcsaa_nonce' ),
            'strings'  => array(
                'start' => __( 'Start Generation', 'wc-smart-ai-agent' ),
                'stop'  => __( 'Stop Generation', 'wc-smart-ai-agent' ),
                'confirmRollback' => __( 'Are you sure you want to rollback generated reviews?', 'wc-smart-ai-agent' ),
                'confirmDelete'   => __( 'Delete this review?', 'wc-smart-ai-agent' ),
            ),
        ) );
    }

    public function render_dashboard() {
        $providers = Providers::get_providers();
        $provider_key = get_option( 'wcsaia_ai_provider', 'openai' );
        $model_key    = get_option( 'wcsaia_ai_model', 'gpt-3.5-turbo' );
        $provider_name = isset( $providers[ $provider_key ] ) ? $providers[ $provider_key ]['name'] : ucfirst( $provider_key );
        $model_name    = isset( $providers[ $provider_key ]['models'][ $model_key ] ) ? $providers[ $provider_key ]['models'][ $model_key ] : $model_key;
        $running = get_option( 'wcsaa_generation_running', 'no' );

        echo '<div class="wrap">';
        echo '<h1>' . esc_html__( 'Dashboard', 'wc-smart-ai-agent' ) . '</h1>';

        echo '<div class="wcsaa-cards">';
        echo '<div class="wcsaa-card">';
        echo '<h2>' . esc_html__( 'Plugin Settings', 'wc-smart-ai-agent' ) . '</h2>';
        echo '<p><strong>' . esc_html__( 'Provider:', 'wc-smart-ai-agent' ) . '</strong> ' . esc_html( $provider_name ) . '</p>';
        echo '<p><strong>' . esc_html__( 'Model:', 'wc-smart-ai-agent' ) . '</strong> ' . esc_html( $model_name ) . '</p>';
        echo '<p><strong>' . esc_html__( 'Provider Balance:', 'wc-smart-ai-agent' ) . '</strong> <span id="wcsaa-balance">' . esc_html__( 'Loading...', 'wc-smart-ai-agent' ) . '</span></p>';
        echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=wcsaa-settings' ) ) . '" class="button button-primary">' . esc_html__( 'Go to Settings', 'wc-smart-ai-agent' ) . '</a></p>';
        echo '</div>';

        echo '<div class="wcsaa-card">';
        echo '<h2>' . esc_html__( 'Generation Statistics', 'wc-smart-ai-agent' ) . '</h2>';
        echo '<div class="wcsaa-stats">';
        echo '<div class="wcsaa-stat"><div>' . esc_html__( 'Total Reviews', 'wc-smart-ai-agent' ) . '</div><strong id="wcsaa-stat-total">0</strong></div>';
        echo '<div class="wcsaa-stat"><div>' . esc_html__( 'Successful', 'wc-smart-ai-agent' ) . '</div><strong id="wcsaa-stat-success">0</strong></div>';
        echo '<div class="wcsaa-stat"><div>' . esc_html__( 'With Errors', 'wc-smart-ai-agent' ) . '</div><strong id="wcsaa-stat-error">0</strong></div>';
        echo '<div class="wcsaa-stat"><div>' . esc_html__( 'Products', 'wc-smart-ai-agent' ) . '</div><strong id="wcsaa-stat-products">0</strong></div>';
        echo '</div>';
        echo '</div>';

        echo '<div class="wcsaa-card wcsaa-actions">';
        echo '<h2>' . esc_html__( 'Actions', 'wc-smart-ai-agent' ) . '</h2>';
        echo '<p>';
        echo '<a href="#" id="wcsaa-start" class="button button-primary" data-running="' . esc_attr( $running ) . '">' . ( $running === 'yes' ? esc_html__( 'Stop Generation', 'wc-smart-ai-agent' ) : esc_html__( 'Start Generation', 'wc-smart-ai-agent' ) ) . '</a> ';
        echo '<a href="#" id="wcsaa-rollback" class="button">' . esc_html__( 'Rollback Generated Reviews', 'wc-smart-ai-agent' ) . '</a>';
        echo '</p>';
        echo '</div>';
        echo '</div>';

        echo '<h2>' . esc_html__( 'Generated Reviews (last 100)', 'wc-smart-ai-agent' ) . '</h2>';
        echo '<table class="wp-list-table widefat fixed striped">';
        echo '<thead><tr>';
        echo '<th scope="col" class="manage-column column-product_id">' . esc_html__( 'Product ID', 'wc-smart-ai-agent' ) . '</th>';
        echo '<th scope="col" class="manage-column column-title">' . esc_html__( 'Product Title', 'wc-smart-ai-agent' ) . '</th>';
        echo '<th scope="col" class="manage-column column-author">' . esc_html__( 'Author', 'wc-smart-ai-agent' ) . '</th>';
        echo '<th scope="col" class="manage-column column-rating">' . esc_html__( 'Rating', 'wc-smart-ai-agent' ) . '</th>';
        echo '<th scope="col" class="manage-column column-text">' . esc_html__( 'Review Text', 'wc-smart-ai-agent' ) . '</th>';
        echo '<th scope="col" class="manage-column column-provider_model">' . esc_html__( 'Provider / Model', 'wc-smart-ai-agent' ) . '</th>';
        echo '<th scope="col" class="manage-column column-actions">' . esc_html__( 'Actions', 'wc-smart-ai-agent' ) . '</th>';
        echo '</tr></thead>';
        echo '<tbody id="wcsaa-reviews-tbody">';
        echo '<tr><td colspan="7">' . esc_html__( 'Loading...', 'wc-smart-ai-agent' ) . '</td></tr>';
        echo '</tbody>';
        echo '</table>';
        echo '</div>';
    }

    public function render_settings() {
        ( new \WCSAA\Admin\Pages\Settings() )->render_page();
    }

    public function validate_rating_min( $value, $old_value ) {
        $value = intval( $value );
        if ( $value < 1 || $value > 5 ) {
            add_settings_error( 'wcsaa_settings', 'invalid_rating_min', __( 'Minimum rating must be between 1 and 5', 'wc-smart-ai-agent' ) );
            return $old_value;
        }
        return $value;
    }

    public function validate_rating_max( $value, $old_value ) {
        $value = intval( $value );
        if ( $value < 1 || $value > 5 ) {
            add_settings_error( 'wcsaa_settings', 'invalid_rating_max', __( 'Maximum rating must be between 1 and 5', 'wc-smart-ai-agent' ) );
            return $old_value;
        }
        return $value;
    }

    public function validate_reviews_per_product( $value, $old_value ) {
        $value = intval( $value );
        if ( $value < 1 || $value > 50 ) {
            add_settings_error( 'wcsaa_settings', 'invalid_reviews_per_product', __( 'Reviews per product must be between 1 and 50', 'wc-smart-ai-agent' ) );
            return $old_value;
        }
        return $value;
    }
}
