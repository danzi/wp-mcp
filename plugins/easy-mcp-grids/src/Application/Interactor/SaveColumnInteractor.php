<?php
declare(strict_types=1);

namespace EasyMCP\Grids\Application\Interactor;

use EasyMCP\Grids\Domain\ApiResponse;
use EasyMCP\Grids\Domain\Exception\GridException;
use EasyMCP\Grids\Domain\Logger\LoggerInterface;
use EasyMCP\Grids\Domain\Repository\GridRepositoryInterface;

final class SaveColumnInteractor {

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
				$col = $this->grids->add_column( $grid_id, $input );
				$this->logger->info( 'Added column.', [ 'grid_id' => $grid_id, 'column_id' => $col['id'] ] );
				return ApiResponse::ok( [ 'column' => $col ] );
			}
			if ( $action === 'update' ) {
				$column_id = isset( $input['column_id'] ) ? (int) $input['column_id'] : 0;
				$col       = $this->grids->update_column( $grid_id, $column_id, $input );
				$this->logger->info( 'Updated column.', [ 'grid_id' => $grid_id, 'column_id' => $column_id ] );
				return ApiResponse::ok( [ 'column' => $col ] );
			}
			if ( $action === 'delete' ) {
				$column_id = isset( $input['column_id'] ) ? (int) $input['column_id'] : 0;
				$this->grids->delete_column( $grid_id, $column_id );
				$this->logger->info( 'Deleted column.', [ 'grid_id' => $grid_id, 'column_id' => $column_id ] );
				return ApiResponse::ok( [ 'column_id' => $column_id, 'message' => 'Column deleted.' ] );
			}
			if ( $action === 'reorder' ) {
				$ids = isset( $input['column_ids'] ) && is_array( $input['column_ids'] ) ? $input['column_ids'] : [];
				$this->grids->reorder_columns( $grid_id, $ids );
				$this->logger->info( 'Reordered columns.', [ 'grid_id' => $grid_id ] );
				return ApiResponse::ok( [ 'message' => 'Columns reordered.' ] );
			}
			throw new GridException( 'Unknown column action. Use add, update, delete, reorder.', 'bad_action' );
		} catch ( GridException $e ) {
			return ApiResponse::fail( $e->getMessage(), $e->error_code() );
		} catch ( \Throwable $e ) {
			$this->logger->error( $e->getMessage() );
			return ApiResponse::fail( $e->getMessage(), 'column_failed' );
		}
	}
}
