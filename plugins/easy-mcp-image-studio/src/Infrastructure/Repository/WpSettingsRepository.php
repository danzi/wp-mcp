<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Infrastructure\Repository;

use EasyMCP\ImageStudio\Domain\Catalog\ServiceCatalog;
use EasyMCP\ImageStudio\Domain\Pipeline\CaptionConfig;
use EasyMCP\ImageStudio\Domain\Pipeline\ChannelConfig;
use EasyMCP\ImageStudio\Domain\Pipeline\ImageOverlayConfig;
use EasyMCP\ImageStudio\Domain\Repository\SettingsRepositoryInterface;

final class WpSettingsRepository implements SettingsRepositoryInterface {

	private const OPTION = 'emis_settings';

	private ServiceCatalog $catalog;

	public function __construct( ServiceCatalog $catalog ) {
		$this->catalog = $catalog;
	}

	public function get(): array {
		$stored = get_option( self::OPTION, [] );
		if ( ! is_array( $stored ) ) {
			$stored = [];
		}
		$defaults = $this->catalog->defaults();
		$creds    = isset( $stored['credentials'] ) && is_array( $stored['credentials'] ) ? $stored['credentials'] : [];
		$pipes    = [
			'pick'     => $this->pipeline_block( $stored, 'pick', $defaults ),
			'generate' => $this->pipeline_block( $stored, 'generate', $defaults ),
			'library'  => $this->pipeline_block( $stored, 'library', $defaults ),
		];
		return [
			'debug'               => $this->debug_enabled(),
			'pick_service'        => $this->slug( isset( $stored['pick_service'] ) ? (string) $stored['pick_service'] : $defaults['pick_service'], 'pick' ),
			'pick_per_page'       => $this->int_in( isset( $stored['pick_per_page'] ) ? (int) $stored['pick_per_page'] : (int) $defaults['pick_per_page'], 1, 30 ),
			'pick_orientation'    => $this->orientation( isset( $stored['pick_orientation'] ) ? (string) $stored['pick_orientation'] : (string) $defaults['pick_orientation'] ),
			'generate_provider'   => $this->slug( isset( $stored['generate_provider'] ) ? (string) $stored['generate_provider'] : $defaults['generate_provider'], 'generate' ),
			'generate_model'      => isset( $stored['generate_model'] ) ? sanitize_text_field( (string) $stored['generate_model'] ) : (string) $defaults['generate_model'],
			'generate_size'       => isset( $stored['generate_size'] ) ? sanitize_text_field( (string) $stored['generate_size'] ) : (string) $defaults['generate_size'],
			'generate_aspect'     => isset( $stored['generate_aspect'] ) ? sanitize_text_field( (string) $stored['generate_aspect'] ) : (string) $defaults['generate_aspect'],
			'generate_pixels'     => isset( $stored['generate_pixels'] ) ? sanitize_text_field( (string) $stored['generate_pixels'] ) : (string) $defaults['generate_pixels'],
			'save_to_media'       => array_key_exists( 'save_to_media', $stored ) ? (bool) $stored['save_to_media'] : (bool) $defaults['save_to_media'],
			'pick_strip_meta'     => $this->flag( $stored, 'pick_strip_meta', $this->flag( $stored, 'strip_meta', (bool) $defaults['pick_strip_meta'] ) ),
			'pick_unify'          => $this->flag( $stored, 'pick_unify', $this->flag( $stored, 'unify', (bool) $defaults['pick_unify'] ) ),
			'generate_strip_meta' => $this->flag( $stored, 'generate_strip_meta', $this->flag( $stored, 'strip_meta', (bool) $defaults['generate_strip_meta'] ) ),
			'generate_unify'      => $this->flag( $stored, 'generate_unify', $this->flag( $stored, 'unify', (bool) $defaults['generate_unify'] ) ),
			'library_strip_meta'  => $this->flag( $stored, 'library_strip_meta', $this->flag( $stored, 'strip_meta', (bool) $defaults['library_strip_meta'] ) ),
			'library_unify'       => $this->flag( $stored, 'library_unify', $this->flag( $stored, 'unify', (bool) $defaults['library_unify'] ) ),
			'pipelines'           => $pipes,
			'pick_rename_file'        => ! empty( $pipes['pick']['rename_file'] ),
			'generate_rename_file'    => ! empty( $pipes['generate']['rename_file'] ),
			'library_rename_file'     => ! empty( $pipes['library']['rename_file'] ),
			'pick_create_new_file'    => ! empty( $pipes['pick']['create_new_file'] ),
			'generate_create_new_file'=> ! empty( $pipes['generate']['create_new_file'] ),
			'library_create_new_file' => ! empty( $pipes['library']['create_new_file'] ),
			'pick_caption'            => ! empty( $pipes['pick']['caption'] ),
			'generate_caption'        => ! empty( $pipes['generate']['caption'] ),
			'library_caption'         => ! empty( $pipes['library']['caption'] ),
			'strip_meta'          => $this->flag( $stored, 'strip_meta', (bool) $defaults['strip_meta'] ),
			'unify'               => $this->flag( $stored, 'unify', (bool) $defaults['unify'] ),
			'unify_crop'          => $this->flag( $stored, 'unify_crop', (bool) $defaults['unify_crop'] ),
			'unify_rotate'        => $this->flag( $stored, 'unify_rotate', (bool) $defaults['unify_rotate'] ),
			'unify_resize'        => $this->flag( $stored, 'unify_resize', (bool) $defaults['unify_resize'] ),
			'unify_color'         => $this->flag( $stored, 'unify_color', (bool) $defaults['unify_color'] ),
			'unify_grain'         => $this->flag( $stored, 'unify_grain', (bool) $defaults['unify_grain'] ),
			'unify_highlights'    => $this->flag( $stored, 'unify_highlights', (bool) $defaults['unify_highlights'] ),
			'crop_min'            => $this->float_in( $this->pick_num( $stored, 'crop_min', $defaults['crop_min'] ), 0.5, 20.0 ),
			'crop_max'            => $this->float_in( $this->pick_num( $stored, 'crop_max', $defaults['crop_max'] ), 0.5, 20.0 ),
			'rotate_min'          => $this->float_in( $this->pick_num( $stored, 'rotate_min', $defaults['rotate_min'] ), 0.0, 15.0 ),
			'rotate_max'          => $this->float_in( $this->pick_num( $stored, 'rotate_max', $defaults['rotate_max'] ), 0.0, 15.0 ),
			'resize_min'          => $this->int_in( (int) $this->pick_num( $stored, 'resize_min', $defaults['resize_min'] ), 400, 4096 ),
			'resize_max'          => $this->int_in( (int) $this->pick_num( $stored, 'resize_max', $defaults['resize_max'] ), 400, 4096 ),
			'jpeg_min'            => $this->int_in( (int) $this->pick_num( $stored, 'jpeg_min', $defaults['jpeg_min'] ), 60, 95 ),
			'jpeg_max'            => $this->int_in( (int) $this->pick_num( $stored, 'jpeg_max', $defaults['jpeg_max'] ), 60, 95 ),
			'grain_min'           => $this->float_in( $this->pick_num( $stored, 'grain_min', $defaults['grain_min'] ), 0.2, 8.0 ),
			'grain_max'           => $this->float_in( $this->pick_num( $stored, 'grain_max', $defaults['grain_max'] ), 0.2, 8.0 ),
			'color_amount'        => $this->int_in( (int) $this->pick_num( $stored, 'color_amount', $defaults['color_amount'] ), 1, 30 ),
			'highlights_amount'   => $this->int_in( (int) $this->pick_num( $stored, 'highlights_amount', $defaults['highlights_amount'] ), 1, 20 ),
			'history_limit'       => $this->int_in( (int) $this->pick_num( $stored, 'history_limit', $defaults['history_limit'] ), 10, 200 ),
			'stroke_native_max'   => $this->int_in( (int) $this->pick_num( $stored, 'stroke_native_max', $defaults['stroke_native_max'] ?? 11 ), 0, 60 ),
			'stroke_thick_method' => $this->stroke_method( isset( $stored['stroke_thick_method'] ) ? (string) $stored['stroke_thick_method'] : (string) ( $defaults['stroke_thick_method'] ?? 'native' ) ),
			'credentials'         => $creds,
		];
	}

