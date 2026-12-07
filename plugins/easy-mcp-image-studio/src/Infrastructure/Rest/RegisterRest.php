<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Infrastructure\Rest;

use EasyMCP\ImageStudio\Application\Interactor\ApplyLibraryInteractor;
use EasyMCP\ImageStudio\Application\Interactor\DeleteHistoryInteractor;
use EasyMCP\ImageStudio\Application\Interactor\GenerateImageInteractor;
use EasyMCP\ImageStudio\Application\Interactor\GetCatalogInteractor;
use EasyMCP\ImageStudio\Application\Interactor\GetSettingsInteractor;
use EasyMCP\ImageStudio\Application\Interactor\ListHistoryInteractor;
use EasyMCP\ImageStudio\Application\Interactor\ListLibraryInteractor;
use EasyMCP\ImageStudio\Application\Interactor\SaveMediaInteractor;
use EasyMCP\ImageStudio\Application\Interactor\SaveSettingsInteractor;
use EasyMCP\ImageStudio\Application\Interactor\SearchImagesInteractor;
use EasyMCP\ImageStudio\Application\Interactor\DeleteCaptionFontInteractor;
use EasyMCP\ImageStudio\Application\Interactor\ListCaptionFontsInteractor;
use EasyMCP\ImageStudio\Application\Interactor\UploadCaptionFontInteractor;
use EasyMCP\ImageStudio\Application\Interactor\TestConnectionInteractor;
use EasyMCP\ImageStudio\Application\Interactor\UploadMediaInteractor;
use EasyMCP\ImageStudio\Application\Interactor\ListLayoutPresetsInteractor;
use EasyMCP\ImageStudio\Application\Interactor\SaveLayoutPresetInteractor;
use EasyMCP\ImageStudio\Application\Interactor\DeleteLayoutPresetInteractor;
use EasyMCP\ImageStudio\Application\Interactor\ImportLayoutPresetsInteractor;
use EasyMCP\ImageStudio\Application\Interactor\ImportSettingsInteractor;
use EasyMCP\ImageStudio\Application\Interactor\ExportSettingsInteractor;
use EasyMCP\ImageStudio\Application\Interactor\ExportCaptionFontsInteractor;
use EasyMCP\ImageStudio\Application\Interactor\ImportCaptionFontsInteractor;

final class RegisterRest {

	private GetCatalogInteractor $catalog;
	private GetSettingsInteractor $get_settings;
	private SaveSettingsInteractor $save_settings;
	private SearchImagesInteractor $search;
	private GenerateImageInteractor $generate;
	private SaveMediaInteractor $save;
	private ListHistoryInteractor $history;
	private UploadMediaInteractor $upload;
	private ListLibraryInteractor $library;
	private ApplyLibraryInteractor $apply;
	private DeleteHistoryInteractor $delete_history;
	private ListCaptionFontsInteractor $list_fonts;
	private UploadCaptionFontInteractor $upload_font;
	private DeleteCaptionFontInteractor $delete_font;
	private TestConnectionInteractor $test_connection;
	private ListLayoutPresetsInteractor $list_layouts;
	private SaveLayoutPresetInteractor $save_layout;
	private DeleteLayoutPresetInteractor $delete_layout;
	private ImportLayoutPresetsInteractor $import_layouts;
	private ImportSettingsInteractor $import_settings;
	private ExportSettingsInteractor $export_settings;
	private ExportCaptionFontsInteractor $export_fonts;
	private ImportCaptionFontsInteractor $import_fonts;

