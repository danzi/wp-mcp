<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Infrastructure\Image;

use EasyMCP\ImageStudio\Domain\Exception\StudioException;
use EasyMCP\ImageStudio\Domain\Pipeline\CaptionConfig;

final class TextOverlay {

	/**
	 * @param array<string, mixed> $opts
	 */
	public static function should_draw( array $opts ): bool {
		if ( empty( $opts['caption'] ) ) {
			return false;
		}
		return trim( (string) ( $opts['caption_text'] ?? '' ) ) !== '';
	}

	/**
	 * @param array<string, mixed> $opts
	 */
	public static function annotate_imagick( \Imagick $im, array $opts ): void {
		$cfg  = CaptionConfig::merge( [], $opts );
		$text = self::utf8( (string) $cfg['caption_text'] );
		if ( $text === '' ) {
			return;
		}
		$bold    = ! empty( $cfg['caption_bold'] );
		$italic  = ! empty( $cfg['caption_italic'] );
		$custom  = (string) $cfg['caption_font_custom'];
		$font    = FontResolver::path( (string) $cfg['caption_font'], $bold, $italic, $custom );
		$falls   = FontResolver::fallbacks( $font );
		$fake    = $bold && ( (string) $cfg['caption_font'] === 'custom' || $custom !== '' );
		$size    = (int) $cfg['caption_size'];
		$stroke  = (int) $cfg['caption_stroke'];
		$origin  = self::origin( $im->getImageWidth(), $im->getImageHeight(), $cfg );
		$lines   = self::wrap_lines( self::lines( $text ), $im->getImageWidth() - $origin[0] - 16, $size );
		if ( method_exists( $im, 'setOption' ) ) {
			$im->setOption( 'encoding', 'UTF-8' );
		}
		$missing = static function ( string $path, string $ch ) use ( $im, $size ): bool {
			return self::imagick_missing( $im, $path, $ch, $size );
		};
		$layout = self::imagick_layout( $im, $font, $falls, $missing, $lines, $origin[0], $origin[1], $size, $stroke, $fake );
		if ( ! empty( $cfg['caption_bg'] ) && (int) $cfg['caption_bg_opacity'] > 0 ) {
			self::imagick_bg( $im, $layout['box'], $cfg );
		}
		$fill  = new \ImagickPixel( (string) $cfg['caption_color'] );
		$edge  = $stroke > 0 ? new \ImagickPixel( (string) $cfg['caption_stroke_color'] ) : null;
		$shift = self::bold_offsets( $fake, $size );
		foreach ( $lines as $i => $line ) {
			$x    = $layout['left'];
			$y    = $layout['base'] + $i * $layout['step'];
			$runs = self::font_runs( $missing, $font, $falls, $line );
			foreach ( $runs as $run ) {
				$pen = self::imagick_pen( $run['font'], $size, $bold && ! $fake, $italic );
				$pen->setFillColor( $fill );
				if ( $edge instanceof \ImagickPixel ) {
					$pen->setStrokeColor( $edge );
					$pen->setStrokeWidth( $stroke );
					$pen->setStrokeAntialias( true );
				} else {
					$pen->setStrokeWidth( 0 );
				}
				foreach ( $shift as $d ) {
					$pen->annotation( $x + $d[0], $y + $d[1], $run['text'] );
				}
				$im->drawImage( $pen );
				$m = $im->queryFontMetrics( $pen, $run['text'] === '' ? ' ' : $run['text'] );
				$w = is_array( $m ) && isset( $m['textWidth'] ) ? (int) ceil( (float) $m['textWidth'] ) : 0;
				$pen->destroy();
				$x += max( 0, $w ) + ( $fake ? $shift[ count( $shift ) - 1 ][0] : 0 );
			}
		}
	}

