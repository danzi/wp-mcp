<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Infrastructure\Image;

use EasyMCP\ImageStudio\Domain\Exception\StudioException;
use EasyMCP\ImageStudio\Domain\Layout\LayoutAdaptive;
use EasyMCP\ImageStudio\Domain\Pipeline\CaptionConfig;

final class TextOverlay {

	/**
	 * @param array<string, mixed> $opts
	 */
	public static function should_draw( array $opts ): bool {
		return CaptionConfig::draw_items( $opts ) !== [];
	}


	/**
	 * Lightweight debug when EMIS_DEBUG / emis_debug is on (same gate as WpLogger).
	 *
	 * @param array<string, mixed> $context
	 */
	private static function debug( string $message, array $context = [] ): void {
		$on = defined( 'EMIS_DEBUG' ) ? (bool) EMIS_DEBUG : (bool) get_option( 'emis_debug', false );
		if ( ! $on ) {
			return;
		}
		$line = '[EMIS][debug][caption] ' . $message;
		if ( $context !== [] ) {
			$encoded = function_exists( 'wp_json_encode' ) ? wp_json_encode( $context ) : json_encode( $context );
			if ( is_string( $encoded ) ) {
				$line .= ' ' . $encoded;
			}
		}
		error_log( $line );
	}

	/**
	 * @return array{mem_mb:float,peak_mb:float}
	 */
	private static function mem_snap(): array {
		return [
			'mem_mb'  => round( memory_get_usage( true ) / 1048576, 2 ),
			'peak_mb' => round( memory_get_peak_usage( true ) / 1048576, 2 ),
		];
	}


	/**
	 * @param array<string, mixed> $opts
	 */
	public static function annotate_imagick( \Imagick $im, array $opts ): void {
		$items = CaptionConfig::draw_items( $opts );
		$t0    = microtime( true );
		self::debug(
			'annotate_imagick start',
			array_merge(
				[
					'items'  => count( $items ),
					'width'  => $im->getImageWidth(),
					'height' => $im->getImageHeight(),
				],
				self::mem_snap()
			)
		);
		$i = 0;
		foreach ( $items as $item ) {
			++$i;
			// Build flat config from the item itself — do not re-merge full opts
			// (re-merge could clear caption_text when caption_items is empty after sanitize).
			$flat = array_merge(
				CaptionConfig::defaults(),
				CaptionConfig::item_to_flat( $item ),
				self::overflow_flat( $item ),
				[
					'caption'             => true,
					'caption_items'       => [ $item ],
					// Propagate global stroke engine settings from pipeline opts.
					'stroke_native_max'   => isset( $opts['stroke_native_max'] ) ? (int) $opts['stroke_native_max'] : 11,
					'stroke_thick_method' => isset( $opts['stroke_thick_method'] ) ? (string) $opts['stroke_thick_method'] : 'native',
				]
			);
			$one_t0 = microtime( true );
			try {
				self::annotate_imagick_one( $im, $flat );
			} catch ( \Throwable $e ) {
				self::debug(
					'annotate_imagick_one FAILED',
					[
						'item'    => $i,
						'message' => $e->getMessage(),
						'class'   => get_class( $e ),
						'ms'      => (int) round( ( microtime( true ) - $one_t0 ) * 1000 ),
					]
				);
				throw $e;
			}
			self::debug(
				'annotate_imagick_one done',
				[
					'item' => $i,
					'ms'   => (int) round( ( microtime( true ) - $one_t0 ) * 1000 ),
				]
			);
		}
		self::debug(
			'annotate_imagick end',
			array_merge(
				[
					'items' => count( $items ),
					'ms'    => (int) round( ( microtime( true ) - $t0 ) * 1000 ),
				],
				self::mem_snap()
			)
		);
	}