	public function public_view(): array {
		$all  = $this->get();
		$view = $all;
		$view['credentials'] = [];
		foreach ( $this->catalog->pick_services() as $svc ) {
			$view['credentials'][ $svc['slug'] ] = $this->mask_creds( $svc['slug'], $svc['credentials'] );
		}
		foreach ( $this->catalog->generate_providers() as $svc ) {
			$view['credentials'][ $svc['slug'] ] = $this->mask_creds( $svc['slug'], $svc['credentials'] );
		}
		$view['engines'] = $this->engine_status();
		return $view;
	}

	/**
	 * Runtime image engines available on this server.
	 *
	 * @return array{imagick:bool,gd:bool,active:string,notes:list<string>}
	 */
	private function engine_status(): array {
		$imagick = class_exists( '\Imagick' );
		$gd      = function_exists( 'imagecreatefromstring' ) && function_exists( 'imagejpeg' );
		$active  = 'none';
		if ( $imagick ) {
			$active = 'imagick';
		} elseif ( $gd ) {
			$active = 'gd';
		}
		$notes = [];
		if ( $imagick ) {
			$notes[] = 'Imagick is available and preferred: better quality, native drop-shadow, rotation, and blur for overlays.';
		} else {
			$notes[] = 'Imagick is NOT installed. Install the PHP Imagick extension (php-imagick) for best overlay quality and shadows.';
		}
		if ( $gd ) {
			$notes[] = 'GD is available as fallback (strip/unify/overlays work; shadow is approximate).';
		} else {
			$notes[] = 'GD is NOT installed. Install php-gd if Imagick is unavailable.';
		}
		if ( $active === 'none' ) {
			$notes[] = 'No image engine: strip/unify/overlays cannot run. Install php-imagick or php-gd.';
		}
		return [
			'imagick' => $imagick,
			'gd'      => $gd,
			'active'  => $active,
			'notes'   => $notes,
		];
	}

