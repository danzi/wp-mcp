<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Ability;

use EasyMCP\ImageStudio\Application\Interactor\ApplyLibraryInteractor;
use EasyMCP\ImageStudio\Application\Interactor\DeleteHistoryInteractor;
use EasyMCP\ImageStudio\Application\Interactor\GenerateImageInteractor;
use EasyMCP\ImageStudio\Application\Interactor\GetCatalogInteractor;
use EasyMCP\ImageStudio\Application\Interactor\ListHistoryInteractor;
use EasyMCP\ImageStudio\Application\Interactor\ListLibraryInteractor;
use EasyMCP\ImageStudio\Application\Interactor\SaveMediaInteractor;
use EasyMCP\ImageStudio\Application\Interactor\SearchImagesInteractor;
use EasyMCP\ImageStudio\Application\Interactor\UploadMediaInteractor;
use EasyMCP\ImageStudio\Domain\Logger\LoggerInterface;
use EasyMCP\ImageStudio\Domain\Pipeline\CaptionConfig;
use EasyMCP\ImageStudio\Domain\Pipeline\ImageOverlayConfig;
use EasyMCP\ImageStudio\Domain\Layout\LayoutAbility;
use EasyMCP\ImageStudio\Application\Interactor\ListLayoutPresetsInteractor;
use EasyMCP\ImageStudio\Application\Interactor\SaveLayoutPresetInteractor;
use EasyMCP\ImageStudio\Application\Interactor\DeleteLayoutPresetInteractor;

final class RegisterAbilities {

	private GetCatalogInteractor $catalog;
	private SearchImagesInteractor $search;
	private GenerateImageInteractor $generate;
	private SaveMediaInteractor $save;
	private ListHistoryInteractor $history;
	private UploadMediaInteractor $upload;
	private ListLibraryInteractor $library;
	private ApplyLibraryInteractor $apply;
	private DeleteHistoryInteractor $delete_history;
	private ListLayoutPresetsInteractor $list_layouts;
	private SaveLayoutPresetInteractor $save_layout;
	private DeleteLayoutPresetInteractor $delete_layout;
	private LoggerInterface $logger;

	public function __construct(
		GetCatalogInteractor $catalog,
		SearchImagesInteractor $search,
		GenerateImageInteractor $generate,
		SaveMediaInteractor $save,
		ListHistoryInteractor $history,
		UploadMediaInteractor $upload,
		ListLibraryInteractor $library,
		ApplyLibraryInteractor $apply,
		DeleteHistoryInteractor $delete_history,
		ListLayoutPresetsInteractor $list_layouts,
		SaveLayoutPresetInteractor $save_layout,
		DeleteLayoutPresetInteractor $delete_layout,
		LoggerInterface $logger
	) {
		$this->catalog         = $catalog;
		$this->search          = $search;
		$this->generate        = $generate;
		$this->save            = $save;
		$this->history         = $history;
		$this->upload          = $upload;
		$this->library         = $library;
		$this->apply           = $apply;
		$this->delete_history  = $delete_history;
		$this->list_layouts    = $list_layouts;
		$this->save_layout     = $save_layout;
		$this->delete_layout   = $delete_layout;
		$this->logger          = $logger;
	}

