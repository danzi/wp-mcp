<?php
declare(strict_types=1);

namespace EasyMCP\Grids\Ability;

use EasyMCP\Grids\Application\Interactor\CreateGridInteractor;
use EasyMCP\Grids\Application\Interactor\DeleteGridInteractor;
use EasyMCP\Grids\Application\Interactor\ExportGridInteractor;
use EasyMCP\Grids\Application\Interactor\FilterRowsInteractor;
use EasyMCP\Grids\Application\Interactor\GetGridInteractor;
use EasyMCP\Grids\Application\Interactor\ImportGridInteractor;
use EasyMCP\Grids\Application\Interactor\ListGridsInteractor;
use EasyMCP\Grids\Application\Interactor\PatchCellsInteractor;
use EasyMCP\Grids\Application\Interactor\RenameGridInteractor;
use EasyMCP\Grids\Application\Interactor\SaveColumnInteractor;
use EasyMCP\Grids\Application\Interactor\SaveRowInteractor;
use EasyMCP\Grids\Domain\Logger\LoggerInterface;

final class RegisterAbilities {

	private ListGridsInteractor $list;
	private GetGridInteractor $get;
	private CreateGridInteractor $create;
	private RenameGridInteractor $rename;
	private DeleteGridInteractor $delete;
	private SaveColumnInteractor $columns;
	private SaveRowInteractor $rows;
	private PatchCellsInteractor $patch;
	private FilterRowsInteractor $filter;
	private ImportGridInteractor $import;
	private ExportGridInteractor $export;
	private LoggerInterface $logger;

	public function __construct(
		ListGridsInteractor $list,
		GetGridInteractor $get,
		CreateGridInteractor $create,
		RenameGridInteractor $rename,
		DeleteGridInteractor $delete,
		SaveColumnInteractor $columns,
		SaveRowInteractor $rows,
		PatchCellsInteractor $patch,
		FilterRowsInteractor $filter,
		ImportGridInteractor $import,
		ExportGridInteractor $export,
		LoggerInterface $logger
	) {
		$this->list    = $list;
		$this->get     = $get;
		$this->create  = $create;
		$this->rename  = $rename;
		$this->delete  = $delete;
		$this->columns = $columns;
		$this->rows    = $rows;
		$this->patch   = $patch;
		$this->filter  = $filter;
		$this->import  = $import;
		$this->export  = $export;
		$this->logger  = $logger;
	}

	public function register_category(): void {
		if ( ! function_exists( 'wp_register_ability_category' ) ) {
			return;
		}
		wp_register_ability_category(
			'easy-mcp-grids',
			[
				'label'       => 'Easy MCP Grids',
				'description' => 'Named spreadsheet grids in the database. Columns, rows, cell values and colors. CSV, Excel, JSON import/export.',
			]
		);
	}

	public function register(): void {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			$this->logger->error( 'Abilities API missing.' );
			return;
		}

		$mcp = static function ( string $title, bool $readonly = false, bool $destructive = false ): array {
			return [
				'public'       => true,
				'show_in_rest' => true,
				'mcp'          => [ 'public' => true ],
				'annotations'  => [
					'title'       => $title,
					'readonly'    => $readonly,
					'destructive' => $destructive,
					'idempotent'  => $readonly,
				],
			];
		};

		$ok = [
			'type'       => 'object',
			'properties' => [
				'success' => [ 'type' => 'boolean' ],
				'error'   => [ 'type' => [ 'string', 'null' ] ],
				'code'    => [ 'type' => [ 'string', 'null' ] ],
				'message' => [ 'type' => [ 'string', 'null' ] ],
			],
		];

		$can = function (): bool {
			return current_user_can( 'edit_posts' );
		};

		wp_register_ability(
			'easy-mcp-grids/list-grids',
			[
				'label'               => 'List grids',
				'description'         => 'Lists named spreadsheet grids (id, name, slug). Open one with get-grid. Create with create-grid.',
				'category'            => 'easy-mcp-grids',
				'meta'                => $mcp( 'Grids: List', true ),
				'input_schema'        => [
					'type'                 => 'object',
					'properties'           => new \stdClass(),
					'additionalProperties' => false,
				],
				'output_schema'       => $ok,
				'execute_callback'    => function () {
					return $this->list->execute();
				},
				'permission_callback' => $can,
			]
		);

