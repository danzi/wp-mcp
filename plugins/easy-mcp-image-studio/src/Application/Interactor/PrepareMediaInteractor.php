<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Application\Interactor;

use EasyMCP\ImageStudio\Domain\Exception\StudioException;
use EasyMCP\ImageStudio\Domain\Layout\LayoutApply;
use EasyMCP\ImageStudio\Domain\Layout\LayoutResolver;
use EasyMCP\ImageStudio\Domain\Logger\LoggerInterface;
use EasyMCP\ImageStudio\Domain\Pipeline\CaptionConfig;
use EasyMCP\ImageStudio\Domain\Pipeline\ImageOverlayConfig;
use EasyMCP\ImageStudio\Domain\Repository\LayoutPresetRepositoryInterface;
use EasyMCP\ImageStudio\Domain\Repository\SettingsRepositoryInterface;
use EasyMCP\ImageStudio\Infrastructure\Image\MediaFilename;
use EasyMCP\ImageStudio\Infrastructure\Image\OverlayImageLoader;
use EasyMCP\ImageStudio\Infrastructure\Image\PixelPipelineFactory;

final class PrepareMediaInteractor {

	private SettingsRepositoryInterface $settings;
	private PixelPipelineFactory $factory;
	private OverlayImageLoader $images;
	private LayoutPresetRepositoryInterface $layouts;
	private LoggerInterface $logger;

	public function __construct(
		SettingsRepositoryInterface $settings,
		PixelPipelineFactory $factory,
		OverlayImageLoader $images,
		LayoutPresetRepositoryInterface $layouts,
		LoggerInterface $logger
	) {
		$this->settings = $settings;
		$this->factory  = $factory;
		$this->images   = $images;
		$this->layouts  = $layouts;
		$this->logger   = $logger;
	}

