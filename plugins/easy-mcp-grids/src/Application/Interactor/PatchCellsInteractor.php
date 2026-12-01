<?php
declare(strict_types=1);

namespace EasyMCP\Grids\Application\Interactor;

use EasyMCP\Grids\Domain\ApiResponse;
use EasyMCP\Grids\Domain\Exception\GridException;
use EasyMCP\Grids\Domain\Logger\LoggerInterface;
use EasyMCP\Grids\Domain\Repository\GridRepositoryInterface;

final class PatchCellsInteractor {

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
			$grid_id = isset( $input['grid_id'] ) ? (int) $input['grid_id'] : 0;
			$patches = isset( $input['patches'] ) && is_array( $input['patches'] ) ? $input['patches'] : [];
			if ( $patches === [] ) {
				throw new GridException( 'patches is required.', 'invalid_patches' );
			}
			$rows = $this->grids->patch_cells( $grid_id, $patches );
			$this->logger->debug( 'Patched cells.', [ 'grid_id' => $grid_id, 'count' => count( $rows ) ] );
			return ApiResponse::ok( [ 'rows' => $rows ] );
		} catch ( GridException $e ) {
			return ApiResponse::fail( $e->getMessage(), $e->error_code() );
		} catch ( \Throwable $e ) {
			$this->logger->error( $e->getMessage() );
			return ApiResponse::fail( $e->getMessage(), 'patch_failed' );
		}
	}
}
