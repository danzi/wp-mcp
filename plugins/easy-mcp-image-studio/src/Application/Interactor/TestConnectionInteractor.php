<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Application\Interactor;

use EasyMCP\ImageStudio\Domain\ApiResponse;
use EasyMCP\ImageStudio\Domain\Exception\StudioException;
use EasyMCP\ImageStudio\Domain\Logger\LoggerInterface;
use EasyMCP\ImageStudio\Infrastructure\Service\ReplicateGenerateService;

final class TestConnectionInteractor {

	private ReplicateGenerateService $replicate;
	private LoggerInterface $logger;

	public function __construct( ReplicateGenerateService $replicate, LoggerInterface $logger ) {
		$this->replicate = $replicate;
		$this->logger    = $logger;
	}

	/**
	 * @param array<string, mixed> $input
	 * @return array<string, mixed>
	 */
	public function execute( array $input ): array {
		try {
			$provider = isset( $input['provider'] ) ? sanitize_key( (string) $input['provider'] ) : 'replicate';
			if ( $provider !== 'replicate' ) {
				throw new StudioException( 'Connection test is only available for Replicate.', 'unsupported_test' );
			}
			$res = $this->replicate->test_connection();
			if ( $res['ok'] ) {
				$this->logger->info( 'Replicate connection ok.' );
				return ApiResponse::ok( [ 'message' => $res['message'], 'provider' => 'replicate' ] );
			}
			return ApiResponse::fail( $res['message'], $res['code'] );
		} catch ( StudioException $e ) {
			return ApiResponse::fail( $e->getMessage(), $e->error_code() );
		} catch ( \Throwable $e ) {
			$this->logger->error( $e->getMessage() );
			return ApiResponse::fail( 'API unavailable.', 'replicate_unavailable' );
		}
	}
}