	/**
	 * @param array<string, mixed> $opts
	 */
	private static function annotate_imagick_one( \Imagick $im, array $opts ): void {
		$cfg  = self::apply_adaptive_imagick( $im, $opts );
		// Preset px sizes are designed for a ~1920 long-edge frame (same as layout canvas).
		// Scale to actual host so 732×1130 wrap/rows match the editor preview.
		$cfg  = self::scale_cfg_for_host( $cfg, $im->getImageWidth(), $im->getImageHeight() );
		$cfg  = self::bake_float_offset( $cfg );
		$text = self::utf8( (string) ( $cfg['caption_text'] ?? '' ) );
		if ( $text === '' ) {
			return;
		}
		$bold      = ! empty( $cfg['caption_bold'] );
		$italic    = ! empty( $cfg['caption_italic'] );
		$underline = ! empty( $cfg['caption_underline'] );
		$custom    = (string) ( $cfg['caption_font_custom'] ?? '' );
		$font_key  = (string) ( $cfg['caption_font'] ?? 'sans' );
		$font      = FontResolver::path( $font_key, $bold, $italic, $custom );
		$falls     = FontResolver::fallbacks( $font );
		// Fake bold when a real bold face is missing (custom file, or bold path == regular path).
		$fake = false;
		if ( $bold ) {
			if ( $font_key === 'custom' || $custom !== '' ) {
				$fake = true;
			} else {
				try {
					$regular = FontResolver::path( $font_key, false, $italic, $custom );
					$fake    = ( $regular === $font );
				} catch ( \Throwable $e ) {
					$fake = true;
				}
			}
		}
		$stroke  = (int) $cfg['caption_stroke'];
		$text_len = function_exists( 'mb_strlen' ) ? (int) mb_strlen( $text, 'UTF-8' ) : strlen( $text );
		self::debug(
			'imagick_one prepare',
			[
				'font_key'  => $font_key,
				'font'      => $font,
				'falls'     => count( $falls ),
				'bold'      => $bold,
				'fake_bold' => $fake,
				'stroke'    => $stroke,
				'text_len'  => $text_len,
				'text_preview' => function_exists( 'mb_substr' ) ? mb_substr( $text, 0, 80, 'UTF-8' ) : substr( $text, 0, 80 ),
				'shadow'    => (int) ( $cfg['caption_shadow'] ?? 0 ),
				'host'      => $im->getImageWidth() . 'x' . $im->getImageHeight(),
			]
		);
		$fit_t0  = microtime( true );
		$fit     = self::fit_text_box( $im->getImageWidth(), $im->getImageHeight(), $cfg, $text );
		self::debug(
			'imagick_one fit',
			[
				'ms'         => (int) round( ( microtime( true ) - $fit_t0 ) * 1000 ),
				'size'       => $fit['size'] ?? null,
				'max_w'      => $fit['max_w'] ?? null,
				'line_limit' => $fit['line_limit'] ?? null,
				'expand'     => ! empty( $fit['expand'] ),
			]
		);
		$size    = $fit['size'];
		$text    = $fit['text'];
		$origin  = self::origin( $im->getImageWidth(), $im->getImageHeight(), $cfg );
		if ( method_exists( $im, 'setOption' ) ) {
			$im->setOption( 'encoding', 'UTF-8' );
		}
		$missing = static function ( string $path, string $ch ) use ( $im, $size ): bool {
			return self::imagick_missing( $im, $path, $ch, $size );
		};
		// Real font metrics wrap so zone fit matches the layout canvas proportions.
		$ls_wrap = isset( $cfg['caption_letter_spacing'] ) ? (int) $cfg['caption_letter_spacing'] : 0;
		$lines = self::wrap_lines_imagick( $im, $font, $falls, $missing, self::lines( $text ), $fit['max_w'], $size, $fake, $ls_wrap );
		$limit = isset( $fit['line_limit'] ) ? (int) $fit['line_limit'] : 0;
		if ( $limit > 0 && count( $lines ) > $limit ) {
			$lines = array_slice( $lines, 0, $limit );
		}
		$layout = self::imagick_layout( $im, $font, $falls, $missing, $lines, $origin[0], $origin[1], $size, $stroke, $fake );
		$layout = self::apply_type_layout( $layout, $cfg, $size, $lines );
		$layout = self::apply_zone_box( $layout, $cfg, $im->getImageWidth(), $im->getImageHeight() );
		$layout = self::apply_line_align( $layout, $cfg );
		$letter_sp = isset( $layout['letter_spacing'] ) ? (int) $layout['letter_spacing'] : ( isset( $cfg['caption_letter_spacing'] ) ? (int) $cfg['caption_letter_spacing'] : 0 );
		$text_a   = max( 0.0, min( 1.0, ( (int) ( $cfg['caption_opacity'] ?? 100 ) ) / 100 ) );
		$stroke_a = max( 0.0, min( 1.0, ( (int) ( $cfg['caption_stroke_opacity'] ?? 100 ) ) / 100 ) );
		$fill_rgb = self::rgb( (string) ( $cfg['caption_color'] ?? '#ffffff' ) );
		// Solid rgb + FillOpacity: rgba() fill is ignored on some Imagick builds (invisible text).
		$fill     = new \ImagickPixel( sprintf( 'rgb(%d,%d,%d)', $fill_rgb[0], $fill_rgb[1], $fill_rgb[2] ) );
		$edge     = null;
		if ( $stroke > 0 ) {
			$edge_rgb = self::rgb( (string) ( $cfg['caption_stroke_color'] ?? '#000000' ) );
			$edge     = new \ImagickPixel( sprintf( 'rgb(%d,%d,%d)', $edge_rgb[0], $edge_rgb[1], $edge_rgb[2] ) );
		}
		$shadow  = max( 0, min( 100, (int) ( $cfg['caption_shadow'] ?? 0 ) ) );
		$sh_ang  = (float) ( $cfg['caption_shadow_angle'] ?? 135 );
		$sh_blur = max( 0, min( 50, (int) ( $cfg['caption_shadow_blur'] ?? 0 ) ) );
		$rot     = fmod( (float) ( $cfg['caption_rotation'] ?? 0 ), 360.0 );
		if ( $rot < 0 ) {
			$rot += 360.0;
		}
		// Background has its own angle; omit / null → same as text (legacy).
		if ( array_key_exists( 'caption_bg_rotation', $cfg ) && $cfg['caption_bg_rotation'] !== null && $cfg['caption_bg_rotation'] !== '' ) {
			$bg_rot = fmod( (float) $cfg['caption_bg_rotation'], 360.0 );
			if ( $bg_rot < 0 ) {
				$bg_rot += 360.0;
			}
		} else {
			$bg_rot = $rot;
		}
		$soff  = self::shadow_offset( $shadow, $sh_ang, $size, $cfg );
		$shift = self::bold_offsets( $fake, $size );
		$box   = $layout['box'];
		$do_bg = ! empty( $cfg['caption_bg'] ) && (int) ( $cfg['caption_bg_opacity'] ?? 0 ) > 0;
		$bg_pad = $do_bg ? max( 0, (int) ( $cfg['caption_bg_padding'] ?? 0 ) ) : 0;
		// Always render on a tight layer (avoids full-frame shadow blur hang on large hosts).
		$pad = max( 8, (int) ceil( $size * 0.5 ) );
		if ( $soff !== null ) {
			$pad += (int) max( abs( $soff[0] ), abs( $soff[1] ) );
		}
		$pad += $sh_blur + ( $stroke > 0 ? max( $stroke, (int) round( $stroke * 2 ) ) : 0 ) + $bg_pad;
		$bw = max( 1, $box[2] - $box[0] + $pad * 2 );
		$bh = max( 1, $box[3] - $box[1] + $pad * 2 );
		// Guard against absurd layer sizes.
		$bw = min( $bw, 4000 );
		$bh = min( $bh, 4000 );
		$layer = new \Imagick();
		$layer->newImage( $bw, $bh, new \ImagickPixel( 'transparent' ) );
		if ( method_exists( $layer, 'setImageAlphaChannel' ) && defined( 'Imagick::ALPHACHANNEL_ACTIVATE' ) ) {
			$layer->setImageAlphaChannel( \Imagick::ALPHACHANNEL_ACTIVATE );
		}
		$layer->setImageBackgroundColor( new \ImagickPixel( 'transparent' ) );
		$layer->setImageColorspace( \Imagick::COLORSPACE_SRGB );
		// Stroke must never cover the glyph fill. Always isolate stroke + fill on their own
		// layers when stroke is active so fill is composited strictly on top (even at full
		// opacity / single offset). Also use a fill layer for semi-transparent fake-bold.
		$stroke_draw_w    = $stroke > 0 ? max( 1, (int) round( $stroke * 2 ) ) : 0;
		$use_stroke_layer = $stroke > 0 && $stroke_draw_w > 0;
		// Separate fill whenever stroke is present (text on top of outline) or fake-bold
		// would stack semi-transparent draws into an opaque mess.
		$use_fill_layer = ( $stroke > 0 && $stroke_draw_w > 0 ) || ( $fake && $text_a < 0.999 );
		$fill_layer     = null;
		if ( $use_fill_layer ) {
			$fill_layer = new \Imagick();
			$fill_layer->newImage( $bw, $bh, new \ImagickPixel( 'transparent' ) );
			if ( method_exists( $fill_layer, 'setImageAlphaChannel' ) && defined( 'Imagick::ALPHACHANNEL_ACTIVATE' ) ) {
				$fill_layer->setImageAlphaChannel( \Imagick::ALPHACHANNEL_ACTIVATE );
			}
			$fill_layer->setImageBackgroundColor( new \ImagickPixel( 'transparent' ) );
			$fill_layer->setImageColorspace( \Imagick::COLORSPACE_SRGB );
		}
		// Stroke: fill covers the inner half of Imagick stroke → draw 2× so outer ring ≈ authored px.
		// Always use stroke_layer so multi-offset + opacity never bake into the fill glyphs.
		$stroke_layer = null;
		if ( $use_stroke_layer ) {
			$stroke_layer = new \Imagick();
			$stroke_layer->newImage( $bw, $bh, new \ImagickPixel( 'transparent' ) );
			if ( method_exists( $stroke_layer, 'setImageAlphaChannel' ) && defined( 'Imagick::ALPHACHANNEL_ACTIVATE' ) ) {
				$stroke_layer->setImageAlphaChannel( \Imagick::ALPHACHANNEL_ACTIVATE );
			}
			$stroke_layer->setImageBackgroundColor( new \ImagickPixel( 'transparent' ) );
			$stroke_layer->setImageColorspace( \Imagick::COLORSPACE_SRGB );
		}
		$ox = -$box[0] + $pad;
		$oy = -$box[1] + $pad;

		// Background: own layer when angle differs from text; else same layer (rotates together).
		$bg_separate = $do_bg && abs( $bg_rot - $rot ) > 0.01 && abs( abs( $bg_rot - $rot ) - 360.0 ) > 0.01;
		if ( $do_bg && ! $bg_separate ) {
			self::imagick_bg_on_layer( $layer, $box, $cfg, $pad );
		} elseif ( $do_bg && $bg_separate ) {
			$bg_layer = new \Imagick();
			$bg_layer->newImage( $bw, $bh, new \ImagickPixel( 'transparent' ) );
			if ( method_exists( $bg_layer, 'setImageAlphaChannel' ) && defined( 'Imagick::ALPHACHANNEL_ACTIVATE' ) ) {
				$bg_layer->setImageAlphaChannel( \Imagick::ALPHACHANNEL_ACTIVATE );
			}
			$bg_layer->setImageBackgroundColor( new \ImagickPixel( 'transparent' ) );
			$bg_layer->setImageColorspace( \Imagick::COLORSPACE_SRGB );
			self::imagick_bg_on_layer( $bg_layer, $box, $cfg, $pad );
			if ( abs( $bg_rot ) > 0.01 && abs( $bg_rot - 360.0 ) > 0.01 ) {
				$bg_layer->rotateImage( new \ImagickPixel( 'transparent' ), $bg_rot );
				if ( method_exists( $bg_layer, 'setImagePage' ) ) {
					$bg_layer->setImagePage( 0, 0, 0, 0 );
				}
				$cx = (int) round( ( $box[0] + $box[2] ) / 2 );
				$cy = (int) round( ( $box[1] + $box[3] ) / 2 );
				$bx = (int) round( $cx - $bg_layer->getImageWidth() / 2 );
				$by = (int) round( $cy - $bg_layer->getImageHeight() / 2 );
			} else {
				$bx = $box[0] - $pad;
				$by = $box[1] - $pad;
			}
			$im->compositeImage( $bg_layer, \Imagick::COMPOSITE_OVER, $bx, $by );
			$bg_layer->clear();
			$bg_layer->destroy();
		}

		if ( $shadow > 0 && $soff !== null ) {
			$sa = $text_a * ( $shadow / 100.0 ) * 0.65;
			$shadow_fill = new \ImagickPixel( sprintf( 'rgba(0,0,0,%.3f)', $sa ) );
			$sh_layer = new \Imagick();
			$sh_layer->newImage( $bw, $bh, new \ImagickPixel( 'transparent' ) );
			$sh_layer->setImageColorspace( \Imagick::COLORSPACE_SRGB );
			foreach ( $lines as $i => $line ) {
				$x    = ( isset( $layout['line_x'][ $i ] ) ? (int) $layout['line_x'][ $i ] : (int) $layout['left'] ) + $ox;
				$y    = $layout['base'] + $i * $layout['step'] + $oy;
				$runs = self::font_runs( $missing, $font, $falls, $line );
				foreach ( $runs as $run ) {
					$sp = self::imagick_pen( $run['font'], $size, $bold && ! $fake, $italic, $underline );
					$sp->setFillColor( $shadow_fill );
					$sp->setStrokeWidth( 0 );
					foreach ( $shift as $d ) {
						$sp->annotation( $x + $d[0] + $soff[0], $y + $d[1] + $soff[1], $run['text'] );
					}
					$sh_layer->drawImage( $sp );
					$m = $sh_layer->queryFontMetrics( $sp, $run['text'] === '' ? ' ' : $run['text'] );
					$w = is_array( $m ) && isset( $m['textWidth'] ) ? (int) ceil( (float) $m['textWidth'] ) : 0;
					$sp->destroy();
					$x += max( 0, $w ) + ( $fake ? $shift[ count( $shift ) - 1 ][0] : 0 );
				}
			}
			if ( $sh_blur > 0 ) {
				$rad = (float) min( 30, $sh_blur );
				$sig = max( 0.5, $rad / 2.0 );
				try {
					$sh_layer->blurImage( $rad, $sig );
				} catch ( \Throwable $e ) {
					try {
						$sh_layer->gaussianBlurImage( $rad, $sig );
					} catch ( \Throwable $e2 ) {
					}
				}
			}
			$layer->compositeImage( $sh_layer, \Imagick::COMPOSITE_OVER, 0, 0 );
			$sh_layer->clear();
			$sh_layer->destroy();
		}

		foreach ( $lines as $i => $line ) {
			$x0   = ( isset( $layout['line_x'][ $i ] ) ? (int) $layout['line_x'][ $i ] : (int) $layout['left'] ) + $ox;
			$x    = $x0;
			$y    = $layout['base'] + $i * $layout['step'] + $oy;
			$runs = self::font_runs( $missing, $font, $falls, $line );
			foreach ( $runs as $run ) {
				// Two-pass: stroke under, fill on top.
				// Engine settings (global): stroke_native_max + stroke_thick_method.
				// - native (recommended): Imagick path-stroke + fill on top (O(1), IM best practice)
				// - morphology: dilate alpha mask of the glyph (smooth halo)
				// - ring: multi-offset outer ring (legacy, O(stroke²), very slow when thick)
				if ( $edge instanceof \ImagickPixel && $stroke > 0 && $stroke_a > 0.001 ) {
					$stroke_target = $stroke_layer instanceof \Imagick ? $stroke_layer : $layer;
					$rad           = max( 1, $stroke );
					$native_max    = isset( $opts['stroke_native_max'] ) ? (int) $opts['stroke_native_max'] : 11;
					$native_max    = max( 0, min( 60, $native_max ) );
					$method        = isset( $opts['stroke_thick_method'] ) ? (string) $opts['stroke_thick_method'] : 'native';
					if ( ! in_array( $method, [ 'native', 'morphology', 'ring' ], true ) ) {
						$method = 'native';
					}
					$use_native = ( $rad <= $native_max ) || $method === 'native';

					if ( $use_native ) {
						// Standard IM approach: stroke pass (inward half will be covered by fill), then fill on top.
						$pen_s = self::imagick_pen( $run['font'], $size, $bold && ! $fake, $italic, false );
						if ( method_exists( $pen_s, 'setFillOpacity' ) ) {
							$pen_s->setFillOpacity( 0.0 );
						}
						$pen_s->setStrokeColor( $edge );
						$pen_s->setStrokeWidth( max( 1, (int) round( $rad * 2 ) ) );
						$pen_s->setStrokeAntialias( true );
						if ( method_exists( $pen_s, 'setStrokeOpacity' ) ) {
							$pen_s->setStrokeOpacity( 1.0 );
						}
						foreach ( $shift as $d ) {
							$pen_s->annotation( $x + $d[0], $y + $d[1], $run['text'] );
						}
						$stroke_target->drawImage( $pen_s );
						$pen_s->destroy();
					} elseif ( $method === 'morphology' && method_exists( $stroke_target, 'morphologyImage' ) ) {
						// Draw solid glyph mask, dilate alpha, colorize as outline.
						$mask = new \Imagick();
						$mask->newImage( $bw, $bh, new \ImagickPixel( 'transparent' ) );
						if ( method_exists( $mask, 'setImageAlphaChannel' ) && defined( 'Imagick::ALPHACHANNEL_ACTIVATE' ) ) {
							$mask->setImageAlphaChannel( \Imagick::ALPHACHANNEL_ACTIVATE );
						}
						$mask->setImageColorspace( \Imagick::COLORSPACE_SRGB );
						$pen_m = self::imagick_pen( $run['font'], $size, $bold && ! $fake, $italic, false );
						$pen_m->setFillColor( new \ImagickPixel( 'white' ) );
						$pen_m->setStrokeWidth( 0 );
						foreach ( $shift as $d ) {
							$pen_m->annotation( $x + $d[0], $y + $d[1], $run['text'] );
						}
						$mask->drawImage( $pen_m );
						$pen_m->destroy();
						try {
							// Disk radius ≈ authored stroke px.
							$kernel = \ImagickKernel::fromBuiltin( \Imagick::KERNEL_DISK, (string) max( 1, $rad ) );
							$mask->morphologyImage( \Imagick::MORPHOLOGY_DILATE, 1, $kernel );
						} catch ( \Throwable $e ) {
							// Fallback: native stroke if morphology fails.
							$pen_s = self::imagick_pen( $run['font'], $size, $bold && ! $fake, $italic, false );
							if ( method_exists( $pen_s, 'setFillOpacity' ) ) {
								$pen_s->setFillOpacity( 0.0 );
							}
							$pen_s->setStrokeColor( $edge );
							$pen_s->setStrokeWidth( max( 1, (int) round( $rad * 2 ) ) );
							$pen_s->setStrokeAntialias( true );
							foreach ( $shift as $d ) {
								$pen_s->annotation( $x + $d[0], $y + $d[1], $run['text'] );
							}
							$stroke_target->drawImage( $pen_s );
							$pen_s->destroy();
							$mask->clear();
							$mask->destroy();
							$mask = null;
						}
						if ( $mask instanceof \Imagick ) {
							// Tint white dilated mask with stroke color, keep alpha.
							$tint = new \Imagick();
							$tint->newImage( $bw, $bh, $edge );
							$tint->setImageAlphaChannel( \Imagick::ALPHACHANNEL_ACTIVATE );
							$tint->compositeImage( $mask, \Imagick::COMPOSITE_COPYOPACITY, 0, 0 );
							$stroke_target->compositeImage( $tint, \Imagick::COMPOSITE_OVER, 0, 0 );
							$tint->clear();
							$tint->destroy();
							$mask->clear();
							$mask->destroy();
						}
					} else {
						// Legacy multi-offset outer ring (expensive; only when explicitly chosen).
						$pen_s = self::imagick_pen( $run['font'], $size, $bold && ! $fake, $italic, false );
						$pen_s->setFillColor( $edge );
						if ( method_exists( $pen_s, 'setFillOpacity' ) ) {
							$pen_s->setFillOpacity( 1.0 );
						}
						$pen_s->setStrokeWidth( 0 );
						$rad2 = ( $rad - 0.5 ) * ( $rad - 0.5 );
						for ( $sx = -$rad; $sx <= $rad; $sx++ ) {
							for ( $sy = -$rad; $sy <= $rad; $sy++ ) {
								if ( $sx === 0 && $sy === 0 ) {
									continue;
								}
								if ( abs( $sx ) < $rad && abs( $sy ) < $rad && ( $sx * $sx + $sy * $sy ) < $rad2 ) {
									continue;
								}
								foreach ( $shift as $d ) {
									$pen_s->annotation( $x + $d[0] + $sx, $y + $d[1] + $sy, $run['text'] );
								}
							}
						}
						$stroke_target->drawImage( $pen_s );
						$pen_s->destroy();
					}
				}
				$pen = self::imagick_pen( $run['font'], $size, $bold && ! $fake, $italic, false );
				$pen->setFillColor( $fill );
				if ( method_exists( $pen, 'setFillOpacity' ) ) {
					// Full opacity on fill_layer; text alpha applied once at composite time.
					$pen->setFillOpacity( $use_fill_layer ? 1.0 : $text_a );
				}
				$pen->setStrokeWidth( 0 );
				$draw_target = $use_fill_layer && $fill_layer instanceof \Imagick ? $fill_layer : $layer;
				foreach ( $shift as $d ) {
					$pen->annotation( $x + $d[0], $y + $d[1], $run['text'] );
				}
				$draw_target->drawImage( $pen );
				$m = $draw_target->queryFontMetrics( $pen, $run['text'] === '' ? ' ' : $run['text'] );
				$w = is_array( $m ) && isset( $m['textWidth'] ) ? (int) ceil( (float) $m['textWidth'] ) : 0;
				$pen->destroy();
				$nch = function_exists( 'mb_strlen' ) ? max( 1, (int) mb_strlen( $run['text'] === '' ? ' ' : $run['text'], 'UTF-8' ) ) : max( 1, strlen( $run['text'] === '' ? ' ' : $run['text'] ) );
				$x += max( 0, $w ) + ( $fake ? $shift[ count( $shift ) - 1 ][0] : 0 ) + ( isset( $letter_sp ) && $letter_sp !== 0 && $nch > 1 ? $letter_sp * ( $nch - 1 ) : 0 );
			}
			if ( $underline ) {
				$ul_target = $use_fill_layer && $fill_layer instanceof \Imagick ? $fill_layer : $layer;
				self::imagick_underline( $ul_target, $x0, $x, $y, $size, $fill, $use_fill_layer ? 1.0 : $text_a );
			}
		}

		// Composite stroke under fill — text glyphs always sit on top of any outline.
		if ( $use_stroke_layer && $stroke_layer instanceof \Imagick ) {
			if ( $stroke_a < 0.999 && method_exists( $stroke_layer, 'evaluateImage' ) && defined( 'Imagick::EVALUATE_MULTIPLY' ) && defined( 'Imagick::CHANNEL_ALPHA' ) ) {
				try {
					$stroke_layer->evaluateImage( \Imagick::EVALUATE_MULTIPLY, $stroke_a, \Imagick::CHANNEL_ALPHA );
				} catch ( \Throwable $e ) {
				}
			}
			$layer->compositeImage( $stroke_layer, \Imagick::COMPOSITE_OVER, 0, 0 );
			$stroke_layer->clear();
			$stroke_layer->destroy();
		}
		if ( $use_fill_layer && $fill_layer instanceof \Imagick ) {
			if ( $text_a < 0.999 && method_exists( $fill_layer, 'evaluateImage' ) && defined( 'Imagick::EVALUATE_MULTIPLY' ) && defined( 'Imagick::CHANNEL_ALPHA' ) ) {
				try {
					$fill_layer->evaluateImage( \Imagick::EVALUATE_MULTIPLY, $text_a, \Imagick::CHANNEL_ALPHA );
				} catch ( \Throwable $e ) {
				}
			}
			$layer->compositeImage( $fill_layer, \Imagick::COMPOSITE_OVER, 0, 0 );
			$fill_layer->clear();
			$fill_layer->destroy();
		}

		if ( abs( $rot ) > 0.01 && abs( $rot - 360.0 ) > 0.01 ) {
			$layer->rotateImage( new \ImagickPixel( 'transparent' ), $rot );
			if ( method_exists( $layer, 'setImagePage' ) ) {
				$layer->setImagePage( 0, 0, 0, 0 );
			}
			$cx = (int) round( ( $box[0] + $box[2] ) / 2 );
			$cy = (int) round( ( $box[1] + $box[3] ) / 2 );
			$x  = (int) round( $cx - $layer->getImageWidth() / 2 );
			$y  = (int) round( $cy - $layer->getImageHeight() / 2 );
		} else {
			$x = $box[0] - $pad;
			$y = $box[1] - $pad;
		}
		$im->compositeImage( $layer, \Imagick::COMPOSITE_OVER, $x, $y );
		$layer->clear();
		$layer->destroy();
	}

