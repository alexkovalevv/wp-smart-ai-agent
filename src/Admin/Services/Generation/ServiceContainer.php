<?php

namespace WCSAA\Admin\Services\Generation;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WCSAA\Admin\Services\Generation\Interfaces\DuplicateValidatorInterface;
use WCSAA\Admin\Services\Generation\Interfaces\GenerationLoggerInterface;
use WCSAA\Admin\Services\Generation\Interfaces\OrchestratorInterface;
use WCSAA\Admin\Services\Generation\Interfaces\ProductContextProviderInterface;
use WCSAA\Admin\Services\Generation\Interfaces\ReviewContentGeneratorInterface;
use WCSAA\Admin\Services\Generation\Interfaces\ReviewPersisterInterface;
use WCSAA\Admin\Services\Generation\Interfaces\ReviewRepositoryInterface;
use WCSAA\Admin\Services\Generation\Interfaces\ConfigurationInterface;

/**
 * Simple service container/factory for generation subsystem.
 */
class ServiceContainer {
	public static function make(): self {
		return new self();
	}

	public function orchestrator(): OrchestratorInterface {
		return new ReviewGenerationOrchestrator(
			$this->configuration(),
			$this->product_context(),
			$this->repository(),
			$this->content_generator(),
			$this->duplicate_validator(),
			$this->persister(),
			$this->logger()
		);
	}

	public function configuration(): ConfigurationInterface {
		return new Configuration();
	}

	public function product_context(): ProductContextProviderInterface {
		return new ProductContextProvider();
	}

	public function repository(): ReviewRepositoryInterface {
		return new WPReviewRepository();
	}

	public function ai_strategy(): Interfaces\AIProviderStrategyInterface {
		return new DefaultAIProviderStrategy();
	}

	public function content_generator(): ReviewContentGeneratorInterface {
		return new ReviewContentGenerator( $this->ai_strategy() );
	}

	public function duplicate_validator(): DuplicateValidatorInterface {
		return new DuplicateValidator();
	}

	public function logger(): GenerationLoggerInterface {
		return new GenerationLogger();
	}

	public function persister(): ReviewPersisterInterface {
		return new ReviewPersister( $this->repository(), $this->logger() );
	}
}
