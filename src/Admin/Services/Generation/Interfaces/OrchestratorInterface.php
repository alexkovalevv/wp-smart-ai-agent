<?php
namespace WCSAA\Admin\Services\Generation\Interfaces;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Defines contract for running a single batch of generation.
 */
interface OrchestratorInterface {
    /**
     * Run one generation batch and return dashboard payload.
     *
     * @return array{running:string,stats:array,rows_html:string}
     */
    public function run_batch(): array;
}
