<?php
namespace WCSAA\Admin\Services\Generation;

if ( ! defined( 'ABSPATH' ) ) { exit; }

use WCSAA\Admin\Services\Generation\Interfaces\ConfigurationInterface;

/**
 * Configuration value object loaded from WordPress options.
 */
class Configuration implements ConfigurationInterface {
    public function is_running(): bool {
        return get_option('wcsaa_generation_running', 'no') === 'yes';
    }
    public function batch_size(): int {
        return max(1, (int) get_option('wcsaia_batch_size', 1));
    }
    public function provider(): string {
        return (string) get_option('wcsaia_ai_provider', 'openai');
    }
    public function model(): string {
        return (string) get_option('wcsaia_ai_model', 'gpt-3.5-turbo');
    }
    public function review_prompt(): string {
        return (string) get_option('wcsaia_review_prompt', '');
    }
    public function authors_list(): string {
        return (string) get_option('wcsaia_authors_list', '');
    }
    public function rating_min(): int {
        $min = max(1, (int) get_option('wcsaia_rating_min', 4));
        $max = $this->rating_max();
        return ($min > $max) ? $max : $min;
    }
    public function rating_max(): int {
        return min(5, (int) get_option('wcsaia_rating_max', 5));
    }
}
