<?php
namespace WCSAA\Admin\Pages;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

use WCSAA\Support\Providers;

class Settings {
    public function render_page() {
        if ( isset( $_POST['submit'] ) ) {
            $this->save_settings();
        }

        $providers        = Providers::get_providers();
        $current_provider = get_option( 'wcsaia_ai_provider', 'openai' );
        $current_models   = Providers::get_provider_models( $current_provider );

        echo '<div class="wrap">';
        echo '<h1>' . esc_html( get_admin_page_title() ) . '</h1>';
        settings_errors( 'wcsaa_settings' );
        echo '<form method="post" action="">';
        wp_nonce_field( 'wcsaa_save_settings', 'wcsaa_settings_nonce' );

        echo '<h2>' . esc_html__( 'AI Provider Configuration', 'wc-smart-ai-agent' ) . '</h2>';
        echo '<table class="form-table"><tbody>';
        // Provider
        echo '<tr><th scope="row"><label for="wcsaia_ai_provider">' . esc_html__( 'AI Provider', 'wc-smart-ai-agent' ) . '</label></th><td>';
        echo '<select name="wcsaia_ai_provider" id="wcsaia_ai_provider" class="regular-text" required>';
        echo '<option value="">' . esc_html__( 'Select Provider', 'wc-smart-ai-agent' ) . '</option>';
        foreach ( $providers as $key => $provider ) {
            printf(
                '<option value="%1$s" %3$s>%2$s</option>',
                esc_attr( $key ),
                esc_html( $provider['name'] ),
                selected( $current_provider, $key, false )
            );
        }
        echo '</select>';
        echo '<p class="description">' . esc_html__( 'Choose your AI provider for generating reviews.', 'wc-smart-ai-agent' ) . '</p>';
        echo '</td></tr>';

        // Model
        echo '<tr><th scope="row"><label for="wcsaia_ai_model">' . esc_html__( 'AI Model', 'wc-smart-ai-agent' ) . '</label></th><td>';
        echo '<select name="wcsaia_ai_model" id="wcsaia_ai_model" class="regular-text" required>';
        echo '<option value="">' . esc_html__( 'Select Model', 'wc-smart-ai-agent' ) . '</option>';
        $saved_model = get_option( 'wcsaia_ai_model', '' );
        foreach ( $current_models as $key => $model ) {
            printf(
                '<option value="%1$s" %3$s>%2$s</option>',
                esc_attr( $key ),
                esc_html( $model ),
                selected( $saved_model, $key, false )
            );
        }
        echo '</select>';
        echo '<p class="description">' . esc_html__( 'Select the AI model to use for text generation.', 'wc-smart-ai-agent' ) . '</p>';
        echo '</td></tr>';

        // API Key
        echo '<tr><th scope="row"><label for="wcsaia_api_key">' . esc_html__( 'API Key', 'wc-smart-ai-agent' ) . '</label></th><td>';
        printf(
            '<input type="password" name="wcsaia_api_key" id="wcsaia_api_key" value="%s" class="regular-text" required />',
            esc_attr( get_option( 'wcsaia_api_key', '' ) )
        );
        echo '<p class="description">' . esc_html__( 'Enter your API key for the selected provider.', 'wc-smart-ai-agent' ) . '</p>';
        echo '</td></tr>';
        echo '</tbody></table>';

        // Prompt Configuration
        echo '<h2>' . esc_html__( 'Prompt Configuration', 'wc-smart-ai-agent' ) . '</h2>';
        echo '<table class="form-table"><tbody>';
        // Review prompt
        echo '<tr><th scope="row"><label for="wcsaia_review_prompt">' . esc_html__( 'Review Generation Prompt', 'wc-smart-ai-agent' ) . '</label></th><td>';
        printf(
            '<textarea name="wcsaia_review_prompt" id="wcsaia_review_prompt" rows="5" class="large-text" required>%s</textarea>',
            esc_textarea( get_option( 'wcsaia_review_prompt', 'Generate a product review for {product_title}. Product description: {product_description}. Author: {author_name}. Rating: {rating}/5. Language: {lang}. Write a realistic and helpful review.' ) )
        );
        echo '<p class="description">' . esc_html__( 'Prompt for generating product reviews. Available variables:', 'wc-smart-ai-agent' ) . ' <code>{product_title}</code>, <code>{product_description}</code>, <code>{author_name}</code>, <code>{rating}</code>, <code>{lang}</code></p>';
        echo '</td></tr>';

        // Additional prompts repeater
        $extra_prompts = get_option( 'wcsaia_review_prompts', array() );
        if ( ! is_array( $extra_prompts ) ) { $extra_prompts = array(); }
        echo '<tr><th scope="row">' . esc_html__( 'Additional Prompts', 'wc-smart-ai-agent' ) . '</th><td>';
        echo '<div id="wcsaa-prompts-wrap">';
        $i = 0;
        foreach ( $extra_prompts as $p ) {
            $i++;
            printf('<div class="wcsaa-prompt-item" style="margin-bottom:8px"><textarea name="wcsaia_review_prompts[]" rows="3" class="large-text">%s</textarea></div>', esc_textarea( (string) $p ) );
        }
        // one empty initially if none
        if ( $i === 0 ) {
            echo '<div class="wcsaa-prompt-item" style="margin-bottom:8px"><textarea name="wcsaia_review_prompts[]" rows="3" class="large-text"></textarea></div>';
        }
        echo '</div>';
        echo '<p><button type="button" class="button" id="wcsaa-add-prompt">' . esc_html__( 'Add another prompt', 'wc-smart-ai-agent' ) . '</button></p>';
        echo '<p class="description">' . esc_html__( 'When you add multiple prompts: if the number of prompts is greater than or equal to the number of reviews per product, each review will use a unique prompt; otherwise, a random prompt will be used (or the single prompt if only one exists).', 'wc-smart-ai-agent' ) . '</p>';
        echo '</td></tr>';
        echo '</tbody></table>';

        // Authors configuration
        echo '<h2>' . esc_html__( 'Authors Configuration', 'wc-smart-ai-agent' ) . '</h2>';
        echo '<table class="form-table"><tbody>';
        echo '<tr><th scope="row"><label for="wcsaia_authors_list">' . esc_html__( 'Authors List', 'wc-smart-ai-agent' ) . '</label></th><td>';
        printf(
            '<textarea name="wcsaia_authors_list" id="wcsaia_authors_list" rows="6" class="large-text" placeholder="%s">%s</textarea>',
            esc_attr__( "One author per line, e.g.\nИван Петров\nМария Смирнова\nJohn Smith", 'wc-smart-ai-agent' ),
            esc_textarea( get_option( 'wcsaia_authors_list', '' ) )
        );
        echo '<p class="description">' . esc_html__( 'Specify one author per line. During generation, a random author will be chosen for each product, ensuring only one review per author per product.', 'wc-smart-ai-agent' ) . '</p>';
        echo '</td></tr>';
        echo '</tbody></table>';

        // Review Configuration
        echo '<h2>' . esc_html__( 'Review Configuration', 'wc-smart-ai-agent' ) . '</h2>';
        echo '<table class="form-table"><tbody>';
        // Min rating
        echo '<tr><th scope="row"><label for="wcsaia_rating_min">' . esc_html__( 'Minimum Rating', 'wc-smart-ai-agent' ) . '</label></th><td>';
        echo '<select name="wcsaia_rating_min" id="wcsaia_rating_min" required>';
        $min_saved = intval( get_option( 'wcsaia_rating_min', 3 ) );
        for ( $i = 1; $i <= 5; $i++ ) {
            printf( '<option value="%1$d" %2$s>%1$d %3$s</option>', $i, selected( $min_saved, $i, false ), ( $i === 1 ? esc_html__( 'Star', 'wc-smart-ai-agent' ) : esc_html__( 'Stars', 'wc-smart-ai-agent' ) ) );
        }
        echo '</select>';
        echo '<p class="description">' . esc_html__( 'Minimum rating for generated reviews.', 'wc-smart-ai-agent' ) . '</p>';
        echo '</td></tr>';
        // Max rating
        echo '<tr><th scope="row"><label for="wcsaia_rating_max">' . esc_html__( 'Maximum Rating', 'wc-smart-ai-agent' ) . '</label></th><td>';
        echo '<select name="wcsaia_rating_max" id="wcsaia_rating_max" required>';
        $max_saved = intval( get_option( 'wcsaia_rating_max', 5 ) );
        for ( $i = 1; $i <= 5; $i++ ) {
            printf( '<option value="%1$d" %2$s>%1$d %3$s</option>', $i, selected( $max_saved, $i, false ), ( $i === 1 ? esc_html__( 'Star', 'wc-smart-ai-agent' ) : esc_html__( 'Stars', 'wc-smart-ai-agent' ) ) );
        }
        echo '</select>';
        echo '<p class="description">' . esc_html__( 'Maximum rating for generated reviews.', 'wc-smart-ai-agent' ) . '</p>';
        echo '</td></tr>';
        // Reviews per product
        echo '<tr><th scope="row"><label for="wcsaia_reviews_per_product">' . esc_html__( 'Reviews per Product', 'wc-smart-ai-agent' ) . '</label></th><td>';
        printf( '<input type="number" name="wcsaia_reviews_per_product" id="wcsaia_reviews_per_product" value="%s" min="1" max="50" class="small-text" required />', esc_attr( get_option( 'wcsaia_reviews_per_product', 5 ) ) );
        echo '<p class="description">' . esc_html__( 'Maximum number of reviews to generate per product (1-50).', 'wc-smart-ai-agent' ) . '</p>';
        echo '</td></tr>';
        // Batch size
        echo '<tr><th scope="row"><label for="wcsaia_batch_size">' . esc_html__( 'Batch Size', 'wc-smart-ai-agent' ) . '</label></th><td>';
        printf( '<input type="number" name="wcsaia_batch_size" id="wcsaia_batch_size" value="%s" min="1" max="10" class="small-text" required />', esc_attr( get_option( 'wcsaia_batch_size', 1 ) ) );
        echo '<p class="description">' . esc_html__( 'Number of products to process in each batch (1-10).', 'wc-smart-ai-agent' ) . '</p>';
        echo '</td></tr>';
        echo '</tbody></table>';

        // System Configuration
        echo '<h2>' . esc_html__( 'System Configuration', 'wc-smart-ai-agent' ) . '</h2>';
        echo '<table class="form-table"><tbody>';
        echo '<tr><th scope="row"><label for="wcsaia_enable_logging">' . esc_html__( 'Enable Logging', 'wc-smart-ai-agent' ) . '</label></th><td>';
        printf( '<label><input type="checkbox" name="wcsaia_enable_logging" id="wcsaia_enable_logging" value="yes" %s /> %s</label>', checked( get_option( 'wcsaia_enable_logging', 'yes' ), 'yes', false ), esc_html__( 'Enable detailed logging for debugging', 'wc-smart-ai-agent' ) );
        echo '<p class="description">' . esc_html__( 'Logs will be available in WooCommerce > Status > Logs.', 'wc-smart-ai-agent' ) . '</p>';
        echo '</td></tr>';
        echo '</tbody></table>';

        // WPML Multilingual options (show only if WPML active)
        if ( class_exists( 'SitePress' ) || defined( 'ICL_SITEPRESS_VERSION' ) ) {
            echo '<h2>' . esc_html__( 'Multilingual (WPML)', 'wc-smart-ai-agent' ) . '</h2>';
            echo '<table class="form-table"><tbody>';
            echo '<tr><th scope="row"><label for="wcsaia_wpml_all_languages">' . esc_html__( 'Generate for all languages', 'wc-smart-ai-agent' ) . '</label></th><td>';
            printf( '<label><input type="checkbox" name="wcsaia_wpml_all_languages" id="wcsaia_wpml_all_languages" value="yes" %s /> %s</label>', checked( get_option( 'wcsaia_wpml_all_languages', 'no' ), 'yes', false ), esc_html__( 'If enabled, generate reviews for all WPML product languages; if disabled, only for the default site language.', 'wc-smart-ai-agent' ) );
            echo '<p class="description">' . esc_html__( 'Requires WPML. When unchecked, only default language products are processed.', 'wc-smart-ai-agent' ) . '</p>';
            echo '</td></tr>';
            echo '</tbody></table>';
        }

        submit_button( __( 'Save Settings', 'wc-smart-ai-agent' ) );
        echo '</form>';
        echo '</div>';
        // Inline JS for adding more prompts (safe escaping)
        $__wcsaa_tpl = '<div class="wcsaa-prompt-item" style="margin-bottom:8px"><textarea name="wcsaia_review_prompts[]" rows="3" class="large-text"></textarea></div>';
        echo '<script type="text/javascript">jQuery(function($){$(document).on("click","#wcsaa-add-prompt",function(e){e.preventDefault(); $("#wcsaa-prompts-wrap").append(' . wp_json_encode($__wcsaa_tpl) . ');});});</script>';
    }