	public function save( array $input ): void {
		$current = $this->get();
		$next    = $current;
		if ( array_key_exists( 'pick_service', $input ) ) {
			$next['pick_service'] = $this->slug( (string) $input['pick_service'], 'pick' );
		}
		if ( array_key_exists( 'pick_per_page', $input ) ) {
			$next['pick_per_page'] = $this->int_in( (int) $input['pick_per_page'], 1, 30 );
		}
		if ( array_key_exists( 'pick_orientation', $input ) ) {
			$next['pick_orientation'] = $this->orientation( (string) $input['pick_orientation'] );
		}
		if ( array_key_exists( 'generate_provider', $input ) ) {
			$next['generate_provider'] = $this->slug( (string) $input['generate_provider'], 'generate' );
		}
		if ( array_key_exists( 'generate_model', $input ) ) {
			$next['generate_model'] = sanitize_text_field( (string) $input['generate_model'] );
		}
		if ( array_key_exists( 'generate_size', $input ) ) {
			$next['generate_size'] = sanitize_text_field( (string) $input['generate_size'] );
		}
		if ( array_key_exists( 'generate_aspect', $input ) ) {
			$next['generate_aspect'] = sanitize_text_field( (string) $input['generate_aspect'] );
		}
		if ( array_key_exists( 'generate_pixels', $input ) ) {
			$next['generate_pixels'] = sanitize_text_field( (string) $input['generate_pixels'] );
		}
		if ( array_key_exists( 'save_to_media', $input ) ) {
			$next['save_to_media'] = (bool) $input['save_to_media'];
		}
		foreach ( [
			'pick_strip_meta',
			'pick_unify',
			'generate_strip_meta',
			'generate_unify',
			'library_strip_meta',
			'library_unify',
			'pick_rename_file',
			'generate_rename_file',
			'library_rename_file',
			'pick_create_new_file',
			'generate_create_new_file',
			'library_create_new_file',
			'pick_caption',
			'generate_caption',
			'library_caption',
			'strip_meta',
			'unify',
			'unify_crop',
			'unify_rotate',
			'unify_resize',
			'unify_color',
			'unify_grain',
			'unify_highlights',
		] as $flag ) {
			if ( array_key_exists( $flag, $input ) ) {
				$next[ $flag ] = (bool) $input[ $flag ];
			}
		}
		$floats = [
			'crop_min'   => [ 0.5, 20.0 ],
			'crop_max'   => [ 0.5, 20.0 ],
			'rotate_min' => [ 0.0, 15.0 ],
			'rotate_max' => [ 0.0, 15.0 ],
			'grain_min'  => [ 0.2, 8.0 ],
			'grain_max'  => [ 0.2, 8.0 ],
		];
		foreach ( $floats as $key => $bounds ) {
			if ( array_key_exists( $key, $input ) ) {
				$next[ $key ] = $this->float_in( (float) $input[ $key ], $bounds[0], $bounds[1] );
			}
		}
		$ints = [
			'resize_min'        => [ 400, 4096 ],
			'resize_max'        => [ 400, 4096 ],
			'jpeg_min'          => [ 60, 95 ],
			'jpeg_max'          => [ 60, 95 ],
			'color_amount'      => [ 1, 30 ],
			'highlights_amount' => [ 1, 20 ],
			'history_limit'     => [ 10, 200 ],
			'stroke_native_max' => [ 0, 60 ],
		];
		foreach ( $ints as $key => $bounds ) {
			if ( array_key_exists( $key, $input ) ) {
				$next[ $key ] = $this->int_in( (int) $input[ $key ], $bounds[0], $bounds[1] );
			}
		}
		if ( array_key_exists( 'stroke_thick_method', $input ) ) {
			$next['stroke_thick_method'] = $this->stroke_method( (string) $input['stroke_thick_method'] );
		}
		$pipelines_in_request = isset( $input['pipelines'] ) && is_array( $input['pipelines'] );
		if ( $pipelines_in_request ) {
			foreach ( ChannelConfig::channels() as $channel ) {
				if ( ! isset( $input['pipelines'][ $channel ] ) || ! is_array( $input['pipelines'][ $channel ] ) ) {
					continue;
				}
				$next['pipelines'][ $channel ] = $this->sanitize_pipeline_block(
					$input['pipelines'][ $channel ],
					isset( $next['pipelines'][ $channel ] ) && is_array( $next['pipelines'][ $channel ] ) ? $next['pipelines'][ $channel ] : ChannelConfig::channel_defaults( $channel )
				);
			}
		}
		foreach ( ChannelConfig::channels() as $channel ) {
			$strip_key   = $channel . '_strip_meta';
			$unify_key   = $channel . '_unify';
			$rename_key  = $channel . '_rename_file';
			$create_key  = $channel . '_create_new_file';
			$caption_key = $channel . '_caption';
			if ( ! isset( $next['pipelines'][ $channel ] ) || ! is_array( $next['pipelines'][ $channel ] ) ) {
				$next['pipelines'][ $channel ] = ChannelConfig::channel_defaults( $channel );
			}
			// When full pipelines[] is in the request, it is the source of truth.
			// Do NOT push stale top-level pick_caption / generate_caption (etc.) back
			// into the pipeline — that re-enabled Text overlays after Save.
			$channel_pipe_in = $pipelines_in_request
				&& isset( $input['pipelines'][ $channel ] )
				&& is_array( $input['pipelines'][ $channel ] );
			if ( ! $channel_pipe_in ) {
				if ( array_key_exists( $strip_key, $next ) ) {
					$next['pipelines'][ $channel ]['strip_meta'] = (bool) $next[ $strip_key ];
				}
				if ( array_key_exists( $unify_key, $next ) ) {
					$next['pipelines'][ $channel ]['unify'] = (bool) $next[ $unify_key ];
				}
				if ( array_key_exists( $rename_key, $next ) ) {
					$next['pipelines'][ $channel ]['rename_file'] = (bool) $next[ $rename_key ];
				}
				if ( array_key_exists( $create_key, $next ) ) {
					$next['pipelines'][ $channel ]['create_new_file'] = (bool) $next[ $create_key ];
				}
				if ( array_key_exists( $caption_key, $next ) ) {
					$next['pipelines'][ $channel ]['caption'] = (bool) $next[ $caption_key ];
				}
			}
			// Always mirror pipeline → flat legacy keys for older UI/prefs readers.
			$next[ $strip_key ]   = ! empty( $next['pipelines'][ $channel ]['strip_meta'] );
			$next[ $unify_key ]   = ! empty( $next['pipelines'][ $channel ]['unify'] );
			$next[ $rename_key ]  = ! empty( $next['pipelines'][ $channel ]['rename_file'] );
			$next[ $create_key ]  = ! empty( $next['pipelines'][ $channel ]['create_new_file'] );
			$next[ $caption_key ] = ! empty( $next['pipelines'][ $channel ]['caption'] );
		}
		if ( array_key_exists( 'debug', $input ) ) {
			update_option( 'emis_debug', ! empty( $input['debug'] ) ? 1 : 0 );
			$next['debug'] = ! empty( $input['debug'] );
		}
		if ( isset( $input['credentials'] ) && is_array( $input['credentials'] ) ) {
			$creds = is_array( $current['credentials'] ) ? $current['credentials'] : [];
			foreach ( $input['credentials'] as $service => $fields ) {
				$key = sanitize_key( (string) $service );
				if ( $key === '' || ! is_array( $fields ) ) {
					continue;
				}
				if ( ! isset( $creds[ $key ] ) || ! is_array( $creds[ $key ] ) ) {
					$creds[ $key ] = [];
				}
				foreach ( $fields as $field => $value ) {
					$fname = sanitize_key( (string) $field );
					if ( $fname === '' || ! is_scalar( $value ) ) {
						continue;
					}
					$raw = trim( (string) $value );
					if ( $raw === '' || $raw === '********' ) {
						continue;
					}
					$creds[ $key ][ $fname ] = $raw;
				}
			}
			$next['credentials'] = $creds;
		}
		unset( $next['debug'] );
		update_option( self::OPTION, $next );
	}

