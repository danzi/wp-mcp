<?php
declare(strict_types=1);

namespace EasyMCP\Grids\Application\Interactor;

use EasyMCP\Grids\Domain\ApiResponse;
use EasyMCP\Grids\Domain\Exception\GridException;
use EasyMCP\Grids\Domain\Logger\LoggerInterface;
use EasyMCP\Grids\Domain\Repository\GridRepositoryInterface;

final class RenameGridInteractor {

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
			$id   = isset( $input['grid_id'] ) ? (int) $input['grid_id'] : 0;
			$name = isset( $input['name'] ) ? (string) $input['name'] : '';
			$grid = $this->grids->rename_grid( $id, $name );
			$this->logger->info( 'Renamed grid.', [ 'grid_id' => $id ] );
			return ApiResponse::ok( [ 'grid' => $grid ] );
		} catch ( GridException $e ) {
			return ApiResponse::fail( $e->getMessage(), $e->error_code() );
		} catch ( \Throwable $e ) {
			$this->logger->error( $e->getMessage() );
			return ApiResponse::fail( $e->getMessage(), 'rename_failed' );
		}
	}
}
