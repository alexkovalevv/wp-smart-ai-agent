<?php
namespace WCSAA\Admin\Services\Generation;

if ( ! defined( 'ABSPATH' ) ) { exit; }

use WCSAA\Admin\Services\Generation\Interfaces\AIProviderStrategyInterface;
use WCSAA\AI\Client as AIClient;

/**
 * Default AI provider strategy delegating to existing AI client.
 */
class DefaultAIProviderStrategy implements AIProviderStrategyInterface {
    /** @inheritDoc */
    public function generate_text( string $prompt, string $provider, string $model, array $options = [] ) {
        return AIClient::generate_text( $prompt, $provider, $model, $options );
    }
}
