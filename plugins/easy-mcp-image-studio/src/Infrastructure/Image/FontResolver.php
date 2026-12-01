<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Infrastructure\Image;

use EasyMCP\ImageStudio\Domain\Exception\StudioException;

final class FontResolver {

	public static function path( string $key, bool $bold = false, bool $italic = false, string $custom = '' ): string {
		if ( $key === 'custom' || $custom !== '' ) {
			return self::plugin_font( $custom );
		}
		$kind = in_array( $key, [ 'sans', 'serif', 'mono' ], true ) ? $key : 'sans';
		$slot = ( $bold ? 'b' : '' ) . ( $italic ? 'i' : '' );
		foreach ( self::candidates( $kind, $slot ) as $file ) {
			$found = self::find( $file );
			if ( $found !== '' ) {
				return $found;
			}
		}
		if ( $slot !== '' ) {
			foreach ( self::candidates( $kind, '' ) as $file ) {
				$found = self::find( $file );
				if ( $found !== '' ) {
					return $found;
				}
			}
		}
		throw new StudioException( 'Caption font not found (' . $kind . '). Put a .ttf in assets/fonts/ or install DejaVu/Liberation.', 'caption_font_missing' );
	}

	private static function plugin_font( string $custom ): string {
		$name = basename( str_replace( '\\', '/', $custom ) );
		if ( ! preg_match( '/^[a-zA-Z0-9._-]+\.(ttf|otf)$/i', $name ) ) {
			throw new StudioException( 'Custom font must be a .ttf or .otf filename in assets/fonts/.', 'caption_font_invalid' );
		}
		$dir  = realpath( EMIS_PLUGIN_DIR . 'assets/fonts' );
		$full = EMIS_PLUGIN_DIR . 'assets/fonts/' . $name;
		$real = is_readable( $full ) ? realpath( $full ) : false;
		if ( $dir === false || $real === false || strpos( $real, $dir ) !== 0 ) {
			throw new StudioException( 'Custom font not found: assets/fonts/' . $name, 'caption_font_missing' );
		}
		return $real;
	}

	public static function fallback( string $except = '' ): string {
		$all = self::fallbacks( $except );
		return $all[0] ?? '';
	}

	/**
	 * @return list<string>
	 */
	public static function fallbacks( string $except = '' ): array {
		$out = [];
		foreach ( self::fallback_files() as $file ) {
			$found = self::find( $file );
			if ( $found !== '' && $found !== $except && ! in_array( $found, $out, true ) ) {
				$out[] = $found;
			}
		}
		return $out;
	}

	/**
	 * @return list<string>
	 */
	private static function fallback_files(): array {
		return [
			'DejaVuSans.ttf',
			'NotoSans-Regular.ttf',
			'NotoSansSymbols-Regular.ttf',
			'NotoSansSymbols2-Regular.ttf',
			'Apple Symbols.ttf',
			'Segoe UI Symbol.ttf',
			'seguiemj.ttf',
			'seguisym.ttf',
			'Arial Unicode.ttf',
			'Arial Unicode MS.ttf',
			'Symbola.ttf',
			'FreeSans.ttf',
			'Arial.ttf',
		];
	}

	private static function find( string $file ): string {
		foreach ( self::dirs() as $dir ) {
			$full = $dir . $file;
			if ( is_readable( $full ) ) {
				return $full;
			}
		}
		return '';
	}

	/**
	 * @return list<string>
	 */
	private static function dirs(): array {
		return [
			EMIS_PLUGIN_DIR . 'assets/fonts/',
			'/usr/share/fonts/truetype/dejavu/',
			'/usr/share/fonts/truetype/liberation/',
			'/usr/share/fonts/truetype/noto/',
			'/usr/share/fonts/truetype/ancient-scripts/',
			'/usr/share/fonts/opentype/noto/',
			'/usr/share/fonts/TTF/',
			'/Library/Fonts/',
			'/System/Library/Fonts/Supplemental/',
			'C:\\Windows\\Fonts\\',
		];
	}

	/**
	 * @return list<string>
	 */
	private static function candidates( string $kind, string $slot ): array {
		$map = [
			'sans'  => [
				''   => [ 'DejaVuSans.ttf', 'LiberationSans-Regular.ttf', 'NotoSans-Regular.ttf', 'Arial.ttf' ],
				'b'  => [ 'DejaVuSans-Bold.ttf', 'LiberationSans-Bold.ttf', 'NotoSans-Bold.ttf', 'Arial Bold.ttf', 'Arial-Bold.ttf' ],
				'i'  => [ 'DejaVuSans-Oblique.ttf', 'LiberationSans-Italic.ttf', 'NotoSans-Italic.ttf', 'Arial Italic.ttf', 'Arial-Italic.ttf' ],
				'bi' => [ 'DejaVuSans-BoldOblique.ttf', 'LiberationSans-BoldItalic.ttf', 'NotoSans-BoldItalic.ttf', 'Arial Bold Italic.ttf', 'Arial-BoldItalic.ttf' ],
			],
			'serif' => [
				''   => [ 'DejaVuSerif.ttf', 'LiberationSerif-Regular.ttf', 'NotoSerif-Regular.ttf', 'Georgia.ttf', 'Times New Roman.ttf' ],
				'b'  => [ 'DejaVuSerif-Bold.ttf', 'LiberationSerif-Bold.ttf', 'Georgia Bold.ttf', 'Times New Roman Bold.ttf' ],
				'i'  => [ 'DejaVuSerif-Italic.ttf', 'LiberationSerif-Italic.ttf', 'Georgia Italic.ttf', 'Times New Roman Italic.ttf' ],
				'bi' => [ 'DejaVuSerif-BoldItalic.ttf', 'LiberationSerif-BoldItalic.ttf', 'Georgia Bold Italic.ttf' ],
			],
			'mono'  => [
				''   => [ 'DejaVuSansMono.ttf', 'LiberationMono-Regular.ttf', 'NotoSansMono-Regular.ttf', 'Courier New.ttf' ],
				'b'  => [ 'DejaVuSansMono-Bold.ttf', 'LiberationMono-Bold.ttf', 'Courier New Bold.ttf' ],
				'i'  => [ 'DejaVuSansMono-Oblique.ttf', 'LiberationMono-Italic.ttf', 'Courier New Italic.ttf' ],
				'bi' => [ 'DejaVuSansMono-BoldOblique.ttf', 'LiberationMono-BoldItalic.ttf' ],
			],
		];
		return $map[ $kind ][ $slot ] ?? $map[ $kind ][''];
	}
}
