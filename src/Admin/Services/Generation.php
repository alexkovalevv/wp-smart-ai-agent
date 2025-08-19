<?php

namespace WCSAA\Admin\Services;

if ( ! defined( 'ABSPATH' ) ) { exit; }

use WCSAA\Admin\Services\Generation\Configuration;
use WCSAA\Admin\Services\Generation\DefaultAIProviderStrategy;
use WCSAA\Admin\Services\Generation\DuplicateValidator;
use WCSAA\Admin\Services\Generation\GenerationLogger;
use WCSAA\Admin\Services\Generation\ProductContextProvider;
use WCSAA\Admin\Services\Generation\ReviewContentGenerator;
use WCSAA\Admin\Services\Generation\WPReviewRepository;
use WCSAA\Admin\Services\Generation\ServiceContainer;

/**
 * Generation (Facade)
 *
 * Backward-compatible static facade that delegates to the new SOLID orchestrator.
 * This preserves the public API used by AJAX while moving implementation to
 * instance-based, testable components wired via a small service container.
 *
 * Migration: call Generation::run_batch() as before. Internals now resolved
 * via ServiceContainer and Orchestrator.
 */
class Generation {
    /**
     * Run one generation batch through the orchestrator and return dashboard payload.
     *
     * @return array{running:string,stats:array,rows_html:string}
     */
    public static function run_batch() {
        $container = ServiceContainer::make();
        $orchestrator = $container->orchestrator();
        return $orchestrator->run_batch();
    }
}
