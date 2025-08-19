<?php
namespace WCSAA\Admin;

if ( ! defined( 'ABSPATH' ) ) { exit; }

use WCSAA\AI\Client as AIClient;
use WCSAA\Support\DB;
use WCSAA\Admin\Http\RequestValidator;
use WCSAA\Admin\Services\Dashboard;
use WCSAA\Admin\Services\Generation;

/**
 * Ajax Controller
 *
 * Registers admin-ajax endpoints and delegates to domain services.
 */
class Ajax {
    public function init() {
        add_action( 'wp_ajax_wcsaa_toggle_generation', [ $this, 'toggle_generation' ] );
        add_action( 'wp_ajax_wcsaa_generate_batch', [ $this, 'generate_batch' ] );
        add_action( 'wp_ajax_wcsaa_get_dashboard', [ $this, 'get_dashboard' ] );
        add_action( 'wp_ajax_wcsaa_rollback', [ $this, 'rollback' ] );
        add_action( 'wp_ajax_wcsaa_delete_comment', [ $this, 'delete_comment' ] );
        add_action( 'wp_ajax_wcsaa_get_balance', [ $this, 'get_balance' ] );
    }

    /**
     * Validate permissions and nonce for protected endpoints.
     * @return void
     */
    private function check_permissions() {
        RequestValidator::assert_admin_ajax( 'wcsaa_nonce' );
    }

    public function toggle_generation() {
        $this->check_permissions();
        $running = get_option( 'wcsaa_generation_running', 'no' );
        $running = ( $running === 'yes' ) ? 'no' : 'yes';
        update_option( 'wcsaa_generation_running', $running );
        wp_send_json_success( [ 'running' => $running ] );
    }

    /**
     * Run one generation batch and respond with dashboard payload.
     */
    public function generate_batch() {
        $this->check_permissions();
        $payload = Generation::run_batch();
        wp_send_json_success( $payload );
    }

    /**
     * Get dashboard statistics and table rows.
     */
    public function get_dashboard() {
        $this->check_permissions();
        wp_send_json_success( Dashboard::compose_payload() );
    }

    /**
     * Rollback all generated reviews (hard delete) and refresh dashboard.
     */
    public function rollback() {
        $this->check_permissions();
        DB::rollback_all();
        wp_send_json_success( Dashboard::compose_payload() );
    }

    public function delete_comment() {
        $this->check_permissions();
        $comment_id = isset($_POST['comment_id']) ? intval($_POST['comment_id']) : 0;
        if ( $comment_id <= 0 ) {
            wp_send_json_error( [ 'message' => __( 'Invalid comment id', 'wc-smart-ai-agent' ) ], 400 );
        }
        DB::delete_by_comment_id( $comment_id );
        wp_send_json_success( Dashboard::compose_payload() );
    }

    public function get_balance() {
        $this->check_permissions();
        $provider = get_option( 'wcsaia_ai_provider', 'openai' );
        $balance = AIClient::get_balance( $provider );
        if ( is_wp_error( $balance ) ) {
            wp_send_json_error( [ 'message' => $balance->get_error_message() ] );
        }
        wp_send_json_success( [ 'balance' => $balance ] );
    }
}