	/**
	 * @param resource|\GdImage $im
	 * @param array<string, mixed> $opts
	 */
	public static function annotate_gd( $im, array $opts ): void {
		if ( ! function_exists( 'imagettftext' ) ) {
			throw new StudioException( 'GD FreeType is required to draw caption text.', 'caption_freetype' );
		}
		$cfg  = CaptionConfig::merge( [], $opts );
		$text = self::utf8( (string) $cfg['caption_text'] );
		if ( $text === '' ) {
			return;
		}
		$bold    = ! empty( $cfg['caption_bold'] );
		$italic  = ! empty( $cfg['caption_italic'] );
		$custom  = (string) $cfg['caption_font_custom'];
		$font    = FontResolver::path( (string) $cfg['caption_font'], $bold, $italic, $custom );
		$falls   = FontResolver::fallbacks( $font );
		$fake    = $bold && ( (string) $cfg['caption_font'] === 'custom' || $custom !== '' );
		$size    = (int) $cfg['caption_size'];
		$stroke  = (int) $cfg['caption_stroke'];
		$origin  = self::origin( imagesx( $im ), imagesy( $im ), $cfg );
		$lines   = self::wrap_lines( self::lines( self::utf8( $text ) ), imagesx( $im ) - $origin[0] - 16, $size );
		$missing = static function ( string $path, string $ch ) use ( $size ): bool {
			return self::gd_missing( $path, $ch, $size );
		};
		$layout = self::gd_layout( $font, $falls, $missing, $size, $lines, $origin[0], $origin[1], $stroke, $fake );
		if ( ! empty( $cfg['caption_bg'] ) && (int) $cfg['caption_bg_opacity'] > 0 ) {
			self::gd_bg( $im, $layout['box'], $cfg );
		}
		$fill  = self::gd_color( $im, (string) $cfg['caption_color'] );
		$edge  = $stroke > 0 ? self::gd_color( $im, (string) $cfg['caption_stroke_color'] ) : 0;
		$shift = self::bold_offsets( $fake, $size );
		foreach ( $lines as $i => $line ) {
			$x    = $layout['left'];
			$y    = $layout['base'] + $i * $layout['step'];
			$runs = self::font_runs( $missing, $font, $falls, $line );
			foreach ( $runs as $run ) {
				if ( $stroke > 0 ) {
					for ( $ox = -$stroke; $ox <= $stroke; $ox++ ) {
						for ( $oy = -$stroke; $oy <= $stroke; $oy++ ) {
							if ( $ox === 0 && $oy === 0 ) {
								continue;
							}
							imagettftext( $im, $size, 0, $x + $ox, $y + $oy, $edge, $run['font'], $run['text'] );
						}
					}
				}
				foreach ( $shift as $d ) {
					imagettftext( $im, $size, 0, $x + $d[0], $y + $d[1], $fill, $run['font'], $run['text'] );
				}
				$bb = imagettfbbox( $size, 0, $run['font'], $run['text'] === '' ? ' ' : $run['text'] );
				$w  = is_array( $bb ) ? (int) ceil( max( $bb[2], $bb[4] ) - min( $bb[0], $bb[6] ) ) : 0;
				$x += max( 0, $w ) + ( $fake ? $shift[ count( $shift ) - 1 ][0] : 0 );
			}
		}
	}

	/**
	 * @return list<string>
	 */
	private static function lines( string $text ): array {
		$parts = preg_split( "/\r\n|\r|\n/", $text );
		if ( ! is_array( $parts ) || $parts === [] ) {
			return [ $text ];
		}
		return $parts;
	}

	/**
	 * @param list<string> $lines
	 * @return list<string>
	 */
	private static function wrap_lines( array $lines, int $max_px, int $size ): array {
		$em  = max( 8, $size );
		$max = (int) max( 12, floor( $max_px / max( 6, $em * 0.55 ) ) );
		$out = [];
		foreach ( $lines as $line ) {
			$line = (string) $line;
			if ( $line === '' ) {
				$out[] = '';
				continue;
			}
			while ( self::len( $line ) > $max ) {
				$chunk = self::cut( $line, 0, $max );
				$brk   = self::last_space( $chunk );
				if ( $brk >= 8 ) {
					$out[] = rtrim( self::cut( $line, 0, $brk ) );
					$line  = ltrim( self::cut( $line, $brk ) );
				} else {
					$out[] = $chunk;
					$line  = self::cut( $line, $max );
				}
			}
			$out[] = $line;
		}
		return $out === [] ? [ '' ] : $out;
	}

	private static function len( string $text ): int {
		if ( function_exists( 'mb_strlen' ) ) {
			return (int) mb_strlen( $text, 'UTF-8' );
		}
		return strlen( $text );
	}