		wp_register_ability(
			'easy-mcp-grids/get-grid',
			[
				'label'               => 'Get a grid sheet',
				'description'         => 'Returns grid, columns (key, title, type, width), and rows with cells. Each cell: v (value), bg, color, bold. Optional offset/limit for paging rows. To find rows by column value, use filter-rows.',
				'category'            => 'easy-mcp-grids',
				'meta'                => $mcp( 'Grids: Get', true ),
				'input_schema'        => [
					'type'       => 'object',
					'properties' => [
						'grid_id' => [ 'type' => 'integer', 'description' => 'Grid id (required).' ],
						'offset'  => [ 'type' => 'integer' ],
						'limit'   => [ 'type' => 'integer', 'description' => 'Row page size, max 2000.' ],
					],
					'required'   => [ 'grid_id' ],
				],
				'output_schema'       => $ok,
				'execute_callback'    => function ( array $input ) {
					return $this->get->execute( $input );
				},
				'permission_callback' => $can,
			]
		);

		wp_register_ability(
			'easy-mcp-grids/create-grid',
			[
				'label'               => 'Create a grid',
				'description'         => 'Creates a named grid with three columns and empty rows. Pass name.',
				'category'            => 'easy-mcp-grids',
				'meta'                => $mcp( 'Grids: Create' ),
				'input_schema'        => [
					'type'       => 'object',
					'properties' => [
						'name' => [ 'type' => 'string' ],
					],
					'required'   => [ 'name' ],
				],
				'output_schema'       => $ok,
				'execute_callback'    => function ( array $input ) {
					return $this->create->execute( $input );
				},
				'permission_callback' => $can,
			]
		);

		wp_register_ability(
			'easy-mcp-grids/rename-grid',
			[
				'label'               => 'Rename a grid',
				'description'         => 'Renames a grid. Pass grid_id and name.',
				'category'            => 'easy-mcp-grids',
				'meta'                => $mcp( 'Grids: Rename' ),
				'input_schema'        => [
					'type'       => 'object',
					'properties' => [
						'grid_id' => [ 'type' => 'integer' ],
						'name'    => [ 'type' => 'string' ],
					],
					'required'   => [ 'grid_id', 'name' ],
				],
				'output_schema'       => $ok,
				'execute_callback'    => function ( array $input ) {
					return $this->rename->execute( $input );
				},
				'permission_callback' => $can,
			]
		);

		wp_register_ability(
			'easy-mcp-grids/delete-grid',
			[
				'label'               => 'Delete a grid',
				'description'         => 'Deletes a grid and all of its columns and rows. Pass grid_id.',
				'category'            => 'easy-mcp-grids',
				'meta'                => $mcp( 'Grids: Delete', false, true ),
				'input_schema'        => [
					'type'       => 'object',
					'properties' => [
						'grid_id' => [ 'type' => 'integer' ],
					],
					'required'   => [ 'grid_id' ],
				],
				'output_schema'       => $ok,
				'execute_callback'    => function ( array $input ) {
					return $this->delete->execute( $input );
				},
				'permission_callback' => $can,
			]
		);

		wp_register_ability(
			'easy-mcp-grids/save-column',
			[
				'label'               => 'Add, update, delete, or reorder columns',
				'description'         => 'action=add: title, optional type (text|number|date|bool), width, after_id, key. action=update: column_id plus title/type/width/key. action=delete: column_id. action=reorder: column_ids in order. Always pass grid_id.',
				'category'            => 'easy-mcp-grids',
				'meta'                => $mcp( 'Grids: Column' ),
				'input_schema'        => [
					'type'       => 'object',
					'properties' => [
						'grid_id'    => [ 'type' => 'integer' ],
						'action'     => [ 'type' => 'string', 'description' => 'add, update, delete, reorder' ],
						'column_id'  => [ 'type' => 'integer' ],
						'title'      => [ 'type' => 'string' ],
						'type'       => [ 'type' => 'string' ],
						'width'      => [ 'type' => 'integer' ],
						'key'        => [ 'type' => 'string' ],
						'after_id'   => [ 'type' => 'integer' ],
						'column_ids' => [ 'type' => 'array', 'items' => [ 'type' => 'integer' ] ],
					],
					'required'   => [ 'grid_id', 'action' ],
				],
				'output_schema'       => $ok,
				'execute_callback'    => function ( array $input ) {
					return $this->columns->execute( $input );
				},
				'permission_callback' => $can,
			]
		);

		wp_register_ability(
			'easy-mcp-grids/save-row',
			[
				'label'               => 'Add, delete, or reorder rows',
				'description'         => 'action=add: optional cells, after_id (insert after that row), before_id (insert before that row). action=delete: row_id. action=reorder: row_ids in order. Always pass grid_id. To set values after add, use patch-cells.',
				'category'            => 'easy-mcp-grids',
				'meta'                => $mcp( 'Grids: Row' ),
				'input_schema'        => [
					'type'       => 'object',
					'properties' => [
						'grid_id'  => [ 'type' => 'integer' ],
						'action'   => [ 'type' => 'string', 'description' => 'add, delete, reorder' ],
						'row_id'   => [ 'type' => 'integer' ],
						'after_id'  => [ 'type' => 'integer' ],
						'before_id' => [ 'type' => 'integer' ],
						'cells'    => [ 'type' => 'object' ],
						'row_ids'  => [ 'type' => 'array', 'items' => [ 'type' => 'integer' ] ],
					],
					'required'   => [ 'grid_id', 'action' ],
				],
				'output_schema'       => $ok,
				'execute_callback'    => function ( array $input ) {
					return $this->rows->execute( $input );
				},
				'permission_callback' => $can,
			]
		);

