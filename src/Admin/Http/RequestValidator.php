<?php
namespace WCSAA\Admin\Http;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * RequestValidator
 *
 * Centralized permission and nonce validation for admin-ajax requests.
 */
class RequestValidator {
    /**
     * Validate capability and nonce for admin-ajax request.
     * Sends JSON error and exits on failure.
     *
     * @param string $nonce_action Nonce action string used to generate the nonce.
     * @return void
     */
    public static function assert_admin_ajax( $nonce_action = 'wcsaa_nonce' ) {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( [ 'message' => __( 'Permission denied', 'wc-smart-ai-agent' ) ], 403 );
        }
        $nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
        if ( ! wp_verify_nonce( $nonce, $nonce_action ) ) {
            wp_send_json_error( [ 'message' => __( 'Invalid nonce', 'wc-smart-ai-agent' ) ], 400 );
        }
    }
}
