<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Domain\Pipeline;

final class ImageOverlayConfig {

	public const MAX_ITEMS = 8;

	/**
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return [
			'caption_image'       => false,
			'caption_image_items' => [],
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function item_defaults(): array {
		return [
			'url'           => '',
			'media_id'      => 0,
			'role'          => '', // Smart Layout: e.g. ingredients | hero
			'size'          => 'original',
			'width'         => 0,
			'height'        => 0,
			// Percent of host canvas (0–100). Resolved at draw time so unify resize does not break slots.
			'rel_width'     => 0.0,
			'rel_height'    => 0.0,
			'shape'         => 'rect',
			'radius'        => 0,
			'scale'         => 1.0,
			'fit_x'         => 50.0,
			'fit_y'         => 50.0,
			'opacity'       => 100,
			'rotation'      => 0.0,
			'shadow'        => 0,
			'shadow_angle'  => 135.0,
			'shadow_blur'   => 8,
			'shadow_offset' => 6,
			'mode'          => 'relative',
			'left'          => 4.0,
			'top'           => 4.0,
			'float_pos'     => false,
			'float_x_min'   => -8,
			'float_x_max'   => 8,
			'float_y_min'   => -8,
			'float_y_max'   => 8,
		];
	}

	/**
	 * Empty caption_images[] is intentional (disable image overlays) — keep it.
	 * caption_images: false is also intentional — keep it.
	 *
	 * @param array<string, mixed> $input
	 * @return array<string, mixed>
	 */
	public static function drop_schema_fillers( array $input ): array {
		if ( array_key_exists( 'caption_image', $input ) && ( $input['caption_image'] === null || $input['caption_image'] === '' ) ) {
			unset( $input['caption_image'] );
		}
		// Do NOT drop empty caption_images / caption_image_items — empty array means "no image overlays".
		return $input;
	}

	/**
	 * Only caption_images[] / caption_image_items[] as arrays of objects:
	 * - non-empty → these items ON
	 * - []        → OFF
	 * - omit      → Settings
	 * Non-array values ignored. No boolean-only, no JSON string, no URL string list.
	 *
	 * @param array<string, mixed> $input
	 * @return array<string, mixed>
	 */
	public static function from_input( array $input ): array {
		$out = [];

		$list = null;
		if ( array_key_exists( 'caption_images', $input ) && is_array( $input['caption_images'] ) ) {
			$list = $input['caption_images'];
		} elseif ( array_key_exists( 'caption_image_items', $input ) && is_array( $input['caption_image_items'] ) ) {
			$list = $input['caption_image_items'];
		}

		if ( $list !== null ) {
			if ( $list === [] ) {
				$out['caption_image']       = false;
				$out['caption_image_items'] = [];
			} else {
				$out['caption_image_items'] = $list;
				$out['caption_image']       = true;
			}
		}

		return $out;
	}

	/**
	 * Merge request overlay onto Settings/pipeline $base.
	 *
	 * Contract:
	 * - caption_images / caption_image_items present and non-empty → those items only (Settings list ignored).
	 *   Each item = hard item_defaults + fields sent from outside. Settings styles are NOT mixed in.
	 * - present and [] or false → OFF (no image overlays; Settings ignored)
	 * - key omitted → Settings / pipeline base
	 *
	 * @param array<string, mixed> $base
	 * @param array<string, mixed> $overlay
	 * @return array<string, mixed>
	 */
	public static function merge( array $base, array $overlay ): array {
		$out = array_merge( self::defaults(), $base );

		$has_list_key = array_key_exists( 'caption_image_items', $overlay ) || array_key_exists( 'caption_images', $overlay );
		$explicit_off = array_key_exists( 'caption_image', $overlay )
			&& ! is_array( $overlay['caption_image'] )
			&& $overlay['caption_image'] !== null
			&& $overlay['caption_image'] !== ''
			&& ! RequestFlags::as_bool( $overlay['caption_image'] )
			&& ! $has_list_key;

		if ( $has_list_key || $explicit_off ) {
			$raw = [];
			if ( $has_list_key ) {
				if ( array_key_exists( 'caption_image_items', $overlay ) && is_array( $overlay['caption_image_items'] ) ) {
					$raw = $overlay['caption_image_items'];
				} elseif ( array_key_exists( 'caption_images', $overlay ) && is_array( $overlay['caption_images'] ) ) {
					$raw = $overlay['caption_images'];
				} elseif ( array_key_exists( 'caption_images', $overlay ) && ( $overlay['caption_images'] === false || $overlay['caption_images'] === null ) ) {
					$raw = [];
				} elseif ( array_key_exists( 'caption_image_items', $overlay ) && ( $overlay['caption_image_items'] === false || $overlay['caption_image_items'] === null ) ) {
					$raw = [];
				}
			}
			// Request list wins completely — wipe Settings items; style = defaults + request fields only.
			$out['caption_image_items'] = [];
			$out['caption_image']       = false;
			if ( $raw !== [] ) {
				$items = self::sanitize_items( $raw );
				$out['caption_image_items'] = $items;
				$out['caption_image']       = $items !== [];
			}
		} else {
			// Omit → keep Settings / pipeline.
			$out = self::sanitize( $out, $out );
		}

		// Only image-overlay keys — never leak caption_items / caption_text from $base.
		// PrepareMedia array_merge($caption, $images) would otherwise let Settings text win over request.
		return [
			'caption_image'       => ! empty( $out['caption_image'] ),
			'caption_image_items' => isset( $out['caption_image_items'] ) && is_array( $out['caption_image_items'] )
				? $out['caption_image_items']
				: [],
		];
	}