	public function __construct(
		GetCatalogInteractor $catalog,
		GetSettingsInteractor $get_settings,
		SaveSettingsInteractor $save_settings,
		SearchImagesInteractor $search,
		GenerateImageInteractor $generate,
		SaveMediaInteractor $save,
		ListHistoryInteractor $history,
		UploadMediaInteractor $upload,
		ListLibraryInteractor $library,
		ApplyLibraryInteractor $apply,
		DeleteHistoryInteractor $delete_history,
		ListCaptionFontsInteractor $list_fonts,
		UploadCaptionFontInteractor $upload_font,
		DeleteCaptionFontInteractor $delete_font,
		TestConnectionInteractor $test_connection,
		ListLayoutPresetsInteractor $list_layouts,
		SaveLayoutPresetInteractor $save_layout,
		DeleteLayoutPresetInteractor $delete_layout,
		ImportLayoutPresetsInteractor $import_layouts,
		ImportSettingsInteractor $import_settings,
		ExportSettingsInteractor $export_settings,
		ExportCaptionFontsInteractor $export_fonts,
		ImportCaptionFontsInteractor $import_fonts
	) {
		$this->catalog         = $catalog;
		$this->get_settings    = $get_settings;
		$this->save_settings   = $save_settings;
		$this->search          = $search;
		$this->generate        = $generate;
		$this->save            = $save;
		$this->history         = $history;
		$this->upload          = $upload;
		$this->library         = $library;
		$this->apply           = $apply;
		$this->delete_history  = $delete_history;
		$this->list_fonts      = $list_fonts;
		$this->upload_font     = $upload_font;
		$this->delete_font      = $delete_font;
		$this->test_connection  = $test_connection;
		$this->list_layouts     = $list_layouts;
		$this->save_layout      = $save_layout;
		$this->delete_layout    = $delete_layout;
		$this->import_layouts   = $import_layouts;
		$this->import_settings  = $import_settings;
		$this->export_settings  = $export_settings;
		$this->export_fonts     = $export_fonts;
		$this->import_fonts     = $import_fonts;
	}

	public function register(): void {
		$ns = 'easy-mcp-image-studio/v1';

		register_rest_route(
			$ns,
			'/catalog',
			[
				'methods'             => 'GET',
				'callback'            => function () {
					return rest_ensure_response( $this->catalog->execute() );
				},
				'permission_callback' => [ $this, 'can_upload' ],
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
					'permission_callback' => [ $this, 'can_upload' ],
				],
				[
					'methods'             => 'POST',
					'callback'            => function ( \WP_REST_Request $request ) {
						$body = $request->get_json_params();
						return rest_ensure_response( $this->save_settings->execute( is_array( $body ) ? $body : [] ) );
					},
					'permission_callback' => [ $this, 'can_upload' ],
				],
			]
		);

		register_rest_route(
			$ns,
			'/settings/export',
			[
				'methods'             => 'GET',
				'callback'            => function ( \WP_REST_Request $request ) {
					$params = $request->get_params();
					return rest_ensure_response( $this->export_settings->execute( is_array( $params ) ? $params : [] ) );
				},
				'permission_callback' => [ $this, 'can_manage' ],
			]
		);

		register_rest_route(
			$ns,
			'/settings/import',
			[
				'methods'             => 'POST',
				'callback'            => function ( \WP_REST_Request $request ) {
					$body = $request->get_json_params();
					return rest_ensure_response( $this->import_settings->execute( is_array( $body ) ? $body : [] ) );
				},
				'permission_callback' => [ $this, 'can_manage' ],
			]
		);

		register_rest_route(
			$ns,
			'/test-connection',
			[
				'methods'             => 'POST',
				'callback'            => function ( \WP_REST_Request $request ) {
					$body = $request->get_json_params();
					return rest_ensure_response( $this->test_connection->execute( is_array( $body ) ? $body : [] ) );
				},
				'permission_callback' => [ $this, 'can_upload' ],
			]
		);

		register_rest_route(
			$ns,
			'/search',
			[
				'methods'             => 'POST',
				'callback'            => function ( \WP_REST_Request $request ) {
					$body = $request->get_json_params();
					return rest_ensure_response( $this->search->execute( is_array( $body ) ? $body : [] ) );
				},
				'permission_callback' => [ $this, 'can_upload' ],
			]
		);

