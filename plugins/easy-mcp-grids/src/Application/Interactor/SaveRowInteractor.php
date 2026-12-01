<?php
declare(strict_types=1);

namespace EasyMCP\Grids\Application\Interactor;

use EasyMCP\Grids\Domain\ApiResponse;
use EasyMCP\Grids\Domain\Exception\GridException;
use EasyMCP\Grids\Domain\Logger\LoggerInterface;
use EasyMCP\Grids\Domain\Repository\GridRepositoryInterface;

final class SaveRowInteractor {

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
			$action  = isset( $input['action'] ) ? sanitize_key( (string) $input['action'] ) : '';
			$grid_id = isset( $input['grid_id'] ) ? (int) $input['grid_id'] : 0;
			if ( $action === 'add' ) {
				$cells  = isset( $input['cells'] ) && is_array( $input['cells'] ) ? $input['cells'] : [];
				$after  = isset( $input['after_id'] ) ? (int) $input['after_id'] : null;
				$before = isset( $input['before_id'] ) ? (int) $input['before_id'] : null;
				$row    = $this->grids->add_row( $grid_id, $cells, $after, $before );
				$this->logger->info( 'Added row.', [ 'grid_id' => $grid_id, 'row_id' => $row['id'] ] );
				return ApiResponse::ok( [ 'row' => $row ] );
			}
			if ( $action === 'delete' ) {
				$row_id = isset( $input['row_id'] ) ? (int) $input['row_id'] : 0;
				$this->grids->delete_row( $grid_id, $row_id );
				$this->logger->info( 'Deleted row.', [ 'grid_id' => $grid_id, 'row_id' => $row_id ] );
				return ApiResponse::ok( [ 'row_id' => $row_id, 'message' => 'Row deleted.' ] );
			}
			if ( $action === 'reorder' ) {
				$ids = isset( $input['row_ids'] ) && is_array( $input['row_ids'] ) ? $input['row_ids'] : [];
				$this->grids->reorder_rows( $grid_id, $ids );
				$this->logger->info( 'Reordered rows.', [ 'grid_id' => $grid_id ] );
				return ApiResponse::ok( [ 'message' => 'Rows reordered.' ] );
			}
			throw new GridException( 'Unknown row action. Use add, delete, reorder.', 'bad_action' );
		} catch ( GridException $e ) {
			return ApiResponse::fail( $e->getMessage(), $e->error_code() );
		} catch ( \Throwable $e ) {
			$this->logger->error( $e->getMessage() );
			return ApiResponse::fail( $e->getMessage(), 'row_failed' );
		}
	}
}
