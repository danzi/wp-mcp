<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Domain\Layout;

/**
 * Sample host under a text zone and optionally switch to alternate colors.
 * Used by per-item adaptive_color (and legacy kind=adaptive presets).
 * Color decision: fill + optional soft bg ≤20% OR stroke veil (if stroke>0) — never both. Stroke/shadow alts applied by TextOverlay when used_alt.
 */
final class LayoutAdaptive {

	/** Relative luminance threshold: below → treat zone as dark. */
	public const LUMA_DARK = 0.48;

	/** Minimum acceptable contrast ratio (approx, large text). */
	public const MIN_CONTRAST = 2.8;

	/** Soft plate opacity cap when adaptive enables bg. */
	public const BG_OPACITY_CAP = 20;

	/** Adaptive stroke veil: minimum outline width in px when stroke path is used. */
	public const STROKE_WIDTH_MIN = 5;

	/** Max outline width (design-ref px; scaled to host like font size). */
	public const STROKE_WIDTH_MAX = 60;

	/**
	 * Decide fill (+ optional soft bg) from sample vs authored primary/alt pairs.
	 * Alternative colors apply only when contrast of primary is weak AND alt is better.
	 *
	 * @param array{luma:float,variance:float} $sample
	 * @param array{
	 *   color?:string,color_alt?:string,
	 *   bg?:bool,bg_color?:string,bg_color_alt?:string,bg_opacity?:int
	 * } $authored
	 * @return array{
	 *   color:string,
	 *   bg:bool,
	 *   bg_color:string,
	 *   bg_opacity:int,
	 *   used_alt:bool,
	 *   reason:string
	 * }
	 */
	public static function decide_colors( array $sample, array $authored ): array {
		$luma = isset( $sample['luma'] ) ? (float) $sample['luma'] : 0.5;
		$var  = isset( $sample['variance'] ) ? (float) $sample['variance'] : 0.0;

		$color     = self::norm_hex( $authored['color'] ?? '#ffffff', '#ffffff' );
		$color_alt = self::norm_hex( $authored['color_alt'] ?? '', '' );
		$bg_on     = ! empty( $authored['bg'] );
		$bg_color  = self::norm_hex( $authored['bg_color'] ?? '#000000', '#000000' );
		$bg_alt    = self::norm_hex( $authored['bg_color_alt'] ?? '', '' );
		$bg_op     = isset( $authored['bg_opacity'] ) ? (int) $authored['bg_opacity'] : 55;
		$bg_op     = max( 0, min( 100, $bg_op ) );

		$c_primary = self::contrast_vs_luma( $color, $luma );
		$used_alt  = false;
		$reason    = 'keep_primary';

		// Primary already readable → do not touch colors (even if adaptive is on).
		if ( $c_primary >= self::MIN_CONTRAST && $var < 0.08 ) {
			return [
				'color'          => $color,
				'bg'             => $bg_on,
				'bg_color'       => $bg_color,
				'bg_opacity'     => $bg_op,
				'used_alt'       => false,
				'use_stroke'     => false,
				'stroke'         => isset( $authored['stroke'] ) ? max( 0, (int) $authored['stroke'] ) : 0,
				'stroke_opacity' => isset( $authored['stroke_opacity'] ) ? max( 0, min( 100, (int) $authored['stroke_opacity'] ) ) : 100,
				'reason'         => 'primary_ok',
			];
		}

		// Try alternate fill when provided and clearly better.
		if ( $color_alt !== '' ) {
			$c_alt = self::contrast_vs_luma( $color_alt, $luma );
			if ( $c_alt >= $c_primary + 0.35 && $c_alt >= self::MIN_CONTRAST * 0.9 ) {
				$color     = $color_alt;
				$c_primary = $c_alt;
				$used_alt  = true;
				$reason    = 'alt_fill';
				if ( $bg_alt !== '' ) {
					$bg_color = $bg_alt;
				}
			}
		}

		// Still weak / busy zone → either soft plate ≤20% OR stroke veil — never both.
		$need_help = ( $c_primary < self::MIN_CONTRAST ) || ( $var > 0.06 && $c_primary < self::MIN_CONTRAST + 0.8 );
		$stroke_w  = isset( $authored['stroke'] ) ? max( 0, (int) $authored['stroke'] ) : 0;
		$stroke_op = isset( $authored['stroke_opacity'] ) ? max( 0, min( 100, (int) $authored['stroke_opacity'] ) ) : 100;
		$stroke_op_alt = array_key_exists( 'stroke_opacity_alt', $authored ) && $authored['stroke_opacity_alt'] !== null && $authored['stroke_opacity_alt'] !== ''
			? max( 0, min( 100, (int) $authored['stroke_opacity_alt'] ) )
			: '';
		$use_stroke_veil = false;
		if ( $need_help && $stroke_w > 0 ) {
			// Prefer stroke path when outline is authored — do not also enable soft bg.
			$use_stroke_veil = true;
			// Thickness at least 5px for adaptive stroke veil.
			$stroke_w = max( self::STROKE_WIDTH_MIN, min( self::STROKE_WIDTH_MAX, $stroke_w ) );
			if ( $used_alt && $stroke_op_alt !== '' ) {
				$stroke_op = max( 0, min( 100, (int) $stroke_op_alt ) );
			} elseif ( $stroke_op <= 0 ) {
				$stroke_op = 100;
			} else {
				$stroke_op = max( 0, min( 100, $stroke_op ) );
			}
			$reason = $used_alt ? 'alt_fill_stroke' : 'stroke_veil';
		} elseif ( $need_help ) {
			$bg_on = true;
			// Plate opposite to text polarity for a thin veil.
			$text_dark = self::hex_luma( $color ) < 0.55;
			if ( ! $used_alt || $bg_alt === '' ) {
				$bg_color = $text_dark ? '#ffffff' : '#000000';
			}
			$bg_op = min( self::BG_OPACITY_CAP, max( 10, $bg_op > 0 && $bg_op <= self::BG_OPACITY_CAP ? $bg_op : 16 ) );
			$reason = $used_alt ? 'alt_fill_soft_bg' : 'soft_bg';
		}

		return [
			'color'          => $color,
			'bg'             => $bg_on,
			'bg_color'       => $bg_color,
			'bg_opacity'     => $bg_op,
			'used_alt'       => $used_alt,
			'use_stroke'     => $use_stroke_veil,
			'stroke'         => $stroke_w,
			'stroke_opacity' => $stroke_op,
			'reason'         => $reason,
		];
	}