	/**
	 * @param list<array<string, mixed>> $items
	 * @param array<string, mixed>       $base
	 * @return list<array<string, mixed>>
	 */
	public static function merge_items_with_settings_style( array $items, array $base ): array {
		$style = self::item_defaults();
		if ( isset( $base['caption_image_items'] ) && is_array( $base['caption_image_items'] ) && $base['caption_image_items'] !== [] ) {
			$first = $base['caption_image_items'][0];
			if ( is_array( $first ) ) {
				$style = array_merge( $style, $first );
			}
		}
		unset( $style['url'], $style['media_id'], $style['bytes'] );
		$out = [];
		foreach ( $items as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$merged = $style;
			foreach ( array_keys( self::item_defaults() ) as $key ) {
				if ( array_key_exists( $key, $row ) ) {
					$merged[ $key ] = $row[ $key ];
				}
			}
			// Always take source from request when provided.
			if ( array_key_exists( 'url', $row ) ) {
				$merged['url'] = $row['url'];
			}
			if ( array_key_exists( 'media_id', $row ) ) {
				$merged['media_id'] = $row['media_id'];
			}
			if ( array_key_exists( 'bytes', $row ) ) {
				$merged['bytes'] = $row['bytes'];
			}
			$item = self::sanitize_item( $merged );
			if ( $item['url'] === '' && $item['media_id'] < 1 && empty( $item['bytes'] ) ) {
				continue;
			}
			$out[] = $item;
			if ( count( $out ) >= self::MAX_ITEMS ) {
				break;
			}
		}
		return $out;
	}

	public static function sanitize( array $input, array $current ): array {
		$out = array_merge( self::defaults(), $current );
		$flag_in = array_key_exists( 'caption_image', $input )
			&& ! is_array( $input['caption_image'] )
			&& $input['caption_image'] !== null
			&& $input['caption_image'] !== '';
		if ( $flag_in ) {
			$out['caption_image'] = RequestFlags::as_bool( $input['caption_image'] );
		}
		// Explicit false → flag only. Keep caption_image_items so Settings can re-enable.
		if ( $flag_in && ! $out['caption_image'] ) {
			$out['caption_image'] = false;
			// Do not return early — still accept/save items from this request.
		}
		$raw = null;
		$list_in = false;
		if ( array_key_exists( 'caption_image_items', $input ) && is_array( $input['caption_image_items'] ) ) {
			$raw     = $input['caption_image_items'];
			$list_in = true;
		} elseif ( array_key_exists( 'caption_images', $input ) && is_array( $input['caption_images'] ) ) {
			$raw     = $input['caption_images'];
			$list_in = true;
		} elseif ( isset( $current['caption_image_items'] ) && is_array( $current['caption_image_items'] ) ) {
			$raw = $current['caption_image_items'];
		}
		// Present list (even []) replaces stored items — empty clears overlays.
		if ( $list_in ) {
			$out['caption_image_items'] = self::sanitize_items( $raw );
			if ( $out['caption_image_items'] === [] && $flag_in ) {
				// Keep explicit true+empty (on but none) or false.
				// If flag omitted with [] → off.
			} elseif ( $out['caption_image_items'] === [] && ! $flag_in ) {
				$out['caption_image'] = false;
			} elseif ( $out['caption_image_items'] !== [] && ! $flag_in ) {
				$out['caption_image'] = true;
			}
			return $out;
		}
		$out['caption_image_items'] = self::sanitize_items( is_array( $raw ) ? $raw : [] );
		return $out;
	}