	/**
	 * @param resource|\GdImage $im
	 * @param array<string, mixed> $opts
	 */
	public static function annotate_gd( $im, array $opts ): void {
		if ( ! function_exists( 'imagettftext' ) ) {
			throw new StudioException( 'GD FreeType is required to draw caption text.', 'caption_freetype' );
		}
		$items = CaptionConfig::draw_items( $opts );
		$t0    = microtime( true );
		self::debug(
			'annotate_gd start',
			array_merge(
				[
					'items'  => count( $items ),
					'width'  => imagesx( $im ),
					'height' => imagesy( $im ),
				],
				self::mem_snap()
			)
		);
		$i = 0;
		foreach ( $items as $item ) {
			++$i;
			$flat = array_merge(
				CaptionConfig::defaults(),
				CaptionConfig::item_to_flat( $item ),
				self::overflow_flat( $item ),
				[ 'caption' => true, 'caption_items' => [ $item ] ]
			);
			$one_t0 = microtime( true );
			try {
				self::annotate_gd_one( $im, $flat );
			} catch ( \Throwable $e ) {
				self::debug(
					'annotate_gd_one FAILED',
					[
						'item'    => $i,
						'message' => $e->getMessage(),
						'class'   => get_class( $e ),
						'ms'      => (int) round( ( microtime( true ) - $one_t0 ) * 1000 ),
					]
				);
				throw $e;
			}
			self::debug(
				'annotate_gd_one done',
				[
					'item' => $i,
					'ms'   => (int) round( ( microtime( true ) - $one_t0 ) * 1000 ),
				]
			);
		}
		self::debug(
			'annotate_gd end',
			array_merge(
				[
					'items' => count( $items ),
					'ms'    => (int) round( ( microtime( true ) - $t0 ) * 1000 ),
				],
				self::mem_snap()
			)
		);
	}

	/**
	 * Smart Layout overflow fields on a caption item → flat keys for draw.
	 *
	 * @param array<string, mixed> $item
	 * @return array<string, mixed>
	 */
	private static function overflow_flat( array $item ): array {
		$out = [];
		if ( isset( $item['box_w'] ) && $item['box_w'] !== null && (float) $item['box_w'] > 0 ) {
			$out['caption_box_w'] = (float) $item['box_w'];
		}
		if ( isset( $item['box_h'] ) && $item['box_h'] !== null && (float) $item['box_h'] > 0 ) {
			$out['caption_box_h'] = (float) $item['box_h'];
		}
		if ( isset( $item['max_lines'] ) && (int) $item['max_lines'] > 0 ) {
			$out['caption_max_lines'] = (int) $item['max_lines'];
		}
		if ( isset( $item['max_chars'] ) && (int) $item['max_chars'] > 0 ) {
			$out['caption_max_chars'] = (int) $item['max_chars'];
		}
		if ( ! empty( $item['adaptive'] ) ) {
			$out['caption_adaptive'] = true;
			// Prefer authored box for sampling; fall back to modest default region.
			if ( ! isset( $out['caption_box_w'] ) ) {
				$out['caption_box_w'] = 40.0;
			}
			if ( ! isset( $out['caption_box_h'] ) ) {
				$out['caption_box_h'] = 12.0;
			}
		}
		foreach ( [ 'h_align', 'v_align', 'letter_spacing', 'line_height', 'text_overflow', 'size_to_content' ] as $k ) {
			if ( array_key_exists( $k, $item ) && $item[ $k ] !== null && $item[ $k ] !== '' ) {
				$out[ 'caption_' . $k ] = $item[ $k ];
			}
		}
		// adaptive_color is authoritative; legacy `adaptive` only if flag absent.
		if ( array_key_exists( 'adaptive_color', $item ) ) {
			if ( ! empty( $item['adaptive_color'] ) ) {
				$out['caption_adaptive_color'] = true;
				$out['caption_adaptive']       = true;
			}
			// explicit false → leave adaptive off even if kind set adaptive
		} elseif ( ! empty( $item['adaptive'] ) ) {
			$out['caption_adaptive_color'] = true;
			$out['caption_adaptive']       = true;
		}
		if ( ! empty( $item['color_alt'] ) ) {
			$out['caption_color_alt'] = (string) $item['color_alt'];
		}
		if ( ! empty( $item['bg_color_alt'] ) ) {
			$out['caption_bg_color_alt'] = (string) $item['bg_color_alt'];
		}
		if ( array_key_exists( 'stroke_alt', $item ) && $item['stroke_alt'] !== null && $item['stroke_alt'] !== '' ) {
			$out['caption_stroke_alt'] = (int) $item['stroke_alt'];
		}
		if ( array_key_exists( 'stroke_opacity', $item ) && $item['stroke_opacity'] !== null && $item['stroke_opacity'] !== '' ) {
			$out['caption_stroke_opacity'] = max( 0, min( 100, (int) $item['stroke_opacity'] ) );
		}
		if ( ! empty( $item['stroke_color_alt'] ) ) {
			$out['caption_stroke_color_alt'] = (string) $item['stroke_color_alt'];
		}
		if ( array_key_exists( 'stroke_opacity_alt', $item ) && $item['stroke_opacity_alt'] !== null && $item['stroke_opacity_alt'] !== '' ) {
			$out['caption_stroke_opacity_alt'] = max( 0, min( 100, (int) $item['stroke_opacity_alt'] ) );
		}
		if ( array_key_exists( 'shadow_alt', $item ) && $item['shadow_alt'] !== null && $item['shadow_alt'] !== '' ) {
			$out['caption_shadow_alt'] = (int) $item['shadow_alt'];
		}
		if ( array_key_exists( 'shadow_angle_alt', $item ) && $item['shadow_angle_alt'] !== null && $item['shadow_angle_alt'] !== '' ) {
			$out['caption_shadow_angle_alt'] = (float) $item['shadow_angle_alt'];
		}
		if ( array_key_exists( 'shadow_blur_alt', $item ) && $item['shadow_blur_alt'] !== null && $item['shadow_blur_alt'] !== '' ) {
			$out['caption_shadow_blur_alt'] = (int) $item['shadow_blur_alt'];
		}
		if ( array_key_exists( 'shadow_offset_alt', $item ) && $item['shadow_offset_alt'] !== null && $item['shadow_offset_alt'] !== '' ) {
			$out['caption_shadow_offset_alt'] = (int) $item['shadow_offset_alt'];
		}
		return $out;
	}

		/**
	 * Adaptive text color: sample host under the zone; may switch to color_alt
	 * and/or enable a soft bg (≤20% opacity). When alt pair is used, also switches stroke/shadow alts if authored.
	 *
	 * @param array<string, mixed> $cfg
	 * @return array<string, mixed>
	 */

