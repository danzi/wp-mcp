<?php
declare(strict_types=1);

namespace EasyMCP\Grids\Infrastructure\Export;

use EasyMCP\Grids\Domain\CellNormalizer;
use EasyMCP\Grids\Domain\ColumnTypes;
use EasyMCP\Grids\Domain\Exception\GridException;
use EasyMCP\Grids\Domain\Service\SpreadsheetCodecInterface;

final class JsonCodec implements SpreadsheetCodecInterface {

	public function encode( array $sheet ): string {
		$payload = [
			'format'  => 'easy-mcp-grids',
			'version' => 1,
			'grid'    => [
				'name' => isset( $sheet['grid']['name'] ) ? (string) $sheet['grid']['name'] : 'Grid',
				'slug' => isset( $sheet['grid']['slug'] ) ? (string) $sheet['grid']['slug'] : '',
			],
			'columns' => isset( $sheet['columns'] ) && is_array( $sheet['columns'] ) ? $sheet['columns'] : [],
			'rows'    => [],
		];
		$rows = isset( $sheet['rows'] ) && is_array( $sheet['rows'] ) ? $sheet['rows'] : [];
		foreach ( $rows as $row ) {
			$cells = isset( $row['cells'] ) ? CellNormalizer::cells( $row['cells'] ) : [];
			$payload['rows'][] = [ 'cells' => $cells ];
		}
		$json = wp_json_encode( $payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE );
		if ( ! is_string( $json ) ) {
			throw new GridException( 'Could not write JSON.', 'json_failed' );
		}
		return $json;
	}

	public function decode( string $bytes, string $filename ): array {
		$data = json_decode( $bytes, true );
		if ( ! is_array( $data ) ) {
			throw new GridException( 'Invalid JSON grid file.', 'json_invalid' );
		}
		$name = '';
		if ( isset( $data['grid']['name'] ) ) {
			$name = (string) $data['grid']['name'];
		} elseif ( isset( $data['name'] ) ) {
			$name = (string) $data['name'];
		}
		if ( $name === '' ) {
			$base = preg_replace( '/\.[^.]+$/', '', basename( $filename ) );
			$name = is_string( $base ) && $base !== '' ? $base : 'Imported JSON';
		}
		$columns = [];
		$raw_cols = isset( $data['columns'] ) && is_array( $data['columns'] ) ? $data['columns'] : [];
		foreach ( $raw_cols as $col ) {
			if ( ! is_array( $col ) ) {
				continue;
			}
			$title = isset( $col['title'] ) ? sanitize_text_field( (string) $col['title'] ) : 'Column';
			$key   = isset( $col['key'] ) ? sanitize_key( (string) $col['key'] ) : sanitize_key( $title );
			$columns[] = [
				'key'   => $key === '' ? 'col' : $key,
				'title' => $title === '' ? 'Column' : $title,
				'type'  => ColumnTypes::normalize( isset( $col['type'] ) ? (string) $col['type'] : 'text' ),
				'width' => isset( $col['width'] ) ? (int) $col['width'] : 140,
			];
		}
		$rows = [];
		$raw_rows = isset( $data['rows'] ) && is_array( $data['rows'] ) ? $data['rows'] : [];
		foreach ( $raw_rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$cells = isset( $row['cells'] ) ? $row['cells'] : $row;
			$rows[] = [ 'cells' => CellNormalizer::cells( $cells ) ];
		}
		if ( $columns === [] ) {
			return SheetBuilder::from_matrix( [], $name );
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