	/**
	 * @param array<int, mixed> $raw
	 * @return list<array<string, mixed>>
	 */
	public static function sanitize_items( array $raw ): array {
		$out = [];
		foreach ( $raw as $row ) {
			if ( count( $out ) >= self::MAX_ITEMS ) {
				break;
			}
			if ( ! is_array( $row ) ) {
				continue;
			}
			$item = self::sanitize_item( $row );
			// Keep role-only placeholders (layout zones); drop fully empty rows.
			$role = isset( $item['role'] ) ? trim( (string) $item['role'] ) : '';
			if ( $item['url'] === '' && $item['media_id'] < 1 && $role === '' ) {
				continue;
			}
			$out[] = $item;
		}
		return $out;
	}

	/**
	 * @param array<string, mixed> $input
	 * @return array<string, mixed>
	 */
	public static function sanitize_item( array $input ): array {
		$out = self::item_defaults();
		$provided = [];
		foreach ( array_keys( $input ) as $k ) {
			$k = (string) $k;
			if ( $k === '' || $k[0] === '_' ) {
				continue;
			}
			$provided[ $k ] = true;
		}
		$out['_provided'] = $provided;
		if ( isset( $input['role'] ) ) {
			$role = strtolower( trim( (string) $input['role'] ) );
			$out['role'] = preg_replace( '/[^a-z0-9_\-]/', '', $role ) ?? '';
		}
		if ( isset( $input['url'] ) ) {
			$url = esc_url_raw( trim( (string) $input['url'] ) );
			$out['url'] = $url !== '' && preg_match( '/^https?:\/\//i', $url ) ? $url : '';
		}
		if ( isset( $input['media_id'] ) ) {
			$out['media_id'] = max( 0, (int) $input['media_id'] );
		}
		$size = isset( $input['size'] ) ? sanitize_key( (string) $input['size'] ) : $out['size'];
		$out['size'] = $size === 'custom' ? 'custom' : 'original';
		$out['width']  = isset( $input['width'] ) ? self::int_in( (int) $input['width'], 0, 4000 ) : $out['width'];
		$out['height'] = isset( $input['height'] ) ? self::int_in( (int) $input['height'], 0, 4000 ) : $out['height'];
		$out['rel_width']  = isset( $input['rel_width'] ) ? self::float_in( (float) $input['rel_width'], 0.0, 100.0 ) : $out['rel_width'];
		$out['rel_height'] = isset( $input['rel_height'] ) ? self::float_in( (float) $input['rel_height'], 0.0, 100.0 ) : $out['rel_height'];
		// width/height px or relative % implies custom box; missing side keeps aspect.
		if ( $out['width'] > 0 || $out['height'] > 0 || $out['rel_width'] > 0 || $out['rel_height'] > 0 ) {
			$out['size'] = 'custom';
		}
		$shape = isset( $input['shape'] ) ? sanitize_key( (string) $input['shape'] ) : $out['shape'];
		$out['shape'] = $shape === 'circle' ? 'circle' : 'rect';
		$out['radius'] = isset( $input['radius'] ) ? self::int_in( (int) $input['radius'], 0, 400 ) : $out['radius'];
		$scale = isset( $input['scale'] ) ? (float) $input['scale'] : $out['scale'];
		$out['scale'] = self::float_in( $scale, 1.0, 8.0 );
		$out['fit_x'] = isset( $input['fit_x'] ) ? self::float_in( (float) $input['fit_x'], 0.0, 100.0 ) : $out['fit_x'];
		$out['fit_y'] = isset( $input['fit_y'] ) ? self::float_in( (float) $input['fit_y'], 0.0, 100.0 ) : $out['fit_y'];
		$out['opacity'] = isset( $input['opacity'] ) ? self::int_in( (int) $input['opacity'], 0, 100 ) : $out['opacity'];
		if ( isset( $input['rotation'] ) ) {
			$deg = fmod( (float) $input['rotation'], 360.0 );
			if ( $deg < 0 ) {
				$deg += 360.0;
			}
			$out['rotation'] = $deg;
		}
		if ( isset( $input['shadow'] ) ) {
			$out['shadow'] = self::int_in( (int) $input['shadow'], 0, 100 );
		}
		if ( isset( $input['shadow_angle'] ) ) {
			$ang = fmod( (float) $input['shadow_angle'], 360.0 );
			if ( $ang < 0 ) {
				$ang += 360.0;
			}
			$out['shadow_angle'] = $ang;
		}
		if ( isset( $input['shadow_blur'] ) ) {
			$out['shadow_blur'] = self::int_in( (int) $input['shadow_blur'], 0, 40 );
		}
		$mode = isset( $input['mode'] ) ? sanitize_key( (string) $input['mode'] ) : $out['mode'];
		$out['mode'] = $mode === 'fixed' ? 'fixed' : 'relative';
		$out['left'] = isset( $input['left'] ) ? (float) $input['left'] : $out['left'];
		$out['top']  = isset( $input['top'] ) ? (float) $input['top'] : $out['top'];
		$max = $out['mode'] === 'fixed' ? 8000.0 : 100.0;
		$out['left'] = self::float_in( (float) $out['left'], 0.0, $max );
		$out['top']  = self::float_in( (float) $out['top'], 0.0, $max );
		if ( array_key_exists( 'float_pos', $input ) ) {
			$out['float_pos'] = RequestFlags::as_bool( $input['float_pos'] );
		}
		if ( array_key_exists( 'float_x_min', $input ) ) {
			$out['float_x_min'] = self::int_in( (int) $input['float_x_min'], -500, 500 );
		}
		if ( array_key_exists( 'float_x_max', $input ) ) {
			$out['float_x_max'] = self::int_in( (int) $input['float_x_max'], -500, 500 );
		}
		if ( array_key_exists( 'float_y_min', $input ) ) {
			$out['float_y_min'] = self::int_in( (int) $input['float_y_min'], -500, 500 );
		}
		if ( array_key_exists( 'float_y_max', $input ) ) {
			$out['float_y_max'] = self::int_in( (int) $input['float_y_max'], -500, 500 );
		}
		if ( isset( $input['shadow_offset'] ) ) {
			$out['shadow_offset'] = self::int_in( (int) $input['shadow_offset'], 0, 80 );
		}
		if ( isset( $input['h_align'] ) ) {
			$ha = sanitize_key( (string) $input['h_align'] );
			$out['h_align'] = in_array( $ha, [ 'left', 'center', 'right', 'start', 'end' ], true )
				? ( $ha === 'start' ? 'left' : ( $ha === 'end' ? 'right' : $ha ) )
				: 'center';
		}
		if ( isset( $input['v_align'] ) ) {
			$va = sanitize_key( (string) $input['v_align'] );
			$out['v_align'] = in_array( $va, [ 'top', 'middle', 'bottom', 'center' ], true )
				? ( $va === 'center' ? 'middle' : $va )
				: 'middle';
		}
		return $out;
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function ability_properties(): array {
		$item = [
			'type'                 => 'object',
			'additionalProperties' => true,
			'properties'           => [
				'role'     => [ 'type' => 'string', 'description' => 'Smart Layout role (hero, ingredients, …). With layout_preset: omitted style/geometry come from the zone; sent fields override.' ],
				'url'      => [ 'type' => 'string', 'description' => 'Public image URL. Ignored if media_id is set.' ],
				'media_id' => [ 'type' => 'integer', 'description' => 'WordPress attachment ID. Wins over url.' ],
				'size'     => [ 'type' => 'string', 'description' => 'original = native pixels (may still clip to shape). custom = width/height below. Passing width or height > 0 auto-sets custom.' ],
				'width'    => [ 'type' => 'integer', 'description' => 'Box width px. 0 = auto from height (keep aspect). Alone or with height: auto-enables custom size.' ],
				'height'   => [ 'type' => 'integer', 'description' => 'Box height px. 0 = auto from width (keep aspect). Alone or with width: auto-enables custom size. Both set = exact box. Circle uses min as diameter.' ],
				'rel_width'  => [ 'type' => 'number', 'description' => 'Box width as % of host canvas (0–100). Smart Layout image_set slots; resolved at draw time after unify.' ],
				'rel_height' => [ 'type' => 'number', 'description' => 'Box height as % of host canvas (0–100). Smart Layout image_set slots; resolved at draw time after unify.' ],
				'shape'    => [ 'type' => 'string', 'description' => 'rect | circle. circle = round mask; width/height = diameter (one side alone is enough).' ],
				'radius'   => [ 'type' => 'integer', 'description' => 'Corner radius px for rect (0–400). Ignored for circle.' ],
				'scale'    => [ 'type' => 'number', 'description' => 'Zoom of the image INSIDE the shape (1–8). 1 = cover the shape (circle or rect). Higher = crop tighter inside the shape. Works with fit_x/fit_y.' ],
				'fit_x'    => [ 'type' => 'number', 'description' => 'Horizontal position of content INSIDE the shape 0–100 (object-position). 50 = center. Independent of left/top on the host.' ],
				'fit_y'    => [ 'type' => 'number', 'description' => 'Vertical position of content INSIDE the shape 0–100. 50 = center.' ],
				'opacity'  => [ 'type' => 'integer', 'description' => 'Overlay transparency 0–100. 100 = fully opaque (default). 0 = invisible.' ],
				'rotation'      => [ 'type' => 'number', 'description' => 'Rotate overlay degrees 0–360 clockwise around its box center. 0 = upright.' ],
				'shadow'        => [ 'type' => 'integer', 'description' => 'Drop-shadow strength 0–100 under the overlay. 0 = none.' ],
				'shadow_angle'  => [ 'type' => 'number', 'description' => 'Shadow direction degrees 0–360. Default 135.' ],
				'shadow_blur'   => [ 'type' => 'integer', 'description' => 'Shadow blur px 0–40. Default 8.' ],
				'shadow_offset' => [ 'type' => 'integer', 'description' => 'Shadow displacement px along angle 0–80. Default 6.' ],
				'mode'     => [ 'type' => 'string', 'description' => 'relative (% of host image) or fixed (px) for left/top.' ],
				'left'     => [ 'type' => 'number', 'description' => 'X of the shape on the host image.' ],
				'top'      => [ 'type' => 'number', 'description' => 'Y of the shape on the host image.' ],
				'float_pos'   => [ 'type' => 'boolean', 'description' => 'Random px offset on each render within float_x/y ranges.' ],
				'float_x_min' => [ 'type' => 'integer', 'description' => 'Min X jitter px (−500…500).' ],
				'float_x_max' => [ 'type' => 'integer', 'description' => 'Max X jitter px.' ],
				'float_y_min' => [ 'type' => 'integer', 'description' => 'Min Y jitter px.' ],
				'float_y_max' => [ 'type' => 'integer', 'description' => 'Max Y jitter px.' ],
				'h_align'  => [ 'type' => 'string', 'description' => 'Horizontal align inside zone: left|center|right (from Smart Layout item_style).' ],
				'v_align'  => [ 'type' => 'string', 'description' => 'Vertical align inside zone: top|middle|bottom (from Smart Layout item_style).' ],
			],
		];
		return [
			'caption_images' => [
				'type'        => 'array',
				'description' => 'Image overlays (max 8). Non-empty = these items (Settings ignored). Each: url or media_id. With layout_preset + role: omitted fields take the preset zone; sent fields override. [] = none. Omit key = Settings.',
				'items'       => $item,
			],
		];
	}

	/**
	 * @param mixed $value
	 */
	private static function is_list( $value ): bool {
		if ( ! is_array( $value ) || $value === [] ) {
			return false;
		}
		return array_keys( $value ) === range( 0, count( $value ) - 1 );
	}

	private static function int_in( int $n, int $min, int $max ): int {
		if ( $n < $min ) {
			return $min;
		}
		if ( $n > $max ) {
			return $max;
		}
		return $n;
	}

	private static function float_in( float $n, float $min, float $max ): float {
		if ( $n < $min ) {
			return $min;
		}
		if ( $n > $max ) {
			return $max;
		}
		return $n;
	}
}
