<?php
declare(strict_types=1);

namespace EasyMCP\Grids\Infrastructure\Repository;

use EasyMCP\Grids\Domain\CellNormalizer;
use EasyMCP\Grids\Domain\ColumnTypes;
use EasyMCP\Grids\Domain\Exception\GridException;
use EasyMCP\Grids\Domain\Repository\GridRepositoryInterface;

final class WpGridRepository implements GridRepositoryInterface {

	public function list_grids(): array {
		global $wpdb;
		$table = $this->grids_table();
		$rows  = $wpdb->get_results( "SELECT id, name, slug, created_at, updated_at FROM {$table} ORDER BY name ASC", ARRAY_A );
		if ( ! is_array( $rows ) ) {
			return [];
		}
		$out = [];
		foreach ( $rows as $row ) {
			$out[] = $this->map_grid( $row );
		}
		return $out;
	}

	public function get_grid( int $id, int $offset, int $limit ): array {
		$grid = $this->require_grid( $id );
		$cols = $this->columns_of( $id );
		$total = $this->row_count( $id );
		$rows  = $this->rows_page( $id, $offset, $limit );
		return [
			'grid'       => $grid,
			'columns'    => $cols,
			'rows'       => $rows,
			'total_rows' => $total,
			'offset'     => $offset,
			'limit'      => $limit,
		];
	}

	public function full_sheet( int $id ): array {
		return $this->get_grid( $id, 0, 100000 );
	}

	public function create_grid( string $name ): array {
		global $wpdb;
		$name = $this->clean_name( $name );
		$now  = current_time( 'mysql' );
		$ok   = $wpdb->insert(
			$this->grids_table(),
			[
				'name'       => $name,
				'slug'       => $this->unique_slug( $name, 0 ),
				'created_at' => $now,
				'updated_at' => $now,
			],
			[ '%s', '%s', '%s', '%s' ]
		);
		if ( $ok === false ) {
			throw new GridException( 'Could not create grid.', 'create_failed' );
		}
		$id = (int) $wpdb->insert_id;
		foreach ( [ 'Column 1', 'Column 2', 'Column 3' ] as $i => $title ) {
			$this->insert_column( $id, $title, 'text', 140, $i, null );
		}
		for ( $i = 0; $i < 8; $i++ ) {
			$this->insert_row( $id, [], $i );
		}
		$this->touch( $id );
		return $this->get_grid( $id, 0, 500 );
	}

	public function rename_grid( int $id, string $name ): array {
		global $wpdb;
		$this->require_grid( $id );
		$name = $this->clean_name( $name );
		$wpdb->update(
			$this->grids_table(),
			[
				'name'       => $name,
				'slug'       => $this->unique_slug( $name, $id ),
				'updated_at' => current_time( 'mysql' ),
			],
			[ 'id' => $id ],
			[ '%s', '%s', '%s' ],
			[ '%d' ]
		);
		return $this->require_grid( $id );
	}

	public function delete_grid( int $id ): void {
		global $wpdb;
		$this->require_grid( $id );
		$wpdb->delete( $this->rows_table(), [ 'grid_id' => $id ], [ '%d' ] );
		$wpdb->delete( $this->cols_table(), [ 'grid_id' => $id ], [ '%d' ] );
		$wpdb->delete( $this->grids_table(), [ 'id' => $id ], [ '%d' ] );
	}

	public function add_column( int $grid_id, array $input ): array {
		$this->require_grid( $grid_id );
		$title = $this->clean_title( isset( $input['title'] ) ? (string) $input['title'] : 'Column' );
		$type  = ColumnTypes::normalize( isset( $input['type'] ) ? (string) $input['type'] : 'text' );
		$width = $this->width( isset( $input['width'] ) ? (int) $input['width'] : 140 );
		$order = $this->next_col_order( $grid_id );
		if ( isset( $input['after_id'] ) ) {
			$after = $this->require_column( $grid_id, (int) $input['after_id'] );
			$order = (int) $after['sort_order'] + 1;
			$this->shift_columns( $grid_id, $order );
		}
		$key = isset( $input['key'] ) ? sanitize_key( (string) $input['key'] ) : '';
		$col = $this->insert_column( $grid_id, $title, $type, $width, $order, $key === '' ? null : $key );
		$this->touch( $grid_id );
		return $col;
	}