	private static function cut( string $text, int $start, ?int $length = null ): string {
		if ( function_exists( 'mb_substr' ) ) {
			return $length === null
				? (string) mb_substr( $text, $start, null, 'UTF-8' )
				: (string) mb_substr( $text, $start, $length, 'UTF-8' );
		}
		return $length === null ? substr( $text, $start ) : substr( $text, $start, $length );
	}

	private static function last_space( string $text ): int {
		if ( function_exists( 'mb_strrpos' ) ) {
			$pos = mb_strrpos( $text, ' ', 0, 'UTF-8' );
			return $pos === false ? -1 : (int) $pos;
		}
		$pos = strrpos( $text, ' ' );
		return $pos === false ? -1 : (int) $pos;
	}

	/**
	 * Top-left of the text block (not baseline).
	 *
	 * @param array<string, mixed> $cfg
	 * @return array{0:int,1:int}
	 */
	private static function origin( int $w, int $h, array $cfg ): array {
		$mode = (string) $cfg['caption_mode'];
		$left = (float) $cfg['caption_left'];
		$top  = (float) $cfg['caption_top'];
		if ( $mode === 'fixed' ) {
			return [ (int) round( $left ), (int) round( $top ) ];
		}
		return [ (int) round( $w * ( $left / 100 ) ), (int) round( $h * ( $top / 100 ) ) ];
	}

	private static function imagick_pen( string $font, int $size, bool $bold, bool $italic ): \ImagickDraw {
		$draw = new \ImagickDraw();
		$draw->setFont( $font );
		$draw->setFontSize( $size );
		if ( method_exists( $draw, 'setTextEncoding' ) ) {
			$draw->setTextEncoding( 'UTF-8' );
		}
		if ( defined( 'Imagick::GRAVITY_FORGET' ) ) {
			$draw->setGravity( \Imagick::GRAVITY_FORGET );
		} elseif ( defined( 'Imagick::GRAVITY_UNDEFINED' ) ) {
			$draw->setGravity( \Imagick::GRAVITY_UNDEFINED );
		}
		if ( $bold && method_exists( $draw, 'setFontWeight' ) ) {
			$draw->setFontWeight( 700 );
		}
		if ( $italic && method_exists( $draw, 'setFontStyle' ) && defined( 'Imagick::STYLE_ITALIC' ) ) {
			$draw->setFontStyle( \Imagick::STYLE_ITALIC );
		}
		return $draw;
	}

	/**
	 * @param callable(string,string):bool $missing
	 * @param list<string> $falls
	 * @param list<string> $lines
	 * @return array{left:int,base:int,step:int,box:array{0:int,1:int,2:int,3:int}}
	 */
	private static function imagick_layout( \Imagick $im, string $font, array $falls, callable $missing, array $lines, int $left, int $top, int $size, int $stroke, bool $fake ): array {
		$max_w = 0;
		$asc   = $size;
		$desc  = (int) max( 2, (int) round( $size * 0.25 ) );
		$fat   = $fake ? self::bold_offsets( true, $size ) : [ [ 0, 0 ] ];
		$fat_x = $fat[ count( $fat ) - 1 ][0];
		$fat_y = $fat[ count( $fat ) - 1 ][1];
		foreach ( $lines as $line ) {
			$w    = 0;
			$runs = self::font_runs( $missing, $font, $falls, $line );
			foreach ( $runs as $run ) {
				$pen   = self::imagick_pen( $run['font'], $size, false, false );
				$probe = $run['text'] === '' ? ' ' : $run['text'];
				$m     = $im->queryFontMetrics( $pen, $probe );
				$pen->destroy();
				$rw = 0;
				if ( is_array( $m ) ) {
					if ( isset( $m['textWidth'] ) ) {
						$rw = (int) ceil( (float) $m['textWidth'] );
					}
					if ( isset( $m['ascender'] ) ) {
						$asc = max( $asc, (int) ceil( (float) $m['ascender'] ) );
					}
					if ( isset( $m['descender'] ) ) {
						$desc = max( $desc, (int) ceil( abs( (float) $m['descender'] ) ) );
					}
				}
				$w += max( 0, $rw );
			}
			$max_w = max( $max_w, $w + $fat_x );
		}
		$step = (int) max( $size, round( $asc + $desc ) );
		$base = $top + $asc;
		$box  = [
			$left - $stroke,
			$top - $stroke,
			$left + $max_w + $stroke,
			$top + $asc + ( count( $lines ) - 1 ) * $step + $desc + $stroke + $fat_y,
		];
		return [ 'left' => $left, 'base' => $base, 'step' => $step, 'box' => $box ];
	}