		register_rest_route(
			$ns,
			'/generate',
			[
				'methods'             => 'POST',
				'callback'            => function ( \WP_REST_Request $request ) {
					$body = $request->get_json_params();
					return rest_ensure_response( $this->generate->execute( is_array( $body ) ? $body : [] ) );
				},
				'permission_callback' => [ $this, 'can_upload' ],
			]
		);

		register_rest_route(
			$ns,
			'/save-to-media',
			[
				'methods'             => 'POST',
				'callback'            => function ( \WP_REST_Request $request ) {
					$body = $request->get_json_params();
					return rest_ensure_response( $this->save->execute( is_array( $body ) ? $body : [] ) );
				},
				'permission_callback' => [ $this, 'can_upload' ],
			]
		);

		register_rest_route(
			$ns,
			'/upload',
			[
				'methods'             => 'POST',
				'callback'            => function ( \WP_REST_Request $request ) {
					return rest_ensure_response( $this->upload->execute( $this->upload_input( $request ) ) );
				},
				'permission_callback' => [ $this, 'can_upload' ],
			]
		);

		register_rest_route(
			$ns,
			'/library',
			[
				'methods'             => 'GET',
				'callback'            => function ( \WP_REST_Request $request ) {
					return rest_ensure_response(
						$this->library->execute(
							[
								'search'   => (string) $request->get_param( 'search' ),
								'page'     => (int) $request->get_param( 'page' ),
								'per_page' => (int) $request->get_param( 'per_page' ),
							]
						)
					);
				},
				'permission_callback' => [ $this, 'can_upload' ],
			]
		);

		register_rest_route(
			$ns,
			'/library/apply',
			[
				'methods'             => 'POST',
				'callback'            => function ( \WP_REST_Request $request ) {
					$body = $request->get_json_params();
					if ( ! is_array( $body ) || $body === [] ) {
						$body = $request->get_params();
					}
					return rest_ensure_response( $this->apply->execute( is_array( $body ) ? $body : [] ) );
				},
				'permission_callback' => [ $this, 'can_upload' ],
			]
		);

		register_rest_route(
			$ns,
			'/history',
			[
				'methods'             => 'GET',
				'callback'            => function ( \WP_REST_Request $request ) {
					return rest_ensure_response(
						$this->history->execute(
							[
								'limit'    => (int) $request->get_param( 'limit' ),
								'page'     => (int) $request->get_param( 'page' ),
								'per_page' => (int) $request->get_param( 'per_page' ),
								'kind'     => (string) $request->get_param( 'kind' ),
							]
						)
					);
				},
				'permission_callback' => [ $this, 'can_upload' ],
			]
		);

		register_rest_route(
			$ns,
			'/history/delete',
			[
				'methods'             => 'POST',
				'callback'            => function ( \WP_REST_Request $request ) {
					$body = $request->get_json_params();
					return rest_ensure_response( $this->delete_history->execute( is_array( $body ) ? $body : [] ) );
				},
				'permission_callback' => [ $this, 'can_upload' ],
			]
		);

		register_rest_route(
			$ns,
			'/fonts',
			[
				[
					'methods'             => 'GET',
					'callback'            => function () {
						return rest_ensure_response( $this->list_fonts->execute() );
					},
					'permission_callback' => [ $this, 'can_upload' ],
				],
				[
					'methods'             => 'POST',
					'callback'            => function ( \WP_REST_Request $request ) {
						return rest_ensure_response( $this->upload_font->execute( $this->upload_input( $request ) ) );
					},
					'permission_callback' => [ $this, 'can_manage' ],
				],
			]
		);

		register_rest_route(
			$ns,
			'/fonts/delete',
			[
				'methods'             => 'POST',
				'callback'            => function ( \WP_REST_Request $request ) {
					$body = $request->get_json_params();
					return rest_ensure_response( $this->delete_font->execute( is_array( $body ) ? $body : [] ) );
				},
				'permission_callback' => [ $this, 'can_manage' ],
			]
		);