	public function update_column( int $grid_id, int $column_id, array $input ): array {
		global $wpdb;
		$col = $this->require_column( $grid_id, $column_id );
		$data = [];
		$fmt  = [];
		if ( isset( $input['title'] ) ) {
			$data['title'] = $this->clean_title( (string) $input['title'] );
			$fmt[]         = '%s';
		}
		if ( isset( $input['type'] ) ) {
			$data['type'] = ColumnTypes::normalize( (string) $input['type'] );
			$fmt[]        = '%s';
		}
		if ( isset( $input['width'] ) ) {
			$data['width'] = $this->width( (int) $input['width'] );
			$fmt[]         = '%d';
		}
		if ( isset( $input['key'] ) ) {
			$new_key = $this->unique_col_key( $grid_id, sanitize_key( (string) $input['key'] ), $column_id );
			if ( $new_key !== (string) $col['key'] ) {
				$this->rename_cell_key( $grid_id, (string) $col['key'], $new_key );
				$data['col_key'] = $new_key;
				$fmt[]           = '%s';
			}
		}
		if ( $data !== [] ) {
			$wpdb->update( $this->cols_table(), $data, [ 'id' => $column_id ], $fmt, [ '%d' ] );
		}
		$this->touch( $grid_id );
		return $this->require_column( $grid_id, $column_id );
	}

	public function delete_column( int $grid_id, int $column_id ): void {
		global $wpdb;
		$col = $this->require_column( $grid_id, $column_id );
		$wpdb->delete( $this->cols_table(), [ 'id' => $column_id ], [ '%d' ] );
		$this->strip_cell_key( $grid_id, (string) $col['key'] );
		$this->touch( $grid_id );
	}

	public function reorder_columns( int $grid_id, array $column_ids ): void {
		global $wpdb;
		$this->require_grid( $grid_id );
		$order = 0;
		foreach ( $column_ids as $cid ) {
			$cid = (int) $cid;
			if ( $cid <= 0 ) {
				continue;
			}
			$wpdb->update(
				$this->cols_table(),
				[ 'sort_order' => $order ],
				[ 'id' => $cid, 'grid_id' => $grid_id ],
				[ '%d' ],
				[ '%d', '%d' ]
			);
			$order++;
		}
		$this->touch( $grid_id );
	}

	public function add_row( int $grid_id, array $cells, ?int $after_id, ?int $before_id = null ): array {
		$this->require_grid( $grid_id );
		$order = $this->next_row_order( $grid_id );
		if ( $before_id !== null && $before_id > 0 ) {
			$before = $this->require_row( $grid_id, $before_id );
			$order  = (int) $before['sort_order'];
			$this->shift_rows( $grid_id, $order );
		} elseif ( $after_id !== null && $after_id > 0 ) {
			$after = $this->require_row( $grid_id, $after_id );
			$order = (int) $after['sort_order'] + 1;
			$this->shift_rows( $grid_id, $order );
		}
		$row = $this->insert_row( $grid_id, CellNormalizer::cells( $cells ), $order );
		$this->touch( $grid_id );
		return $row;
	}

	public function delete_row( int $grid_id, int $row_id ): void {
		global $wpdb;
		$this->require_row( $grid_id, $row_id );
		$wpdb->delete( $this->rows_table(), [ 'id' => $row_id, 'grid_id' => $grid_id ], [ '%d', '%d' ] );
		$this->touch( $grid_id );
	}

	public function reorder_rows( int $grid_id, array $row_ids ): void {
		global $wpdb;
		$this->require_grid( $grid_id );
		$order = 0;
		foreach ( $row_ids as $rid ) {
			$rid = (int) $rid;
			if ( $rid <= 0 ) {
				continue;
			}
			$wpdb->update(
				$this->rows_table(),
				[ 'sort_order' => $order ],
				[ 'id' => $rid, 'grid_id' => $grid_id ],
				[ '%d' ],
				[ '%d', '%d' ]
			);
			$order++;
		}
		$this->touch( $grid_id );
	}