	/**
	 * @param array<string, mixed> $override
	 * @return array{bytes:string,mime:string,filename:string,strip_meta:bool,unify:bool,caption:bool,caption_image:bool,caption_texts:list<string>,caption_image_count:int,caption_source:string}
	 */
	public function execute( string $bytes, string $filename, string $mime, string $title, array $override = [], bool $rename = true, string $channel = '' ): array {
		$cfg     = $this->settings->get();
		$channel = sanitize_key( $channel );
		$pipe    = [];
		if ( $channel !== '' && isset( $cfg['pipelines'][ $channel ] ) && is_array( $cfg['pipelines'][ $channel ] ) ) {
			$pipe = $cfg['pipelines'][ $channel ];
		}
		$def_strip = array_key_exists( 'strip_meta', $pipe ) ? ! empty( $pipe['strip_meta'] ) : ! empty( $cfg['strip_meta'] );
		$def_unify = array_key_exists( 'unify', $pipe ) ? ! empty( $pipe['unify'] ) : ! empty( $cfg['unify'] );
		$strip = array_key_exists( 'strip_meta', $override ) ? (bool) $override['strip_meta'] : $def_strip;
		$unify = array_key_exists( 'unify', $override ) ? (bool) $override['unify'] : $def_unify;
		$src      = $pipe !== [] ? $pipe : $cfg;
		// Request brought a list key (even empty = explicit off).
		$from_req = array_key_exists( 'caption_items', $override )
			|| array_key_exists( 'captions', $override )
			|| ( array_key_exists( 'caption', $override ) && $override['caption'] === false );
		$from_req_img = array_key_exists( 'caption_image_items', $override )
			|| array_key_exists( 'caption_images', $override )
			|| ( array_key_exists( 'caption_image', $override ) && $override['caption_image'] === false );
		$caption  = CaptionConfig::merge( $src, $override );
		$images   = ImageOverlayConfig::merge( $src, $override );

		// --- Smart Layout apply (Part 3) ---
		$layout_meta = $this->apply_layout( $src, $override, $caption, $images, $bytes );
		$caption     = $layout_meta['caption'];
		$images      = $layout_meta['images'];

		$drawn    = CaptionConfig::draw_items( $caption );
		$do_cap   = ! empty( $caption['caption'] ) && $drawn !== [];
		$do_img   = ! empty( $images['caption_image'] ) && is_array( $images['caption_image_items'] ) && $images['caption_image_items'] !== [];
		$cap_texts = [];
		foreach ( $drawn as $row ) {
			if ( is_array( $row ) && isset( $row['text'] ) ) {
				$cap_texts[] = (string) $row['text'];
			}
		}
		$cap_source = ! $do_cap ? 'none' : ( $from_req ? 'request' : 'settings' );
		$img_source = ! $do_img ? 'none' : ( $from_req_img ? 'request' : 'settings' );
		if ( ! empty( $layout_meta['applied'] ) ) {
			$cap_source = $cap_source === 'none' ? 'preset' : ( $cap_source . '+preset' );
			$img_source = $img_source === 'none' ? $img_source : ( $img_source . ( $layout_meta['role_hits'] !== [] ? '+preset' : '' ) );
			if ( $do_img && $layout_meta['role_hits'] !== [] ) {
				$img_source = ( $from_req_img ? 'request' : 'settings' ) . '+preset';
			}
		}
		$this->logger->info(
			'Overlay merge.',
			[
				'channel'              => $channel,
				'override_keys'        => array_keys( $override ),
				'from_request_text'    => $from_req,
				'from_request_images'  => $from_req_img,
				'caption_source'       => $cap_source,
				'caption_image_source' => $img_source,
				'caption_texts'        => $cap_texts,
				'caption_image_count'  => $do_img && isset( $images['caption_image_items'] ) && is_array( $images['caption_image_items'] )
					? count( $images['caption_image_items'] )
					: 0,
				'layout_preset_id'     => $layout_meta['preset_id'],
				'layout_applied'       => $layout_meta['applied'],
				'layout_role_hits'     => $layout_meta['role_hits'],
				'settings_caption_on'  => ! empty( $src['caption'] ),
				'settings_text_sample' => isset( $src['caption_items'][0]['text'] )
					? (string) $src['caption_items'][0]['text']
					: ( isset( $src['caption_text'] ) ? (string) $src['caption_text'] : '' ),
			]
		);
		if ( ! $strip && ! $unify && ! $do_cap && ! $do_img ) {
			return [
				'bytes'               => $bytes,
				'mime'                => $mime,
				'filename'            => $filename,
				'strip_meta'          => false,
				'unify'               => false,
				'caption'             => false,
				'caption_image'       => false,
				'caption_texts'       => [],
				'caption_image_count' => 0,
				'caption_source'      => $cap_source,
				'caption_image_source'=> $img_source,
				'layout_preset_id'    => $layout_meta['preset_id'],
				'layout_applied'      => $layout_meta['applied'],
			];
		}
		if ( $bytes === '' ) {
			throw new StudioException( 'Empty image bytes.', 'unify_empty' );
		}
		$loaded = [];
		if ( $do_img ) {
			foreach ( $images['caption_image_items'] as $item ) {
				if ( ! is_array( $item ) ) {
					continue;
				}
				try {
					$item['bytes'] = $this->images->load( $item );
					$loaded[]      = $item;
				} catch ( \Throwable $e ) {
					$this->logger->error( 'Overlay image skipped: ' . $e->getMessage() );
				}
			}
			$do_img = $loaded !== [];
			$images['caption_image_items'] = $loaded;
			if ( ! $do_img && ! $strip && ! $unify && ! $do_cap ) {
				throw new StudioException(
					'All caption_images failed to load (often HTTP 403 from the image host). Prefer media_id or a hotlink-friendly URL.',
					'overlay_all_failed'
				);
			}
		}
		$do_rename = $rename;
		if ( array_key_exists( 'rename_file', $pipe ) ) {
			$do_rename = ! empty( $pipe['rename_file'] );
		}
		if ( array_key_exists( 'rename_file', $override ) ) {
			$do_rename = (bool) $override['rename_file'];
		}
		if ( ! $strip && ! $unify && ! $do_cap && ! $do_img ) {
			return [
				'bytes'                => $bytes,
				'mime'                 => $mime,
				'filename'             => $filename,
				'strip_meta'           => false,
				'unify'                => false,
				'caption'              => false,
				'caption_image'        => false,
				'caption_texts'        => [],
				'caption_image_count'  => 0,
				'caption_source'       => $cap_source,
				'caption_image_source' => $img_source,
				'layout_preset_id'     => $layout_meta['preset_id'],
				'layout_applied'       => $layout_meta['applied'],
			];
		}
		// $images then $caption: text keys must win if either merge ever leaks cross-domain fields.
		$pipe_t0 = microtime( true );
		$this->logger->debug(
			'Pipeline process start (caption path).',
			[
				'bytes_kb'       => round( strlen( $bytes ) / 1024, 1 ),
				'unify'          => $unify,
				'strip'          => $strip,
				'caption'        => $do_cap,
				'caption_image'  => $do_img,
				'caption_items'  => count( $drawn ),
				'caption_texts'  => $cap_texts,
				'caption_source' => $cap_source,
				'layout_preset'  => $layout_meta['preset_id'],
				'layout_applied' => $layout_meta['applied'],
				'mem_mb'         => round( memory_get_usage( true ) / 1048576, 2 ),
				'peak_mb'        => round( memory_get_peak_usage( true ) / 1048576, 2 ),
			]
		);
		$out = $this->factory->process(
			$bytes,
			array_merge(
				$images,
				$caption,
				[
					'strip'               => $strip,
					'unify'               => $unify,
					'caption'             => $do_cap,
					'caption_image'       => $do_img,
					'caption_image_items' => $loaded,
					'crop'                => ! empty( $src['unify_crop'] ),
					'rotate'              => ! empty( $src['unify_rotate'] ),
					'resize'              => ! empty( $src['unify_resize'] ),
					'color'               => ! empty( $src['unify_color'] ),
					'grain'               => ! empty( $src['unify_grain'] ),
					'highlights'          => ! empty( $src['unify_highlights'] ),
					'crop_min'            => $src['crop_min'],
					'crop_max'            => $src['crop_max'],
					'rotate_min'          => $src['rotate_min'],
					'rotate_max'          => $src['rotate_max'],
					'resize_min'          => $src['resize_min'],
					'resize_max'          => $src['resize_max'],
					'jpeg_min'            => $src['jpeg_min'],
					'jpeg_max'            => $src['jpeg_max'],
					'grain_min'           => $src['grain_min'],
					'grain_max'           => $src['grain_max'],
					'color_amount'        => $src['color_amount'],
					'highlights_amount'   => $src['highlights_amount'],
					// Global caption stroke engine (Settings → Caption stroke engine).
					'stroke_native_max'   => isset( $cfg['stroke_native_max'] ) ? (int) $cfg['stroke_native_max'] : 11,
					'stroke_thick_method' => isset( $cfg['stroke_thick_method'] ) ? (string) $cfg['stroke_thick_method'] : 'native',
				]
			)
		);
		if ( $do_rename ) {
			$name = $channel === 'library'
				? MediaFilename::bust( $filename )
				: MediaFilename::from_title( $title !== '' ? $title : pathinfo( $filename, PATHINFO_FILENAME ) );
		} else {
			$base = pathinfo( $filename, PATHINFO_FILENAME );
			$base = sanitize_file_name( (string) $base );
			$name = ( $base !== '' ? $base : 'image' ) . '.jpg';
		}
		$this->logger->debug(
			'Prepared media pixels.',
			[
				'unify'          => $unify,
				'strip'          => $strip,
				'caption'        => $do_cap,
				'caption_image'  => $do_img,
				'caption_texts'  => $cap_texts,
				'caption_source' => $cap_source,
				'layout_preset'  => $layout_meta['preset_id'],
				'filename'       => $name,
				'pipe_ms'        => (int) round( ( microtime( true ) - $pipe_t0 ) * 1000 ),
				'out_kb'         => round( strlen( $out['bytes'] ) / 1024, 1 ),
				'mem_mb'         => round( memory_get_usage( true ) / 1048576, 2 ),
				'peak_mb'        => round( memory_get_peak_usage( true ) / 1048576, 2 ),
			]
		);
		return [
			'bytes'                => $out['bytes'],
			'mime'                 => $out['mime'],
			'filename'             => $name,
			'strip_meta'           => $strip,
			'unify'                => $unify,
			'caption'              => $do_cap,
			'caption_image'        => $do_img,
			'caption_texts'        => $cap_texts,
			'caption_image_count'  => $do_img ? count( $loaded ) : 0,
			'caption_source'       => $cap_source,
			'caption_image_source' => $img_source,
			'layout_preset_id'     => $layout_meta['preset_id'],
			'layout_applied'       => $layout_meta['applied'],
		];
	}

