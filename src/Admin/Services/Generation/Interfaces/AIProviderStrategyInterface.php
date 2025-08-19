<?php
namespace WCSAA\Admin\Services\Generation\Interfaces;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Strategy interface for AI providers.
 */
interface AIProviderStrategyInterface {
    /**
     * Generate text using provider/model and optional chat messages.
     *
     * @param string $prompt
     * @param string $provider
     * @param string $model
     * @param array  $options
     * @return array|\WP_Error { text:string, usage:array }
     */
    public function generate_text( string $prompt, string $provider, string $model, array $options = [] );
}
