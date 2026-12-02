<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Domain\Pipeline;

final class CaptionConfig {

	/**
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return [
			'caption'              => false,
			'caption_text'         => '',
			'caption_font'         => 'sans',
			'caption_font_custom'  => '',
			'caption_bold'         => false,
			'caption_italic'       => false,
			'caption_size'         => 28,
			'caption_color'        => '#ffffff',
			'caption_stroke'       => 0,
			'caption_stroke_color' => '#000000',
			'caption_bg'           => false,
			'caption_bg_color'     => '#000000',
			'caption_bg_opacity'   => 55,
			'caption_bg_padding'   => 8,
			'caption_bg_radius'    => 4,
			'caption_mode'         => 'relative',
			'caption_left'         => 4.0,
			'caption_top'          => 4.0,
		];
	}

	/**
	 * MCP/JSON-schema clients fill omitted booleans as false and strings as "".
	 * Those would override Settings and skip the overlay. Drop them so only
	 * real values (or dashboard REST, which sends the checkbox) win.
	 *
	 * @param array<string, mixed> $input
	 * @return array<string, mixed>
	 */
	public static function drop_schema_fillers( array $input ): array {
		if ( array_key_exists( 'caption', $input ) && ( $input['caption'] === null || $input['caption'] === '' ) ) {
			unset( $input['caption'] );
		}
		foreach ( [ 'caption_bg', 'caption_bold', 'caption_italic' ] as $key ) {
			if ( ! array_key_exists( $key, $input ) ) {
				continue;
			}
			if ( self::is_unset_flag( $input[ $key ] ) ) {
				unset( $input[ $key ] );
			}
		}
		foreach ( self::field_map() as $full => $_short ) {
			if ( ! array_key_exists( $full, $input ) ) {
				continue;
			}
			$val = $input[ $full ];
			if ( $val === null ) {
				unset( $input[ $full ] );
				continue;
			}
			if ( is_string( $val ) && trim( $val ) === '' ) {
				unset( $input[ $full ] );
			}
		}
		return $input;
	}

	/**
	 * Keys present on the request replace stored pipeline values.
	 *
	 * @param array<string, mixed> $input
	 * @return array<string, mixed>
	 */
	public static function from_input( array $input ): array {
		$out = [];
		if ( isset( $input['caption'] ) && is_array( $input['caption'] ) ) {
			$nested = $input['caption'];
			$out['caption'] = true;
			if ( array_key_exists( 'enabled', $nested ) && $nested['enabled'] !== null && $nested['enabled'] !== '' ) {
				$out['caption'] = RequestFlags::as_bool( $nested['enabled'] );
			} elseif ( array_key_exists( 'on', $nested ) && $nested['on'] !== null && $nested['on'] !== '' ) {
				$out['caption'] = RequestFlags::as_bool( $nested['on'] );
			}
			foreach ( self::field_map() as $full => $short ) {
				if ( array_key_exists( $full, $nested ) && ! self::is_blank( $nested[ $full ] ) ) {
					$out[ $full ] = $nested[ $full ];
				} elseif ( array_key_exists( $short, $nested ) && ! self::is_blank( $nested[ $short ] ) ) {
					$out[ $full ] = $nested[ $short ];
				}
			}
		} elseif ( array_key_exists( 'caption', $input ) && $input['caption'] !== null && $input['caption'] !== '' ) {
			$out['caption'] = RequestFlags::as_bool( $input['caption'] );
		}
		foreach ( self::field_map() as $full => $_short ) {
			if ( array_key_exists( $full, $input ) && ! self::is_blank( $input[ $full ] ) ) {
				$out[ $full ] = $input[ $full ];
			}
		}
		if ( $out !== [] && ! array_key_exists( 'caption', $out ) ) {
			$out['caption'] = true;
		}
		if ( array_key_exists( 'caption_text', $out ) && trim( (string) $out['caption_text'] ) === '' ) {
			unset( $out['caption_text'] );
		}
		return $out;
	}

	/**
	 * @param array<string, mixed> $base
	 * @param array<string, mixed> $overlay
	 * @return array<string, mixed>
	 */
	public static function merge( array $base, array $overlay ): array {
		$out = array_merge( self::defaults(), $base );
		foreach ( self::defaults() as $key => $_fallback ) {
			if ( ! array_key_exists( $key, $overlay ) ) {
				continue;
			}
			$out[ $key ] = $overlay[ $key ];
		}
		return self::sanitize( $out, $out );
	}

