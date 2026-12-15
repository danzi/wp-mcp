<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Domain\Pipeline;

final class CaptionConfig {

	/**
	 * @return array<string, mixed>
	 */
	public const MAX_ITEMS = 8;

	public static function defaults(): array {
		return [
			'caption'              => false,
			'caption_items'        => [],
			'caption_text'         => '',
			'caption_font'         => 'sans',
			'caption_font_custom'  => '',
			'caption_bold'         => false,
			'caption_italic'       => false,
			'caption_underline'    => false,
			'caption_size'         => 28,
			'caption_color'        => '#ffffff',
			'caption_color_alt'    => '',
			'caption_stroke'       => 0,
			'caption_stroke_color' => '#000000',
			'caption_stroke_opacity' => 100,
			'caption_stroke_alt'   => '',
			'caption_stroke_color_alt' => '',
			'caption_stroke_opacity_alt' => '',
			'caption_bg'           => false,
			'caption_bg_color'     => '#000000',
			'caption_bg_color_alt' => '',
			'caption_bg_opacity'   => 55,
			'caption_bg_padding'   => 8,
			'caption_bg_radius'    => 4,
			'caption_bg_rotation' => 0.0,
			'caption_opacity'      => 100,
			'caption_shadow'       => 0,
			'caption_shadow_angle' => 135.0,
			'caption_shadow_blur'  => 0,
			'caption_shadow_offset'=> 4,
			'caption_shadow_alt'   => '',
			'caption_shadow_angle_alt' => '',
			'caption_shadow_blur_alt'  => '',
			'caption_shadow_offset_alt'=> '',
			'caption_rotation'     => 0.0,
			'caption_mode'         => 'relative',
			'caption_left'         => 4.0,
			'caption_top'          => 4.0,
			'caption_float_pos'    => false,
			'caption_float_x_min'  => -8,
			'caption_float_x_max'  => 8,
			'caption_float_y_min'  => -8,
			'caption_float_y_max'  => 8,
			'caption_h_align'       => 'left',
			'caption_v_align'       => 'top',
			'caption_letter_spacing'=> 0,
			'caption_line_height'   => 1.25,
			'caption_text_overflow' => 'wrap',
			'caption_size_to_content'=> false,
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function item_defaults(): array {
		return [
			'text'          => '',
			'role'          => '', // Smart Layout: empty = free item; non-empty binds to preset zone
			'font'          => 'sans',
			'font_custom'   => '',
			'bold'          => false,
			'italic'        => false,
			'underline'     => false,
			'size'          => 28,
			'color'         => '#ffffff',
			'color_alt'     => '',      // adaptive pair: used only if adaptive_color on + primary weak
			'stroke'        => 0,
			'stroke_color'  => '#000000',
			'stroke_opacity'=> 100,     // outline opacity 0–100 (independent of fill opacity)
			'stroke_alt'    => '',      // adaptive pair for outline width
			'stroke_color_alt' => '',   // adaptive pair for outline color
			'stroke_opacity_alt' => '', // adaptive pair for outline opacity
			'bg'            => false,
			'bg_color'      => '#000000',
			'bg_color_alt'  => '',
			'bg_opacity'    => 55,
			'bg_padding'    => 8,
			'bg_radius'     => 4,
			'bg_rotation'  => 0.0,
			'opacity'       => 100,
			'shadow'        => 0,
			'shadow_angle'  => 135.0,
			'shadow_blur'   => 0,
			'shadow_offset' => 4,
			'shadow_alt'    => '',      // adaptive pair for shadow strength
			'shadow_angle_alt'  => '',
			'shadow_blur_alt'   => '',
			'shadow_offset_alt' => '',
			'rotation'      => 0.0,
			'apply_rot_overlay' => false,
			'mode'          => 'relative',
			'left'          => 4.0,
			'top'           => 4.0,
			// Random position jitter in px (applied at render when float_pos is on)
			'float_pos'     => false,
			'float_x_min'   => -8,
			'float_x_max'   => 8,
			'float_y_min'   => -8,
			'float_y_max'   => 8,
			// Alignment inside zone / box
			'h_align'       => 'left',   // left | center | right
			'v_align'       => 'top',    // top | middle | bottom
			// Typography
			'letter_spacing'=> 0,        // px tracking
			'line_height'   => 1.25,     // multiplier of font size
			// Smart Layout overflow
			'box_w'         => null,
			'box_h'         => null,
			'max_chars'     => 0,
			'max_lines'     => 0,
			'text_direction'=> 'horizontal',
			'text_overflow' => 'wrap',   // wrap | expand
			'size_to_content' => false,  // true = box hugs text; false = use zone box
			'adaptive_color'=> false,  // sample zone; may switch to color_alt / soft bg
		];
	}

	/**
	 * Normalize request to arrays only.
	 * - ONLY controls: captions[] / caption_items[] (boolean caption for explicit off).
	 * - All legacy flat keys (caption_text, caption_color, caption_size, …) are STRIPPED.
	 *   No conversion. MCP / REST must send captions[] arrays.
	 * - Schema fillers (null / "") on caption boolean are dropped so omit = Settings works.
	 * - Empty captions[] is kept (means OFF for this request).
	 *
	 * @param array<string, mixed> $input
	 * @return array<string, mixed>
	 */
	public static function drop_schema_fillers( array $input ): array {
		foreach ( self::field_map() as $full => $_short ) {
			unset( $input[ $full ] );
		}
		foreach (
			[
				'caption_bg',
				'caption_bold',
				'caption_italic',
				'caption_underline',
				'caption_bg_color',
				'caption_bg_opacity',
				'caption_bg_padding',
				'caption_bg_radius',
				'caption_bg_rotation',
				'caption_opacity',
				'caption_shadow',
				'caption_shadow_angle',
				'caption_shadow_blur',
				'caption_shadow_offset',
				'caption_rotation',
			] as $key
		) {
			unset( $input[ $key ] );
		}

		if ( array_key_exists( 'caption', $input ) && ( $input['caption'] === null || $input['caption'] === '' ) ) {
			unset( $input['caption'] );
		}

		return $input;
	}

	/**
	 * Only captions[] / caption_items[] as arrays of objects:
	 * - non-empty → these items ON
	 * - []        → OFF
	 * - omit      → Settings
	 * Non-array values ignored. No caption_text, no string lists, no nested caption object.
	 *
	 * @param array<string, mixed> $input
	 * @return array<string, mixed>
	 */
	public static function from_input( array $input ): array {
		$out = [];

		$list = null;
		if ( array_key_exists( 'captions', $input ) && is_array( $input['captions'] ) ) {
			$list = $input['captions'];
		} elseif ( array_key_exists( 'caption_items', $input ) && is_array( $input['caption_items'] ) ) {
			$list = $input['caption_items'];
		}

		if ( $list !== null ) {
			if ( $list === [] ) {
				$out['caption']       = false;
				$out['caption_items'] = [];
			} else {
				$out['caption_items'] = $list;
				$out['caption']       = true;
			}
		}

		return $out;
	}

	/**
	 * Merge request overlay onto Settings/pipeline $base.
	 *
	 * Contract (arrays only):
	 * - captions / caption_items present and non-empty → those items only (Settings list ignored).
	 *   Each item = hard item_defaults + fields sent from outside (request wins). Settings styles
	 *   are NOT mixed in — external payload fully defines the overlay when the key is present.
	 * - captions / caption_items present and [] or false → OFF (no text; Settings ignored)
	 * - key omitted → Settings / pipeline base
	 *
	 * @param array<string, mixed> $base
	 * @param array<string, mixed> $overlay
	 * @return array<string, mixed>
	 */
	public static function merge( array $base, array $overlay ): array {
		$out = array_merge( self::defaults(), $base );

		$has_list_key = array_key_exists( 'caption_items', $overlay ) || array_key_exists( 'captions', $overlay );
		// caption:false without a list key is also explicit OFF.
		$explicit_off = array_key_exists( 'caption', $overlay )
			&& ! is_array( $overlay['caption'] )
			&& $overlay['caption'] !== null
			&& $overlay['caption'] !== ''
			&& ! RequestFlags::as_bool( $overlay['caption'] )
			&& ! $has_list_key;

		if ( $has_list_key || $explicit_off ) {
			$raw = [];
			if ( $has_list_key ) {
				if ( array_key_exists( 'caption_items', $overlay ) && is_array( $overlay['caption_items'] ) ) {
					$raw = $overlay['caption_items'];
				} elseif ( array_key_exists( 'captions', $overlay ) && is_array( $overlay['captions'] ) ) {
					$raw = $overlay['captions'];
				} elseif ( array_key_exists( 'captions', $overlay ) && ( $overlay['captions'] === false || $overlay['captions'] === null ) ) {
					$raw = [];
				} elseif ( array_key_exists( 'caption_items', $overlay ) && ( $overlay['caption_items'] === false || $overlay['caption_items'] === null ) ) {
					$raw = [];
				}
			}
			// Request list wins completely — wipe Settings items; style = defaults + request fields only.
			$out['caption_items'] = [];
			$out['caption_text']  = '';
			$out['caption']       = false;
			if ( $raw !== [] ) {
				$items = self::sanitize_items( $raw );
				$out['caption_items'] = $items;
				$out['caption']       = $items !== [];
				if ( $items !== [] ) {
					$out = array_merge( $out, self::item_to_flat( $items[0] ) );
				}
			}
		} else {
			// Omit → keep Settings / pipeline.
			$out = self::sanitize( $out, $out );
		}

		// Only text-caption keys — never leak caption_image_* / unify / strip from $base.
		// PrepareMedia array_merge($caption, $images) must not let the other side stomp these.
		$keys = array_merge( [ 'caption', 'caption_items' ], array_keys( self::field_map() ) );
		$slim = [];
		foreach ( $keys as $k ) {
			if ( array_key_exists( $k, $out ) ) {
				$slim[ $k ] = $out[ $k ];
			}
		}
		return $slim;
	}

	/**
	 * Merge each request item onto Settings style so omitted fields keep pipeline values.
	 * Request keys win; missing keys take Settings (not hard-coded item_defaults alone).
	 *
	 * @param list<array<string, mixed>|string> $items
	 * @param array<string, mixed>                $base Settings / pipeline block.
	 * @return list<array<string, mixed>>
	 */
	public static function merge_items_with_settings_style( array $items, array $base ): array {
		$style = self::item_defaults();
		if ( isset( $base['caption_items'] ) && is_array( $base['caption_items'] ) && $base['caption_items'] !== [] ) {
			$first = $base['caption_items'][0];
			if ( is_array( $first ) ) {
				$style = array_merge( $style, $first );
			}
		} else {
			$style = array_merge( $style, self::flat_to_item( $base ) );
		}
		// Never copy Settings text onto a request that only set style-less text elsewhere.
		unset( $style['text'] );
		$out = [];
		foreach ( $items as $row ) {
			if ( is_string( $row ) ) {
				$row = [ 'text' => $row ];
			}
			if ( ! is_array( $row ) ) {
				continue;
			}
			if ( ! isset( $row['text'] ) || trim( (string) $row['text'] ) === '' ) {
				foreach ( [ 'content', 'label', 'caption', 'value', 'string' ] as $alias ) {
					if ( isset( $row[ $alias ] ) && trim( (string) $row[ $alias ] ) !== '' ) {
						$row['text'] = $row[ $alias ];
						break;
					}
				}
			}
			// Only keys present on the request override Settings style.
			$merged = $style;
			foreach ( self::field_map() as $full => $short ) {
				if ( array_key_exists( $short, $row ) ) {
					$merged[ $short ] = $row[ $short ];
				} elseif ( array_key_exists( $full, $row ) ) {
					$merged[ $short ] = $row[ $full ];
				}
			}
			if ( array_key_exists( 'text', $row ) ) {
				$merged['text'] = $row['text'];
			}
			$item = self::sanitize_item( $merged );
			if ( trim( (string) $item['text'] ) === '' ) {
				continue;
			}
			$out[] = $item;
			if ( count( $out ) >= self::MAX_ITEMS ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * @param array<string, mixed> $input
	 * @param array<string, mixed> $current
	 * @return array<string, mixed>
	 */
	public static function sanitize( array $input, array $current ): array {
		$out = self::sanitize_flat( $input, $current );
		$flag_in = array_key_exists( 'caption', $input )
			&& ! is_array( $input['caption'] )
			&& $input['caption'] !== null
			&& $input['caption'] !== '';
		if ( $flag_in ) {
			$out['caption'] = RequestFlags::as_bool( $input['caption'] );
		}
		// Explicit off → flag only. Keep caption_items so Settings can re-enable without data loss.
		if ( $flag_in && empty( $out['caption'] ) ) {
			$out['caption'] = false;
			// Do not return early — still accept/save caption_items from this request.
		}
		$raw_items = null;
		$list_in   = false;
		if ( array_key_exists( 'caption_items', $input ) && is_array( $input['caption_items'] ) ) {
			$raw_items = $input['caption_items'];
			$list_in   = true;
		} elseif ( array_key_exists( 'captions', $input ) && is_array( $input['captions'] ) ) {
			$raw_items = $input['captions'];
			$list_in   = true;
		} elseif ( isset( $current['caption_items'] ) && is_array( $current['caption_items'] ) && $current['caption_items'] !== [] ) {
			$raw_items = $current['caption_items'];
		}
		if ( $raw_items === null ) {
			// Only resurrect a single legacy flat item when the caller did not send
			// caption_items at all (old clients). Never invent items when the list
			// was explicitly empty — that caused "ghost" overlays in Settings.
			$legacy    = self::flat_to_item( $out );
			$raw_items = trim( (string) $legacy['text'] ) !== '' ? [ $legacy ] : [];
		}
		if ( array_key_exists( 'caption_text', $input ) && ! self::is_blank( $input['caption_text'] ) && $raw_items !== [] ) {
			$raw_items[0]['text'] = $input['caption_text'];
		} elseif ( array_key_exists( 'caption_text', $input ) && ! self::is_blank( $input['caption_text'] ) && $raw_items === [] ) {
			$first         = self::flat_to_item( $out );
			$first['text'] = $input['caption_text'];
			$raw_items     = [ $first ];
		}
		$out['caption_items'] = self::sanitize_items( $raw_items );
		if ( $list_in && $out['caption_items'] === [] && ! $flag_in ) {
			$out['caption'] = false;
		}
		if ( $out['caption_items'] !== [] ) {
			$out = array_merge( $out, self::item_to_flat( $out['caption_items'][0] ) );
		} else {
			// Explicit empty list (or cleared caption): drop legacy flat caption_* fields
			// so the next load cannot rebuild a phantom item from leftover caption_text.
			$out = self::clear_flat_caption_fields( $out );
		}
		return $out;
	}

	/**
	 * @param array<string, mixed> $input
	 * @param array<string, mixed> $current
	 * @return array<string, mixed>
	 */
	private static function sanitize_flat( array $input, array $current ): array {
		$out = array_merge( self::defaults(), $current );
		if ( array_key_exists( 'caption', $input ) && ! is_array( $input['caption'] ) && $input['caption'] !== null && $input['caption'] !== '' ) {
			$out['caption'] = RequestFlags::as_bool( $input['caption'] );
		}
		if ( array_key_exists( 'caption_text', $input ) && ! self::is_blank( $input['caption_text'] ) ) {
			$out['caption_text'] = self::text( $input['caption_text'] );
		}
		if ( array_key_exists( 'caption_font', $input ) ) {
			$out['caption_font'] = self::font( $input['caption_font'] );
		}
		if ( array_key_exists( 'caption_font_custom', $input ) ) {
			$out['caption_font_custom'] = self::custom_file( $input['caption_font_custom'] );
		}
		if ( array_key_exists( 'caption_bold', $input ) ) {
			$out['caption_bold'] = RequestFlags::as_bool( $input['caption_bold'] );
		}
		if ( array_key_exists( 'caption_italic', $input ) ) {
			$out['caption_italic'] = RequestFlags::as_bool( $input['caption_italic'] );
		}
		if ( array_key_exists( 'caption_underline', $input ) ) {
			$out['caption_underline'] = RequestFlags::as_bool( $input['caption_underline'] );
		}
		if ( array_key_exists( 'caption_size', $input ) ) {
			$out['caption_size'] = self::int_in( (int) $input['caption_size'], 8, 400 );
		}
		if ( array_key_exists( 'caption_color', $input ) ) {
			$out['caption_color'] = self::hex( $input['caption_color'], '#ffffff' );
		}
		if ( array_key_exists( 'caption_stroke', $input ) ) {
			$out['caption_stroke'] = self::int_in( (int) $input['caption_stroke'], 0, 60 );
		}
		if ( array_key_exists( 'caption_stroke_color', $input ) ) {
			$out['caption_stroke_color'] = self::hex( $input['caption_stroke_color'], '#000000' );
		}
		if ( array_key_exists( 'caption_stroke_opacity', $input ) ) {
			$out['caption_stroke_opacity'] = self::int_in( (int) $input['caption_stroke_opacity'], 0, 100 );
		}
		if ( array_key_exists( 'caption_stroke_alt', $input ) ) {
			$v = $input['caption_stroke_alt'];
			$out['caption_stroke_alt'] = ( $v === '' || $v === null ) ? '' : self::int_in( (int) $v, 0, 60 );
		}
		if ( array_key_exists( 'caption_stroke_color_alt', $input ) ) {
			$v = trim( (string) $input['caption_stroke_color_alt'] );
			$out['caption_stroke_color_alt'] = $v === '' ? '' : self::hex( $v, '#000000' );
		}
		if ( array_key_exists( 'caption_stroke_opacity_alt', $input ) ) {
			$v = $input['caption_stroke_opacity_alt'];
			$out['caption_stroke_opacity_alt'] = ( $v === '' || $v === null ) ? '' : self::int_in( (int) $v, 0, 100 );
		}
		if ( array_key_exists( 'caption_bg', $input ) ) {
			$out['caption_bg'] = RequestFlags::as_bool( $input['caption_bg'] );
		}
		if ( array_key_exists( 'caption_bg_color', $input ) ) {
			$out['caption_bg_color'] = self::hex( $input['caption_bg_color'], '#000000' );
		}
		if ( array_key_exists( 'caption_bg_opacity', $input ) ) {
			$out['caption_bg_opacity'] = self::int_in( (int) $input['caption_bg_opacity'], 0, 100 );
		}
		if ( array_key_exists( 'caption_bg_padding', $input ) ) {
			$out['caption_bg_padding'] = self::int_in( (int) $input['caption_bg_padding'], 0, 80 );
		}
		if ( array_key_exists( 'caption_bg_radius', $input ) ) {
			$out['caption_bg_radius'] = self::int_in( (int) $input['caption_bg_radius'], 0, 80 );
		}
		if ( array_key_exists( 'caption_bg_rotation', $input ) ) {
			$out['caption_bg_rotation'] = self::angle( (float) $input['caption_bg_rotation'] );
		}
		if ( array_key_exists( 'caption_opacity', $input ) ) {
			$out['caption_opacity'] = self::int_in( (int) $input['caption_opacity'], 0, 100 );
		}
		if ( array_key_exists( 'caption_shadow', $input ) ) {
			$out['caption_shadow'] = self::int_in( (int) $input['caption_shadow'], 0, 100 );
		}
		if ( array_key_exists( 'caption_shadow_angle', $input ) ) {
			$out['caption_shadow_angle'] = self::angle( (float) $input['caption_shadow_angle'] );
		}
		if ( array_key_exists( 'caption_shadow_blur', $input ) ) {
			$out['caption_shadow_blur'] = self::int_in( (int) $input['caption_shadow_blur'], 0, 50 );
		}
		if ( array_key_exists( 'caption_shadow_offset', $input ) ) {
			$out['caption_shadow_offset'] = self::int_in( (int) $input['caption_shadow_offset'], 0, 80 );
		}
		if ( array_key_exists( 'caption_shadow_alt', $input ) ) {
			$v = $input['caption_shadow_alt'];
			$out['caption_shadow_alt'] = ( $v === '' || $v === null ) ? '' : self::int_in( (int) $v, 0, 100 );
		}
		if ( array_key_exists( 'caption_shadow_angle_alt', $input ) ) {
			$v = $input['caption_shadow_angle_alt'];
			$out['caption_shadow_angle_alt'] = ( $v === '' || $v === null ) ? '' : self::angle( (float) $v );
		}
		if ( array_key_exists( 'caption_shadow_blur_alt', $input ) ) {
			$v = $input['caption_shadow_blur_alt'];
			$out['caption_shadow_blur_alt'] = ( $v === '' || $v === null ) ? '' : self::int_in( (int) $v, 0, 50 );
		}
		if ( array_key_exists( 'caption_shadow_offset_alt', $input ) ) {
			$v = $input['caption_shadow_offset_alt'];
			$out['caption_shadow_offset_alt'] = ( $v === '' || $v === null ) ? '' : self::int_in( (int) $v, 0, 80 );
		}
		if ( array_key_exists( 'caption_rotation', $input ) ) {
			$out['caption_rotation'] = self::angle( (float) $input['caption_rotation'] );
		}
		if ( array_key_exists( 'caption_mode', $input ) ) {
			$mode = sanitize_key( (string) $input['caption_mode'] );
			$out['caption_mode'] = $mode === 'fixed' ? 'fixed' : 'relative';
		}
		if ( array_key_exists( 'caption_left', $input ) ) {
			$out['caption_left'] = (float) $input['caption_left'];
		}
		if ( array_key_exists( 'caption_top', $input ) ) {
			$out['caption_top'] = (float) $input['caption_top'];
		}
		$max = $out['caption_mode'] === 'fixed' ? 8000.0 : 100.0;
		$out['caption_left'] = self::float_in( (float) $out['caption_left'], 0.0, $max );
		$out['caption_top']  = self::float_in( (float) $out['caption_top'], 0.0, $max );
		if ( array_key_exists( 'caption_float_pos', $input ) ) {
			$out['caption_float_pos'] = RequestFlags::as_bool( $input['caption_float_pos'] );
		}
		if ( array_key_exists( 'caption_float_x_min', $input ) ) {
			$out['caption_float_x_min'] = self::int_in( (int) $input['caption_float_x_min'], -500, 500 );
		}
		if ( array_key_exists( 'caption_float_x_max', $input ) ) {
			$out['caption_float_x_max'] = self::int_in( (int) $input['caption_float_x_max'], -500, 500 );
		}
		if ( array_key_exists( 'caption_float_y_min', $input ) ) {
			$out['caption_float_y_min'] = self::int_in( (int) $input['caption_float_y_min'], -500, 500 );
		}
		if ( array_key_exists( 'caption_float_y_max', $input ) ) {
			$out['caption_float_y_max'] = self::int_in( (int) $input['caption_float_y_max'], -500, 500 );
		}
		if ( array_key_exists( 'caption_h_align', $input ) ) {
			$ha = sanitize_key( (string) $input['caption_h_align'] );
			$out['caption_h_align'] = in_array( $ha, [ 'left', 'center', 'right', 'start', 'end' ], true )
				? ( $ha === 'start' ? 'left' : ( $ha === 'end' ? 'right' : $ha ) )
				: 'left';
		}
		if ( array_key_exists( 'caption_v_align', $input ) ) {
			$va = sanitize_key( (string) $input['caption_v_align'] );
			$out['caption_v_align'] = in_array( $va, [ 'top', 'middle', 'bottom', 'center' ], true )
				? ( $va === 'center' ? 'middle' : $va )
				: 'top';
		}
		if ( array_key_exists( 'caption_letter_spacing', $input ) ) {
			$out['caption_letter_spacing'] = self::int_in( (int) $input['caption_letter_spacing'], -20, 100 );
		}
		if ( array_key_exists( 'caption_line_height', $input ) ) {
			$out['caption_line_height'] = self::float_in( (float) $input['caption_line_height'], 0.8, 3.0 );
		}
		if ( array_key_exists( 'caption_text_overflow', $input ) ) {
			$ov = sanitize_key( (string) $input['caption_text_overflow'] );
			$out['caption_text_overflow'] = $ov === 'expand' ? 'expand' : 'wrap';
		}
		if ( array_key_exists( 'caption_size_to_content', $input ) ) {
			$out['caption_size_to_content'] = RequestFlags::as_bool( $input['caption_size_to_content'] );
		}
		return $out;
	}

	/**
	 * @param array<int, mixed> $raw
	 * @return list<array<string, mixed>>
	 */
	/**
	 * Remove flat caption_* keys (legacy single-item shape) from a pipeline block.
	 * Keeps caption / caption_items / adaptive flags structure intact.
	 *
	 * @param array<string, mixed> $out
	 * @return array<string, mixed>
	 */
	private static function clear_flat_caption_fields( array $out ): array {
		foreach ( array_keys( self::field_map() ) as $flat ) {
			unset( $out[ $flat ] );
		}
		// Also clear common flat keys not always in field_map aliases.
		foreach ( [
			'caption_text',
			'caption_font',
			'caption_font_custom',
			'caption_bold',
			'caption_italic',
			'caption_underline',
			'caption_size',
			'caption_color',
			'caption_color_alt',
			'caption_stroke',
			'caption_stroke_color',
			'caption_stroke_opacity',
			'caption_stroke_alt',
			'caption_stroke_color_alt',
			'caption_stroke_opacity_alt',
			'caption_bg',
			'caption_bg_color',
			'caption_bg_color_alt',
			'caption_bg_opacity',
			'caption_bg_padding',
			'caption_bg_radius',
			'caption_bg_rotation',
			'caption_opacity',
			'caption_shadow',
			'caption_shadow_angle',
			'caption_shadow_blur',
			'caption_shadow_offset',
			'caption_shadow_alt',
			'caption_shadow_angle_alt',
			'caption_shadow_blur_alt',
			'caption_shadow_offset_alt',
			'caption_rotation',
			'caption_mode',
			'caption_left',
			'caption_top',
			'caption_h_align',
			'caption_v_align',
			'caption_letter_spacing',
			'caption_line_height',
			'caption_text_overflow',
			'caption_size_to_content',
			'caption_box_w',
			'caption_box_h',
			'caption_max_lines',
			'caption_max_chars',
			'caption_adaptive',
			'caption_adaptive_color',
		] as $k ) {
			unset( $out[ $k ] );
		}
		return $out;
	}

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
			$text = trim( (string) ( $item['text'] ?? '' ) );
			$role = trim( (string) ( $item['role'] ?? '' ) );
			// Keep role-only placeholders (layout zones); drop fully empty rows.
			if ( $text === '' && $role === '' ) {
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
		$flat = self::sanitize_flat( self::item_to_flat( array_merge( self::item_defaults(), $input ) ), self::item_to_flat( self::item_defaults() ) );
		$item = self::flat_to_item( $flat );
		// Keys the caller actually sent (before defaults). Layout merge uses this so
		// omitted style keeps the Smart Layout zone / channel defaults instead of
		// wiping them with item_defaults.
		$provided = [];
		foreach ( array_keys( $input ) as $k ) {
			$k = (string) $k;
			if ( $k === '' || $k[0] === '_' ) {
				continue;
			}
			$provided[ $k ] = true;
		}
		$item['_provided'] = $provided;
		// Smart Layout role mark (not part of legacy flat map).
		$role = '';
		if ( isset( $input['role'] ) ) {
			$role = strtolower( trim( (string) $input['role'] ) );
			$role = preg_replace( '/[^a-z0-9_\-]/', '', $role ) ?? '';
		}
		$item['role'] = $role;
		// Overflow / zone box (Part 4) — kept outside legacy flat map.
		if ( array_key_exists( 'box_w', $input ) && $input['box_w'] !== null && $input['box_w'] !== '' ) {
			$item['box_w'] = (float) $input['box_w'];
		}
		if ( array_key_exists( 'box_h', $input ) && $input['box_h'] !== null && $input['box_h'] !== '' ) {
			$item['box_h'] = (float) $input['box_h'];
		}
		if ( isset( $input['max_chars'] ) ) {
			$item['max_chars'] = max( 0, (int) $input['max_chars'] );
		}
		if ( isset( $input['max_lines'] ) ) {
			$item['max_lines'] = max( 0, (int) $input['max_lines'] );
		}
		if ( isset( $input['h_align'] ) ) {
			$ha = sanitize_key( (string) $input['h_align'] );
			$item['h_align'] = in_array( $ha, [ 'left', 'center', 'right', 'start', 'end' ], true )
				? ( $ha === 'start' ? 'left' : ( $ha === 'end' ? 'right' : $ha ) )
				: 'left';
		}
		if ( isset( $input['v_align'] ) ) {
			$va = sanitize_key( (string) $input['v_align'] );
			$item['v_align'] = in_array( $va, [ 'top', 'middle', 'bottom', 'center' ], true )
				? ( $va === 'center' ? 'middle' : $va )
				: 'top';
		}
		if ( isset( $input['letter_spacing'] ) ) {
			$item['letter_spacing'] = max( -20, min( 100, (int) $input['letter_spacing'] ) );
		}
		if ( isset( $input['line_height'] ) ) {
			$item['line_height'] = max( 0.8, min( 3.0, (float) $input['line_height'] ) );
		}
		if ( isset( $input['text_overflow'] ) ) {
			$ov = sanitize_key( (string) $input['text_overflow'] );
			$item['text_overflow'] = $ov === 'expand' ? 'expand' : 'wrap';
		}
		if ( array_key_exists( 'size_to_content', $input ) ) {
			$item['size_to_content'] = RequestFlags::as_bool( $input['size_to_content'] );
		}
		if ( array_key_exists( 'adaptive_color', $input ) ) {
			$item['adaptive_color'] = RequestFlags::as_bool( $input['adaptive_color'] );
		}
		if ( array_key_exists( 'color_alt', $input ) ) {
			$v = trim( (string) $input['color_alt'] );
			$item['color_alt'] = ( $v === '' || $v === '#' ) ? '' : self::hex( $v, '#ffffff' );
			if ( $item['color_alt'] !== '' && $v === '' ) {
				$item['color_alt'] = '';
			}
			if ( $v === '' ) {
				$item['color_alt'] = '';
			}
		}
		if ( array_key_exists( 'bg_color_alt', $input ) ) {
			$v = trim( (string) $input['bg_color_alt'] );
			$item['bg_color_alt'] = $v === '' ? '' : self::hex( $v, '#000000' );
			if ( $v === '' ) {
				$item['bg_color_alt'] = '';
			}
		}
		if ( array_key_exists( 'stroke', $input ) ) {
			$item['stroke'] = max( 0, min( 60, (int) $input['stroke'] ) );
		}
		if ( array_key_exists( 'stroke_alt', $input ) ) {
			$v = $input['stroke_alt'];
			$item['stroke_alt'] = ( $v === '' || $v === null ) ? '' : max( 0, min( 60, (int) $v ) );
		}
		if ( array_key_exists( 'stroke_opacity', $input ) ) {
			$item['stroke_opacity'] = self::int_in( (int) $input['stroke_opacity'], 0, 100 );
		}
		if ( array_key_exists( 'stroke_color_alt', $input ) ) {
			$v = trim( (string) $input['stroke_color_alt'] );
			$item['stroke_color_alt'] = $v === '' ? '' : self::hex( $v, '#000000' );
		}
		if ( array_key_exists( 'stroke_opacity_alt', $input ) ) {
			$v = $input['stroke_opacity_alt'];
			$item['stroke_opacity_alt'] = ( $v === '' || $v === null ) ? '' : self::int_in( (int) $v, 0, 100 );
		}
		if ( array_key_exists( 'shadow_alt', $input ) ) {
			$v = $input['shadow_alt'];
			$item['shadow_alt'] = ( $v === '' || $v === null ) ? '' : max( 0, min( 100, (int) $v ) );
		}
		if ( array_key_exists( 'shadow_angle_alt', $input ) ) {
			$v = $input['shadow_angle_alt'];
			$item['shadow_angle_alt'] = ( $v === '' || $v === null ) ? '' : self::angle( (float) $v );
		}
		if ( array_key_exists( 'shadow_blur_alt', $input ) ) {
			$v = $input['shadow_blur_alt'];
			$item['shadow_blur_alt'] = ( $v === '' || $v === null ) ? '' : max( 0, min( 50, (int) $v ) );
		}
		if ( array_key_exists( 'shadow_offset_alt', $input ) ) {
			$v = $input['shadow_offset_alt'];
			$item['shadow_offset_alt'] = ( $v === '' || $v === null ) ? '' : max( 0, min( 80, (int) $v ) );
		}
		if ( isset( $input['text_direction'] ) ) {
			$dir = sanitize_key( (string) $input['text_direction'] );
			$item['text_direction'] = $dir === 'vertical' ? 'vertical' : 'horizontal';
		}
		if ( array_key_exists( 'apply_rot_overlay', $input ) ) {
			$item['apply_rot_overlay'] = RequestFlags::as_bool( $input['apply_rot_overlay'] );
		}
		if ( isset( $input['shadow_offset'] ) ) {
			$item['shadow_offset'] = max( 0, min( 80, (int) $input['shadow_offset'] ) );
		}
		if ( ! empty( $input['adaptive'] ) ) {
			$item['adaptive'] = true;
		}
		return $item;
	}

	/**
	 * @param array<string, mixed> $item
	 * @return array<string, mixed>
	 */
	public static function item_to_flat( array $item ): array {
		$item = array_merge( self::item_defaults(), $item );
		$out  = [];
		foreach ( self::field_map() as $full => $short ) {
			$out[ $full ] = $item[ $short ];
		}
		return $out;
	}

	/**
	 * @param array<string, mixed> $flat
	 * @return array<string, mixed>
	 */
	public static function flat_to_item( array $flat ): array {
		$out = self::item_defaults();
		foreach ( self::field_map() as $full => $short ) {
			if ( array_key_exists( $full, $flat ) ) {
				$out[ $short ] = $flat[ $full ];
			} elseif ( array_key_exists( $short, $flat ) ) {
				$out[ $short ] = $flat[ $short ];
			}
		}
		return $out;
	}

	/**
	 * @param array<string, mixed> $opts
	 * @return list<array<string, mixed>>
	 */
	public static function draw_items( array $opts ): array {
		if ( empty( $opts['caption'] ) ) {
			return [];
		}
		// Arrays only: caption_items is the sole source after merge.
		if ( isset( $opts['caption_items'] ) && is_array( $opts['caption_items'] ) ) {
			return $opts['caption_items'] === [] ? [] : self::sanitize_items( $opts['caption_items'] );
		}
		// Fallback for stored Settings that only have flat fields (pre-array installs).
		$one = self::flat_to_item( $opts );
		return trim( (string) $one['text'] ) !== '' ? [ self::sanitize_item( $one ) ] : [];
	}

	/**
	 * MCP / REST properties for generate, save, upload, apply-library.
	 *
	 * @return array<string, mixed>
	 */
	public static function ability_properties(): array {
		$item = [
			'type'                 => 'object',
			'additionalProperties' => true,
			'properties'           => [
				'text'            => [ 'type' => 'string', 'description' => 'Overlay string (required for the item to draw).' ],
				'role'            => [ 'type' => 'string', 'description' => 'Smart Layout role (title, subtitle, cta, …). With layout_preset: zone supplies geometry+style for keys you OMIT; keys you SEND override the zone. Content = text only is the usual MCP pattern.' ],
				'font'            => [ 'type' => 'string', 'description' => 'sans | serif | mono | dejavu-sans | liberation-serif | noto-sans | … | custom.' ],
				'font_custom'     => [ 'type' => 'string', 'description' => '.ttf/.otf filename in uploads/easy-mcp-image-studio/fonts/.' ],
				'bold'            => [ 'type' => 'boolean' ],
				'italic'          => [ 'type' => 'boolean' ],
				'underline'       => [ 'type' => 'boolean' ],
				'size'            => [ 'type' => 'integer', 'description' => 'Font size px 8–400.' ],
				'color'           => [ 'type' => 'string', 'description' => 'Primary fill hex.' ],
				'color_alt'       => [ 'type' => 'string', 'description' => 'Alternate fill hex (adaptive_color only; applied when primary has weak contrast on the zone).' ],
				'adaptive_color'  => [ 'type' => 'boolean', 'description' => 'Sample pixels under this text zone. May switch to color_alt / stroke_*_alt / shadow_*_alt. If contrast is still weak: uses soft bg (≤20%) OR stroke (authored stroke>0) — not both. Algorithm may keep primary if already readable.' ],
				'stroke'          => [ 'type' => 'integer', 'description' => 'Outline width in design-ref px (0–60, 0 = none). Scaled with image like font size.' ],
				'stroke_color'    => [ 'type' => 'string' ],
				'stroke_opacity'  => [ 'type' => 'integer', 'description' => 'Outline opacity 0–100 (independent of fill opacity). Default 100.' ],
				'stroke_alt'      => [ 'type' => 'integer', 'description' => 'Alternate outline px when adaptive_color switches to alt pair. Empty/omit = keep primary stroke.' ],
				'stroke_color_alt'=> [ 'type' => 'string', 'description' => 'Alternate outline color when adaptive_color switches to alt pair.' ],
				'stroke_opacity_alt'=> [ 'type' => 'integer', 'description' => 'Alternate outline opacity when adaptive switches. Empty/omit = keep primary stroke_opacity.' ],
				'bg'              => [ 'type' => 'boolean', 'description' => 'Draw background plate behind text.' ],
				'bg_color'        => [ 'type' => 'string', 'description' => 'Primary background plate hex.' ],
				'bg_color_alt'    => [ 'type' => 'string', 'description' => 'Alternate plate hex when adaptive_color switches pair.' ],
				'bg_opacity'      => [ 'type' => 'integer', 'description' => 'Background opacity 0–100.' ],
				'bg_padding'      => [ 'type' => 'integer', 'description' => 'Background padding px outside text/zone box.' ],
				'bg_radius'       => [ 'type' => 'integer' ],
				'bg_rotation'     => [ 'type' => 'number', 'description' => 'Background rotation °, independent of text.' ],
				'opacity'         => [ 'type' => 'integer', 'description' => 'Fill opacity 0–100. Default 100. Stroke uses stroke_opacity separately.' ],
				'shadow'          => [ 'type' => 'integer', 'description' => 'Drop-shadow strength 0–100. 0 or omit = no shadow.' ],
				'shadow_angle'    => [ 'type' => 'number', 'description' => 'Shadow direction degrees 0–360. 0 = right, 90 = down, 135 = bottom-right (default).' ],
				'shadow_blur'     => [ 'type' => 'integer', 'description' => 'Shadow soft blur px 0–50.' ],
				'shadow_offset'   => [ 'type' => 'integer', 'description' => 'Shadow displacement px along angle 0–80.' ],
				'shadow_alt'      => [ 'type' => 'integer', 'description' => 'Alternate shadow strength when adaptive_color switches to alt pair. Empty/omit = keep primary shadow.' ],
				'shadow_angle_alt'=> [ 'type' => 'number', 'description' => 'Alternate shadow angle when adaptive switches.' ],
				'shadow_blur_alt' => [ 'type' => 'integer', 'description' => 'Alternate shadow blur when adaptive switches.' ],
				'shadow_offset_alt'=> [ 'type' => 'integer', 'description' => 'Alternate shadow offset when adaptive switches.' ],
				'rotation'        => [ 'type' => 'number', 'description' => 'Text rotation degrees 0–360 (clockwise). 0 = upright.' ],
				'mode'            => [ 'type' => 'string', 'description' => 'relative (% of image) | fixed (px from top-left).' ],
				'left'            => [ 'type' => 'number', 'description' => 'X position: % (relative) or px (fixed).' ],
				'top'             => [ 'type' => 'number', 'description' => 'Y position: % (relative) or px (fixed).' ],
				'float_pos'       => [ 'type' => 'boolean', 'description' => 'When true, randomly offset position by float_x/y ranges (px) on each render.' ],
				'float_x_min'     => [ 'type' => 'integer', 'description' => 'Min X jitter px (−500…500). Used when float_pos is true.' ],
				'float_x_max'     => [ 'type' => 'integer', 'description' => 'Max X jitter px (−500…500).' ],
				'float_y_min'     => [ 'type' => 'integer', 'description' => 'Min Y jitter px (−500…500).' ],
				'float_y_max'     => [ 'type' => 'integer', 'description' => 'Max Y jitter px (−500…500).' ],
				'box_w'           => [ 'type' => 'number', 'description' => 'Zone width % of canvas (Smart Layout). 0/omit = no fixed zone width.' ],
				'box_h'           => [ 'type' => 'number', 'description' => 'Zone height % of canvas. Used when size_to_content is false.' ],
				'h_align'         => [ 'type' => 'string', 'description' => 'left | center | right — text align inside the zone/box.' ],
				'v_align'         => [ 'type' => 'string', 'description' => 'top | middle | bottom — vertical align inside the zone when size_to_content is false.' ],
				'letter_spacing'  => [ 'type' => 'integer', 'description' => 'Tracking px, can be negative.' ],
				'line_height'     => [ 'type' => 'number', 'description' => 'Line height multiplier of font size (e.g. 1.25).' ],
				'text_overflow'   => [ 'type' => 'string', 'description' => 'wrap = stay in zone; expand = grow zone with text.' ],
				'size_to_content' => [ 'type' => 'boolean', 'description' => 'true = background/frame hugs text (width+height); false = fill the zone box (box_w×box_h).' ],
				'max_chars'       => [ 'type' => 'integer', 'description' => 'Hard cap characters from preset/zone (0 = unlimited).' ],
				'max_lines'       => [ 'type' => 'integer', 'description' => 'Max lines when wrap (0 = unlimited).' ],
				'text_direction'  => [ 'type' => 'string', 'description' => 'horizontal | vertical (stacked characters).' ],
				'apply_rot_overlay' => [ 'type' => 'boolean', 'description' => 'When true, this text rotation is copied onto image overlays for the request.' ],
			],
		];
		return [
			'captions' => [
				'type'        => 'array',
				'description' => 'Text overlays (max 8). Non-empty = these items (Settings ignored). Each needs text. [] = no text. Omit key = use Settings. With layout_preset + role: OMITTED fields take the preset zone; SENT fields override. Minimal MCP: [{ "role":"title", "text":"Hello" }].',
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

	private static function is_unset_flag( $value ): bool {
		if ( $value === null || $value === '' ) {
			return true;
		}
		if ( is_bool( $value ) ) {
			return $value === false;
		}
		if ( is_int( $value ) || is_float( $value ) ) {
			return (int) $value === 0;
		}
		$raw = strtolower( trim( (string) $value ) );
		return in_array( $raw, [ '0', 'false', 'off', 'no', 'null' ], true );
	}

	/**
	 * @param mixed $value
	 */
	private static function is_blank( $value ): bool {
		return $value === null || ( is_string( $value ) && trim( $value ) === '' );
	}

	/**
	 * @return array<string, string>
	 */
	private static function field_map(): array {
		return [
			'caption_text'         => 'text',
			'caption_font'         => 'font',
			'caption_font_custom'  => 'font_custom',
			'caption_bold'         => 'bold',
			'caption_italic'       => 'italic',
			'caption_underline'    => 'underline',
			'caption_size'         => 'size',
			'caption_color'        => 'color',
			'caption_color_alt'    => 'color_alt',
			'caption_stroke'       => 'stroke',
			'caption_stroke_color' => 'stroke_color',
			'caption_stroke_opacity' => 'stroke_opacity',
			'caption_stroke_alt'   => 'stroke_alt',
			'caption_stroke_color_alt' => 'stroke_color_alt',
			'caption_stroke_opacity_alt' => 'stroke_opacity_alt',
			'caption_bg'           => 'bg',
			'caption_bg_color'     => 'bg_color',
			'caption_bg_color_alt' => 'bg_color_alt',
			'caption_bg_opacity'   => 'bg_opacity',
			'caption_bg_padding'   => 'bg_padding',
			'caption_bg_radius'    => 'bg_radius',
			'caption_bg_rotation' => 'bg_rotation',
			'caption_opacity'      => 'opacity',
			'caption_shadow'       => 'shadow',
			'caption_shadow_angle' => 'shadow_angle',
			'caption_shadow_blur'  => 'shadow_blur',
			'caption_shadow_offset'=> 'shadow_offset',
			'caption_shadow_alt'   => 'shadow_alt',
			'caption_shadow_angle_alt' => 'shadow_angle_alt',
			'caption_shadow_blur_alt'  => 'shadow_blur_alt',
			'caption_shadow_offset_alt'=> 'shadow_offset_alt',
			'caption_rotation'     => 'rotation',
			'caption_mode'         => 'mode',
			'caption_left'         => 'left',
			'caption_top'          => 'top',
			'caption_float_pos'    => 'float_pos',
			'caption_float_x_min'  => 'float_x_min',
			'caption_float_x_max'  => 'float_x_max',
			'caption_float_y_min'  => 'float_y_min',
			'caption_float_y_max'  => 'float_y_max',
			'caption_h_align'       => 'h_align',
			'caption_v_align'       => 'v_align',
			'caption_letter_spacing'=> 'letter_spacing',
			'caption_line_height'   => 'line_height',
			'caption_text_overflow' => 'text_overflow',
			'caption_size_to_content'=> 'size_to_content',
			'caption_adaptive_color'=> 'adaptive_color',
			'caption_box_w'         => 'box_w',
			'caption_box_h'         => 'box_h',
			'caption_max_chars'     => 'max_chars',
			'caption_max_lines'     => 'max_lines',
			'caption_text_direction'=> 'text_direction',
		];
	}

	/**
	 * @param mixed $raw
	 */
	private static function text( $raw ): string {
		$t = sanitize_textarea_field( (string) $raw );
		if ( function_exists( 'mb_substr' ) ) {
			return (string) mb_substr( $t, 0, 4000 );
		}
		return substr( $t, 0, 4000 );
	}

	/**
	 * @param mixed $raw
	 */
	private static function font( $raw ): string {
		$key = sanitize_key( (string) $raw );
		if ( $key === '' ) {
			return 'sans';
		}
		// Keep extended builtins (dejavu-sans, liberation-serif, …) and "custom".
		if ( preg_match( '/^[a-z0-9_-]+$/', $key ) ) {
			return $key;
		}
		return 'sans';
	}

	/**
	 * @param mixed $raw
	 */
	private static function custom_file( $raw ): string {
		$name = basename( str_replace( '\\', '/', (string) $raw ) );
		if ( $name === '' || $name === '.' || $name === '..' ) {
			return '';
		}
		if ( ! preg_match( '/^[a-zA-Z0-9._-]+\.(ttf|otf)$/i', $name ) ) {
			return '';
		}
		return $name;
	}

	/**
	 * @param mixed $raw
	 */
	private static function hex( $raw, string $fallback ): string {
		$v = strtolower( trim( (string) $raw ) );
		if ( preg_match( '/^#[0-9a-f]{6}$/', $v ) ) {
			return $v;
		}
		if ( preg_match( '/^[0-9a-f]{6}$/', $v ) ) {
			return '#' . $v;
		}
		return $fallback;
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

	/** Normalize degrees into [0, 360). */
	private static function angle( float $deg ): float {
		$deg = fmod( $deg, 360.0 );
		if ( $deg < 0 ) {
			$deg += 360.0;
		}
		return $deg;
	}
}