	public function patch_cells( int $grid_id, array $patches ): array {
		global $wpdb;
		$this->require_grid( $grid_id );
		$updated = [];
		foreach ( $patches as $patch ) {
			if ( ! is_array( $patch ) ) {
				continue;
			}
			$row_id = isset( $patch['row_id'] ) ? (int) $patch['row_id'] : 0;
			$row    = $this->require_row( $grid_id, $row_id );
			$incoming = isset( $patch['cells'] ) && is_array( $patch['cells'] ) ? $patch['cells'] : [];
			$cells    = CellNormalizer::merge( $row['cells'], $this->map_patch_keys( $grid_id, $incoming ) );
			$encoded = wp_json_encode( $cells );
			if ( ! is_string( $encoded ) ) {
				throw new GridException( 'Could not encode cells.', 'encode_failed' );
			}
			$wpdb->update(
				$this->rows_table(),
				[ 'cells' => $encoded ],
				[ 'id' => $row_id ],
				[ '%s' ],
				[ '%d' ]
			);
			$updated[] = [
				'id'         => $row_id,
				'sort_order' => (int) $row['sort_order'],
				'cells'      => $cells,
			];
		}
		$this->touch( $grid_id );
		return $updated;
	}

	public function replace_sheet( int $grid_id, array $columns, array $rows ): array {
		global $wpdb;
		$this->require_grid( $grid_id );
		$wpdb->delete( $this->rows_table(), [ 'grid_id' => $grid_id ], [ '%d' ] );
		$wpdb->delete( $this->cols_table(), [ 'grid_id' => $grid_id ], [ '%d' ] );
		$this->write_sheet( $grid_id, $columns, $rows );
		$this->touch( $grid_id );
		return $this->get_grid( $grid_id, 0, 500 );
	}

	public function create_from_sheet( string $name, array $columns, array $rows ): array {
		global $wpdb;
		$name = $this->clean_name( $name );
		$now  = current_time( 'mysql' );
		$ok   = $wpdb->insert(
			$this->grids_table(),
			[
				'name'       => $name,
				'slug'       => $this->unique_slug( $name, 0 ),
				'created_at' => $now,
				'updated_at' => $now,
			],
			[ '%s', '%s', '%s', '%s' ]
		);
		if ( $ok === false ) {
			throw new GridException( 'Could not create grid.', 'create_failed' );
		}
		$id = (int) $wpdb->insert_id;
		$this->write_sheet( $id, $columns, $rows );
		$this->touch( $id );
		return $this->get_grid( $id, 0, 500 );
	}

	/**
	 * @param array<int, array<string, mixed>> $columns
	 * @param array<int, array<string, mixed>> $rows
	 */
	private function write_sheet( int $grid_id, array $columns, array $rows ): void {
		if ( $columns === [] ) {
			$columns = [
				[ 'title' => 'Column 1', 'type' => 'text' ],
			];
		}
		foreach ( $columns as $i => $col ) {
			if ( ! is_array( $col ) ) {
				continue;
			}
			$title = $this->clean_title( isset( $col['title'] ) ? (string) $col['title'] : 'Column' );
			$type  = ColumnTypes::normalize( isset( $col['type'] ) ? (string) $col['type'] : 'text' );
			$width = $this->width( isset( $col['width'] ) ? (int) $col['width'] : 140 );
			$key   = isset( $col['key'] ) ? sanitize_key( (string) $col['key'] ) : '';
			$this->insert_column( $grid_id, $title, $type, $width, (int) $i, $key === '' ? null : $key );
		}
		$map = [];
		foreach ( $this->columns_of( $grid_id ) as $col ) {
			$map[ (string) $col['key'] ] = true;
		}
		if ( $rows === [] ) {
			$this->insert_row( $grid_id, [], 0 );
			return;
		}
		foreach ( $rows as $i => $row ) {
			$cells = [];
			if ( is_array( $row ) ) {
				$raw = isset( $row['cells'] ) && is_array( $row['cells'] ) ? $row['cells'] : $row;
				$cells = CellNormalizer::cells( $raw );
				foreach ( array_keys( $cells ) as $key ) {
					if ( ! isset( $map[ $key ] ) ) {
						unset( $cells[ $key ] );
					}
				}
			}
			$this->insert_row( $grid_id, $cells, (int) $i );
		}
	}