	/**
	 * Legacy helper for kind=adaptive presets without authored pairs.
	 *
	 * @param array{luma:float,variance:float} $sample
	 * @return array{color:string,stroke_color:string,shadow:int,shift_top:float}
	 */
	public static function style_from_sample( array $sample ): array {
		$dark_bg = ( $sample['luma'] ?? 0.5 ) < self::LUMA_DARK;
		$color   = $dark_bg ? '#ffffff' : '#111111';
		// Stroke left unchanged by adaptive color path; keep key for BC only.
		$stroke  = $dark_bg ? '#000000' : '#ffffff';
		$shadow  = 0;
		$var     = $sample['variance'] ?? 0.0;
		if ( $var > 0.04 || ( ( $sample['luma'] ?? 0.5 ) > 0.35 && ( $sample['luma'] ?? 0.5 ) < 0.65 ) ) {
			$shadow = $dark_bg ? 40 : 30;
		}
		$shift_top = 0.0;
		if ( $var > 0.06 ) {
			$shift_top = $dark_bg ? -1.5 : 1.5;
		}
		return [
			'color'        => $color,
			'stroke_color' => $stroke,
			'shadow'       => $shadow,
			'shift_top'    => $shift_top,
		];
	}

	/**
	 * Suggest alternate hex for a primary (UI auto-pick).
	 * Light primary → near-black alt; dark primary → warm off-white.
	 */
	public static function suggest_alt_hex( string $primary ): string {
		$primary = self::norm_hex( $primary, '#ffffff' );
		return self::hex_luma( $primary ) >= 0.55 ? '#1A1512' : '#FFF8F0';
	}

	public static function suggest_bg_alt_hex( string $bg_primary ): string {
		$bg_primary = self::norm_hex( $bg_primary, '#000000' );
		return self::hex_luma( $bg_primary ) >= 0.55 ? '#111111' : '#F5F5F5';
	}

	/**
	 * @param list<array{0:int,1:int,2:int}> $pixels
	 * @return array{luma:float,variance:float}
	 */
	public static function sample_stats( array $pixels ): array {
		if ( $pixels === [] ) {
			return [ 'luma' => 0.5, 'variance' => 0.0 ];
		}
		$n    = 0;
		$sum  = 0.0;
		$sum2 = 0.0;
		foreach ( $pixels as $p ) {
			$r = max( 0, min( 255, (int) $p[0] ) ) / 255.0;
			$g = max( 0, min( 255, (int) $p[1] ) ) / 255.0;
			$b = max( 0, min( 255, (int) $p[2] ) ) / 255.0;
			$y = 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
			$sum  += $y;
			$sum2 += $y * $y;
			$n++;
		}
		$mean = $sum / $n;
		$var  = max( 0.0, ( $sum2 / $n ) - ( $mean * $mean ) );
		return [ 'luma' => $mean, 'variance' => $var ];
	}