	/**
	 * When adaptive used the alt color pair, also switch outline + shadow to their alt values if authored.
	 *
	 * @param array<string, mixed> $cfg
	 * @param bool                 $used_alt
	 * @return array<string, mixed>
	 */
	private static function apply_alt_stroke_shadow( array $cfg, bool $used_alt ): array {
		if ( ! $used_alt ) {
			return $cfg;
		}
		// Width: only switch when alt is a positive thickness. 0 / empty = keep primary (or stroke-veil) width.
		if ( array_key_exists( 'caption_stroke_alt', $cfg ) && $cfg['caption_stroke_alt'] !== null && $cfg['caption_stroke_alt'] !== '' ) {
			$alt_w = max( 0, min( \EasyMCP\ImageStudio\Domain\Layout\LayoutAdaptive::STROKE_WIDTH_MAX, (int) $cfg['caption_stroke_alt'] ) );
			if ( $alt_w > 0 ) {
				$cfg['caption_stroke'] = $alt_w;
			}
		}
		if ( ! empty( $cfg['caption_stroke_color_alt'] ) ) {
			$cfg['caption_stroke_color'] = (string) $cfg['caption_stroke_color_alt'];
		}
		// Opacity alt: only when explicitly provided (including 0).
		if ( array_key_exists( 'caption_stroke_opacity_alt', $cfg ) && $cfg['caption_stroke_opacity_alt'] !== null && $cfg['caption_stroke_opacity_alt'] !== '' ) {
			$cfg['caption_stroke_opacity'] = max( 0, min( 100, (int) $cfg['caption_stroke_opacity_alt'] ) );
		}
		$has_shadow_alt = false;
		foreach ( [ 'caption_shadow_alt', 'caption_shadow_angle_alt', 'caption_shadow_blur_alt', 'caption_shadow_offset_alt' ] as $k ) {
			if ( array_key_exists( $k, $cfg ) && $cfg[ $k ] !== null && $cfg[ $k ] !== '' ) {
				$has_shadow_alt = true;
				break;
			}
		}
		if ( $has_shadow_alt ) {
			if ( array_key_exists( 'caption_shadow_alt', $cfg ) && $cfg['caption_shadow_alt'] !== null && $cfg['caption_shadow_alt'] !== '' ) {
				$cfg['caption_shadow'] = max( 0, min( 100, (int) $cfg['caption_shadow_alt'] ) );
			}
			if ( array_key_exists( 'caption_shadow_angle_alt', $cfg ) && $cfg['caption_shadow_angle_alt'] !== null && $cfg['caption_shadow_angle_alt'] !== '' ) {
				$cfg['caption_shadow_angle'] = (float) $cfg['caption_shadow_angle_alt'];
			}
			if ( array_key_exists( 'caption_shadow_blur_alt', $cfg ) && $cfg['caption_shadow_blur_alt'] !== null && $cfg['caption_shadow_blur_alt'] !== '' ) {
				$cfg['caption_shadow_blur'] = max( 0, (int) $cfg['caption_shadow_blur_alt'] );
			}
			if ( array_key_exists( 'caption_shadow_offset_alt', $cfg ) && $cfg['caption_shadow_offset_alt'] !== null && $cfg['caption_shadow_offset_alt'] !== '' ) {
				$cfg['caption_shadow_offset'] = max( 0, (int) $cfg['caption_shadow_offset_alt'] );
			}
		}
		return $cfg;
	}

	private static function apply_adaptive_imagick( \Imagick $im, array $cfg ): array {
		$on = ! empty( $cfg['caption_adaptive_color'] ) || ! empty( $cfg['caption_adaptive'] );
		if ( ! $on ) {
			return $cfg;
		}
		$left = (float) ( $cfg['caption_left'] ?? 4 );
		$top  = (float) ( $cfg['caption_top'] ?? 4 );
		$bw   = (float) ( $cfg['caption_box_w'] ?? 40 );
		$bh   = (float) ( $cfg['caption_box_h'] ?? 12 );
		$sample = LayoutAdaptive::sample_stats( LayoutAdaptive::sample_imagick( $im, $left, $top, $bw, $bh ) );
		$dec = LayoutAdaptive::decide_colors(
			$sample,
			[
				'color'              => (string) ( $cfg['caption_color'] ?? '#ffffff' ),
				'color_alt'          => (string) ( $cfg['caption_color_alt'] ?? '' ),
				'bg'                 => ! empty( $cfg['caption_bg'] ),
				'bg_color'           => (string) ( $cfg['caption_bg_color'] ?? '#000000' ),
				'bg_color_alt'       => (string) ( $cfg['caption_bg_color_alt'] ?? '' ),
				'bg_opacity'         => (int) ( $cfg['caption_bg_opacity'] ?? 55 ),
				'stroke'             => (int) ( $cfg['caption_stroke'] ?? 0 ),
				'stroke_opacity'     => (int) ( $cfg['caption_stroke_opacity'] ?? 100 ),
				'stroke_opacity_alt' => $cfg['caption_stroke_opacity_alt'] ?? '',
			]
		);
		$cfg['caption_color'] = $dec['color'];
		$cfg = self::apply_alt_stroke_shadow( $cfg, ! empty( $dec['used_alt'] ) );
		if ( ! empty( $dec['use_stroke'] ) ) {
			// Stroke veil last: thickness ≥5px; alt color may apply, but width never drops below min / to 0.
			$base_w = (int) ( $dec['stroke'] ?? $cfg['caption_stroke'] ?? 5 );
			$cfg['caption_stroke'] = max(
				\EasyMCP\ImageStudio\Domain\Layout\LayoutAdaptive::STROKE_WIDTH_MIN,
				min( \EasyMCP\ImageStudio\Domain\Layout\LayoutAdaptive::STROKE_WIDTH_MAX, max( $base_w, (int) ( $cfg['caption_stroke'] ?? 0 ) ) )
			);
			if ( ! array_key_exists( 'caption_stroke_opacity_alt', $cfg ) || $cfg['caption_stroke_opacity_alt'] === null || $cfg['caption_stroke_opacity_alt'] === '' || empty( $dec['used_alt'] ) ) {
				$cfg['caption_stroke_opacity'] = max( 0, min( 100, (int) ( $dec['stroke_opacity'] ?? $cfg['caption_stroke_opacity'] ?? 100 ) ) );
			}
		} elseif ( ! empty( $dec['bg'] ) ) {
			$cfg['caption_bg']         = true;
			$cfg['caption_bg_color']   = $dec['bg_color'];
			$cfg['caption_bg_opacity'] = $dec['bg_opacity'];
		}
		return $cfg;
	}


		/**
	 * GD: adaptive text color (same rules as Imagick)
	 * and/or enable a soft bg (≤20% opacity). When alt pair is used, also switches stroke/shadow alts if authored.
	 *
	 * @param array<string, mixed> $cfg
	 * @return array<string, mixed>
	 */
	private static function apply_adaptive_gd( $im, array $cfg ): array {
		$on = ! empty( $cfg['caption_adaptive_color'] ) || ! empty( $cfg['caption_adaptive'] );
		if ( ! $on ) {
			return $cfg;
		}
		$left = (float) ( $cfg['caption_left'] ?? 4 );
		$top  = (float) ( $cfg['caption_top'] ?? 4 );
		$bw   = (float) ( $cfg['caption_box_w'] ?? 40 );
		$bh   = (float) ( $cfg['caption_box_h'] ?? 12 );
		$sample = LayoutAdaptive::sample_stats( LayoutAdaptive::sample_gd( $im, $left, $top, $bw, $bh ) );
		$dec = LayoutAdaptive::decide_colors(
			$sample,
			[
				'color'              => (string) ( $cfg['caption_color'] ?? '#ffffff' ),
				'color_alt'          => (string) ( $cfg['caption_color_alt'] ?? '' ),
				'bg'                 => ! empty( $cfg['caption_bg'] ),
				'bg_color'           => (string) ( $cfg['caption_bg_color'] ?? '#000000' ),
				'bg_color_alt'       => (string) ( $cfg['caption_bg_color_alt'] ?? '' ),
				'bg_opacity'         => (int) ( $cfg['caption_bg_opacity'] ?? 55 ),
				'stroke'             => (int) ( $cfg['caption_stroke'] ?? 0 ),
				'stroke_opacity'     => (int) ( $cfg['caption_stroke_opacity'] ?? 100 ),
				'stroke_opacity_alt' => $cfg['caption_stroke_opacity_alt'] ?? '',
			]
		);
		$cfg['caption_color'] = $dec['color'];
		$cfg = self::apply_alt_stroke_shadow( $cfg, ! empty( $dec['used_alt'] ) );
		if ( ! empty( $dec['use_stroke'] ) ) {
			$base_w = (int) ( $dec['stroke'] ?? $cfg['caption_stroke'] ?? 5 );
			$cfg['caption_stroke'] = max(
				\EasyMCP\ImageStudio\Domain\Layout\LayoutAdaptive::STROKE_WIDTH_MIN,
				min( \EasyMCP\ImageStudio\Domain\Layout\LayoutAdaptive::STROKE_WIDTH_MAX, max( $base_w, (int) ( $cfg['caption_stroke'] ?? 0 ) ) )
			);
			if ( ! array_key_exists( 'caption_stroke_opacity_alt', $cfg ) || $cfg['caption_stroke_opacity_alt'] === null || $cfg['caption_stroke_opacity_alt'] === '' || empty( $dec['used_alt'] ) ) {
				$cfg['caption_stroke_opacity'] = max( 0, min( 100, (int) ( $dec['stroke_opacity'] ?? $cfg['caption_stroke_opacity'] ?? 100 ) ) );
			}
		} elseif ( ! empty( $dec['bg'] ) ) {
			$cfg['caption_bg']         = true;
			$cfg['caption_bg_color']   = $dec['bg_color'];
			$cfg['caption_bg_opacity'] = $dec['bg_opacity'];
		}
		return $cfg;
	}


				/**
	 * Design reference frame matching the layout canvas (long edge = 1920).
	 * Font size and other px styles in presets are authored against this frame;
	 * at render they scale to the actual host so wrap / rows match the canvas.
	 *
	 * @return array{0:int,1:int} ref_w, ref_h
	 */
	private static function design_ref_size( int $host_w, int $host_h ): array {
		if ( $host_w < 1 || $host_h < 1 ) {
			return [ 1080, 1080 ];
		}
		$ar = $host_w / $host_h;
		if ( $ar >= 1.0 ) {
			$ref_w = 1920;
			$ref_h = (int) max( 1, (int) round( 1920 / $ar ) );
		} else {
			$ref_h = 1920;
			$ref_w = (int) max( 1, (int) round( 1920 * $ar ) );
		}
		return [ $ref_w, $ref_h ];
	}

	/**
	 * Scale absolute px caption fields from design frame → host pixels.
	 *
	 * @param array<string, mixed> $cfg
	 * @return array<string, mixed>
	 */
	private static function scale_cfg_for_host( array $cfg, int $host_w, int $host_h ): array {
		[ $ref_w ] = self::design_ref_size( $host_w, $host_h );
		$scale = $host_w / max( 1.0, (float) $ref_w );
		if ( abs( $scale - 1.0 ) < 0.02 ) {
			return $cfg;
		}
		$keys = [
			'caption_size',
			'caption_stroke',
			'caption_bg_padding',
			'caption_bg_radius',
			'caption_shadow_blur',
			'caption_shadow_offset',
			'caption_letter_spacing',
		];
		foreach ( $keys as $k ) {
			if ( ! isset( $cfg[ $k ] ) || ! is_numeric( $cfg[ $k ] ) ) {
				continue;
			}
			$v = (float) $cfg[ $k ];
			if ( $k === 'caption_letter_spacing' ) {
				$cfg[ $k ] = (int) round( $v * $scale );
			} elseif ( $k === 'caption_size' ) {
				$cfg[ $k ] = max( 8, (int) round( $v * $scale ) );
			} else {
				$cfg[ $k ] = max( 0, (int) round( $v * $scale ) );
			}
		}
		return $cfg;
	}

