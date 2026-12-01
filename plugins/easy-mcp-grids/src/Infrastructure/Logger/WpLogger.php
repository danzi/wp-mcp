<?php
declare(strict_types=1);

namespace EasyMCP\Grids\Infrastructure\Logger;

use EasyMCP\Grids\Domain\Logger\LoggerInterface;

final class WpLogger implements LoggerInterface {

	public function is_debug_enabled(): bool {
		if ( defined( 'EMG_DEBUG' ) ) {
			return (bool) EMG_DEBUG;
		}
		return (bool) get_option( 'emg_debug', false );
	}

	public function debug( string $message, array $context = [] ): void {
		if ( ! $this->is_debug_enabled() ) {
			return;
		}
		$this->write( 'debug', $message, $context );
	}

	public function info( string $message, array $context = [] ): void {
		if ( ! $this->is_debug_enabled() ) {
			return;
		}
		$this->write( 'info', $message, $context );
	}

	public function error( string $message, array $context = [] ): void {
		$this->write( 'error', $message, $context );
	}

	/**
	 * @param array<string, mixed> $context
	 */
	private function write( string $level, string $message, array $context ): void {
		$line = '[EMG][' . $level . '] ' . $message;
		if ( $context !== [] ) {
			$encoded = wp_json_encode( $context );
			if ( is_string( $encoded ) ) {
				$line .= ' ' . $encoded;
			}
		}
		error_log( $line );
	}
}