	public function credential( string $service, string $field ): string {
		$env_map = [
			'unsplash.access_key' => 'EMIS_UNSPLASH_ACCESS_KEY',
			'openai.api_key'      => 'EMIS_OPENAI_API_KEY',
			'openai.endpoint'     => 'EMIS_OPENAI_ENDPOINT',
			'grok.api_key'           => 'EMIS_GROK_API_KEY',
			'grok.endpoint'          => 'EMIS_GROK_ENDPOINT',
			'replicate.api_key'      => 'EMIS_REPLICATE_API_KEY',
			'replicate.endpoint'     => 'EMIS_REPLICATE_ENDPOINT',
		];
		$pair = $service . '.' . $field;
		if ( isset( $env_map[ $pair ] ) && defined( $env_map[ $pair ] ) ) {
			$from_const = trim( (string) constant( $env_map[ $pair ] ) );
			if ( $from_const !== '' ) {
				return $from_const;
			}
		}
		$all  = $this->get();
		$creds = isset( $all['credentials'][ $service ] ) && is_array( $all['credentials'][ $service ] ) ? $all['credentials'][ $service ] : [];
		return isset( $creds[ $field ] ) ? trim( (string) $creds[ $field ] ) : '';
	}

	public function debug_enabled(): bool {
		if ( defined( 'EMIS_DEBUG' ) ) {
			return (bool) EMIS_DEBUG;
		}
		return (bool) get_option( 'emis_debug', false );
	}