		register_rest_route(
			$ns,
			'/fonts/export',
			[
				'methods'             => 'GET',
				'callback'            => function ( \WP_REST_Request $request ) {
					$params = $request->get_params();
					return rest_ensure_response( $this->export_fonts->execute( is_array( $params ) ? $params : [] ) );
				},
				'permission_callback' => [ $this, 'can_manage' ],
			]
		);

		register_rest_route(
			$ns,
			'/fonts/import',
			[
				'methods'             => 'POST',
				'callback'            => function ( \WP_REST_Request $request ) {
					$body = $request->get_json_params();
					return rest_ensure_response( $this->import_fonts->execute( is_array( $body ) ? $body : [] ) );
				},
				'permission_callback' => [ $this, 'can_manage' ],
			]
		);

		register_rest_route(
			$ns,
			'/layout-presets',
			[
				[
					'methods'             => 'GET',
					'callback'            => function ( \WP_REST_Request $request ) {
						$params = $request->get_params();
						return rest_ensure_response( $this->list_layouts->execute( is_array( $params ) ? $params : [] ) );
					},
					'permission_callback' => [ $this, 'can_upload' ],
				],
				[
					'methods'             => 'POST',
					'callback'            => function ( \WP_REST_Request $request ) {
						$body = $request->get_json_params();
						return rest_ensure_response( $this->save_layout->execute( is_array( $body ) ? $body : [] ) );
					},
					'permission_callback' => [ $this, 'can_manage' ],
				],
			]
		);

		register_rest_route(
			$ns,
			'/layout-presets/delete',
			[
				'methods'             => 'POST',
				'callback'            => function ( \WP_REST_Request $request ) {
					$body = $request->get_json_params();
					return rest_ensure_response( $this->delete_layout->execute( is_array( $body ) ? $body : [] ) );
				},
				'permission_callback' => [ $this, 'can_manage' ],
			]
		);

		register_rest_route(
			$ns,
			'/layout-presets/import',
			[
				'methods'             => 'POST',
				'callback'            => function ( \WP_REST_Request $request ) {
					$body = $request->get_json_params();
					return rest_ensure_response( $this->import_layouts->execute( is_array( $body ) ? $body : [] ) );
				},
				'permission_callback' => [ $this, 'can_manage' ],
			]
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	private function upload_input( \WP_REST_Request $request ): array {
		$params = $request->get_params();
		if ( ! is_array( $params ) ) {
			$params = [];
		}
		$files = $request->get_file_params();
		$bytes = '';
		$name  = isset( $params['filename'] ) ? (string) $params['filename'] : '';
		if ( isset( $files['file'] ) && is_array( $files['file'] ) && ! empty( $files['file']['tmp_name'] ) ) {
			$tmp = (string) $files['file']['tmp_name'];
			if ( is_readable( $tmp ) ) {
				$read = file_get_contents( $tmp );
				$bytes = is_string( $read ) ? $read : '';
			}
			if ( $name === '' && ! empty( $files['file']['name'] ) ) {
				$name = (string) $files['file']['name'];
			}
		} elseif ( ! empty( $params['bytes_base64'] ) ) {
			$decoded = base64_decode( (string) $params['bytes_base64'], true );
			$bytes   = is_string( $decoded ) ? $decoded : '';
		}
		$params['bytes']    = $bytes;
		$params['filename'] = $name;
		foreach ( [ 'captions', 'caption_images', 'caption_items', 'caption_image_items' ] as $key ) {
			if ( ! isset( $params[ $key ] ) || ! is_string( $params[ $key ] ) ) {
				continue;
			}
			$decoded = json_decode( $params[ $key ], true );
			if ( is_array( $decoded ) ) {
				$params[ $key ] = $decoded;
			}
		}
		return $params;
	}

	public function can_upload(): bool {
		return current_user_can( 'upload_files' );
	}

	public function can_manage(): bool {
		return current_user_can( 'manage_options' );
	}
}