	/**
	 * @param callable(string,string):bool $missing
	 * @param list<string> $falls
	 * @param list<string> $lines
	 * @return array{left:int,base:int,step:int,box:array{0:int,1:int,2:int,3:int}}
	 */
	private static function gd_layout( string $font, array $falls, callable $missing, int $size, array $lines, int $left, int $top, int $stroke, bool $fake ): array {
		$min_x = $left;
		$max_x = $left;
		$min_y = $top;
		$max_y = $top;
		$asc   = $size;
		$fat   = $fake ? self::bold_offsets( true, $size ) : [ [ 0, 0 ] ];
		$fat_x = $fat[ count( $fat ) - 1 ][0];
		$fat_y = $fat[ count( $fat ) - 1 ][1];
		foreach ( $lines as $line ) {
			$runs = self::font_runs( $missing, $font, $falls, $line );
			foreach ( $runs as $run ) {
				$probe = $run['text'] === '' ? ' ' : $run['text'];
				$bb    = imagettfbbox( $size, 0, $run['font'], $probe );
				if ( ! is_array( $bb ) ) {
					continue;
				}
				$asc = max( $asc, (int) abs( min( $bb[5], $bb[7] ) ) );
			}
		}
		$step = (int) round( $size * 1.25 );
		$base = $top + $asc;
		foreach ( $lines as $i => $line ) {
			$x    = $left;
			$y    = $base + $i * $step;
			$runs = self::font_runs( $missing, $font, $falls, $line );
			foreach ( $runs as $run ) {
				$probe = $run['text'] === '' ? ' ' : $run['text'];
				$bb    = imagettfbbox( $size, 0, $run['font'], $probe );
				if ( ! is_array( $bb ) ) {
					continue;
				}
				$min_x = min( $min_x, $x + min( $bb[0], $bb[6] ) );
				$max_x = max( $max_x, $x + max( $bb[2], $bb[4] ) + $fat_x );
				$min_y = min( $min_y, $y + min( $bb[5], $bb[7] ) );
				$max_y = max( $max_y, $y + max( $bb[1], $bb[3] ) + $fat_y );
				$x    += (int) ceil( max( $bb[2], $bb[4] ) - min( $bb[0], $bb[6] ) ) + $fat_x;
			}
		}
		$box = [
			$min_x - $stroke,
			$min_y - $stroke,
			$max_x + $stroke,
			$max_y + $stroke,
		];
		return [ 'left' => $left, 'base' => $base, 'step' => $step, 'box' => $box ];
	}

	private static function utf8( string $text ): string {
		if ( $text === '' ) {
			return '';
		}
		if ( function_exists( 'mb_check_encoding' ) && mb_check_encoding( $text, 'UTF-8' ) ) {
			return $text;
		}
		if ( function_exists( 'mb_convert_encoding' ) ) {
			$out = mb_convert_encoding( $text, 'UTF-8', 'UTF-8' );
			return is_string( $out ) ? $out : $text;
		}
		return $text;
	}

	/**
	 * @return list<string>
	 */
	private static function chars( string $text ): array {
		if ( $text === '' ) {
			return [];
		}
		if ( function_exists( 'mb_str_split' ) ) {
			$parts = mb_str_split( $text, 1, 'UTF-8' );
			return is_array( $parts ) ? $parts : [ $text ];
		}
		$parts = preg_split( '//u', $text, -1, PREG_SPLIT_NO_EMPTY );
		return is_array( $parts ) ? $parts : [ $text ];
	}