	/**
	 * @param array<int, array<string, mixed>> $schema
	 * @return array<string, mixed>
	 */
	private function mask_creds( string $service, array $schema ): array {
		$out = [];
		foreach ( $schema as $field ) {
			$key = (string) $field['key'];
			$val = $this->credential( $service, $key );
			$is_secret = $key === 'api_key' || $key === 'access_key';
			if ( $is_secret ) {
				$out[ $key ]     = $val !== '' ? '********' : '';
				$out[ 'has_' . $key ] = $val !== '';
			} else {
				$out[ $key ] = $val !== '' ? $val : ( isset( $field['default'] ) ? (string) $field['default'] : '' );
			}
		}
		return $out;
	}

	private function slug( string $raw, string $kind ): string {
		$key = sanitize_key( $raw );
		if ( $kind === 'pick' ) {
			return $this->catalog->pick( $key ) ? $key : 'wikimedia';
		}
		return $this->catalog->generate( $key ) ? $key : 'openai';
	}

	/**
	 * @param array<string, mixed> $stored
	 */
	/**
	 * @param array<string, mixed> $stored
	 * @param array<string, mixed> $defaults
	 * @return array<string, mixed>
	 */
	private function pipeline_block( array $stored, string $channel, array $defaults ): array {
		$base = ChannelConfig::channel_defaults( $channel );
		$legacy = [];
		foreach ( $base as $key => $fallback ) {
			if ( array_key_exists( $key, $stored ) ) {
				$legacy[ $key ] = $stored[ $key ];
			} elseif ( array_key_exists( $key, $defaults ) ) {
				$legacy[ $key ] = $defaults[ $key ];
			} else {
				$legacy[ $key ] = $fallback;
			}
		}
		$legacy['strip_meta']      = $this->flag( $stored, $channel . '_strip_meta', $this->flag( $stored, 'strip_meta', (bool) $base['strip_meta'] ) );
		$legacy['unify']           = $this->flag( $stored, $channel . '_unify', $this->flag( $stored, 'unify', (bool) $base['unify'] ) );
		$legacy['rename_file']     = $this->flag( $stored, $channel . '_rename_file', (bool) $base['rename_file'] );
		$legacy['create_new_file'] = $this->flag( $stored, $channel . '_create_new_file', (bool) $base['create_new_file'] );
		$legacy['caption']         = $this->flag( $stored, $channel . '_caption', (bool) $base['caption'] );
		$block = [];
		if ( isset( $stored['pipelines'][ $channel ] ) && is_array( $stored['pipelines'][ $channel ] ) ) {
			$block = $stored['pipelines'][ $channel ];
		}
		return $this->sanitize_pipeline_block( $block, $legacy );
	}

