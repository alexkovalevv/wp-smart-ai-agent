<?php

namespace WCSAA\Admin\Services\Generation;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WCSAA\Admin\Services\Generation\Interfaces\GenerationLoggerInterface;
use WCSAA\Support\Logger;

/**
 * Logger adapter for generation domain.
 */
class GenerationLogger implements GenerationLoggerInterface {
	public function info( string $message, array $context = [] ): void {
		Logger::log( $message, $context, 'info' );
	}

	public function warning( string $message, array $context = [] ): void {
		Logger::log( $message, $context, 'warning' );
	}

	public function error( string $message, array $context = [] ): void {
		Logger::log( $message, $context, 'error' );
	}

	public function debug( string $message, array $context = [] ): void {
		Logger::log( $message, $context, 'debug' );
	}
}