	/**
	 * @return list<array{0:int,1:int}>
	 */
	private static function bold_offsets( bool $bold, int $size ): array {
		if ( ! $bold ) {
			return [ [ 0, 0 ] ];
		}
		$t   = max( 1, (int) round( $size / 28 ) );
		$out = [];
		for ( $x = 0; $x <= $t; $x++ ) {
			for ( $y = 0; $y <= $t; $y++ ) {
				$out[] = [ $x, $y ];
			}
		}
		return $out;
	}

	private static function prefer_fallback( string $ch ): bool {
		return (bool) preg_match( '/[\p{So}\p{Sm}\p{Sk}\p{Cn}]/u', $ch );
	}

	/**
	 * @param callable(string,string):bool $missing
	 * @param list<string> $fallbacks
	 * @return list<array{font:string,text:string}>
	 */
	private static function font_runs( callable $missing, string $primary, array $fallbacks, string $line ): array {
		if ( $line === '' ) {
			return [ [ 'font' => $primary, 'text' => '' ] ];
		}
		$runs = [];
		$font = $primary;
		$buf  = '';
		foreach ( self::chars( $line ) as $ch ) {
			$use  = $primary;
			$want = self::prefer_fallback( $ch ) || $missing( $primary, $ch );
			if ( $want ) {
				foreach ( $fallbacks as $fb ) {
					if ( $fb !== $primary && ! $missing( $fb, $ch ) ) {
						$use = $fb;
						break;
					}
				}
			}
			if ( $buf !== '' && $use !== $font ) {
				$runs[] = [ 'font' => $font, 'text' => $buf ];
				$buf    = '';
			}
			$font = $use;
			$buf .= $ch;
		}
		if ( $buf !== '' ) {
			$runs[] = [ 'font' => $font, 'text' => $buf ];
		}
		return $runs;
	}

	private static function imagick_missing( \Imagick $im, string $font, string $ch, int $size ): bool {
		if ( $ch === ' ' ) {
			return false;
		}
		$draw = self::imagick_pen( $font, $size, false, false );
		$m    = $im->queryFontMetrics( $draw, $ch );
		$n    = $im->queryFontMetrics( $draw, "\xEF\xBF\xBF" );
		$draw->destroy();
		$mw = is_array( $m ) && isset( $m['textWidth'] ) ? (float) $m['textWidth'] : 0.0;
		$nw = is_array( $n ) && isset( $n['textWidth'] ) ? (float) $n['textWidth'] : 0.0;
		if ( $mw <= 0.5 ) {
			return true;
		}
		return $nw > 0 && abs( $mw - $nw ) < 0.75;
	}

	private static function gd_missing( string $font, string $ch, int $size ): bool {
		if ( $ch === ' ' ) {
			return false;
		}
		$bb = imagettfbbox( $size, 0, $font, $ch );
		if ( ! is_array( $bb ) ) {
			return true;
		}
		$w  = max( $bb[2], $bb[4] ) - min( $bb[0], $bb[6] );
		$nd = imagettfbbox( $size, 0, $font, "\xEF\xBF\xBF" );
		if ( $w <= 1 ) {
			return true;
		}
		if ( ! is_array( $nd ) ) {
			return false;
		}
		$nw = max( $nd[2], $nd[4] ) - min( $nd[0], $nd[6] );
		return abs( $w - $nw ) < 0.75;
	}

	/**
	 * @param array{0:int,1:int,2:int,3:int} $box
	 * @param array<string, mixed> $cfg
	 */
	private static function imagick_bg( \Imagick $im, array $box, array $cfg ): void {
		$pad = (int) $cfg['caption_bg_padding'];
		$x1  = $box[0] - $pad;
		$y1  = $box[1] - $pad;
		$x2  = $box[2] + $pad;
		$y2  = $box[3] + $pad;
		$r   = self::radius( $cfg, $x2 - $x1, $y2 - $y1 );
		$rgb = self::rgb( (string) $cfg['caption_bg_color'] );
		$a   = max( 0.0, min( 1.0, ( (int) $cfg['caption_bg_opacity'] ) / 100 ) );
		$bg  = new \ImagickDraw();
		if ( defined( 'Imagick::GRAVITY_FORGET' ) ) {
			$bg->setGravity( \Imagick::GRAVITY_FORGET );
		}
		$bg->setFillColor( new \ImagickPixel( sprintf( 'rgba(%d,%d,%d,%.3f)', $rgb[0], $rgb[1], $rgb[2], $a ) ) );
		$bg->setStrokeWidth( 0 );
		if ( $r > 0 && method_exists( $bg, 'roundRectangle' ) ) {
			$bg->roundRectangle( $x1, $y1, $x2, $y2, $r, $r );
		} else {
			$bg->rectangle( $x1, $y1, $x2, $y2 );
		}
		$im->drawImage( $bg );
		$bg->destroy();
	}