	/**
	 * Resolve font size, wrap width (px) and max visible lines for the zone.
	 * Does NOT wrap text here — caller wraps with real font metrics (Imagick/GD).
	 *
	 * @param array<string, mixed> $cfg
	 * @return array{size:int,max_w:int,max_lines:int,line_limit:int,text:string,expand:bool}
	 */
	private static function fit_text_box( int $host_w, int $host_h, array $cfg, string $text ): array {
		$size = max( 8, (int) ( $cfg['caption_size'] ?? 28 ) );
		$origin = self::origin( $host_w, $host_h, $cfg );
		$overflow = isset( $cfg['caption_text_overflow'] ) ? (string) $cfg['caption_text_overflow'] : 'wrap';
		$is_expand = $overflow === 'expand';
		$max_chars = isset( $cfg['caption_max_chars'] ) ? (int) $cfg['caption_max_chars'] : 0;
		if ( $max_chars > 0 && ! $is_expand ) {
			if ( function_exists( 'mb_strlen' ) && function_exists( 'mb_substr' ) ) {
				if ( mb_strlen( $text, 'UTF-8' ) > $max_chars ) {
					$text = (string) mb_substr( $text, 0, $max_chars, 'UTF-8' );
				}
			} elseif ( strlen( $text ) > $max_chars ) {
				$text = substr( $text, 0, $max_chars );
			}
		}
		$box_w = isset( $cfg['caption_box_w'] ) ? (float) $cfg['caption_box_w'] : 0.0;
		$box_h = isset( $cfg['caption_box_h'] ) ? (float) $cfg['caption_box_h'] : 0.0;
		$max_lines = isset( $cfg['caption_max_lines'] ) ? max( 0, (int) $cfg['caption_max_lines'] ) : 0;
		$stroke_pad = max( 0, (int) ( $cfg['caption_stroke'] ?? 0 ) );
		$ls_pad     = max( 0, (int) ( $cfg['caption_letter_spacing'] ?? 0 ) );
		// Stroke centered on glyph edge — reserve 2×stroke. Extra ~6% for metric under-read (bold/custom).
		if ( $box_w > 0 ) {
			$zone_px = (int) max( 24, round( $host_w * ( min( 100.0, $box_w ) / 100.0 ) ) );
			$zone_px = min( $zone_px, max( 24, $host_w - $origin[0] - 8 ) );
			$max_w = max( 8, $zone_px - 2 * $stroke_pad );
		} else {
			$max_w = max( 8, $host_w - $origin[0] - 16 - 2 * $stroke_pad );
		}
		$max_w = max( 8, (int) floor( $max_w * 0.94 ) - min( $ls_pad * 4, (int) floor( $max_w * 0.05 ) ) );
		$lh = isset( $cfg['caption_line_height'] ) ? (float) $cfg['caption_line_height'] : 1.25;
		$lh = max( 0.8, min( 3.0, $lh ) );
		$line_h = (int) max( 1, round( $size * $lh ) );

		$line_limit = 0;
		if ( $is_expand ) {
			$top_px = $origin[1];
			$line_limit = max( 1, (int) floor( ( $host_h - $top_px ) / max( 1, $line_h ) ) );
			return [
				'size'       => $size,
				'max_w'      => $max_w,
				'max_lines'  => 0,
				'line_limit' => $line_limit,
				'text'       => $text,
				'expand'     => true,
			];
		}

		if ( $max_lines > 0 ) {
			$line_limit = $max_lines;
		}
		if ( $box_h > 0 ) {
			$max_h = (int) max( 12, round( $host_h * ( min( 100.0, $box_h ) / 100.0 ) ) );
			$by_h  = max( 1, (int) floor( $max_h / max( 1, $line_h ) ) );
			$line_limit = $line_limit > 0 ? min( $line_limit, $by_h ) : $by_h;
		}
		return [
			'size'       => $size,
			'max_w'      => $max_w,
			'max_lines'  => $max_lines,
			'line_limit' => $line_limit,
			'text'       => $text,
			'expand'     => false,
		];
	}

