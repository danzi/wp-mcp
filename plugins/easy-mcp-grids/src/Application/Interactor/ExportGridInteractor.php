<?php
declare(strict_types=1);

namespace EasyMCP\Grids\Application\Interactor;

use EasyMCP\Grids\Domain\ApiResponse;
use EasyMCP\Grids\Domain\Exception\GridException;
use EasyMCP\Grids\Domain\Logger\LoggerInterface;
use EasyMCP\Grids\Domain\Repository\GridRepositoryInterface;
use EasyMCP\Grids\Infrastructure\Export\SpreadsheetFactory;

final class ExportGridInteractor {

	private GridRepositoryInterface $grids;
	private SpreadsheetFactory $factory;
	private LoggerInterface $logger;

	public function __construct( GridRepositoryInterface $grids, SpreadsheetFactory $factory, LoggerInterface $logger ) {
		$this->grids   = $grids;
		$this->factory = $factory;
		$this->logger  = $logger;
	}

	/**
	 * @param array<string, mixed> $input
	 * @return array<string, mixed>
	 */
	public function execute( array $input ): array {
		try {
			$grid_id = isset( $input['grid_id'] ) ? (int) $input['grid_id'] : 0;
			$format  = isset( $input['format'] ) ? strtolower( (string) $input['format'] ) : 'csv';
			$codec = $this->factory->for_format( $format );
			$sheet = $this->grids->full_sheet( $grid_id );
			if ( isset( $input['columns'] ) && is_array( $input['columns'] ) ) {
				$sheet['columns'] = $input['columns'];
			}
			if ( isset( $input['rows'] ) && is_array( $input['rows'] ) ) {
				$sheet['rows'] = $input['rows'];
			}
			if ( isset( $input['name'] ) && trim( (string) $input['name'] ) !== '' && isset( $sheet['grid'] ) && is_array( $sheet['grid'] ) ) {
				$sheet['grid']['name'] = (string) $input['name'];
			}
			$bytes = $codec->encode( $sheet );
			$slug    = isset( $sheet['grid']['slug'] ) ? (string) $sheet['grid']['slug'] : 'grid';
			$ext     = $format === 'xls' ? 'xlsx' : $format;
			$this->logger->debug( 'Exported grid.', [ 'grid_id' => $grid_id, 'format' => $ext ] );
			return ApiResponse::ok(
				[
					'grid_id'      => $grid_id,
					'format'       => $ext,
					'filename'     => $slug . '.' . $ext,
					'mime'         => $this->factory->mime( $ext ),
					'bytes_base64' => base64_encode( $bytes ),
				]
			);
		} catch ( GridException $e ) {
			return ApiResponse::fail( $e->getMessage(), $e->error_code() );
		} catch ( \Throwable $e ) {
			$this->logger->error( $e->getMessage() );
			return ApiResponse::fail( $e->getMessage(), 'export_failed' );
		}
	}
}
