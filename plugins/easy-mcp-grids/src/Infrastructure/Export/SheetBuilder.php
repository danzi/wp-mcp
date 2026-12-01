<?php
declare(strict_types=1);

namespace EasyMCP\Grids\Infrastructure\Export;

use EasyMCP\Grids\Domain\CellNormalizer;

final class SheetBuilder {

	/**
	 * @param array<int, array<int, array<string, mixed>|string>> $matrix
	 * @return array{name:string,columns:array<int,array<string,mixed>>,rows:array<int,array<string,mixed>>}
	 */
	public static function from_matrix( array $matrix, string $name ): array {
		$headers = [];
		if ( isset( $matrix[0] ) && is_array( $matrix[0] ) ) {
			$headers = $matrix[0];
			unset( $matrix[0] );
		}
		$columns = [];
		$used    = [];
		$max     = 0;
		foreach ( $matrix as $row ) {
			if ( is_array( $row ) ) {
				$max = max( $max, count( $row ) );
			}
		}
		$count = max( count( $headers ), $max, 1 );
		for ( $i = 0; $i < $count; $i++ ) {
			$title = isset( $headers[ $i ] ) && is_scalar( $headers[ $i ] ) ? trim( (string) $headers[ $i ] ) : '';
			if ( $title === '' ) {
				$title = 'Column ' . ( $i + 1 );
			}
			$key = sanitize_key( $title );
			if ( $key === '' ) {
				$key = 'col_' . ( $i + 1 );
			}
			$base = $key;
			$n    = 2;
			while ( isset( $used[ $key ] ) ) {
				$key = $base . '_' . $n;
				$n++;
			}
			$used[ $key ] = true;
			$columns[]    = [
				'key'   => $key,
				'title' => $title,
				'type'  => 'text',
				'width' => 140,
			];
		}
		$rows = [];
		foreach ( $matrix as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$cells = [];
			foreach ( $columns as $i => $col ) {
				$raw = isset( $row[ $i ] ) ? $row[ $i ] : '';
				if ( is_array( $raw ) ) {
					$cells[ $col['key'] ] = CellNormalizer::cell( $raw );
				} else {
					$cells[ $col['key'] ] = CellNormalizer::cell( [ 'v' => is_scalar( $raw ) ? (string) $raw : '' ] );
				}
			}
			$rows[] = [ 'cells' => $cells ];
		}
		if ( $rows === [] ) {
			$rows[] = [ 'cells' => [] ];
		}
		return [
			'name'    => $name,
			'columns' => $columns,
			'rows'    => $rows,
		];
	}
}