	/**
	 * @param array<string, mixed> $input
	 * @param array<string, mixed> $current
	 * @return array<string, mixed>
	 */
	private function sanitize_pipeline_block( array $input, array $current ): array {
		$out = $current;
		foreach ( [ 'strip_meta', 'unify', 'rename_file', 'create_new_file', 'unify_crop', 'unify_rotate', 'unify_resize', 'unify_color', 'unify_grain', 'unify_highlights' ] as $flag ) {
			if ( array_key_exists( $flag, $input ) ) {
				$out[ $flag ] = (bool) $input[ $flag ];
			}
		}
		if ( array_key_exists( 'layout_enabled', $input ) ) {
			$out['layout_enabled'] = (bool) $input['layout_enabled'];
		}
		if ( array_key_exists( 'layout_preset', $input ) ) {
			$out['layout_preset'] = sanitize_key( (string) $input['layout_preset'] );
		}
		if ( array_key_exists( 'layout_resolve', $input ) ) {
			$mode = sanitize_key( (string) $input['layout_resolve'] );
			$out['layout_resolve'] = in_array( $mode, [ 'aspect_default', 'first' ], true ) ? $mode : 'aspect_default';
		}
		$out = CaptionConfig::sanitize( $input, $out );
		$out = ImageOverlayConfig::sanitize( $input, $out );
		$floats = [
			'crop_min'   => [ 0.5, 20.0 ],
			'crop_max'   => [ 0.5, 20.0 ],
			'rotate_min' => [ 0.0, 15.0 ],
			'rotate_max' => [ 0.0, 15.0 ],
			'grain_min'  => [ 0.2, 8.0 ],
			'grain_max'  => [ 0.2, 8.0 ],
		];
		foreach ( $floats as $key => $bounds ) {
			if ( array_key_exists( $key, $input ) ) {
				$out[ $key ] = $this->float_in( (float) $input[ $key ], $bounds[0], $bounds[1] );
			}
		}
		$ints = [
			'resize_min'        => [ 400, 4096 ],
			'resize_max'        => [ 400, 4096 ],
			'jpeg_min'          => [ 60, 95 ],
			'jpeg_max'          => [ 60, 95 ],
			'color_amount'      => [ 1, 30 ],
			'highlights_amount' => [ 1, 20 ],
		];
		foreach ( $ints as $key => $bounds ) {
			if ( array_key_exists( $key, $input ) ) {
				$out[ $key ] = $this->int_in( (int) $input[ $key ], $bounds[0], $bounds[1] );
			}
		}
		return $out;
	}

	private function flag( array $stored, string $key, bool $default ): bool {
		return array_key_exists( $key, $stored ) ? (bool) $stored[ $key ] : $default;
	}

	private function orientation( string $raw ): string {
		$v = sanitize_key( $raw );
		return in_array( $v, [ 'landscape', 'portrait', 'squarish' ], true ) ? $v : 'landscape';
	}

	/**
	 * @param array<string, mixed> $stored
	 * @param mixed                $default
	 */
	private function pick_num( array $stored, string $key, $default ): float {
		if ( ! array_key_exists( $key, $stored ) || ! is_numeric( $stored[ $key ] ) ) {
			return (float) $default;
		}
		return (float) $stored[ $key ];
	}

	private function float_in( float $n, float $min, float $max ): float {
		if ( $n < $min ) {
			return $min;
		}
		if ( $n > $max ) {
			return $max;
		}
		return $n;
	}

	private function int_in( int $n, int $min, int $max ): int {
		if ( $n < $min ) {
			return $min;
		}
		if ( $n > $max ) {
			return $max;
		}
		return $n;
	}

	/**
	 * Caption thick-stroke method: native (recommended) | morphology | ring (legacy).
	 */
	private function stroke_method( string $raw ): string {
		$v = strtolower( trim( $raw ) );
		if ( in_array( $v, [ 'native', 'morphology', 'ring' ], true ) ) {
			return $v;
		}
		return 'native';
	}
}