    private function save_settings() {
        if ( ! isset( $_POST['wcsaa_settings_nonce'] ) || ! wp_verify_nonce( $_POST['wcsaa_settings_nonce'], 'wcsaa_save_settings' ) ) {
            wp_die( esc_html__( 'Security check failed', 'wc-smart-ai-agent' ) );
        }

        $errors = array();

        // Collect additional prompts (array)
        $raw_prompts = isset( $_POST['wcsaia_review_prompts'] ) ? (array) $_POST['wcsaia_review_prompts'] : array();
        $clean_prompts = array();
        foreach ( $raw_prompts as $p ) {
            $p = sanitize_textarea_field( (string) $p );
            $p = trim( $p );
            if ( $p !== '' ) { $clean_prompts[] = $p; }
        }

        $settings = array(
            'wcsaia_ai_provider'        => sanitize_text_field( $_POST['wcsaia_ai_provider'] ?? '' ),
            'wcsaia_ai_model'           => sanitize_text_field( $_POST['wcsaia_ai_model'] ?? '' ),
            'wcsaia_api_key'            => sanitize_text_field( $_POST['wcsaia_api_key'] ?? '' ),
            'wcsaia_review_prompt'      => sanitize_textarea_field( $_POST['wcsaia_review_prompt'] ?? '' ),
            'wcsaia_authors_list'       => sanitize_textarea_field( $_POST['wcsaia_authors_list'] ?? '' ),
            'wcsaia_rating_min'         => intval( $_POST['wcsaia_rating_min'] ?? 1 ),
            'wcsaia_rating_max'         => intval( $_POST['wcsaia_rating_max'] ?? 5 ),
            'wcsaia_reviews_per_product'=> intval( $_POST['wcsaia_reviews_per_product'] ?? 5 ),
            'wcsaia_batch_size'         => intval( $_POST['wcsaia_batch_size'] ?? 1 ),
            'wcsaia_enable_logging'     => isset( $_POST['wcsaia_enable_logging'] ) ? 'yes' : 'no',
            'wcsaia_wpml_all_languages' => isset( $_POST['wcsaia_wpml_all_languages'] ) ? 'yes' : 'no',
                        'wcsaia_review_prompts'   => $clean_prompts,
        );

        if ( empty( $settings['wcsaia_ai_provider'] ) ) {
            $errors[] = __( 'AI Provider is required', 'wc-smart-ai-agent' );
        }
        if ( empty( $settings['wcsaia_ai_model'] ) ) {
            $errors[] = __( 'AI Model is required', 'wc-smart-ai-agent' );
        }
        if ( empty( $settings['wcsaia_api_key'] ) ) {
            $errors[] = __( 'API Key is required', 'wc-smart-ai-agent' );
        }
        if ( empty( $settings['wcsaia_review_prompt'] ) ) {
            $errors[] = __( 'Review prompt is required', 'wc-smart-ai-agent' );
        }
        // Validate authors list
        $authors_raw = $settings['wcsaia_authors_list'];
        $authors = array_filter( array_map( 'trim', preg_split( '/\r?\n/', (string) $authors_raw ) ) );
        if ( empty( $authors ) ) {
            $errors[] = __( 'Authors list cannot be empty. Please provide at least one author (one per line).', 'wc-smart-ai-agent' );
        }
        if ( $settings['wcsaia_rating_min'] < 1 || $settings['wcsaia_rating_min'] > 5 ) {
            $errors[] = __( 'Minimum rating must be between 1 and 5', 'wc-smart-ai-agent' );
        }
        if ( $settings['wcsaia_rating_max'] < 1 || $settings['wcsaia_rating_max'] > 5 ) {
            $errors[] = __( 'Maximum rating must be between 1 and 5', 'wc-smart-ai-agent' );
        }
        if ( $settings['wcsaia_rating_min'] > $settings['wcsaia_rating_max'] ) {
            $errors[] = __( 'Minimum rating cannot be greater than maximum rating', 'wc-smart-ai-agent' );
        }
        if ( $settings['wcsaia_reviews_per_product'] < 1 || $settings['wcsaia_reviews_per_product'] > 50 ) {
            $errors[] = __( 'Reviews per product must be between 1 and 50', 'wc-smart-ai-agent' );
        }

        if ( ! empty( $errors ) ) {
            foreach ( $errors as $error ) {
                add_settings_error( 'wcsaa_settings', 'validation_error', $error, 'error' );
            }
            return;
        }

        foreach ( $settings as $key => $value ) {
            update_option( $key, $value );
        }

        add_settings_error( 'wcsaa_settings', 'settings_saved', __( 'Settings saved successfully!', 'wc-smart-ai-agent' ), 'updated' );
    }
}