		wp_register_ability(
			'easy-mcp-grids/patch-cells',
			[
				'label'               => 'Patch cell values and styles',
				'description'         => 'Partial cell updates. patches: [{row_id, cells:{column_key:{v,bg,color,bold}}}]. Only sent fields change. Colors as #rrggbb. Does not replace the whole sheet.',
				'category'            => 'easy-mcp-grids',
				'meta'                => $mcp( 'Grids: Patch Cells' ),
				'input_schema'        => [
					'type'       => 'object',
					'properties' => [
						'grid_id' => [ 'type' => 'integer' ],
						'patches' => [
							'type'  => 'array',
							'items' => [
								'type'       => 'object',
								'properties' => [
									'row_id' => [ 'type' => 'integer' ],
									'cells'  => [ 'type' => 'object' ],
								],
							],
						],
					],
					'required'   => [ 'grid_id', 'patches' ],
				],
				'output_schema'       => $ok,
				'execute_callback'    => function ( array $input ) {
					return $this->patch->execute( $input );
				},
				'permission_callback' => $can,
			]
		);

		wp_register_ability(
			'easy-mcp-grids/filter-rows',
			[
				'label'               => 'Filter grid rows',
				'description'         => 'Find rows in a grid. Pass grid_id. Optional column (column key from get-grid). op: contains, equals, not_equals, empty, not_empty. Optional value, offset, limit. Returns matching row_ids, rows, total_rows, and columns so you can inspect values before patch-cells.',
				'category'            => 'easy-mcp-grids',
				'meta'                => $mcp( 'Grids: Filter Rows', true ),
				'input_schema'        => [
					'type'       => 'object',
					'properties' => [
						'grid_id' => [ 'type' => 'integer' ],
						'column'  => [ 'type' => 'string', 'description' => 'Column key. Omit to search all columns.' ],
						'op'      => [ 'type' => 'string', 'description' => 'contains, equals, not_equals, empty, not_empty' ],
						'value'   => [ 'type' => 'string' ],
						'offset'  => [ 'type' => 'integer' ],
						'limit'   => [ 'type' => 'integer' ],
					],
					'required'   => [ 'grid_id' ],
				],
				'output_schema'       => $ok,
				'execute_callback'    => function ( array $input ) {
					return $this->filter->execute( $input );
				},
				'permission_callback' => $can,
			]
		);

		wp_register_ability(
			'easy-mcp-grids/import',
			[
				'label'               => 'Import CSV, Excel, or JSON',
				'description'         => 'Pass filename (ending .csv .xlsx .json) and bytes_base64. Optional grid_id replaces that sheet. Optional name. JSON can keep styles; CSV is values only; xlsx keeps fill/text color/bold when present.',
				'category'            => 'easy-mcp-grids',
				'meta'                => $mcp( 'Grids: Import' ),
				'input_schema'        => [
					'type'       => 'object',
					'properties' => [
						'filename'     => [ 'type' => 'string' ],
						'bytes_base64' => [ 'type' => 'string' ],
						'grid_id'      => [ 'type' => 'integer' ],
						'name'         => [ 'type' => 'string' ],
					],
					'required'   => [ 'filename', 'bytes_base64' ],
				],
				'output_schema'       => $ok,
				'execute_callback'    => function ( array $input ) {
					return $this->import->execute( $input );
				},
				'permission_callback' => $can,
			]
		);

		wp_register_ability(
			'easy-mcp-grids/export',
			[
				'label'               => 'Export CSV, Excel, or JSON',
				'description'         => 'Pass grid_id and format (csv, xlsx, json). Returns filename, mime, bytes_base64. CSV drops colors. JSON is a full backup. xlsx includes simple fill, text color, bold.',
				'category'            => 'easy-mcp-grids',
				'meta'                => $mcp( 'Grids: Export', true ),
				'input_schema'        => [
					'type'       => 'object',
					'properties' => [
						'grid_id' => [ 'type' => 'integer' ],
						'format'  => [ 'type' => 'string', 'description' => 'csv, xlsx, or json' ],
					],
					'required'   => [ 'grid_id' ],
				],
				'output_schema'       => $ok,
				'execute_callback'    => function ( array $input ) {
					return $this->export->execute( $input );
				},
				'permission_callback' => $can,
			]
		);
	}
}
