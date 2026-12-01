<?php
declare(strict_types=1);

namespace EasyMCP\Grids\Application\Interactor;

use EasyMCP\Grids\Domain\ApiResponse;
use EasyMCP\Grids\Domain\Exception\GridException;
use EasyMCP\Grids\Domain\Logger\LoggerInterface;
use EasyMCP\Grids\Domain\Repository\GridRepositoryInterface;
use EasyMCP\Grids\Domain\RowFilter;

final class FilterRowsInteractor {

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
			$sheet   = $this->grids->full_sheet( $grid_id );
			$op      = RowFilter::normalize_op( isset( $input['op'] ) ? (string) $input['op'] : 'contains' );
			$value   = isset( $input['value'] ) ? (string) $input['value'] : '';
			$key     = isset( $input['column'] ) ? sanitize_key( (string) $input['column'] ) : '';
			if ( $key === '' && isset( $input['key'] ) ) {
				$key = sanitize_key( (string) $input['key'] );
			}
			$columns = isset( $sheet['columns'] ) && is_array( $sheet['columns'] ) ? $sheet['columns'] : [];
			$keys    = [];
			if ( $key !== '' ) {
				$found = false;
				foreach ( $columns as $col ) {
					if ( isset( $col['key'] ) && (string) $col['key'] === $key ) {
						$found = true;
						break;
					}
				}
				if ( ! $found ) {
					throw new GridException( 'Column key not found.', 'column_not_found' );
				}
				$keys = [ $key ];
			} else {
				foreach ( $columns as $col ) {
					if ( isset( $col['key'] ) ) {
						$keys[] = (string) $col['key'];
					}
				}
			}
			$matched = [];
			$ids     = [];
			$rows    = isset( $sheet['rows'] ) && is_array( $sheet['rows'] ) ? $sheet['rows'] : [];
			foreach ( $rows as $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				if ( ! RowFilter::match( $row, $keys, $op, $value ) ) {
					continue;
				}
				$matched[] = $row;
				$ids[]     = isset( $row['id'] ) ? (int) $row['id'] : 0;
			}
			$offset = isset( $input['offset'] ) ? max( 0, (int) $input['offset'] ) : 0;
			$limit  = isset( $input['limit'] ) ? (int) $input['limit'] : 200;
			if ( $limit < 1 ) {
				$limit = 200;
			}
			if ( $limit > 2000 ) {
				$limit = 2000;
			}
			$page = array_slice( $matched, $offset, $limit );
			$this->logger->debug(
				'Filtered rows.',
				[
					'grid_id' => $grid_id,
					'op'      => $op,
					'column'  => $key,
					'total'   => count( $matched ),
				]
			);
			return ApiResponse::ok(
				[
					'grid'       => $sheet['grid'],
					'columns'    => $columns,
					'column'     => $key === '' ? null : $key,
					'op'         => $op,
					'value'      => $value,
					'row_ids'    => $ids,
					'rows'       => $page,
					'total_rows' => count( $matched ),
					'offset'     => $offset,
					'limit'      => $limit,
				]
			);
		} catch ( GridException $e ) {
			return ApiResponse::fail( $e->getMessage(), $e->error_code() );
		} catch ( \Throwable $e ) {
			$this->logger->error( $e->getMessage() );
			return ApiResponse::fail( $e->getMessage(), 'filter_failed' );
		}
	}
}