	/**
	 * @return list<array{0:int,1:int,2:int}>
	 */
	public static function sample_imagick( \Imagick $im, float $left_pct, float $top_pct, float $box_w_pct, float $box_h_pct ): array {
		$w = $im->getImageWidth();
		$h = $im->getImageHeight();
		if ( $w < 2 || $h < 2 ) {
			return [];
		}
		$x0 = (int) max( 0, floor( $w * ( max( 0.0, min( 100.0, $left_pct ) ) / 100.0 ) ) );
		$y0 = (int) max( 0, floor( $h * ( max( 0.0, min( 100.0, $top_pct ) ) / 100.0 ) ) );
		$bw = (int) max( 4, round( $w * ( max( 1.0, min( 100.0, $box_w_pct ) ) / 100.0 ) ) );
		$bh = (int) max( 4, round( $h * ( max( 1.0, min( 100.0, $box_h_pct ) ) / 100.0 ) ) );
		$x1 = min( $w, $x0 + $bw );
		$y1 = min( $h, $y0 + $bh );
		$step_x = max( 1, (int) floor( ( $x1 - $x0 ) / 12 ) );
		$step_y = max( 1, (int) floor( ( $y1 - $y0 ) / 8 ) );
		$out    = [];
		for ( $y = $y0; $y < $y1; $y += $step_y ) {
			for ( $x = $x0; $x < $x1; $x += $step_x ) {
				try {
					$px = $im->getImagePixelColor( $x, $y );
					$c = method_exists( $px, 'getColor' ) ? $px->getColor( true ) : $px->getColor();
					$r = isset( $c['r'] ) ? (float) $c['r'] : 0.0;
					$g = isset( $c['g'] ) ? (float) $c['g'] : 0.0;
					$b = isset( $c['b'] ) ? (float) $c['b'] : 0.0;
					if ( $r <= 1.0 && $g <= 1.0 && $b <= 1.0 ) {
						$r *= 255.0;
						$g *= 255.0;
						$b *= 255.0;
					}
					$out[] = [ (int) round( $r ), (int) round( $g ), (int) round( $b ) ];
				} catch ( \Throwable $e ) {
					// skip
				}
			}
		}
		return $out;
	}

	/**
	 * @param resource|\GdImage $im
	 * @return list<array{0:int,1:int,2:int}>
	 */
	public static function sample_gd( $im, float $left_pct, float $top_pct, float $box_w_pct, float $box_h_pct ): array {
		$w = imagesx( $im );
		$h = imagesy( $im );
		if ( $w < 2 || $h < 2 ) {
			return [];
		}
		$x0 = (int) max( 0, floor( $w * ( max( 0.0, min( 100.0, $left_pct ) ) / 100.0 ) ) );
		$y0 = (int) max( 0, floor( $h * ( max( 0.0, min( 100.0, $top_pct ) ) / 100.0 ) ) );
		$bw = (int) max( 4, round( $w * ( max( 1.0, min( 100.0, $box_w_pct ) ) / 100.0 ) ) );
		$bh = (int) max( 4, round( $h * ( max( 1.0, min( 100.0, $box_h_pct ) ) / 100.0 ) ) );
		$x1 = min( $w, $x0 + $bw );
		$y1 = min( $h, $y0 + $bh );
		$step_x = max( 1, (int) floor( ( $x1 - $x0 ) / 12 ) );
		$step_y = max( 1, (int) floor( ( $y1 - $y0 ) / 8 ) );
		$out    = [];
		for ( $y = $y0; $y < $y1; $y += $step_y ) {
			for ( $x = $x0; $x < $x1; $x += $step_x ) {
				$rgb = imagecolorat( $im, $x, $y );
				if ( $rgb === false ) {
					continue;
				}
				$out[] = [ ( $rgb >> 16 ) & 0xFF, ( $rgb >> 8 ) & 0xFF, $rgb & 0xFF ];
			}
		}
		return $out;
	}

	private static function contrast_vs_luma( string $hex, float $bg_luma ): float {
		$t = self::hex_luma( $hex );
		$l1 = max( $t, $bg_luma );
		$l2 = min( $t, $bg_luma );
		return ( $l1 + 0.05 ) / ( $l2 + 0.05 );
	}

	private static function hex_luma( string $hex ): float {
		$hex = ltrim( $hex, '#' );
		if ( strlen( $hex ) === 3 ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		if ( strlen( $hex ) < 6 ) {
			return 0.5;
		}
		$r = hexdec( substr( $hex, 0, 2 ) ) / 255.0;
		$g = hexdec( substr( $hex, 2, 2 ) ) / 255.0;
		$b = hexdec( substr( $hex, 4, 2 ) ) / 255.0;
		return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
	}

	private static function norm_hex( string $raw, string $fallback ): string {
		$raw = trim( $raw );
		if ( $raw === '' ) {
			return $fallback;
		}
		if ( $raw[0] !== '#' ) {
			$raw = '#' . $raw;
		}
		if ( ! preg_match( '/^#[0-9A-Fa-f]{6}$/', $raw ) && ! preg_match( '/^#[0-9A-Fa-f]{3}$/', $raw ) ) {
			return $fallback;
		}
		return strtoupper( $raw );
	}
}