	/**
	 * @param array<string, mixed> $input
	 * @param array<string, mixed> $current
	 * @return array<string, mixed>
	 */
	public static function sanitize( array $input, array $current ): array {
		$out = array_merge( self::defaults(), $current );
		if ( array_key_exists( 'caption', $input ) && $input['caption'] !== null && $input['caption'] !== '' ) {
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
		if ( array_key_exists( 'caption_size', $input ) ) {
			$out['caption_size'] = self::int_in( (int) $input['caption_size'], 8, 400 );
		}
		if ( array_key_exists( 'caption_color', $input ) ) {
			$out['caption_color'] = self::hex( $input['caption_color'], '#ffffff' );
		}
		if ( array_key_exists( 'caption_stroke', $input ) ) {
			$out['caption_stroke'] = self::int_in( (int) $input['caption_stroke'], 0, 20 );
		}
		if ( array_key_exists( 'caption_stroke_color', $input ) ) {
			$out['caption_stroke_color'] = self::hex( $input['caption_stroke_color'], '#000000' );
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
		return $out;
	}

	/**
	 * MCP / REST properties for generate, save, upload, apply-library.
	 *
	 * @return array<string, mixed>
	 */
	public static function ability_properties(): array {
		return [
			'caption'              => [
				'type'        => 'boolean',
				'description' => 'Overlay on/off for THIS call. Omit the key = use Settings (Generate/Pick/Library pipeline). true = draw (Settings text unless caption_text is set). false = no text overlay, even if Settings has caption on. Pass false only when you want a clean image.',
			],
			'caption_text'         => [ 'type' => 'string', 'description' => 'Overlay string for this call. Ignored if caption is false. Omit to use Settings default text.' ],
			'caption_font'         => [ 'type' => 'string', 'description' => 'sans | serif | mono | custom. Omit = Settings.' ],
			'caption_font_custom'  => [ 'type' => 'string', 'description' => 'When font=custom: .ttf/.otf filename in uploads/easy-mcp-image-studio/fonts/ (survives plugin updates).' ],
			'caption_bold'         => [ 'type' => 'boolean', 'description' => 'Bold. Omit = Settings.' ],
			'caption_italic'       => [ 'type' => 'boolean', 'description' => 'Cursive / italic. Omit = Settings.' ],
			'caption_size'         => [ 'type' => 'integer', 'description' => 'Font size in px (8–400). Omit = Settings.' ],
			'caption_color'        => [ 'type' => 'string', 'description' => 'Fill hex, e.g. #ffffff. Omit = Settings.' ],
			'caption_stroke'       => [ 'type' => 'integer', 'description' => 'Outline width in px. 0 = none. Omit = Settings.' ],
			'caption_stroke_color' => [ 'type' => 'string', 'description' => 'Outline hex, e.g. #000000. Omit = Settings.' ],
			'caption_bg'           => [ 'type' => 'boolean', 'description' => 'Padded background behind the caption. Omit = Settings.' ],
			'caption_bg_color'     => [ 'type' => 'string', 'description' => 'Background hex, e.g. #000000.' ],
			'caption_bg_opacity'   => [ 'type' => 'integer', 'description' => 'Background opacity 0–100.' ],
			'caption_bg_padding'   => [ 'type' => 'integer', 'description' => 'Background padding in px (0–80).' ],
			'caption_bg_radius'    => [ 'type' => 'integer', 'description' => 'Background corner radius in px (0–80).' ],
			'caption_mode'         => [ 'type' => 'string', 'description' => 'relative (% of image) or fixed (px).' ],
			'caption_left'         => [ 'type' => 'number', 'description' => 'X from left: % if relative, px if fixed.' ],
			'caption_top'          => [ 'type' => 'number', 'description' => 'Y from top: % if relative, px if fixed.' ],
		];
	}

	/**
	 * @param mixed $value
	 */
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
			'caption_size'         => 'size',
			'caption_color'        => 'color',
			'caption_stroke'       => 'stroke',
			'caption_stroke_color' => 'stroke_color',
			'caption_bg'           => 'bg',
			'caption_bg_color'     => 'bg_color',
			'caption_bg_opacity'   => 'bg_opacity',
			'caption_bg_padding'   => 'bg_padding',
			'caption_bg_radius'    => 'bg_radius',
			'caption_mode'         => 'mode',
			'caption_left'         => 'left',
			'caption_top'          => 'top',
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
		return in_array( $key, [ 'sans', 'serif', 'mono', 'custom' ], true ) ? $key : 'sans';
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
}
