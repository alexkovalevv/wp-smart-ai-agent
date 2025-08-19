<?php
namespace WCSAA\Admin\Services\Generation\Interfaces;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Configuration contract.
 */
interface ConfigurationInterface {
    public function is_running(): bool;
    public function batch_size(): int;
    public function provider(): string;
    public function model(): string;
    public function review_prompt(): string;
    public function authors_list(): string;
    public function rating_min(): int;
    public function rating_max(): int;
}
