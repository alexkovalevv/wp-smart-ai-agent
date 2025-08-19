<?php
namespace WCSAA\Support;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Providers {
    private static $providers = array(
        'openai' => array(
            'name'   => 'OpenAI',
            'models' => array(
                'gpt-3.5-turbo' => 'GPT-3.5 Turbo',
                'gpt-4'         => 'GPT-4',
                'gpt-4-turbo'   => 'GPT-4 Turbo',
            ),
        ),
        'claude' => array(
            'name'   => 'Claude (Anthropic)',
            'models' => array(
                'claude-3-haiku-20240307'  => 'Claude 3 Haiku',
                'claude-3-sonnet-20240229' => 'Claude 3 Sonnet',
                'claude-3-opus-20240229'   => 'Claude 3 Opus',
            ),
        ),
        'deepseek' => array(
            'name'   => 'DeepSeek',
            'models' => array(
                'deepseek-chat'  => 'DeepSeek Chat',
                'deepseek-coder' => 'DeepSeek Coder',
            ),
        ),
    );

    public static function get_providers() {
        return apply_filters( 'wcsaa_ai_providers', self::$providers );
    }

    public static function get_provider_models( $provider ) {
        $providers = self::get_providers();
        return isset( $providers[ $provider ]['models'] ) ? $providers[ $provider ]['models'] : array();
    }
}