	/**
	 * @param array<string, mixed> $src
	 * @param array<string, mixed> $override
	 * @param array<string, mixed> $caption
	 * @param array<string, mixed> $images
	 * @return array{caption:array<string,mixed>,images:array<string,mixed>,applied:bool,preset_id:string,role_hits:list<string>}
	 */
	private function apply_layout( array $src, array $override, array $caption, array $images, string $bytes ): array {
		$layout_enabled = ! empty( $src['layout_enabled'] );
		if ( array_key_exists( 'layout_enabled', $override ) ) {
			$layout_enabled = (bool) $override['layout_enabled'];
		}
		$channel_preset = isset( $src['layout_preset'] ) ? (string) $src['layout_preset'] : '';
		$request_preset = '';
		if ( isset( $override['layout_preset'] ) ) {
			$request_preset = trim( (string) $override['layout_preset'] );
		}
		$resolve_mode = isset( $src['layout_resolve'] ) ? (string) $src['layout_resolve'] : 'aspect_default';
		if ( isset( $override['layout_resolve'] ) ) {
			$resolve_mode = (string) $override['layout_resolve'];
		}

		$aspect = '*';
		if ( isset( $override['layout_aspect'] ) && (string) $override['layout_aspect'] !== '' ) {
			$aspect = (string) $override['layout_aspect'];
		} elseif ( isset( $override['size'] ) && (string) $override['size'] !== '' ) {
			$aspect = LayoutResolver::normalize_aspect( (string) $override['size'] );
		} else {
			$aspect = $this->aspect_from_bytes( $bytes );
		}

		$preset = LayoutResolver::resolve(
			$this->layouts->all(),
			$aspect,
			$layout_enabled,
			$channel_preset,
			$request_preset,
			$resolve_mode
		);

		$cap_items = isset( $caption['caption_items'] ) && is_array( $caption['caption_items'] ) ? $caption['caption_items'] : [];
		$img_items = isset( $images['caption_image_items'] ) && is_array( $images['caption_image_items'] ) ? $images['caption_image_items'] : [];

		$result = LayoutApply::enrich( $preset, $cap_items, $img_items );

		if ( $result['applied'] ) {
			$caption['caption_items'] = $result['caption_items'];
			$caption['caption']       = true;
			$images['caption_image_items'] = $result['image_items'];
			if ( $result['image_items'] !== [] ) {
				$images['caption_image'] = true;
			}
		}

		return [
			'caption'   => $caption,
			'images'    => $images,
			'applied'   => $result['applied'],
			'preset_id' => $result['preset_id'],
			'role_hits' => $result['role_hits'],
		];
	}

	private function aspect_from_bytes( string $bytes ): string {
		if ( $bytes === '' || ! function_exists( 'getimagesizefromstring' ) ) {
			return '1:1';
		}
		$info = @getimagesizefromstring( $bytes );
		if ( ! is_array( $info ) || empty( $info[0] ) || empty( $info[1] ) ) {
			return '1:1';
		}
		return LayoutResolver::normalize_aspect( (int) $info[0] . 'x' . (int) $info[1] );
	}
}