	/**
	 * @return array<string, mixed>
	 */
	private function require_grid( int $id ): array {
		global $wpdb;
		if ( $id <= 0 ) {
			throw new GridException( 'Grid not found.', 'grid_not_found' );
		}
		$table = $this->grids_table();
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT id, name, slug, created_at, updated_at FROM {$table} WHERE id = %d", $id ), ARRAY_A );
		if ( ! is_array( $row ) ) {
			throw new GridException( 'Grid not found.', 'grid_not_found' );
		}
		return $this->map_grid( $row );
	}

	/**
	 * @return array<string, mixed>
	 */
	private function require_column( int $grid_id, int $column_id ): array {
		global $wpdb;
		$table = $this->cols_table();
		$row   = $wpdb->get_row(
			$wpdb->prepare( "SELECT id, grid_id, col_key, title, type, width, sort_order FROM {$table} WHERE id = %d AND grid_id = %d", $column_id, $grid_id ),
			ARRAY_A
		);
		if ( ! is_array( $row ) ) {
			throw new GridException( 'Column not found.', 'column_not_found' );
		}
		return $this->map_column( $row );
	}

	/**
	 * @return array<string, mixed>
	 */
	private function require_row( int $grid_id, int $row_id ): array {
		global $wpdb;
		$table = $this->rows_table();
		$row   = $wpdb->get_row(
			$wpdb->prepare( "SELECT id, grid_id, sort_order, cells FROM {$table} WHERE id = %d AND grid_id = %d", $row_id, $grid_id ),
			ARRAY_A
		);
		if ( ! is_array( $row ) ) {
			throw new GridException( 'Row not found.', 'row_not_found' );
		}
		return $this->map_row( $row );
	}

