<?php
declare(strict_types=1);

namespace EasyMCP\Grids\Infrastructure\Export;

use EasyMCP\Grids\Domain\Exception\GridException;
use EasyMCP\Grids\Domain\Service\SpreadsheetCodecInterface;

final class SpreadsheetFactory {

	public function for_format( string $format ): SpreadsheetCodecInterface {
		$format = strtolower( trim( $format ) );
		if ( $format === 'csv' ) {
			return new CsvCodec();
		}
		if ( $format === 'json' ) {
			return new JsonCodec();
		}
		if ( $format === 'xlsx' || $format === 'xls' ) {
			return new XlsxCodec();
		}
		throw new GridException( 'Unsupported format. Use csv, xlsx, or json.', 'bad_format' );
	}

	public function for_filename( string $filename ): SpreadsheetCodecInterface {
		$ext = strtolower( (string) pathinfo( $filename, PATHINFO_EXTENSION ) );
		if ( $ext === 'xls' ) {
			$ext = 'xlsx';
		}
		if ( $ext === '' ) {
			throw new GridException( 'File extension is required (csv, xlsx, json).', 'bad_format' );
		}
		return $this->for_format( $ext );
	}

	public function mime( string $format ): string {
		$format = strtolower( $format );
		if ( $format === 'csv' ) {
			return 'text/csv';
		}
		if ( $format === 'json' ) {
			return 'application/json';
		}
		return 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
	}
}
