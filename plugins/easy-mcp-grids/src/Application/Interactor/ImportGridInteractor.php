<?php
declare(strict_types=1);

namespace EasyMCP\Grids\Application\Interactor;

use EasyMCP\Grids\Domain\ApiResponse;
use EasyMCP\Grids\Domain\Exception\GridException;
use EasyMCP\Grids\Domain\Logger\LoggerInterface;
use EasyMCP\Grids\Domain\Repository\GridRepositoryInterface;
use EasyMCP\Grids\Infrastructure\Export\SpreadsheetFactory;

final class ImportGridInteractor {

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
			$filename = isset( $input['filename'] ) ? (string) $input['filename'] : '';
			$bytes    = isset( $input['bytes'] ) && is_string( $input['bytes'] ) ? $input['bytes'] : '';
			if ( $bytes === '' && ! empty( $input['bytes_base64'] ) ) {
				$decoded = base64_decode( (string) $input['bytes_base64'], true );
				$bytes   = is_string( $decoded ) ? $decoded : '';
			}
			if ( $filename === '' || $bytes === '' ) {
				throw new GridException( 'filename and file bytes are required.', 'invalid_import' );
			}
			$codec  = $this->factory->for_filename( $filename );
			$parsed = $codec->decode( $bytes, $filename );
			$name   = isset( $input['name'] ) && (string) $input['name'] !== '' ? (string) $input['name'] : $parsed['name'];
			$grid_id = isset( $input['grid_id'] ) ? (int) $input['grid_id'] : 0;
			if ( $grid_id > 0 ) {
				$sheet = $this->grids->replace_sheet( $grid_id, $parsed['columns'], $parsed['rows'] );
				if ( $name !== '' && isset( $sheet['grid']['name'] ) && $name !== (string) $sheet['grid']['name'] ) {
					$sheet['grid'] = $this->grids->rename_grid( $grid_id, $name );
				}
			} else {
				$sheet = $this->grids->create_from_sheet( $name, $parsed['columns'], $parsed['rows'] );
			}
			$this->logger->info(
				'Imported grid.',
				[
					'grid_id'  => $sheet['grid']['id'],
					'filename' => $filename,
				]
			);
			return ApiResponse::ok( $sheet );
		} catch ( GridException $e ) {
			return ApiResponse::fail( $e->getMessage(), $e->error_code() );
		} catch ( \Throwable $e ) {
			$this->logger->error( $e->getMessage() );
			return ApiResponse::fail( $e->getMessage(), 'import_failed' );
		}
	}
}