	/**
	 * @return array<int, array<string, mixed>>
	 */
	private function columns_of( int $grid_id ): array {
		global $wpdb;
		$table = $this->cols_table();
		$rows  = $wpdb->get_results(
			$wpdb->prepare( "SELECT id, grid_id, col_key, title, type, width, sort_order FROM {$table} WHERE grid_id = %d ORDER BY sort_order ASC, id ASC", $grid_id ),
			ARRAY_A
		);
		$out = [];
		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$out[] = $this->map_column( $row );
			}
		}
		return $out;
	}

	private function row_count( int $grid_id ): int {
		global $wpdb;
		$table = $this->rows_table();
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE grid_id = %d", $grid_id ) );
	}

	/**
	 * @return array<int, array<string, mixed>>
	 */
	private function rows_page( int $grid_id, int $offset, int $limit ): array {
		global $wpdb;
		$table = $this->rows_table();
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, grid_id, sort_order, cells FROM {$table} WHERE grid_id = %d ORDER BY sort_order ASC, id ASC LIMIT %d OFFSET %d",
				$grid_id,
				$limit,
				$offset
			),
			ARRAY_A
		);
		$out = [];
		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$out[] = $this->map_row( $row );
			}
		}
		return $out;
	}

	/**
	 * @param array<string, mixed> $row
	 * @return array<string, mixed>
	 */
	private function map_grid( array $row ): array {
		return [
			'id'         => (int) $row['id'],
			'name'       => (string) $row['name'],
			'slug'       => (string) $row['slug'],
			'created_at' => (string) $row['created_at'],
			'updated_at' => (string) $row['updated_at'],
		];
	}

	/**
	 * Map patch keys by column key or title (title "status" → key "done").
	 *
	 * @param array<string, mixed> $incoming
	 * @return array<string, mixed>
	 */
	private function map_patch_keys( int $grid_id, array $incoming ): array {
		$cols = $this->columns_of( $grid_id );
		$out  = [];
		foreach ( $incoming as $key => $cell ) {
			$out[ $this->resolve_col_key( $cols, (string) $key ) ] = $cell;
		}
		return $out;
	}

	/**
	 * @param array<int, array<string, mixed>> $cols
	 */
	private function resolve_col_key( array $cols, string $name ): string {
		$want = trim( $name );
		if ( $want === '' ) {
			return $want;
		}
		$low = strtolower( $want );
		foreach ( $cols as $col ) {
			if ( (string) ( $col['key'] ?? '' ) === $want ) {
				return (string) $col['key'];
			}
		}
		foreach ( $cols as $col ) {
			if ( strtolower( (string) ( $col['key'] ?? '' ) ) === $low ) {
				return (string) $col['key'];
			}
		}
		foreach ( $cols as $col ) {
			if ( strtolower( (string) ( $col['title'] ?? '' ) ) === $low ) {
				return (string) $col['key'];
			}
		}
		return $want;
	}

	/**
	 * @param array<string, mixed> $row
	 * @return array<string, mixed>
	 */
	private function map_column( array $row ): array {
		return [
			'id'         => (int) $row['id'],
			'grid_id'    => (int) $row['grid_id'],
			'key'        => (string) $row['col_key'],
			'title'      => (string) $row['title'],
			'type'       => ColumnTypes::normalize( (string) $row['type'] ),
			'width'      => (int) $row['width'],
			'sort_order' => (int) $row['sort_order'],
		];
	}

	/**
	 * @param array<string, mixed> $row
	 * @return array<string, mixed>
	 */
	private function map_row( array $row ): array {
		$decoded = json_decode( (string) $row['cells'], true );
		return [
			'id'         => (int) $row['id'],
			'sort_order' => (int) $row['sort_order'],
			'cells'      => CellNormalizer::cells( is_array( $decoded ) ? $decoded : [] ),
		];
	}

	/**
	 * @param array<string, array{v:string,bg:string,color:string,bold:bool}> $cells
	 * @return array<string, mixed>
	 */
	private function insert_row( int $grid_id, array $cells, int $order ): array {
		global $wpdb;
		$encoded = wp_json_encode( $cells );
		if ( ! is_string( $encoded ) ) {
			$encoded = '{}';
		}
		$ok = $wpdb->insert(
			$this->rows_table(),
			[
				'grid_id'    => $grid_id,
				'sort_order' => $order,
				'cells'      => $encoded,
			],
			[ '%d', '%d', '%s' ]
		);
		if ( $ok === false ) {
			throw new GridException( 'Could not add row.', 'row_failed' );
		}
		return [
			'id'         => (int) $wpdb->insert_id,
			'sort_order' => $order,
			'cells'      => $cells,
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	private function insert_column( int $grid_id, string $title, string $type, int $width, int $order, ?string $key ): array {
		global $wpdb;
		$key = $this->unique_col_key( $grid_id, $key ? $key : sanitize_key( $title ), 0 );
		$ok  = $wpdb->insert(
			$this->cols_table(),
			[
				'grid_id'    => $grid_id,
				'col_key'    => $key,
				'title'      => $title,
				'type'       => $type,
				'width'      => $width,
				'sort_order' => $order,
			],
			[ '%d', '%s', '%s', '%s', '%d', '%d' ]
		);
		if ( $ok === false ) {
			throw new GridException( 'Could not add column.', 'column_failed' );
		}
		return [
			'id'         => (int) $wpdb->insert_id,
			'grid_id'    => $grid_id,
			'key'        => $key,
			'title'      => $title,
			'type'       => $type,
			'width'      => $width,
			'sort_order' => $order,
		];
	}

	private function unique_col_key( int $grid_id, string $want, int $except_id ): string {
		global $wpdb;
		$base = $want !== '' ? $want : 'col';
		$key  = $base;
		$n    = 2;
		$table = $this->cols_table();
		while ( true ) {
			$sql = $except_id > 0
				? $wpdb->prepare( "SELECT id FROM {$table} WHERE grid_id = %d AND col_key = %s AND id != %d LIMIT 1", $grid_id, $key, $except_id )
				: $wpdb->prepare( "SELECT id FROM {$table} WHERE grid_id = %d AND col_key = %s LIMIT 1", $grid_id, $key );
			$hit = $wpdb->get_var( $sql );
			if ( ! $hit ) {
				return $key;
			}
			$key = $base . '_' . $n;
			$n++;
		}
	}

	private function unique_slug( string $name, int $except_id ): string {
		global $wpdb;
		$base  = sanitize_title( $name );
		if ( $base === '' ) {
			$base = 'grid';
		}
		$slug  = $base;
		$n     = 2;
		$table = $this->grids_table();
		while ( true ) {
			$sql = $except_id > 0
				? $wpdb->prepare( "SELECT id FROM {$table} WHERE slug = %s AND id != %d LIMIT 1", $slug, $except_id )
				: $wpdb->prepare( "SELECT id FROM {$table} WHERE slug = %s LIMIT 1", $slug );
			$hit = $wpdb->get_var( $sql );
			if ( ! $hit ) {
				return $slug;
			}
			$slug = $base . '-' . $n;
			$n++;
		}
	}

	private function next_col_order( int $grid_id ): int {
		global $wpdb;
		$table = $this->cols_table();
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(MAX(sort_order), -1) + 1 FROM {$table} WHERE grid_id = %d", $grid_id ) );
	}

	private function next_row_order( int $grid_id ): int {
		global $wpdb;
		$table = $this->rows_table();
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(MAX(sort_order), -1) + 1 FROM {$table} WHERE grid_id = %d", $grid_id ) );
	}

	private function shift_columns( int $grid_id, int $from ): void {
		global $wpdb;
		$table = $this->cols_table();
		$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET sort_order = sort_order + 1 WHERE grid_id = %d AND sort_order >= %d", $grid_id, $from ) );
	}

	private function shift_rows( int $grid_id, int $from ): void {
		global $wpdb;
		$table = $this->rows_table();
		$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET sort_order = sort_order + 1 WHERE grid_id = %d AND sort_order >= %d", $grid_id, $from ) );
	}

	private function rename_cell_key( int $grid_id, string $from, string $to ): void {
		foreach ( $this->all_row_records( $grid_id ) as $row ) {
			$cells = $row['cells'];
			if ( ! isset( $cells[ $from ] ) ) {
				continue;
			}
			$cells[ $to ] = $cells[ $from ];
			unset( $cells[ $from ] );
			$this->save_row_cells( (int) $row['id'], $cells );
		}
	}

	private function strip_cell_key( int $grid_id, string $key ): void {
		foreach ( $this->all_row_records( $grid_id ) as $row ) {
			$cells = $row['cells'];
			if ( ! isset( $cells[ $key ] ) ) {
				continue;
			}
			unset( $cells[ $key ] );
			$this->save_row_cells( (int) $row['id'], $cells );
		}
	}

	/**
	 * @return array<int, array{id:int,cells:array<string, mixed>}>
	 */
	private function all_row_records( int $grid_id ): array {
		global $wpdb;
		$table = $this->rows_table();
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT id, cells FROM {$table} WHERE grid_id = %d", $grid_id ), ARRAY_A );
		$out   = [];
		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$decoded = json_decode( (string) $row['cells'], true );
				$out[]   = [
					'id'    => (int) $row['id'],
					'cells' => CellNormalizer::cells( is_array( $decoded ) ? $decoded : [] ),
				];
			}
		}
		return $out;
	}

	/**
	 * @param array<string, mixed> $cells
	 */
	private function save_row_cells( int $row_id, array $cells ): void {
		global $wpdb;
		$encoded = wp_json_encode( $cells );
		if ( ! is_string( $encoded ) ) {
			throw new GridException( 'Could not encode cells.', 'encode_failed' );
		}
		$wpdb->update( $this->rows_table(), [ 'cells' => $encoded ], [ 'id' => $row_id ], [ '%s' ], [ '%d' ] );
	}

	private function touch( int $grid_id ): void {
		global $wpdb;
		$wpdb->update(
			$this->grids_table(),
			[ 'updated_at' => current_time( 'mysql' ) ],
			[ 'id' => $grid_id ],
			[ '%s' ],
			[ '%d' ]
		);
	}

	private function clean_name( string $name ): string {
		$name = sanitize_text_field( $name );
		if ( $name === '' ) {
			throw new GridException( 'Grid name is required.', 'invalid_name' );
		}
		return $name;
	}

	private function clean_title( string $title ): string {
		$title = sanitize_text_field( $title );
		return $title === '' ? 'Column' : $title;
	}

	private function width( int $width ): int {
		if ( $width < 60 ) {
			return 60;
		}
		if ( $width > 640 ) {
			return 640;
		}
		return $width;
	}

	private function grids_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'emg_grids';
	}

	private function cols_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'emg_columns';
	}

	private function rows_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'emg_rows';
	}
}