	public function register_category(): void {
		if ( ! function_exists( 'wp_register_ability_category' ) ) {
			return;
		}
		wp_register_ability_category(
			'easy-mcp-image-studio',
			[
				'label'       => 'Easy MCP Image Studio',
				'description' => 'Pick, generate, upload, and process WordPress media. Pipeline: strip_meta, unify (crop/rotate/resize/color/grain), optional caption overlay. History and apply-library included.',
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

		wp_register_ability(
			'easy-mcp-image-studio/catalog',
			[
				'label'               => 'Image studio catalog',
				'description'         => 'Call first before generate. generate[].accepts is the contract: size_format, size_ids or aspect@megapixels, model_ids, and real pixel sizes. sizes[].width/height + sizes[].resolution are the real pixels that will be produced. accepts.dimensions (OpenAI/Grok) and accepts.dimensions_by_model / models[].dimensions (Replicate) map each size id to {width,height,label}. Per Replicate model: models[].accepts.aspects and pixels (Schnell only 0.25 and 1). Grok has no 2:3; vertical is 3:4@1k or 9:16@1k. Text overlays: captions[] only (non-empty = these items, sent fields override Settings style, [] = none, omit = Settings). Image overlays: caption_images[] same rule. No legacy caption boolean. (url or media_id; width/height; opacity; shape; etc). layouts.presets + roles for Smart Layout. Then: search, generate, layout-presets, save-to-media, upload, library, apply-library, history, delete-history.',
				'category'            => 'easy-mcp-image-studio',
				'meta'                => $mcp( 'Image Studio: Catalog', true ),
				'input_schema'        => [
					'type'                 => 'object',
					'properties'           => new \stdClass(),
					'additionalProperties' => false,
				],
				'output_schema'       => $ok,
				'execute_callback'    => function () {
					return $this->catalog->execute();
				},
				'permission_callback' => function () {
					return current_user_can( 'upload_files' );
				},
			]
		);

		wp_register_ability(
			'easy-mcp-image-studio/search',
			[
				'label'               => 'Search stock images',
				'description'         => 'Proxy search: Wikimedia (no key) or Unsplash (needs access_key in settings). Pass query. Optional service, per_page, orientation. Missing params use last saved defaults. Returns compact cards (title, thumb, url, credit). Does not save to media until save-to-media.',
				'category'            => 'easy-mcp-image-studio',
				'meta'                => $mcp( 'Image Studio: Search', true ),
				'input_schema'        => [
					'type'       => 'object',
					'properties' => [
						'query'       => [ 'type' => 'string', 'description' => 'Search words (required).' ],
						'service'     => [ 'type' => 'string', 'description' => 'wikimedia or unsplash. Default from settings.' ],
						'per_page'    => [ 'type' => 'integer', 'description' => 'Result count. Default from settings.' ],
						'orientation' => [ 'type' => 'string', 'description' => 'Unsplash: landscape, portrait, squarish.' ],
					],
					'required'   => [ 'query' ],
				],
				'output_schema'       => $ok,
				'execute_callback'    => function ( array $input ) {
					return $this->search->execute( $input );
				},
				'permission_callback' => function () {
					return current_user_can( 'upload_files' );
				},
			]
		);

		wp_register_ability(
			'easy-mcp-image-studio/generate',
			[
				'label'               => 'Generate an image',
				'description'         => 'Proxy generate via OpenAI, Grok (xAI), or Replicate. Pass prompt. Optional provider, model, size. Replicate: also aspect_ratio (1:1, 16:9, 9:16, 3:2, 2:3, 4:3, 3:4) and pixels (0.25–2). save_to_media default true: pipeline (strip_meta / unify / overlays) runs on the raw provider image and the processed result is saved. create_new_file (default: generate pipeline setting) keeps the raw original as its own media item and writes the processed image as a NEW attachment (forces save_to_media). rename_file: unique basename for the original when create_new_file is on, and for the single processed file when create_new_file is off. captions[] / caption_images[] same rules as apply-library. Response: media_id of the processed file; when create_new_file, also source_media_id of the raw original and created_new=true. Do not re-upload.',
				'category'            => 'easy-mcp-image-studio',
				'meta'                => $mcp( 'Image Studio: Generate' ),
				'input_schema'        => [
					'type'       => 'object',
					'properties' => array_merge(
						[
							'prompt'          => [ 'type' => 'string', 'description' => 'Image prompt (required).' ],
							'provider'        => [ 'type' => 'string', 'description' => 'openai, grok, or replicate. Default from settings.' ],
							'model'           => [ 'type' => 'string', 'description' => 'Provider model slug.' ],
							'size'            => [ 'type' => 'string', 'description' => 'Size card id from catalog. Replicate: 1:1@1 style aspect@pixels.' ],
							'aspect_ratio'    => [ 'type' => 'string', 'description' => 'Replicate only: 1:1, 16:9, 9:16, 3:2, 2:3, 4:3, 3:4.' ],
							'pixels'          => [ 'type' => 'string', 'description' => 'Replicate only: megapixels as string, e.g. 1 or 0.25.' ],
							'save_to_media'   => [ 'type' => 'boolean', 'description' => 'Save to media library. Default from settings (usually true). Forced true when create_new_file is on.' ],
							'create_new_file' => [ 'type' => 'boolean', 'description' => 'Keep the raw generated image as its own media item and write the pipeline result as a NEW attachment. Default: generate pipeline setting (Create new file). Forces save_to_media.' ],
							'rename_file'     => [ 'type' => 'boolean', 'description' => 'Invent a unique basename (busts CDN/browser cache). Default: generate pipeline setting (Change filename). When create_new_file is on, applies to the original; the processed copy always gets a non-colliding name.' ],
							'strip_meta'      => [ 'type' => 'boolean', 'description' => 'Override settings: strip EXIF/XMP/C2PA on save.' ],
							'unify'           => [ 'type' => 'boolean', 'description' => 'Override settings: run pixel unify on save.' ],
							'post_id'         => [ 'type' => 'integer', 'description' => 'Optional parent post for the attachment.' ],
						],
						CaptionConfig::ability_properties(),
						ImageOverlayConfig::ability_properties(),
						LayoutAbility::request_properties()
					),
					'required'   => [ 'prompt' ],
				],
				'output_schema'       => $ok,
				'execute_callback'    => function ( array $input ) {
					return $this->generate->execute( $this->overlay_input( $input ) );
				},
				'permission_callback' => function () {
					return current_user_can( 'upload_files' );
				},
			]
		);

		wp_register_ability(
			'easy-mcp-image-studio/save-to-media',
			[
				'label'               => 'Save image URL to media',
				'description'         => 'Downloads a search-card URL into the WordPress media library. Strip-meta / unify settings apply (JPEG raster, empty description; Unsplash credit stays in the UI caption). Response: media_id (= attachment_id), url / source_url / large_url on THIS site. Reuse those; do not upload again. Search itself only returns external thumbs until you call this.',
				'category'            => 'easy-mcp-image-studio',
				'meta'                => $mcp( 'Image Studio: Save To Media' ),
				'input_schema'        => [
					'type'       => 'object',
					'properties' => [
						'url'     => [ 'type' => 'string', 'description' => 'Public image URL (required).' ],
						'title'   => [ 'type' => 'string' ],
						'alt'     => [ 'type' => 'string' ],
						'post_id' => [ 'type' => 'integer' ],
						'source'     => [ 'type' => 'string' ],
						'strip_meta' => [ 'type' => 'boolean' ],
						'unify'      => [ 'type' => 'boolean' ],
					] + CaptionConfig::ability_properties() + ImageOverlayConfig::ability_properties() + LayoutAbility::request_properties(),
					'required'   => [ 'url' ],
				],
				'output_schema'       => $ok,
				'execute_callback'    => function ( array $input ) {
					return $this->save->execute( $this->overlay_input( $input ) );
				},
				'permission_callback' => function () {
					return current_user_can( 'upload_files' );
				},
			]
		);

		wp_register_ability(
			'easy-mcp-image-studio/history',
			[
				'label'               => 'Image studio history',
				'description'         => 'Studio history plus last pick/generate/save/upload/apply (params, media_id/url). Optional kind, page, per_page, limit (max 200). No API keys. Use delete-history to remove rows or clear all.',
				'category'            => 'easy-mcp-image-studio',
				'meta'                => $mcp( 'Image Studio: History', true ),
				'input_schema'        => [
					'type'       => 'object',
					'properties' => [
						'limit'    => [ 'type' => 'integer' ],
						'page'     => [ 'type' => 'integer' ],
						'per_page' => [ 'type' => 'integer' ],
						'kind'     => [ 'type' => 'string', 'description' => 'all | pick | generate | save | upload | apply' ],
					],
				],
				'output_schema'       => $ok,
				'execute_callback'    => function ( array $input ) {
					return $this->history->execute( $input );
				},
				'permission_callback' => function () {
					return current_user_can( 'upload_files' );
				},
			]
		);

		wp_register_ability(
			'easy-mcp-image-studio/upload',
			[
				'label'               => 'Upload image to media',
				'description'         => 'Upload a local image into the WordPress media library. Prefer REST multipart from the dashboard. MCP: pass filename + bytes_base64. Optional strip_meta / unify override settings.',
				'category'            => 'easy-mcp-image-studio',
				'meta'                => $mcp( 'Image Studio: Upload' ),
				'input_schema'        => [
					'type'       => 'object',
					'properties' => [
						'filename'     => [ 'type' => 'string' ],
						'bytes_base64' => [ 'type' => 'string' ],
						'title'        => [ 'type' => 'string' ],
						'alt'          => [ 'type' => 'string' ],
						'post_id'      => [ 'type' => 'integer' ],
						'strip_meta'   => [ 'type' => 'boolean' ],
						'unify'        => [ 'type' => 'boolean' ],
					] + CaptionConfig::ability_properties() + ImageOverlayConfig::ability_properties() + LayoutAbility::request_properties(),
					'required'   => [ 'bytes_base64' ],
				],
				'output_schema'       => $ok,
				'execute_callback'    => function ( array $input ) {
					$decoded = ! empty( $input['bytes_base64'] ) ? base64_decode( (string) $input['bytes_base64'], true ) : '';
					$input['bytes'] = is_string( $decoded ) ? $decoded : '';
					return $this->upload->execute( $this->overlay_input( $input ) );
				},
				'permission_callback' => function () {
					return current_user_can( 'upload_files' );
				},
			]
		);

		wp_register_ability(
			'easy-mcp-image-studio/library',
			[
				'label'               => 'List media library images',
				'description'         => 'Lists WordPress image attachments. Optional search, page, per_page. Then apply-library to run strip/unify on selected ids (keeps media_id).',
				'category'            => 'easy-mcp-image-studio',
				'meta'                => $mcp( 'Image Studio: Library', true ),
				'input_schema'        => [
					'type'       => 'object',
					'properties' => [
						'search'   => [ 'type' => 'string' ],
						'page'     => [ 'type' => 'integer' ],
						'per_page' => [ 'type' => 'integer' ],
					],
				],
				'output_schema'       => $ok,
				'execute_callback'    => function ( array $input ) {
					return $this->library->execute( $input );
				},
				'permission_callback' => function () {
					return current_user_can( 'upload_files' );
				},
			]
		);

		wp_register_ability(
			'easy-mcp-image-studio/apply-library',
			[
				'label'               => 'Apply pipeline to media',
				'description'         => 'Runs strip-meta / unify / captions[] / caption_images[] on existing media IDs (max 50). create_new_file (default: Settings → Library pipeline «Create new file») keeps each original and writes a NEW media item; when false, replaces the original file in place (same attachment ID). captions[] / caption_images[]: non-empty = these items (sent fields override Settings style), [] = skip, omit = Settings.',
				'category'            => 'easy-mcp-image-studio',
				'meta'                => $mcp( 'Image Studio: Apply Library' ),
				'input_schema'        => [
					'type'       => 'object',
					'properties' => array_merge(
						[
							'ids'             => [ 'type' => 'array', 'items' => [ 'type' => 'integer' ] ],
							'strip_meta'      => [ 'type' => 'boolean', 'description' => 'Override settings: strip EXIF/XMP/C2PA.' ],
							'unify'           => [ 'type' => 'boolean', 'description' => 'Override settings: light unify pass.' ],
							'create_new_file' => [ 'type' => 'boolean', 'description' => 'Keep original attachment; write a new media item. Default: library pipeline setting (Create new file). When false, original file is replaced in place.' ],
							'rename_file'     => [ 'type' => 'boolean', 'description' => 'When create_new_file is true, also invent a new basename. Default: library pipeline setting.' ],
						],
						CaptionConfig::ability_properties(),
						ImageOverlayConfig::ability_properties(),
						LayoutAbility::request_properties()
					),
					'required'   => [ 'ids' ],
				],
				'output_schema'       => $ok,
				'execute_callback'    => function ( array $input ) {
					return $this->apply->execute( $this->overlay_input( $input ) );
				},
				'permission_callback' => function () {
					return current_user_can( 'upload_files' );
				},
			]
		);

		wp_register_ability(
			'easy-mcp-image-studio/delete-history',
			[
				'label'               => 'Delete Image Studio history',
				'description'         => 'Delete selected history ids, or pass clear=true to wipe all history (clear needs manage_options). Does not delete media files.',
				'category'            => 'easy-mcp-image-studio',
				'meta'                => $mcp( 'Image Studio: Delete History', false, true ),
				'input_schema'        => [
					'type'       => 'object',
					'properties' => [
						'ids'   => [ 'type' => 'array', 'items' => [ 'type' => 'string' ] ],
						'clear' => [ 'type' => 'boolean' ],
					],
				],
				'output_schema'       => $ok,
				'execute_callback'    => function ( array $input ) {
					return $this->delete_history->execute( $input );
				},
				'permission_callback' => function () {
					return current_user_can( 'upload_files' );
				},
			]
		);

		wp_register_ability(
			'easy-mcp-image-studio/layout-presets',
			[
				'label'               => 'List Smart Layout presets',
				'description'         => 'Returns layout presets and roles. Optional id for one full preset. Mark captions[]/caption_images[] with role; pass layout_preset on generate/apply to apply zone geometry.',
				'category'            => 'easy-mcp-image-studio',
				'meta'                => $mcp( 'Image Studio: Layout presets', true ),
				'input_schema'        => [
					'type'       => 'object',
					'properties' => [
						'id' => [ 'type' => 'string', 'description' => 'Optional preset id for full detail.' ],
					],
				],
				'output_schema'       => $ok,
				'execute_callback'    => function ( array $input ) {
					return $this->list_layouts->execute( $input );
				},
				'permission_callback' => function () {
					return current_user_can( 'upload_files' );
				},
			]
		);

		wp_register_ability(
			'easy-mcp-image-studio/layout-preset-save',
			[
				'label'               => 'Save Smart Layout preset',
				'description'         => 'Create or update a layout preset. Body: preset object with id, name, aspect, kind, elements[{role,type,left,top,size,...}], is_default_for_aspect, is_global_default.',
				'category'            => 'easy-mcp-image-studio',
				'meta'                => $mcp( 'Image Studio: Save layout preset' ),
				'input_schema'        => [
					'type'       => 'object',
					'properties' => [
						'preset'                => [ 'type' => 'object', 'description' => 'Full preset object.' ],
						'id'                    => [ 'type' => 'string' ],
						'name'                  => [ 'type' => 'string' ],
						'aspect'                => [ 'type' => 'string' ],
						'kind'                  => [ 'type' => 'string' ],
						'elements'              => [ 'type' => 'array' ],
						'is_default_for_aspect' => [ 'type' => 'boolean' ],
						'is_global_default'     => [ 'type' => 'boolean' ],
					],
				],
				'output_schema'       => $ok,
				'execute_callback'    => function ( array $input ) {
					return $this->save_layout->execute( $input );
				},
				'permission_callback' => function () {
					return current_user_can( 'manage_options' );
				},
			]
		);

		wp_register_ability(
			'easy-mcp-image-studio/layout-preset-delete',
			[
				'label'               => 'Delete Smart Layout preset',
				'description'         => 'Delete a layout preset by id.',
				'category'            => 'easy-mcp-image-studio',
				'meta'                => $mcp( 'Image Studio: Delete layout preset', false, true ),
				'input_schema'        => [
					'type'       => 'object',
					'properties' => [
						'id' => [ 'type' => 'string', 'description' => 'Preset id.' ],
					],
					'required'   => [ 'id' ],
				],
				'output_schema'       => $ok,
				'execute_callback'    => function ( array $input ) {
					return $this->delete_layout->execute( $input );
				},
				'permission_callback' => function () {
					return current_user_can( 'manage_options' );
				},
			]
		);
	}

	/**
	 * @param array<string, mixed> $input
	 * @return array<string, mixed>
	 */
	private function overlay_input( array $input ): array {
		return ImageOverlayConfig::drop_schema_fillers( CaptionConfig::drop_schema_fillers( $input ) );
	}
}
