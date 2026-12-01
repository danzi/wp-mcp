<?php
declare(strict_types=1);

namespace EasyMCP\Grids\Application\Interactor;

use EasyMCP\Grids\Domain\ApiResponse;
use EasyMCP\Grids\Domain\Exception\GridException;
use EasyMCP\Grids\Domain\Logger\LoggerInterface;
use EasyMCP\Grids\Domain\Repository\GridRepositoryInterface;

final class SaveSheetInteractor {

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
			$columns = isset( $input['columns'] ) && is_array( $input['columns'] ) ? $input['columns'] : [];
			$rows    = isset( $input['rows'] ) && is_array( $input['rows'] ) ? $input['rows'] : [];
			if ( isset( $input['name'] ) && trim( (string) $input['name'] ) !== '' ) {
				$this->grids->rename_grid( $grid_id, (string) $input['name'] );
			}
			$sheet = $this->grids->replace_sheet( $grid_id, $columns, $rows );
			$this->logger->info( 'Saved sheet.', [ 'grid_id' => $grid_id, 'rows' => count( $rows ) ] );
			return ApiResponse::ok(
				array_merge(
					$sheet,
					[ 'message' => 'Sheet saved.' ]
				)
			);
		} catch ( GridException $e ) {
			return ApiResponse::fail( $e->getMessage(), $e->error_code() );
		} catch ( \Throwable $e ) {
			$this->logger->error( $e->getMessage() );
			return ApiResponse::fail( $e->getMessage(), 'save_failed' );
		}
	}
}
