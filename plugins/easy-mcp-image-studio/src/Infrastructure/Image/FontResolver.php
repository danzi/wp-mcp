<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Infrastructure\Image;

use EasyMCP\ImageStudio\Domain\Exception\StudioException;

final class FontResolver {

	/**
	 * Built-in keys shown in UI / MCP (plus "custom").
	 *
	 * @return list<array{id:string,label:string,family:string}>
	 */
	public static function builtin_catalog(): array {
		return [
			[ 'id' => 'sans', 'label' => 'Sans (default)', 'family' => 'sans' ],
			[ 'id' => 'serif', 'label' => 'Serif (default)', 'family' => 'serif' ],
			[ 'id' => 'mono', 'label' => 'Mono (default)', 'family' => 'mono' ],
			[ 'id' => 'dejavu-sans', 'label' => 'DejaVu Sans', 'family' => 'sans' ],
			[ 'id' => 'dejavu-serif', 'label' => 'DejaVu Serif', 'family' => 'serif' ],
			[ 'id' => 'dejavu-mono', 'label' => 'DejaVu Mono', 'family' => 'mono' ],
			[ 'id' => 'liberation-sans', 'label' => 'Liberation Sans', 'family' => 'sans' ],
			[ 'id' => 'liberation-serif', 'label' => 'Liberation Serif', 'family' => 'serif' ],
			[ 'id' => 'liberation-mono', 'label' => 'Liberation Mono', 'family' => 'mono' ],
			[ 'id' => 'noto-sans', 'label' => 'Noto Sans', 'family' => 'sans' ],
			[ 'id' => 'noto-serif', 'label' => 'Noto Serif', 'family' => 'serif' ],
			[ 'id' => 'noto-mono', 'label' => 'Noto Sans Mono', 'family' => 'mono' ],
			[ 'id' => 'free-sans', 'label' => 'FreeSans', 'family' => 'sans' ],
			[ 'id' => 'free-serif', 'label' => 'FreeSerif', 'family' => 'serif' ],
			[ 'id' => 'free-mono', 'label' => 'FreeMono', 'family' => 'mono' ],
		];
	}

	/**
	 * Keys that resolve to at least one readable file on this host (best-effort).
	 *
	 * @return list<array{id:string,label:string,family:string,available:bool}>
	 */
	public static function available_builtins(): array {
		$out = [];
		foreach ( self::builtin_catalog() as $row ) {
			$id  = $row['id'];
			$ok  = false;
			try {
				$path = self::path( $id, false, false, '' );
				$ok   = $path !== '' && is_readable( $path );
			} catch ( \Throwable $e ) {
				$ok = false;
			}
			$out[] = [
				'id'        => $id,
				'label'     => $row['label'],
				'family'    => $row['family'],
				'available' => $ok,
			];
		}
		return $out;
	}

	public static function path( string $key, bool $bold = false, bool $italic = false, string $custom = '' ): string {
		// Custom file is used only when the font key is explicitly "custom".
		if ( $key === 'custom' ) {
			return self::plugin_font( $custom );
		}
		$key  = self::normalize_key( $key );
		$slot = ( $bold ? 'b' : '' ) . ( $italic ? 'i' : '' );
		foreach ( self::candidates( $key, $slot ) as $file ) {
			$found = self::find( $file );
			if ( $found !== '' ) {
				return $found;
			}
		}
		if ( $slot !== '' ) {
			foreach ( self::candidates( $key, '' ) as $file ) {
				$found = self::find( $file );
				if ( $found !== '' ) {
					return $found;
				}
			}
		}
		// Family fallback: dejavu-sans → sans, etc.
		$family = self::family_of( $key );
		if ( $family !== $key ) {
			foreach ( self::candidates( $family, $slot ) as $file ) {
				$found = self::find( $file );
				if ( $found !== '' ) {
					return $found;
				}
			}
			if ( $slot !== '' ) {
				foreach ( self::candidates( $family, '' ) as $file ) {
					$found = self::find( $file );
					if ( $found !== '' ) {
						return $found;
					}
				}
			}
		}
		throw new StudioException( 'Caption font not found (' . $key . '). Upload a .ttf to uploads/easy-mcp-image-studio/fonts/ or install DejaVu/Liberation/Noto.', 'caption_font_missing' );
	}

