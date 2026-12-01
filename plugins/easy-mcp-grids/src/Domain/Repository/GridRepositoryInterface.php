<?php
declare(strict_types=1);

namespace EasyMCP\Grids\Domain\Repository;

interface GridRepositoryInterface {

	/** @return array<int, array<string, mixed>> */
	public function list_grids(): array;

	/** @return array<string, mixed> */
	public function get_grid( int $id, int $offset, int $limit ): array;

	/** @return array<string, mixed> */
	public function full_sheet( int $id ): array;

	/** @return array<string, mixed> */
	public function create_grid( string $name ): array;

	/** @return array<string, mixed> */
	public function rename_grid( int $id, string $name ): array;

	public function delete_grid( int $id ): void;

	/**
	 * @param array<string, mixed> $input
	 * @return array<string, mixed>
	 */
	public function add_column( int $grid_id, array $input ): array;

	/**
	 * @param array<string, mixed> $input
	 * @return array<string, mixed>
	 */
	public function update_column( int $grid_id, int $column_id, array $input ): array;

	public function delete_column( int $grid_id, int $column_id ): void;

	/**
	 * @param int[] $column_ids
	 */
	public function reorder_columns( int $grid_id, array $column_ids ): void;

	/**
	 * @param array<string, mixed> $cells
	 * @return array<string, mixed>
	 */
	public function add_row( int $grid_id, array $cells, ?int $after_id, ?int $before_id = null ): array;

	public function delete_row( int $grid_id, int $row_id ): void;

	/**
	 * @param int[] $row_ids
	 */
	public function reorder_rows( int $grid_id, array $row_ids ): void;

	/**
	 * @param array<int, array<string, mixed>> $patches
	 * @return array<int, array<string, mixed>>
	 */
	public function patch_cells( int $grid_id, array $patches ): array;

	/**
	 * @param array<int, array<string, mixed>> $columns
	 * @param array<int, array<string, mixed>> $rows
	 * @return array<string, mixed>
	 */
	public function replace_sheet( int $grid_id, array $columns, array $rows ): array;

	/**
	 * @param array<int, array<string, mixed>> $columns
	 * @param array<int, array<string, mixed>> $rows
	 * @return array<string, mixed>
	 */
	public function create_from_sheet( string $name, array $columns, array $rows ): array;
}
