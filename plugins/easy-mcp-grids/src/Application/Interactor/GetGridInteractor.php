<?php
declare(strict_types=1);

namespace EasyMCP\Grids\Application\Interactor;

use EasyMCP\Grids\Domain\ApiResponse;
use EasyMCP\Grids\Domain\Exception\GridException;
use EasyMCP\Grids\Domain\Logger\LoggerInterface;
use EasyMCP\Grids\Domain\Repository\GridRepositoryInterface;

final class GetGridInteractor {

	private GridRepositoryInterface $grids;
	private LoggerInterface $logger;

	public function __construct( GridRepositoryInterface $grids, LoggerInterface $logger ) {
		$this->grids  = $grids;
		$this->logger = $logger;
	}

	/**
	 * @param array<string, mixed> $input
	 * @return array<string, mixed>
	 */
	public function execute( array $input ): array {
		try {
			$id     = isset( $input['grid_id'] ) ? (int) $input['grid_id'] : 0;
			$offset = isset( $input['offset'] ) ? max( 0, (int) $input['offset'] ) : 0;
			$limit  = isset( $input['limit'] ) ? (int) $input['limit'] : 500;
			if ( $limit < 1 ) {
				$limit = 500;
			}
			if ( $limit > 2000 ) {
				$limit = 2000;
			}
			$sheet = $this->grids->get_grid( $id, $offset, $limit );
			$this->logger->debug( 'Loaded grid.', [ 'grid_id' => $id ] );
			return ApiResponse::ok( $sheet );
		} catch ( GridException $e ) {
			return ApiResponse::fail( $e->getMessage(), $e->error_code() );
		} catch ( \Throwable $e ) {
			$this->logger->error( $e->getMessage() );
			return ApiResponse::fail( $e->getMessage(), 'get_failed' );
		}
	}
}