	private static function normalize_key( string $key ): string {
		$key = strtolower( trim( $key ) );
		$aliases = [
			'dejavusans'        => 'dejavu-sans',
			'dejavuserif'       => 'dejavu-serif',
			'dejavusansmono'    => 'dejavu-mono',
			'liberationsans'    => 'liberation-sans',
			'liberationserif'   => 'liberation-serif',
			'liberationmono'    => 'liberation-mono',
			'notosans'          => 'noto-sans',
			'notoserif'         => 'noto-serif',
			'notosansmono'      => 'noto-mono',
			'freesans'          => 'free-sans',
			'freeserif'         => 'free-serif',
			'freemono'          => 'free-mono',
		];
		return $aliases[ $key ] ?? $key;
	}

	private static function family_of( string $key ): string {
		foreach ( self::builtin_catalog() as $row ) {
			if ( $row['id'] === $key ) {
				return $row['family'];
			}
		}
		return in_array( $key, [ 'sans', 'serif', 'mono' ], true ) ? $key : 'sans';
	}

	private static function plugin_font( string $custom ): string {
		return ( new CaptionFontStore() )->absolute_path( $custom );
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
		$uploads = ( new CaptionFontStore() )->dir() . '/';
		return [
			$uploads,
			EMIS_PLUGIN_DIR . 'assets/fonts/',
			'/usr/share/fonts/truetype/dejavu/',
			'/usr/share/fonts/truetype/liberation/',
			'/usr/share/fonts/truetype/noto/',
			'/usr/share/fonts/truetype/freefont/',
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
				''   => [ 'DejaVuSans.ttf', 'LiberationSans-Regular.ttf', 'NotoSans-Regular.ttf', 'FreeSans.ttf', 'Arial.ttf' ],
				'b'  => [ 'DejaVuSans-Bold.ttf', 'LiberationSans-Bold.ttf', 'NotoSans-Bold.ttf', 'FreeSansBold.ttf', 'Arial Bold.ttf', 'Arial-Bold.ttf' ],
				'i'  => [ 'DejaVuSans-Oblique.ttf', 'LiberationSans-Italic.ttf', 'NotoSans-Italic.ttf', 'FreeSansOblique.ttf', 'Arial Italic.ttf', 'Arial-Italic.ttf' ],
				'bi' => [ 'DejaVuSans-BoldOblique.ttf', 'LiberationSans-BoldItalic.ttf', 'NotoSans-BoldItalic.ttf', 'FreeSansBoldOblique.ttf', 'Arial Bold Italic.ttf', 'Arial-BoldItalic.ttf' ],
			],
			'serif' => [
				''   => [ 'DejaVuSerif.ttf', 'LiberationSerif-Regular.ttf', 'NotoSerif-Regular.ttf', 'FreeSerif.ttf', 'Georgia.ttf', 'Times New Roman.ttf' ],
				'b'  => [ 'DejaVuSerif-Bold.ttf', 'LiberationSerif-Bold.ttf', 'NotoSerif-Bold.ttf', 'FreeSerifBold.ttf', 'Georgia Bold.ttf', 'Times New Roman Bold.ttf' ],
				'i'  => [ 'DejaVuSerif-Italic.ttf', 'LiberationSerif-Italic.ttf', 'NotoSerif-Italic.ttf', 'FreeSerifItalic.ttf', 'Georgia Italic.ttf', 'Times New Roman Italic.ttf' ],
				'bi' => [ 'DejaVuSerif-BoldItalic.ttf', 'LiberationSerif-BoldItalic.ttf', 'NotoSerif-BoldItalic.ttf', 'FreeSerifBoldItalic.ttf', 'Georgia Bold Italic.ttf' ],
			],
			'mono'  => [
				''   => [ 'DejaVuSansMono.ttf', 'LiberationMono-Regular.ttf', 'NotoSansMono-Regular.ttf', 'FreeMono.ttf', 'Courier New.ttf' ],
				'b'  => [ 'DejaVuSansMono-Bold.ttf', 'LiberationMono-Bold.ttf', 'NotoSansMono-Bold.ttf', 'FreeMonoBold.ttf', 'Courier New Bold.ttf' ],
				'i'  => [ 'DejaVuSansMono-Oblique.ttf', 'LiberationMono-Italic.ttf', 'FreeMonoOblique.ttf', 'Courier New Italic.ttf' ],
				'bi' => [ 'DejaVuSansMono-BoldOblique.ttf', 'LiberationMono-BoldItalic.ttf', 'FreeMonoBoldOblique.ttf' ],
			],
			'dejavu-sans' => [
				''   => [ 'DejaVuSans.ttf' ],
				'b'  => [ 'DejaVuSans-Bold.ttf' ],
				'i'  => [ 'DejaVuSans-Oblique.ttf' ],
				'bi' => [ 'DejaVuSans-BoldOblique.ttf' ],
			],
			'dejavu-serif' => [
				''   => [ 'DejaVuSerif.ttf' ],
				'b'  => [ 'DejaVuSerif-Bold.ttf' ],
				'i'  => [ 'DejaVuSerif-Italic.ttf' ],
				'bi' => [ 'DejaVuSerif-BoldItalic.ttf' ],
			],
			'dejavu-mono' => [
				''   => [ 'DejaVuSansMono.ttf' ],
				'b'  => [ 'DejaVuSansMono-Bold.ttf' ],
				'i'  => [ 'DejaVuSansMono-Oblique.ttf' ],
				'bi' => [ 'DejaVuSansMono-BoldOblique.ttf' ],
			],
			'liberation-sans' => [
				''   => [ 'LiberationSans-Regular.ttf' ],
				'b'  => [ 'LiberationSans-Bold.ttf' ],
				'i'  => [ 'LiberationSans-Italic.ttf' ],
				'bi' => [ 'LiberationSans-BoldItalic.ttf' ],
			],
			'liberation-serif' => [
				''   => [ 'LiberationSerif-Regular.ttf' ],
				'b'  => [ 'LiberationSerif-Bold.ttf' ],
				'i'  => [ 'LiberationSerif-Italic.ttf' ],
				'bi' => [ 'LiberationSerif-BoldItalic.ttf' ],
			],
			'liberation-mono' => [
				''   => [ 'LiberationMono-Regular.ttf' ],
				'b'  => [ 'LiberationMono-Bold.ttf' ],
				'i'  => [ 'LiberationMono-Italic.ttf' ],
				'bi' => [ 'LiberationMono-BoldItalic.ttf' ],
			],
			'noto-sans' => [
				''   => [ 'NotoSans-Regular.ttf', 'NotoSans[wdth,wght].ttf' ],
				'b'  => [ 'NotoSans-Bold.ttf' ],
				'i'  => [ 'NotoSans-Italic.ttf' ],
				'bi' => [ 'NotoSans-BoldItalic.ttf' ],
			],
			'noto-serif' => [
				''   => [ 'NotoSerif-Regular.ttf' ],
				'b'  => [ 'NotoSerif-Bold.ttf' ],
				'i'  => [ 'NotoSerif-Italic.ttf' ],
				'bi' => [ 'NotoSerif-BoldItalic.ttf' ],
			],
			'noto-mono' => [
				''   => [ 'NotoSansMono-Regular.ttf', 'NotoMono-Regular.ttf' ],
				'b'  => [ 'NotoSansMono-Bold.ttf' ],
				'i'  => [ 'NotoSansMono-Regular.ttf' ],
				'bi' => [ 'NotoSansMono-Bold.ttf' ],
			],
			'free-sans' => [
				''   => [ 'FreeSans.ttf' ],
				'b'  => [ 'FreeSansBold.ttf' ],
				'i'  => [ 'FreeSansOblique.ttf' ],
				'bi' => [ 'FreeSansBoldOblique.ttf' ],
			],
			'free-serif' => [
				''   => [ 'FreeSerif.ttf' ],
				'b'  => [ 'FreeSerifBold.ttf' ],
				'i'  => [ 'FreeSerifItalic.ttf' ],
				'bi' => [ 'FreeSerifBoldItalic.ttf' ],
			],
			'free-mono' => [
				''   => [ 'FreeMono.ttf' ],
				'b'  => [ 'FreeMonoBold.ttf' ],
				'i'  => [ 'FreeMonoOblique.ttf' ],
				'bi' => [ 'FreeMonoBoldOblique.ttf' ],
			],
		];
		if ( ! isset( $map[ $kind ] ) ) {
			return $map['sans'][ $slot ] ?? $map['sans'][''];
		}
		return $map[ $kind ][ $slot ] ?? $map[ $kind ][''] ?? $map['sans'][''];
	}
}
