<?php
declare(strict_types=1);

namespace EasyMCP\Grids\Application\Interactor;

use EasyMCP\Grids\Domain\ApiResponse;
use EasyMCP\Grids\Domain\Exception\GridException;
use EasyMCP\Grids\Domain\Logger\LoggerInterface;

final class SaveSettingsInteractor {

	private LoggerInterface $logger;

	public function __construct( LoggerInterface $logger ) {
		$this->logger = $logger;
	}

	/**
	 * @param array<string, mixed> $input
	 * @return array<string, mixed>
	 */
	public function execute( array $input ): array {
		try {
			if ( ! current_user_can( 'edit_posts' ) ) {
				throw new GridException( 'You cannot change Grids settings.', 'forbidden' );
			}
			if ( array_key_exists( 'debug', $input ) ) {
				update_option( 'emg_debug', ! empty( $input['debug'] ) );
			}
			$this->logger->info( 'Settings saved.' );
			return ApiResponse::ok(
				[
					'settings' => [
						'debug' => $this->logger->is_debug_enabled(),
					],
					'message'  => 'Settings saved.',
				]
			);
		} catch ( GridException $e ) {
			return ApiResponse::fail( $e->getMessage(), $e->error_code() );
		} catch ( \Throwable $e ) {
			$this->logger->error( $e->getMessage() );
			return ApiResponse::fail( $e->getMessage(), 'settings_failed' );
		}
	}
}
