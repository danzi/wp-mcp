<?php
declare(strict_types=1);

namespace EasyMCP\Grids\Infrastructure\Export;

use EasyMCP\Grids\Domain\CellNormalizer;
use EasyMCP\Grids\Domain\Exception\GridException;
use EasyMCP\Grids\Domain\Service\SpreadsheetCodecInterface;

final class CsvCodec implements SpreadsheetCodecInterface {

	public function encode( array $sheet ): string {
		$columns = isset( $sheet['columns'] ) && is_array( $sheet['columns'] ) ? $sheet['columns'] : [];
		$rows    = isset( $sheet['rows'] ) && is_array( $sheet['rows'] ) ? $sheet['rows'] : [];
		$fh      = fopen( 'php://temp', 'r+' );
		if ( $fh === false ) {
			throw new GridException( 'Could not write CSV.', 'csv_failed' );
		}
		$headers = [];
		foreach ( $columns as $col ) {
			$headers[] = isset( $col['title'] ) ? (string) $col['title'] : '';
		}
		fputcsv( $fh, $headers );
		foreach ( $rows as $row ) {
			$cells = isset( $row['cells'] ) && is_array( $row['cells'] ) ? $row['cells'] : [];
			$line  = [];
			foreach ( $columns as $col ) {
				$key     = isset( $col['key'] ) ? (string) $col['key'] : '';
				$cell    = isset( $cells[ $key ] ) ? CellNormalizer::cell( $cells[ $key ] ) : CellNormalizer::cell( [] );
				$line[]  = $cell['v'];
			}
			fputcsv( $fh, $line );
		}
		rewind( $fh );
		$csv = stream_get_contents( $fh );
		fclose( $fh );
		if ( ! is_string( $csv ) ) {
			throw new GridException( 'Could not write CSV.', 'csv_failed' );
		}
		return "\xEF\xBB\xBF" . $csv;
	}

	public function decode( string $bytes, string $filename ): array {
		$bytes = $this->strip_bom( $bytes );
		$fh    = fopen( 'php://temp', 'r+' );
		if ( $fh === false ) {
			throw new GridException( 'Could not read CSV.', 'csv_failed' );
		}
		fwrite( $fh, $bytes );
		rewind( $fh );
		$matrix = [];
		while ( ( $line = fgetcsv( $fh ) ) !== false ) {
			$matrix[] = $line;
		}
		fclose( $fh );
		return SheetBuilder::from_matrix( $matrix, $this->name_from_file( $filename ) );
	}

	private function strip_bom( string $bytes ): string {
		if ( strpos( $bytes, "\xEF\xBB\xBF" ) === 0 ) {
			return substr( $bytes, 3 );
		}
		return $bytes;
	}

	private function name_from_file( string $filename ): string {
		$base = preg_replace( '/\.[^.]+$/', '', basename( $filename ) );
		$base = is_string( $base ) ? $base : 'Imported';
		return $base === '' ? 'Imported CSV' : $base;
	}
}