	/**
	 * @param resource|\GdImage $im
	 * @param array<string, mixed> $opts
	 */
	private static function annotate_gd_one( $im, array $opts ): void {
		$cfg  = self::apply_adaptive_gd( $im, $opts );
		$cfg  = self::scale_cfg_for_host( $cfg, imagesx( $im ), imagesy( $im ) );
		$cfg  = self::bake_float_offset( $cfg );
		$text = self::utf8( (string) ( $cfg['caption_text'] ?? '' ) );
		if ( $text === '' ) {
			return;
		}
		$bold      = ! empty( $cfg['caption_bold'] );
		$italic    = ! empty( $cfg['caption_italic'] );
		$underline = ! empty( $cfg['caption_underline'] );
		$custom    = (string) ( $cfg['caption_font_custom'] ?? '' );
		$font_key  = (string) ( $cfg['caption_font'] ?? 'sans' );
		$font      = FontResolver::path( $font_key, $bold, $italic, $custom );
		$falls     = FontResolver::fallbacks( $font );
		// Fake bold when a real bold face is missing (custom file, or bold path == regular path).
		$fake = false;
		if ( $bold ) {
			if ( $font_key === 'custom' || $custom !== '' ) {
				$fake = true;
			} else {
				try {
					$regular = FontResolver::path( $font_key, false, $italic, $custom );
					$fake    = ( $regular === $font );
				} catch ( \Throwable $e ) {
					$fake = true;
				}
			}
		}
		$stroke  = (int) $cfg['caption_stroke'];
		$text_len = function_exists( 'mb_strlen' ) ? (int) mb_strlen( $text, 'UTF-8' ) : strlen( $text );
		self::debug(
			'gd_one prepare',
			[
				'font_key'  => $font_key,
				'font'      => $font,
				'falls'     => count( $falls ),
				'bold'      => $bold,
				'fake_bold' => $fake,
				'stroke'    => $stroke,
				'text_len'  => $text_len,
				'text_preview' => function_exists( 'mb_substr' ) ? mb_substr( $text, 0, 80, 'UTF-8' ) : substr( $text, 0, 80 ),
				'shadow'    => (int) ( $cfg['caption_shadow'] ?? 0 ),
				'host'      => imagesx( $im ) . 'x' . imagesy( $im ),
			]
		);
		$fit_t0  = microtime( true );
		$fit     = self::fit_text_box( imagesx( $im ), imagesy( $im ), $cfg, $text );
		self::debug(
			'gd_one fit',
			[
				'ms'         => (int) round( ( microtime( true ) - $fit_t0 ) * 1000 ),
				'size'       => $fit['size'] ?? null,
				'max_w'      => $fit['max_w'] ?? null,
				'line_limit' => $fit['line_limit'] ?? null,
				'expand'     => ! empty( $fit['expand'] ),
			]
		);
		$size    = $fit['size'];
		$text    = $fit['text'];
		$origin  = self::origin( imagesx( $im ), imagesy( $im ), $cfg );
		$missing = static function ( string $path, string $ch ) use ( $size ): bool {
			return self::gd_missing( $path, $ch, $size );
		};
		$lines = self::wrap_lines_gd( $font, $falls, $missing, self::lines( $text ), $fit['max_w'], $size, $fake );
		$limit = isset( $fit['line_limit'] ) ? (int) $fit['line_limit'] : 0;
		if ( $limit > 0 && count( $lines ) > $limit ) {
			$lines = array_slice( $lines, 0, $limit );
		}
		$layout = self::gd_layout( $font, $falls, $missing, $size, $lines, $origin[0], $origin[1], $stroke, $fake );
		$layout = self::apply_type_layout( $layout, $cfg, $size, $lines );
		$layout = self::apply_zone_box( $layout, $cfg, imagesx( $im ), imagesy( $im ) );
		$layout = self::apply_line_align( $layout, $cfg );
		$text_op = max( 0, min( 100, (int) ( $cfg['caption_opacity'] ?? 100 ) ) );
		$shadow  = max( 0, min( 100, (int) ( $cfg['caption_shadow'] ?? 0 ) ) );
		$sh_ang  = (float) ( $cfg['caption_shadow_angle'] ?? 135 );
		$sh_blur = max( 0, min( 50, (int) ( $cfg['caption_shadow_blur'] ?? 0 ) ) );
		$rot     = fmod( (float) ( $cfg['caption_rotation'] ?? 0 ), 360.0 );
		if ( $rot < 0 ) {
			$rot += 360.0;
		}
		if ( array_key_exists( 'caption_bg_rotation', $cfg ) && $cfg['caption_bg_rotation'] !== null && $cfg['caption_bg_rotation'] !== '' ) {
			$bg_rot = fmod( (float) $cfg['caption_bg_rotation'], 360.0 );
			if ( $bg_rot < 0 ) {
				$bg_rot += 360.0;
			}
		} else {
			$bg_rot = $rot;
		}
		$soff  = self::shadow_offset( $shadow, $sh_ang, $size, $cfg );
		$shift = self::bold_offsets( $fake, $size );
		$box   = $layout['box'];
		$do_bg = ! empty( $cfg['caption_bg'] ) && (int) ( $cfg['caption_bg_opacity'] ?? 0 ) > 0;
		$bg_pad = $do_bg ? max( 0, (int) ( $cfg['caption_bg_padding'] ?? 0 ) ) : 0;
		$pad   = max( 8, (int) ceil( $size * 0.5 ) );
		if ( $soff !== null ) {
			$pad += (int) max( abs( $soff[0] ), abs( $soff[1] ) );
		}
		$pad += $sh_blur + ( $stroke > 0 ? $stroke : 0 ) + $bg_pad;
		$bw = min( 4000, max( 1, $box[2] - $box[0] + $pad * 2 ) );
		$bh = min( 4000, max( 1, $box[3] - $box[1] + $pad * 2 ) );
		$layer = imagecreatetruecolor( $bw, $bh );
		imagealphablending( $layer, false );
		imagesavealpha( $layer, true );
		$clear = imagecolorallocatealpha( $layer, 0, 0, 0, 127 );
		imagefilledrectangle( $layer, 0, 0, $bw, $bh, $clear );
		imagealphablending( $layer, true );
		$ox = -$box[0] + $pad;
		$oy = -$box[1] + $pad;

		$bg_separate = $do_bg && abs( $bg_rot - $rot ) > 0.01 && abs( abs( $bg_rot - $rot ) - 360.0 ) > 0.01;
		if ( $do_bg && ! $bg_separate ) {
			self::gd_bg_on_layer( $layer, $box, $cfg, $pad );
		} elseif ( $do_bg && $bg_separate ) {
			$bg_layer = imagecreatetruecolor( $bw, $bh );
			imagealphablending( $bg_layer, false );
			imagesavealpha( $bg_layer, true );
			imagefilledrectangle( $bg_layer, 0, 0, $bw, $bh, imagecolorallocatealpha( $bg_layer, 0, 0, 0, 127 ) );
			imagealphablending( $bg_layer, true );
			self::gd_bg_on_layer( $bg_layer, $box, $cfg, $pad );
			if ( abs( $bg_rot ) > 0.01 && abs( $bg_rot - 360.0 ) > 0.01 ) {
				$bg_rot_im = imagerotate( $bg_layer, -$bg_rot, imagecolorallocatealpha( $bg_layer, 0, 0, 0, 127 ) );
				imagedestroy( $bg_layer );
				if ( $bg_rot_im !== false ) {
					$bg_layer = $bg_rot_im;
					imagealphablending( $bg_layer, false );
					imagesavealpha( $bg_layer, true );
					$cx = (int) round( ( $box[0] + $box[2] ) / 2 );
					$cy = (int) round( ( $box[1] + $box[3] ) / 2 );
					$bx = (int) round( $cx - imagesx( $bg_layer ) / 2 );
					$by = (int) round( $cy - imagesy( $bg_layer ) / 2 );
				} else {
					$bx = $box[0] - $pad;
					$by = $box[1] - $pad;
				}
			} else {
				$bx = $box[0] - $pad;
				$by = $box[1] - $pad;
			}
			imagealphablending( $im, true );
			imagecopy( $im, $bg_layer, $bx, $by, 0, 0, imagesx( $bg_layer ), imagesy( $bg_layer ) );
			imagedestroy( $bg_layer );
		}

		if ( $shadow > 0 && $soff !== null ) {
			$sh_layer = imagecreatetruecolor( $bw, $bh );
			imagealphablending( $sh_layer, false );
			imagesavealpha( $sh_layer, true );
			imagefilledrectangle( $sh_layer, 0, 0, $bw, $bh, imagecolorallocatealpha( $sh_layer, 0, 0, 0, 127 ) );
			imagealphablending( $sh_layer, true );
			$sh_op  = (int) round( $text_op * ( $shadow / 100.0 ) * 0.65 );
			$sh_col = self::gd_color_alpha( $sh_layer, '#000000', max( 1, $sh_op ) );
			foreach ( $lines as $i => $line ) {
				$x    = ( isset( $layout['line_x'][ $i ] ) ? (int) $layout['line_x'][ $i ] : (int) $layout['left'] ) + $ox;
				$y    = $layout['base'] + $i * $layout['step'] + $oy;
				$runs = self::font_runs( $missing, $font, $falls, $line );
				foreach ( $runs as $run ) {
					foreach ( $shift as $d ) {
						imagettftext( $sh_layer, $size, 0, $x + $d[0] + $soff[0], $y + $d[1] + $soff[1], $sh_col, $run['font'], $run['text'] );
					}
					$bb = imagettfbbox( $size, 0, $run['font'], $run['text'] === '' ? ' ' : $run['text'] );
					$w  = is_array( $bb ) ? (int) ceil( max( $bb[2], $bb[4] ) - min( $bb[0], $bb[6] ) ) : 0;
					$x += max( 0, $w ) + ( $fake ? $shift[ count( $shift ) - 1 ][0] : 0 );
				}
			}
			if ( $sh_blur > 0 && function_exists( 'imagefilter' ) ) {
				$passes = max( 1, min( 6, (int) ceil( min( 30, $sh_blur ) / 3 ) ) );
				for ( $p = 0; $p < $passes; $p++ ) {
					imagefilter( $sh_layer, IMG_FILTER_GAUSSIAN_BLUR );
				}
			}
			imagecopy( $layer, $sh_layer, 0, 0, 0, 0, $bw, $bh );
			imagedestroy( $sh_layer );
		}

		$use_fill_gd = $fake && $text_op < 100;
		$fill_gd     = null;
		if ( $use_fill_gd ) {
			$fill_gd = imagecreatetruecolor( $bw, $bh );
			imagealphablending( $fill_gd, false );
			imagesavealpha( $fill_gd, true );
			imagefilledrectangle( $fill_gd, 0, 0, $bw, $bh, imagecolorallocatealpha( $fill_gd, 0, 0, 0, 127 ) );
			imagealphablending( $fill_gd, true );
		}
		$fill = self::gd_color_alpha( $use_fill_gd ? $fill_gd : $layer, (string) $cfg['caption_color'], $use_fill_gd ? 100 : $text_op );
		$stroke_op = max( 0, min( 100, (int) ( $cfg['caption_stroke_opacity'] ?? 100 ) ) );
		$edge = $stroke > 0 ? self::gd_color_alpha( $layer, (string) $cfg['caption_stroke_color'], $stroke_op ) : 0;
		foreach ( $lines as $i => $line ) {
			$x0   = ( isset( $layout['line_x'][ $i ] ) ? (int) $layout['line_x'][ $i ] : (int) $layout['left'] ) + $ox;
			$x    = $x0;
			$y    = $layout['base'] + $i * $layout['step'] + $oy;
			$runs = self::font_runs( $missing, $font, $falls, $line );
			foreach ( $runs as $run ) {
				if ( $stroke > 0 ) {
					// Outer ring ≈ authored stroke (fill covers center); radius = stroke (full outer).
					$rad = max( 1, $stroke );
					for ( $sx = -$rad; $sx <= $rad; $sx++ ) {
						for ( $sy = -$rad; $sy <= $rad; $sy++ ) {
							if ( $sx === 0 && $sy === 0 ) {
								continue;
							}
							// Only the outer ring (approx), skip interior of thick stroke for speed.
							if ( abs( $sx ) < $rad && abs( $sy ) < $rad && ( $sx * $sx + $sy * $sy ) < ( $rad - 0.5 ) * ( $rad - 0.5 ) ) {
								continue;
							}
							imagettftext( $layer, $size, 0, $x + $sx, $y + $sy, $edge, $run['font'], $run['text'] );
						}
					}
				}
				$target = $use_fill_gd ? $fill_gd : $layer;
				foreach ( $shift as $d ) {
					imagettftext( $target, $size, 0, $x + $d[0], $y + $d[1], $fill, $run['font'], $run['text'] );
				}
				$bb = imagettfbbox( $size, 0, $run['font'], $run['text'] === '' ? ' ' : $run['text'] );
				$w  = is_array( $bb ) ? (int) ceil( max( $bb[2], $bb[4] ) - min( $bb[0], $bb[6] ) ) : 0;
				$x += max( 0, $w ) + ( $fake ? $shift[ count( $shift ) - 1 ][0] : 0 );
			}
			if ( $underline ) {
				self::gd_underline( $use_fill_gd ? $fill_gd : $layer, $x0, $x, $y, $size, $fill );
			}
		}
		if ( $use_fill_gd && $fill_gd ) {
			if ( $text_op > 0 ) {
				imagecopymerge( $layer, $fill_gd, 0, 0, 0, 0, $bw, $bh, $text_op );
			}
			imagedestroy( $fill_gd );
		}

		if ( abs( $rot ) > 0.01 && abs( $rot - 360.0 ) > 0.01 ) {
			$rotated = imagerotate( $layer, -$rot, imagecolorallocatealpha( $layer, 0, 0, 0, 127 ) );
			imagedestroy( $layer );
			if ( $rotated === false ) {
				return;
			}
			imagealphablending( $rotated, false );
			imagesavealpha( $rotated, true );
			$layer = $rotated;
			$cx = (int) round( ( $box[0] + $box[2] ) / 2 );
			$cy = (int) round( ( $box[1] + $box[3] ) / 2 );
			$x  = (int) round( $cx - imagesx( $layer ) / 2 );
			$y  = (int) round( $cy - imagesy( $layer ) / 2 );
		} else {
			$x = $box[0] - $pad;
			$y = $box[1] - $pad;
		}
		imagealphablending( $im, true );
		imagecopy( $im, $layer, $x, $y, 0, 0, imagesx( $layer ), imagesy( $layer ) );
		imagedestroy( $layer );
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
	
	/**
	 * Measure rendered width of a string with Imagick font metrics.
	 *
	 * @param callable(string,string):bool $missing
	 * @param list<string> $falls
	 */
	private static function imagick_text_width( \Imagick $im, string $font, array $falls, callable $missing, string $text, int $size, bool $fake, int $letter_spacing = 0 ): int {
		if ( $text === '' ) {
			return 0;
		}
		$fat   = $fake ? self::bold_offsets( true, $size ) : [ [ 0, 0 ] ];
		$fat_x = $fat[ count( $fat ) - 1 ][0];
		$w     = 0;
		$chars = 0;
		foreach ( self::font_runs( $missing, $font, $falls, $text ) as $run ) {
			$pen   = self::imagick_pen( $run['font'], $size, false, false );
			$probe = $run['text'] === '' ? ' ' : $run['text'];
			$m     = $im->queryFontMetrics( $pen, $probe );
			$pen->destroy();
			if ( is_array( $m ) && isset( $m['textWidth'] ) ) {
				$w += (int) ceil( (float) $m['textWidth'] );
			}
			if ( function_exists( 'mb_strlen' ) ) {
				$chars += max( 1, (int) mb_strlen( $probe, 'UTF-8' ) );
			} else {
				$chars += max( 1, strlen( $probe ) );
			}
		}
		if ( $w <= 0 && $chars > 0 ) {
			$w = (int) ceil( $chars * $size * 0.55 );
		}
		if ( $letter_spacing !== 0 && $chars > 1 ) {
			$w += $letter_spacing * ( $chars - 1 );
		}
		return max( 0, $w + $fat_x );
	}

	private static function wrap_lines_imagick( \Imagick $im, string $font, array $falls, callable $missing, array $lines, int $max_px, int $size, bool $fake, int $letter_spacing = 0 ): array {
		$max_px = max( 8, $max_px );
		$out    = [];
		foreach ( $lines as $line ) {
			$line = (string) $line;
			if ( $line === '' ) {
				$out[] = '';
				continue;
			}
			if ( self::imagick_text_width( $im, $font, $falls, $missing, $line, $size, $fake, $letter_spacing ) <= $max_px ) {
				$out[] = $line;
				continue;
			}
			// Spaces first; also allow break after hyphens (German compounds).
			$parts = preg_split( '/(\s+|(?<=[\-‐‑–—]))/u', $line, -1, PREG_SPLIT_DELIM_CAPTURE );
			if ( ! is_array( $parts ) ) {
				$parts = [ $line ];
			}
			$cur = '';
			foreach ( $parts as $part ) {
				if ( $part === '' ) {
					continue;
				}
				$trial = $cur . $part;
				if ( $cur !== '' && self::imagick_text_width( $im, $font, $falls, $missing, $trial, $size, $fake, $letter_spacing ) > $max_px ) {
					if ( trim( $cur ) !== '' ) {
						$out[] = rtrim( $cur );
					}
					$cur = ltrim( $part );
					while ( $cur !== '' && self::imagick_text_width( $im, $font, $falls, $missing, $cur, $size, $fake, $letter_spacing ) > $max_px ) {
						$cut = self::imagick_fit_prefix( $im, $font, $falls, $missing, $cur, $size, $fake, $max_px, $letter_spacing );
						if ( $cut < 1 ) {
							$cut = 1;
						}
						$out[] = self::cut( $cur, 0, $cut );
						$cur   = self::cut( $cur, $cut );
					}
				} else {
					$cur = $trial;
				}
			}
			if ( $cur !== '' ) {
				$out[] = $cur;
			}
		}
		return $out === [] ? [ '' ] : $out;
	}

	private static function imagick_fit_prefix( \Imagick $im, string $font, array $falls, callable $missing, string $text, int $size, bool $fake, int $max_px, int $letter_spacing = 0 ): int {
		$n = self::len( $text );
		if ( $n <= 1 ) {
			return $n;
		}
		$lo = 1;
		$hi = $n;
		$best = 1;
		while ( $lo <= $hi ) {
			$mid = (int) floor( ( $lo + $hi ) / 2 );
			$chunk = self::cut( $text, 0, $mid );
			$w = self::imagick_text_width( $im, $font, $falls, $missing, $chunk, $size, $fake, $letter_spacing );
			if ( $w <= $max_px ) {
				$best = $mid;
				$lo = $mid + 1;
			} else {
				$hi = $mid - 1;
			}
		}
		return max( 1, $best );
	}

	private static function wrap_lines_gd( string $font, array $falls, callable $missing, array $lines, int $max_px, int $size, bool $fake ): array {
		$max_px = max( 8, $max_px );
		$out    = [];
		$width_of = static function ( string $t ) use ( $font, $falls, $missing, $size, $fake ): int {
			if ( $t === '' ) {
				return 0;
			}
			$fat_x = $fake ? self::bold_offsets( true, $size )[ count( self::bold_offsets( true, $size ) ) - 1 ][0] : 0;
			$w = 0;
			$chars = 0;
			foreach ( self::font_runs( $missing, $font, $falls, $t ) as $run ) {
				$probe = $run['text'] === '' ? ' ' : $run['text'];
				$bb = imagettfbbox( $size, 0, $run['font'], $probe );
				if ( is_array( $bb ) ) {
					$w += (int) ceil( abs( $bb[2] - $bb[0] ) );
				}
				if ( function_exists( 'mb_strlen' ) ) {
					$chars += max( 1, (int) mb_strlen( $probe, 'UTF-8' ) );
				} else {
					$chars += max( 1, strlen( $probe ) );
				}
			}
			if ( $w <= 0 && $chars > 0 ) {
				$w = (int) ceil( $chars * $size * 0.55 );
			}
			return $w + $fat_x;
		};
		foreach ( $lines as $line ) {
			$line = (string) $line;
			if ( $line === '' ) {
				$out[] = '';
				continue;
			}
			if ( $width_of( $line ) <= $max_px ) {
				$out[] = $line;
				continue;
			}
			$parts = preg_split( '/(\s+)/u', $line, -1, PREG_SPLIT_DELIM_CAPTURE );
			if ( ! is_array( $parts ) ) {
				$parts = [ $line ];
			}
			$cur = '';
			foreach ( $parts as $part ) {
				if ( $part === '' ) {
					continue;
				}
				$trial = $cur . $part;
				if ( $cur !== '' && $width_of( $trial ) > $max_px ) {
					if ( trim( $cur ) !== '' ) {
						$out[] = rtrim( $cur );
					}
					$cur = ltrim( $part );
					while ( $cur !== '' && $width_of( $cur ) > $max_px ) {
						// binary fit
						$n = self::len( $cur );
						$lo = 1;
						$hi = $n;
						$best = 1;
						while ( $lo <= $hi ) {
							$mid = (int) floor( ( $lo + $hi ) / 2 );
							$chunk = self::cut( $cur, 0, $mid );
							if ( $width_of( $chunk ) <= $max_px ) {
								$best = $mid;
								$lo = $mid + 1;
							} else {
								$hi = $mid - 1;
							}
						}
						$out[] = self::cut( $cur, 0, max( 1, $best ) );
						$cur   = self::cut( $cur, max( 1, $best ) );
					}
				} else {
					$cur = $trial;
				}
			}
			if ( $cur !== '' ) {
				$out[] = $cur;
			}
		}
		return $out === [] ? [ '' ] : $out;
	}

	private static function wrap_lines( array $lines, int $max_px, int $size ): array {
		// Average glyph width ≈ 0.5em for Latin; keeps wrap closer to canvas + Imagick measure.
		$em  = max( 8, $size );
		$max = (int) max( 2, floor( $max_px / max( 4, $em * 0.5 ) ) );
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

	/**
	 * Apply line-height / letter-spacing / alignment offsets to a layout box.
	 *
	 * @param array{left:int,base:int,step:int,box:array{0:int,1:int,2:int,3:int}} $layout
	 * @param array<string, mixed> $cfg
	 * @param int $size
	 * @param list<string> $lines
	 * @return array{left:int,base:int,step:int,box:array{0:int,1:int,2:int,3:int},line_x:list<int>}
	 */
	private static function apply_type_layout( array $layout, array $cfg, int $size, array $lines ): array {
		$lh = isset( $cfg['caption_line_height'] ) ? (float) $cfg['caption_line_height'] : 1.25;
		$lh = max( 0.8, min( 3.0, $lh ) );
		$base_step = max( 1, (int) $layout['step'] );
		$natural = (int) max( $size, round( $size * 1.25 ) );
		// Prefer explicit multiplier over metrics step when user set non-default.
		$step = (int) max( 1, round( $size * $lh ) );
		if ( abs( $lh - 1.25 ) < 0.01 ) {
			$step = $base_step;
		}
		$layout['step'] = $step;
		$n = max( 1, count( $lines ) );
		$block_h = ( $n - 1 ) * $step + $base_step;
		$box = $layout['box'];
		$box[3] = $box[1] + $block_h;
		// Vertical align inside caption_box_h when not size_to_content.
		$size_to = ! empty( $cfg['caption_size_to_content'] );
		$box_h_pct = isset( $cfg['caption_box_h'] ) ? (float) $cfg['caption_box_h'] : 0.0;
		$v = isset( $cfg['caption_v_align'] ) ? (string) $cfg['caption_v_align'] : 'top';
		if ( ! $size_to && $box_h_pct > 0 && $v !== 'top' ) {
			// box height in px is not known here without host; keep top-left semantics for server.
			// Vertical shift applied in annotate when host size known — stored as v_align only.
		}
		$layout['box'] = $box;
		$layout['line_x'] = []; // filled by caller per line when measuring
		$layout['letter_spacing'] = isset( $cfg['caption_letter_spacing'] ) ? (int) $cfg['caption_letter_spacing'] : 0;
		$layout['h_align'] = isset( $cfg['caption_h_align'] ) ? (string) $cfg['caption_h_align'] : 'left';
		$layout['v_align'] = $v;
		$layout['size_to_content'] = $size_to;
		return $layout;
	}


	/**
	 * Draw a simple underline under a text line (Imagick layer coords).
	 */
	private static function imagick_underline( \Imagick $layer, int $x0, int $x1, int $baseline_y, int $size, \ImagickPixel $color, float $alpha = 1.0 ): void {
		if ( $x1 <= $x0 ) {
			return;
		}
		$thickness = max( 1, (int) round( $size * 0.06 ) );
		$y = $baseline_y + max( 1, (int) round( $size * 0.12 ) );
		$pen = new \ImagickDraw();
		$pen->setFillColor( $color );
		if ( method_exists( $pen, 'setFillOpacity' ) ) {
			$pen->setFillOpacity( max( 0.0, min( 1.0, $alpha ) ) );
		}
		$pen->setStrokeWidth( 0 );
		$pen->rectangle( $x0, $y, $x1, $y + $thickness );
		$layer->drawImage( $pen );
		$pen->destroy();
	}

	/**
	 * Draw underline under a text line (GD).
	 *
	 * @param resource|\GdImage $layer
	 */
	private static function gd_underline( $layer, int $x0, int $x1, int $baseline_y, int $size, int $color ): void {
		if ( $x1 <= $x0 ) {
			return;
		}
		$thickness = max( 1, (int) round( $size * 0.06 ) );
		$y = $baseline_y + max( 1, (int) round( $size * 0.12 ) );
		imagefilledrectangle( $layer, $x0, $y, $x1, $y + $thickness, $color );
	}


	/**
	 * When size_to_content is false and zone box is set, expand the draw box to the
	 * full zone and shift text for h/v align so server matches the layout canvas.
	 *
	 * @param array{left:int,base:int,step:int,box:array{0:int,1:int,2:int,3:int}} $layout
	 * @param array<string, mixed> $cfg
	 * @param int $host_w
	 * @param int $host_h
	 * @return array{left:int,base:int,step:int,box:array{0:int,1:int,2:int,3:int}}
	 */
	/**
	 * Per-line X offsets from h_align inside the zone / text box.
	 * line_x[i] is absolute host X for the start of line i.
	 *
	 * @param array<string, mixed> $layout
	 * @param array<string, mixed> $cfg
	 * @return array<string, mixed>
	 */
	private static function apply_line_align( array $layout, array $cfg ): array {
		$ha = isset( $cfg['caption_h_align'] ) ? (string) $cfg['caption_h_align'] : ( isset( $layout['h_align'] ) ? (string) $layout['h_align'] : 'left' );
		$ha = strtolower( trim( $ha ) );
		if ( $ha === 'start' ) {
			$ha = 'left';
		}
		if ( $ha === 'end' ) {
			$ha = 'right';
		}
		$widths = isset( $layout['line_widths'] ) && is_array( $layout['line_widths'] ) ? $layout['line_widths'] : [];
		$box = isset( $layout['box'] ) && is_array( $layout['box'] ) ? $layout['box'] : [ 0, 0, 1, 1 ];
		$zone_left = (int) $box[0];
		$zone_w    = max( 1, (int) $box[2] - (int) $box[0] );
		$base_left = (int) ( $layout['left'] ?? $zone_left );
		$line_x    = [];
		$n = max( count( $widths ), 1 );
		for ( $i = 0; $i < $n; $i++ ) {
			$lw = isset( $widths[ $i ] ) ? max( 0, (int) $widths[ $i ] ) : 0;
			// Keep the line start inside the zone; if the line is wider than the zone,
			// pin to left so stroke/overhang is symmetric rather than spilling both sides.
			if ( $ha === 'center' ) {
				$line_x[ $i ] = $zone_left + (int) round( ( $zone_w - $lw ) / 2.0 );
			} elseif ( $ha === 'right' ) {
				$line_x[ $i ] = $zone_left + max( 0, $zone_w - $lw );
			} else {
				$line_x[ $i ] = $base_left;
			}
			if ( $line_x[ $i ] < $zone_left ) {
				$line_x[ $i ] = $zone_left;
			}
			if ( $line_x[ $i ] > $zone_left + max( 0, $zone_w - 1 ) ) {
				$line_x[ $i ] = $zone_left;
			}
		}
		$layout['line_x'] = $line_x;
		if ( isset( $line_x[0] ) ) {
			$layout['left'] = $line_x[0];
		}
		return $layout;
	}

	private static function apply_zone_box( array $layout, array $cfg, int $host_w, int $host_h ): array {
		$size_to   = ! empty( $cfg['caption_size_to_content'] );
		$box_w     = isset( $cfg['caption_box_w'] ) ? (float) $cfg['caption_box_w'] : 0.0;
		$box_h     = isset( $cfg['caption_box_h'] ) ? (float) $cfg['caption_box_h'] : 0.0;
		$overflow  = isset( $cfg['caption_text_overflow'] ) ? (string) $cfg['caption_text_overflow'] : 'wrap';
		$is_expand = $overflow === 'expand';
		if ( $host_w < 1 || $host_h < 1 ) {
			return $layout;
		}
		$origin = self::origin( $host_w, $host_h, $cfg );
		$zx = $origin[0];
		$zy = $origin[1];
		// Authored zone size (optional). Without zone width we still honor size_to_content on the measured text box.
		$zw = $box_w > 0 ? (int) max( 1, round( $host_w * ( min( 100.0, $box_w ) / 100.0 ) ) ) : 0;
		$zh = $box_h > 0 ? (int) max( 1, round( $host_h * ( min( 100.0, $box_h ) / 100.0 ) ) ) : 0;
		if ( $zw > 0 && $zx + $zw > $host_w ) {
			$zw = max( 1, $host_w - $zx );
		}
		$tb = $layout['box'];
		$tw = max( 1, (int) $tb[2] - (int) $tb[0] );
		$th = max( 1, (int) $tb[3] - (int) $tb[1] );
		// Prefer measured line widths when available (tighter hug).
		if ( isset( $layout['line_widths'] ) && is_array( $layout['line_widths'] ) && $layout['line_widths'] !== [] ) {
			$max_lw = 0;
			foreach ( $layout['line_widths'] as $lw ) {
				$max_lw = max( $max_lw, (int) $lw );
			}
			if ( $max_lw > 0 ) {
				$tw = $max_lw;
			}
		}

		if ( $size_to ) {
			// ON: bg / frame hugs text; place the tight box inside the zone by h/v align.
			// Horizontal: always stay inside the authored zone (expand only grows height).
			// Vertical: wrap clamps height; expand grows down from zone top (never up past image/zone).
			if ( $zw > 0 ) {
				$tw = min( $tw, $zw );
			}
			if ( ! $is_expand && $zh > 0 ) {
				$th = min( $th, $zh );
			}
			// Expand room: zone may grow downward to the host edge so tall text fits.
			$zone_w = $zw > 0 ? $zw : $tw;
			$zone_h = $zh > 0 ? $zh : $th;
			if ( $is_expand && $th > $zone_h ) {
				$zone_h = min( $th, max( 1, $host_h - $zy ) );
			}
			$ha = isset( $cfg['caption_h_align'] ) ? (string) $cfg['caption_h_align'] : 'left';
			$va = isset( $cfg['caption_v_align'] ) ? (string) $cfg['caption_v_align'] : 'top';
			$dx = 0;
			$dy = 0;
			if ( $zw > 0 ) {
				if ( $ha === 'center' ) {
					$dx = (int) round( ( $zone_w - $tw ) / 2 );
				} elseif ( $ha === 'right' || $ha === 'end' ) {
					$dx = max( 0, $zone_w - $tw );
				}
			}
			// Only shift inside the (possibly expanded) zone. Never push content above zone/host top —
			// canvas has margin above the frame; the final image does not, so upward overflow clips.
			if ( $zone_h > 0 && $th <= $zone_h ) {
				if ( $va === 'middle' || $va === 'center' ) {
					$dy = (int) round( ( $zone_h - $th ) / 2 );
				} elseif ( $va === 'bottom' ) {
					$dy = max( 0, $zone_h - $th );
				}
			}
			// Content taller than zone (or expand filled to host): pin to top, grow downward.
			$dy = max( 0, $dy );
			$bx = $zx + $dx;
			$by = $zy + $dy;
			if ( $by < 0 ) {
				$dy -= $by;
				$by  = 0;
			}
			if ( $by + $th > $host_h && $th <= $host_h ) {
				$by = max( 0, $host_h - $th );
				$dy = $by - $zy;
			}
			$layout['base'] = $layout['base'] + $dy;
			$layout['left'] = $bx;
			$layout['box']  = [ $bx, $by, $bx + $tw, $by + $th ];
			$layout['size_to_content'] = true;
			return self::clamp_layout_to_host( $layout, $host_w, $host_h );
		}

		// OFF: fill the authored zone (or measured text box when no zone size).
		if ( $zw <= 0 && $zh <= 0 ) {
			$layout['size_to_content'] = false;
			return self::clamp_layout_to_host( $layout, $host_w, $host_h );
		}
		if ( $zw <= 0 ) {
			$zw = $tw;
		}
		if ( $is_expand ) {
			$zh = max( $zh, $th );
			if ( $zy + $zh > $host_h ) {
				$zh = max( 1, $host_h - $zy );
			}
		} else {
			if ( $zh <= 0 ) {
				$zh = $th;
			}
			if ( $zy + $zh > $host_h ) {
				$zh = max( 1, $host_h - $zy );
			}
		}
		$va = isset( $cfg['caption_v_align'] ) ? (string) $cfg['caption_v_align'] : 'top';
		$dy = 0;
		// Align inside zone only when text fits; otherwise pin to top (expand grows down).
		if ( $th <= $zh ) {
			if ( $va === 'middle' || $va === 'center' ) {
				$dy = (int) round( ( $zh - $th ) / 2 );
			} elseif ( $va === 'bottom' ) {
				$dy = max( 0, $zh - $th );
			}
		}
		$dy = max( 0, $dy );
		$layout['base'] = $layout['base'] + $dy;
		$layout['left'] = $zx;
		$layout['box']  = [ $zx, $zy, $zx + $zw, $zy + $zh ];
		$layout['size_to_content'] = false;
		return self::clamp_layout_to_host( $layout, $host_w, $host_h );
	}

	/**
	 * Keep text baseline / box from sitting above the host top (canvas margin is not part of the image).
	 *
	 * @param array<string, mixed> $layout
	 * @return array<string, mixed>
	 */
	private static function clamp_layout_to_host( array $layout, int $host_w, int $host_h ): array {
		if ( $host_w < 1 || $host_h < 1 || ! isset( $layout['box'] ) || ! is_array( $layout['box'] ) ) {
			return $layout;
		}
		$box = $layout['box'];
		$x0  = (int) $box[0];
		$y0  = (int) $box[1];
		$x1  = (int) $box[2];
		$y1  = (int) $box[3];
		$shift_y = 0;
		if ( $y0 < 0 ) {
			$shift_y = -$y0;
		}
		// If baseline itself is above the frame, pull the whole block down.
		$base = isset( $layout['base'] ) ? (int) $layout['base'] : $y0;
		// Keep a minimal ink margin: first line ascender roughly lives above baseline.
		// When base is near 0, glyphs clip; nudge so base stays a few px inside.
		if ( $base + $shift_y < 2 ) {
			$shift_y = max( $shift_y, 2 - $base );
		}
		if ( $shift_y !== 0 ) {
			$y0 += $shift_y;
			$y1 += $shift_y;
			$layout['base'] = $base + $shift_y;
			$layout['box']  = [ $x0, $y0, $x1, $y1 ];
		}
		return $layout;
	}

	/**
	 * Roll float offset once per zone render so text, background and effects share the same shift.
	 * Subsequent origin() calls reuse _float_dx/_float_dy instead of re-rolling.
	 *
	 * @param array<string, mixed> $cfg
	 * @return array<string, mixed>
	 */
	private static function bake_float_offset( array $cfg ): array {
		if ( empty( $cfg['caption_float_pos'] ) ) {
			return $cfg;
		}
		if ( array_key_exists( '_float_dx', $cfg ) && array_key_exists( '_float_dy', $cfg ) ) {
			return $cfg;
		}
		$xmin = (int) ( $cfg['caption_float_x_min'] ?? 0 );
		$xmax = (int) ( $cfg['caption_float_x_max'] ?? 0 );
		$ymin = (int) ( $cfg['caption_float_y_min'] ?? 0 );
		$ymax = (int) ( $cfg['caption_float_y_max'] ?? 0 );
		if ( $xmin > $xmax ) {
			$t = $xmin;
			$xmin = $xmax;
			$xmax = $t;
		}
		if ( $ymin > $ymax ) {
			$t = $ymin;
			$ymin = $ymax;
			$ymax = $t;
		}
		$dx = 0;
		$dy = 0;
		try {
			$dx = random_int( $xmin, $xmax );
			$dy = random_int( $ymin, $ymax );
		} catch ( \Throwable $e ) {
			// ignore RNG failure
		}
		$cfg['_float_dx'] = $dx;
		$cfg['_float_dy'] = $dy;
		return $cfg;
	}

	private static function origin( int $w, int $h, array $cfg ): array {
		$mode = (string) ( $cfg['caption_mode'] ?? 'relative' );
		$left = (float) ( $cfg['caption_left'] ?? 4 );
		$top  = (float) ( $cfg['caption_top'] ?? 4 );
		// relative = percent of image (0–100). Values > 100 almost always mean the user
		// typed pixels while mode stayed "relative" — treat as fixed px.
		if ( $mode !== 'fixed' && ( $left > 100.0 || $top > 100.0 ) ) {
			$mode = 'fixed';
		}
		if ( $mode === 'fixed' ) {
			$x = (int) round( $left );
			$y = (int) round( $top );
		} else {
			$left = max( 0.0, min( 100.0, $left ) );
			$top  = max( 0.0, min( 100.0, $top ) );
			$x = (int) round( $w * ( $left / 100.0 ) );
			$y = (int) round( $h * ( $top / 100.0 ) );
		}
		// Optional random float (px): baked once per zone so text + bg + effects move together.
		if ( array_key_exists( '_float_dx', $cfg ) || array_key_exists( '_float_dy', $cfg ) ) {
			$x += (int) ( $cfg['_float_dx'] ?? 0 );
			$y += (int) ( $cfg['_float_dy'] ?? 0 );
		} elseif ( ! empty( $cfg['caption_float_pos'] ) ) {
			// Fallback if caller skipped bake_float_offset (should not happen in normal path).
			$xmin = (int) ( $cfg['caption_float_x_min'] ?? 0 );
			$xmax = (int) ( $cfg['caption_float_x_max'] ?? 0 );
			$ymin = (int) ( $cfg['caption_float_y_min'] ?? 0 );
			$ymax = (int) ( $cfg['caption_float_y_max'] ?? 0 );
			if ( $xmin > $xmax ) {
				$t = $xmin;
				$xmin = $xmax;
				$xmax = $t;
			}
			if ( $ymin > $ymax ) {
				$t = $ymin;
				$ymin = $ymax;
				$ymax = $t;
			}
			try {
				$x += random_int( $xmin, $xmax );
				$y += random_int( $ymin, $ymax );
			} catch ( \Throwable $e ) {
				// ignore RNG failure
			}
		}
		// Keep at least a few px inside the frame so tiny text is not fully clipped.
		$x = max( 0, min( max( 0, $w - 4 ), $x ) );
		$y = max( 0, min( max( 0, $h - 4 ), $y ) );
		return [ $x, $y ];
	}

	private static function imagick_pen( string $font, int $size, bool $bold, bool $italic, bool $underline = false ): \ImagickDraw {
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
		if ( $underline && method_exists( $draw, 'setTextDecoration' ) && defined( 'Imagick::DECORATION_UNDERLINE' ) ) {
			$draw->setTextDecoration( \Imagick::DECORATION_UNDERLINE );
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
		$line_widths = [];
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
			$lw = $w + $fat_x;
			$line_widths[] = $lw;
			$max_w = max( $max_w, $lw );
		}
		$step = (int) max( $size, round( $asc + $desc ) );
		$base = $top + $asc;
		$box  = [
			$left - $stroke,
			$top - $stroke,
			$left + $max_w + $stroke,
			$top + $asc + ( count( $lines ) - 1 ) * $step + $desc + $stroke + $fat_y,
		];
		return [ 'left' => $left, 'base' => $base, 'step' => $step, 'box' => $box, 'line_widths' => $line_widths ];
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
		$line_widths = [];
		foreach ( $lines as $i => $line ) {
			$x    = $left;
			$y    = $base + $i * $step;
			$line_w = 0;
			$runs = self::font_runs( $missing, $font, $falls, $line );
			foreach ( $runs as $run ) {
				$probe = $run['text'] === '' ? ' ' : $run['text'];
				$bb    = imagettfbbox( $size, 0, $run['font'], $probe );
				if ( ! is_array( $bb ) ) {
					continue;
				}
				$rw = (int) ceil( max( $bb[2], $bb[4] ) - min( $bb[0], $bb[6] ) ) + $fat_x;
				$line_w += $rw;
				$min_x = min( $min_x, $x + min( $bb[0], $bb[6] ) );
				$max_x = max( $max_x, $x + max( $bb[2], $bb[4] ) + $fat_x );
				$min_y = min( $min_y, $y + min( $bb[5], $bb[7] ) );
				$max_y = max( $max_y, $y + max( $bb[1], $bb[3] ) + $fat_y );
				$x    += $rw;
			}
			$line_widths[] = $line_w;
		}
		$box = [
			$min_x - $stroke,
			$min_y - $stroke,
			$max_x + $stroke,
			$max_y + $stroke,
		];
		return [ 'left' => $left, 'base' => $base, 'step' => $step, 'box' => $box, 'line_widths' => $line_widths ];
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
	 * Draw caption background on the text layer (layer-local coords) so it rotates with text.
	 *
	 * @param array{0:int,1:int,2:int,3:int} $box  Text box in host coordinates.
	 * @param array<string, mixed> $cfg
	 */
	private static function imagick_bg_on_layer( \Imagick $layer, array $box, array $cfg, int $layer_pad ): void {
		$bg_pad = max( 0, (int) ( $cfg['caption_bg_padding'] ?? 0 ) );
		// Host box → layer: (x - box[0] + layer_pad, y - box[1] + layer_pad).
		$x1 = $layer_pad - $bg_pad;
		$y1 = $layer_pad - $bg_pad;
		$x2 = ( $box[2] - $box[0] ) + $layer_pad + $bg_pad;
		$y2 = ( $box[3] - $box[1] ) + $layer_pad + $bg_pad;
		$r   = self::radius( $cfg, $x2 - $x1, $y2 - $y1 );
		$rgb = self::rgb( (string) ( $cfg['caption_bg_color'] ?? '#000000' ) );
		$a   = max( 0.0, min( 1.0, ( (int) ( $cfg['caption_bg_opacity'] ?? 0 ) ) / 100 ) );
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
		$layer->drawImage( $bg );
		$bg->destroy();
	}

	/**
	 * Draw caption background on the text layer (layer-local coords) so it rotates with text.
	 *
	 * @param resource|\GdImage $layer
	 * @param array{0:int,1:int,2:int,3:int} $box
	 * @param array<string, mixed> $cfg
	 */
	private static function gd_bg_on_layer( $layer, array $box, array $cfg, int $layer_pad ): void {
		$bg_pad = max( 0, (int) ( $cfg['caption_bg_padding'] ?? 0 ) );
		$x1     = $layer_pad - $bg_pad;
		$y1     = $layer_pad - $bg_pad;
		$x2     = ( $box[2] - $box[0] ) + $layer_pad + $bg_pad;
		$y2     = ( $box[3] - $box[1] ) + $layer_pad + $bg_pad;
		$r      = self::radius( $cfg, $x2 - $x1, $y2 - $y1 );
		$rgb    = self::rgb( (string) ( $cfg['caption_bg_color'] ?? '#000000' ) );
		$alpha  = (int) round( ( 1 - max( 0, min( 100, (int) ( $cfg['caption_bg_opacity'] ?? 0 ) ) ) / 100 ) * 127 );
		$col    = imagecolorallocatealpha( $layer, $rgb[0], $rgb[1], $rgb[2], $alpha );
		if ( $col === false ) {
			return;
		}
		imagealphablending( $layer, true );
		self::gd_round_rect( $layer, $x1, $y1, $x2, $y2, $r, $col );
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
	 * @return array{0:int,1:int}|null
	 */
	/**
	 * @param array<string, mixed> $cfg
	 * @return array{0:int,1:int}|null
	 */
	private static function shadow_offset( int $strength, float $angle_deg, int $font_size, array $cfg = [] ): ?array {
		if ( $strength < 1 ) {
			return null;
		}
		// Explicit shadow_offset (px) is the distance along angle; min 2px when strength > 0.
		$explicit = isset( $cfg['caption_shadow_offset'] ) ? (int) $cfg['caption_shadow_offset'] : null;
		if ( $explicit === null || $explicit < 0 ) {
			// Legacy fallback if field omitted.
			$dist = max( 2.0, ( $strength / 100.0 ) * max( 6.0, $font_size * 0.22 ) );
		} else {
			$dist = (float) max( 2, min( 80, $explicit ) );
		}
		$rad = deg2rad( $angle_deg );
		// 0° = right (+x), 90° = down (+y) — screen coordinates.
		$ox = (int) round( cos( $rad ) * $dist );
		$oy = (int) round( sin( $rad ) * $dist );
		if ( $ox === 0 && $oy === 0 ) {
			$ox = (int) ( cos( $rad ) >= 0 ? 1 : -1 );
			$oy = (int) ( sin( $rad ) >= 0 ? 1 : -1 );
		}
		return [ $ox, $oy ];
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

	/**
	 * @param resource|\GdImage $im
	 */
	private static function gd_color_alpha( $im, string $hex, int $opacity ): int {
		$rgb   = self::rgb( $hex );
		$alpha = (int) round( ( 1 - max( 0, min( 100, $opacity ) ) / 100 ) * 127 );
		$c     = imagecolorallocatealpha( $im, $rgb[0], $rgb[1], $rgb[2], $alpha );
		if ( $c === false ) {
			throw new StudioException( 'Could not allocate caption color.', 'caption_color' );
		}
		return $c;
	}
}
