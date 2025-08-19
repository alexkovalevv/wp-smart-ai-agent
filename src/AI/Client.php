<?php
namespace WCSAA\AI;

if ( ! defined( 'ABSPATH' ) ) { exit; }

use WCSAA\Support\Logger;

class Client {
    public static function generate_text( $prompt, $provider = '', $model = '', $options = array() ) {
        $provider = $provider ? $provider : get_option( 'wcsaia_ai_provider', 'openai' );
        $model    = $model ? $model : get_option( 'wcsaia_ai_model', 'gpt-3.5-turbo' );
        $api_key  = get_option( 'wcsaia_api_key', '' );

        if ( empty( $api_key ) ) {
            return new \WP_Error( 'no_api_key', __( 'API key is not configured', 'wc-smart-ai-agent' ) );
        }

        switch ( $provider ) {
            case 'openai':
            case 'deepseek':
                return self::call_openai_like( $prompt, $model, $api_key, $provider, $options );
            case 'claude':
                return self::call_claude( $prompt, $model, $api_key, $options );
            default:
                return new \WP_Error( 'unsupported_provider', __( 'Unsupported AI provider', 'wc-smart-ai-agent' ) );
        }
    }

    private static function call_openai_like( $prompt, $model, $api_key, $provider, $options ) {
        $url = $provider === 'deepseek' ? 'https://api.deepseek.com/v1/chat/completions' : 'https://api.openai.com/v1/chat/completions';
        $messages = ( isset($options['messages']) && is_array($options['messages']) && ! empty($options['messages']) )
            ? $options['messages']
            : array(
                array('role' => 'user', 'content' => $prompt),
            );

        $body = array(
            'model' => $model,
            'messages' => $messages,
            'max_tokens' => isset($options['max_tokens']) ? $options['max_tokens'] : 256,
            'temperature'=> isset($options['temperature']) ? $options['temperature'] : 0.7,
        );
        $headers = array(
            'Authorization' => 'Bearer ' . $api_key,
            'Content-Type'  => 'application/json',
        );
        $args = array( 'method' => 'POST', 'headers' => $headers, 'body' => wp_json_encode($body), 'timeout' => 60 );

        Logger::log( 'AI request', array( 'provider' => $provider, 'model' => $model, 'body' => $body ), 'debug' );
        $resp = wp_remote_request( $url, $args );
        if ( is_wp_error( $resp ) ) {
            Logger::log( 'AI request error: ' . $resp->get_error_message(), array(), 'error' );
            return $resp;
        }
        $code = wp_remote_retrieve_response_code( $resp );
        $raw  = wp_remote_retrieve_body( $resp );
        if ( $code !== 200 ) {
            Logger::log( 'AI non-200: ' . $code . ' ' . $raw, array(), 'error' );
            return new \WP_Error( 'api_error', $raw );
        }
        $data = json_decode( $raw, true );
        if ( json_last_error() !== JSON_ERROR_NONE ) {
            return new \WP_Error( 'json_error', json_last_error_msg() );
        }
        $text = isset($data['choices'][0]['message']['content']) ? trim($data['choices'][0]['message']['content']) : '';
        if ( $text === '' ) {
            return new \WP_Error( 'no_content', __( 'Empty response from AI', 'wc-smart-ai-agent' ) );
        }
        return array( 'text' => $text, 'usage' => isset($data['usage']) ? $data['usage'] : array() );
    }

    private static function call_claude( $prompt, $model, $api_key, $options ) {
        $url = 'https://api.anthropic.com/v1/messages';

        // Build messages and optional system prompt from options
        $messages = ( isset($options['messages']) && is_array($options['messages']) && ! empty($options['messages']) )
            ? $options['messages']
            : array( array('role' => 'user', 'content' => $prompt) );

        $system_parts = array();
        $claude_messages = array();
        foreach ( $messages as $m ) {
            $role = isset($m['role']) ? $m['role'] : 'user';
            $content = isset($m['content']) ? $m['content'] : '';
            if ( $role === 'system' ) {
                if ( is_array($content) ) { $content = wp_json_encode($content); }
                $system_parts[] = (string) $content;
                continue;
            }
            // Claude accepts role user/assistant in messages
            $claude_messages[] = array(
                'role' => in_array($role, array('user','assistant'), true) ? $role : 'user',
                'content' => $content,
            );
        }
        $system = trim( implode("\n\n", $system_parts) );

        $body = array(
            'model' => $model,
            'max_tokens' => isset($options['max_tokens']) ? $options['max_tokens'] : 256,
            'messages' => $claude_messages,
        );
        if ( $system !== '' ) { $body['system'] = $system; }

        $headers = array(
            'x-api-key' => $api_key,
            'Content-Type' => 'application/json',
            'anthropic-version' => '2023-06-01',
        );
        $args = array( 'method' => 'POST', 'headers' => $headers, 'body' => wp_json_encode($body), 'timeout' => 60 );
        $resp = wp_remote_request( $url, $args );
        if ( is_wp_error( $resp ) ) { return $resp; }
        $code = wp_remote_retrieve_response_code( $resp );
        $raw  = wp_remote_retrieve_body( $resp );
        if ( $code !== 200 ) { return new \WP_Error( 'api_error', $raw ); }
        $data = json_decode( $raw, true );
        if ( json_last_error() !== JSON_ERROR_NONE ) { return new \WP_Error( 'json_error', json_last_error_msg() ); }
        $text = isset($data['content'][0]['text']) ? trim($data['content'][0]['text']) : '';
        if ( $text === '' ) { return new \WP_Error( 'no_content', __( 'Empty response from AI', 'wc-smart-ai-agent' ) ); }
        return array( 'text' => $text, 'usage' => isset($data['usage']) ? $data['usage'] : array() );
    }

    public static function get_balance( $provider = '', $api_key = '' ) {
        $provider = $provider ? $provider : get_option( 'wcsaia_ai_provider', 'openai' );
        $api_key  = $api_key ? $api_key : get_option( 'wcsaia_api_key', '' );
        if ( empty( $api_key ) ) {
            return new \WP_Error( 'no_api_key', __( 'API key is not configured', 'wc-smart-ai-agent' ) );
        }
        if ( $provider === 'openai' ) {
            $url = 'https://api.openai.com/v1/dashboard/billing/credit_grants';
            $headers = array( 'Authorization' => 'Bearer ' . $api_key );
            $resp = wp_remote_get( $url, array( 'headers' => $headers, 'timeout' => 30 ) );
            if ( is_wp_error( $resp ) ) { return $resp; }
            $code = wp_remote_retrieve_response_code( $resp );
            $raw  = wp_remote_retrieve_body( $resp );
            if ( $code !== 200 ) { return new \WP_Error( 'api_error', $raw ); }
            $data = json_decode( $raw, true );
            if ( json_last_error() !== JSON_ERROR_NONE ) { return new \WP_Error( 'json_error', json_last_error_msg() ); }
            // Try to compute remaining balance
            $balance = null;
            if ( isset($data['total_available']) ) {
                $balance = floatval($data['total_available']);
            } elseif ( isset($data['grants']['data']) ) {
                $total = 0.0; foreach ( $data['grants']['data'] as $g ) { $total += isset($g['grant']['amount']) ? floatval($g['grant']['amount']) : 0; }
                $balance = $total;
            }
            return $balance !== null ? $balance : __( 'N/A', 'wc-smart-ai-agent' );
        }
        return __( 'N/A', 'wc-smart-ai-agent' );
    }
}