	/**
	 * @param resource|\GdImage $im
	 * @param array{0:int,1:int,2:int,3:int} $box
	 * @param array<string, mixed> $cfg
	 */
	private static function gd_bg( $im, array $box, array $cfg ): void {
		$pad   = (int) $cfg['caption_bg_padding'];
		$x1    = $box[0] - $pad;
		$y1    = $box[1] - $pad;
		$x2    = $box[2] + $pad;
		$y2    = $box[3] + $pad;
		$r     = self::radius( $cfg, $x2 - $x1, $y2 - $y1 );
		$rgb   = self::rgb( (string) $cfg['caption_bg_color'] );
		$alpha = (int) round( ( 1 - max( 0, min( 100, (int) $cfg['caption_bg_opacity'] ) ) / 100 ) * 127 );
		$col   = imagecolorallocatealpha( $im, $rgb[0], $rgb[1], $rgb[2], $alpha );
		if ( $col === false ) {
			return;
		}
		imagealphablending( $im, true );
		self::gd_round_rect( $im, $x1, $y1, $x2, $y2, $r, $col );
	}

	/**
	 * @param array<string, mixed> $cfg
	 */
	private static function radius( array $cfg, int $w, int $h ): int {
		$r = isset( $cfg['caption_bg_radius'] ) ? (int) $cfg['caption_bg_radius'] : 0;
		if ( $r < 0 ) {
			$r = 0;
		}
		$cap = (int) max( 0, min( (int) floor( abs( $w ) / 2 ), (int) floor( abs( $h ) / 2 ) ) );
		return min( $r, $cap );
	}

	/**
	 * @param resource|\GdImage $im
	 */
	private static function gd_round_rect( $im, int $x1, int $y1, int $x2, int $y2, int $r, int $col ): void {
		if ( $x2 < $x1 ) {
			$t = $x1;
			$x1 = $x2;
			$x2 = $t;
		}
		if ( $y2 < $y1 ) {
			$t = $y1;
			$y1 = $y2;
			$y2 = $t;
		}
		if ( $r <= 0 ) {
			imagefilledrectangle( $im, $x1, $y1, $x2, $y2, $col );
			return;
		}
		imagefilledrectangle( $im, $x1 + $r, $y1, $x2 - $r, $y2, $col );
		imagefilledrectangle( $im, $x1, $y1 + $r, $x2, $y2 - $r, $col );
		$d = $r * 2;
		imagefilledarc( $im, $x1 + $r, $y1 + $r, $d, $d, 180, 270, $col, IMG_ARC_PIE );
		imagefilledarc( $im, $x2 - $r, $y1 + $r, $d, $d, 270, 360, $col, IMG_ARC_PIE );
		imagefilledarc( $im, $x1 + $r, $y2 - $r, $d, $d, 90, 180, $col, IMG_ARC_PIE );
		imagefilledarc( $im, $x2 - $r, $y2 - $r, $d, $d, 0, 90, $col, IMG_ARC_PIE );
	}

	/**
	 * @return array{0:int,1:int,2:int}
	 */
	private static function rgb( string $hex ): array {
		$hex = ltrim( $hex, '#' );
		return [
			hexdec( substr( $hex, 0, 2 ) ),
			hexdec( substr( $hex, 2, 2 ) ),
			hexdec( substr( $hex, 4, 2 ) ),
		];
	}

	/**
	 * @param resource|\GdImage $im
	 */
	private static function gd_color( $im, string $hex ): int {
		$rgb = self::rgb( $hex );
		$c   = imagecolorallocate( $im, $rgb[0], $rgb[1], $rgb[2] );
		if ( $c === false ) {
			throw new StudioException( 'Could not allocate caption color.', 'caption_color' );
		}
		return $c;
	}
}
