<?php
declare(strict_types=1);

namespace EasyMCP\Grids\Infrastructure\Rest;

use EasyMCP\Grids\Application\Interactor\CreateGridInteractor;
use EasyMCP\Grids\Application\Interactor\DeleteGridInteractor;
use EasyMCP\Grids\Application\Interactor\ExportGridInteractor;
use EasyMCP\Grids\Application\Interactor\FilterRowsInteractor;
use EasyMCP\Grids\Application\Interactor\GetGridInteractor;
use EasyMCP\Grids\Application\Interactor\GetSettingsInteractor;
use EasyMCP\Grids\Application\Interactor\ImportGridInteractor;
use EasyMCP\Grids\Application\Interactor\ListGridsInteractor;
use EasyMCP\Grids\Application\Interactor\PatchCellsInteractor;
use EasyMCP\Grids\Application\Interactor\RenameGridInteractor;
use EasyMCP\Grids\Application\Interactor\SaveColumnInteractor;
use EasyMCP\Grids\Application\Interactor\SaveRowInteractor;
use EasyMCP\Grids\Application\Interactor\SaveSettingsInteractor;
use EasyMCP\Grids\Application\Interactor\SaveSheetInteractor;

final class RegisterRest {

	private ListGridsInteractor $list;
	private GetGridInteractor $get;
	private CreateGridInteractor $create;
	private RenameGridInteractor $rename;
	private DeleteGridInteractor $delete;
	private SaveColumnInteractor $columns;
	private SaveRowInteractor $rows;
	private PatchCellsInteractor $patch;
	private FilterRowsInteractor $filter;
	private SaveSheetInteractor $save_sheet;
	private ImportGridInteractor $import;
	private ExportGridInteractor $export;
	private GetSettingsInteractor $get_settings;
	private SaveSettingsInteractor $save_settings;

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
		SaveSheetInteractor $save_sheet,
		ImportGridInteractor $import,
		ExportGridInteractor $export,
		GetSettingsInteractor $get_settings,
		SaveSettingsInteractor $save_settings
	) {
		$this->list          = $list;
		$this->get           = $get;
		$this->create        = $create;
		$this->rename        = $rename;
		$this->delete        = $delete;
		$this->columns       = $columns;
		$this->rows          = $rows;
		$this->patch         = $patch;
		$this->filter        = $filter;
		$this->save_sheet    = $save_sheet;
		$this->import        = $import;
		$this->export        = $export;
		$this->get_settings  = $get_settings;
		$this->save_settings = $save_settings;
	}

	public function register(): void {
		$ns = 'easy-mcp-grids/v1';
		$this->route( $ns, '/grids', 'GET', function () {
			return rest_ensure_response( $this->list->execute() );
		} );
		$this->route( $ns, '/grids/create', 'POST', function ( \WP_REST_Request $request ) {
			return rest_ensure_response( $this->create->execute( $this->body( $request ) ) );
		} );
		$this->route( $ns, '/grids/get', 'POST', function ( \WP_REST_Request $request ) {
			return rest_ensure_response( $this->get->execute( $this->body( $request ) ) );
		} );
		$this->route( $ns, '/grids/rename', 'POST', function ( \WP_REST_Request $request ) {
			return rest_ensure_response( $this->rename->execute( $this->body( $request ) ) );
		} );
		$this->route( $ns, '/grids/delete', 'POST', function ( \WP_REST_Request $request ) {
			return rest_ensure_response( $this->delete->execute( $this->body( $request ) ) );
		} );
		$this->route( $ns, '/columns', 'POST', function ( \WP_REST_Request $request ) {
			return rest_ensure_response( $this->columns->execute( $this->body( $request ) ) );
		} );
		$this->route( $ns, '/rows', 'POST', function ( \WP_REST_Request $request ) {
			return rest_ensure_response( $this->rows->execute( $this->body( $request ) ) );
		} );
		$this->route( $ns, '/cells', 'POST', function ( \WP_REST_Request $request ) {
			return rest_ensure_response( $this->patch->execute( $this->body( $request ) ) );
		} );
		$this->route( $ns, '/export', 'POST', function ( \WP_REST_Request $request ) {
			return rest_ensure_response( $this->export->execute( $this->body( $request ) ) );
		} );
		$this->route( $ns, '/filter', 'POST', function ( \WP_REST_Request $request ) {
			return rest_ensure_response( $this->filter->execute( $this->body( $request ) ) );
		} );
		$this->route( $ns, '/grids/save', 'POST', function ( \WP_REST_Request $request ) {
			return rest_ensure_response( $this->save_sheet->execute( $this->body( $request ) ) );
		} );
		register_rest_route(
			$ns,
			'/import',
			[
				'methods'             => 'POST',
				'callback'            => function ( \WP_REST_Request $request ) {
					return rest_ensure_response( $this->import->execute( $this->import_input( $request ) ) );
				},
				'permission_callback' => [ $this, 'can_edit' ],
			]
		);
		register_rest_route(
			$ns,
			'/settings',
			[
				[
					'methods'             => 'GET',
					'callback'            => function () {
						return rest_ensure_response( $this->get_settings->execute() );
					},
					'permission_callback' => [ $this, 'can_edit' ],
				],
				[
					'methods'             => 'POST',
					'callback'            => function ( \WP_REST_Request $request ) {
						return rest_ensure_response( $this->save_settings->execute( $this->body( $request ) ) );
					},
					'permission_callback' => [ $this, 'can_edit' ],
				],
			]
		);
	}

	/**
	 * @param callable $callback
	 */
	private function route( string $ns, string $path, string $method, $callback ): void {
		register_rest_route(
			$ns,
			$path,
			[
				'methods'             => $method,
				'callback'            => $callback,
				'permission_callback' => [ $this, 'can_edit' ],
			]
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	private function body( \WP_REST_Request $request ): array {
		$body = $request->get_json_params();
		return is_array( $body ) ? $body : [];
	}

	/**
	 * @return array<string, mixed>
	 */
	private function import_input( \WP_REST_Request $request ): array {
		$params = $request->get_params();
		if ( ! is_array( $params ) ) {
			$params = [];
		}
		$json = $request->get_json_params();
		if ( is_array( $json ) ) {
			$params = array_merge( $params, $json );
		}
		$files = $request->get_file_params();
		$bytes = '';
		$name  = isset( $params['filename'] ) ? (string) $params['filename'] : '';
		if ( isset( $files['file'] ) && is_array( $files['file'] ) && ! empty( $files['file']['tmp_name'] ) ) {
			$tmp = (string) $files['file']['tmp_name'];
			if ( is_readable( $tmp ) ) {
				$read  = file_get_contents( $tmp );
				$bytes = is_string( $read ) ? $read : '';
			}
			if ( $name === '' && ! empty( $files['file']['name'] ) ) {
				$name = (string) $files['file']['name'];
			}
		}
		$params['bytes']    = $bytes;
		$params['filename'] = $name;
		return $params;
	}

	public function can_edit(): bool {
		return current_user_can( 'edit_posts' );
	}

	public function can_manage(): bool {
		return current_user_can( 'manage_options' );
	}
}
