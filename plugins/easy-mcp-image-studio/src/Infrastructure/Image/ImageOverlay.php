<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Infrastructure\Image;

use EasyMCP\ImageStudio\Domain\Exception\StudioException;
use EasyMCP\ImageStudio\Domain\Pipeline\ImageOverlayConfig;

final class ImageOverlay {

	/**
	 * @param array<string, mixed> $opts
	 */
	public static function should_draw( array $opts ): bool {
		return self::loaded_items( $opts ) !== [];
	}

	/**
	 * @param array<string, mixed> $opts
	 * @return list<array<string, mixed>>
	 */
	private static function loaded_items( array $opts ): array {
		if ( empty( $opts['caption_image'] ) ) {
			return [];
		}
		$items = isset( $opts['caption_image_items'] ) && is_array( $opts['caption_image_items'] ) ? $opts['caption_image_items'] : [];
		$out   = [];
		foreach ( $items as $row ) {
			if ( ! is_array( $row ) || empty( $row['bytes'] ) || ! is_string( $row['bytes'] ) ) {
				continue;
			}
			$clean = ImageOverlayConfig::sanitize_item( $row );
			// Preserve numeric rotation if present on the prepared item (avoid default 0 wipe).
			if ( array_key_exists( 'rotation', $row ) && $row['rotation'] !== null && $row['rotation'] !== '' ) {
				$deg = fmod( (float) $row['rotation'], 360.0 );
				if ( $deg < 0 ) {
					$deg += 360.0;
				}
				$clean['rotation'] = $deg;
			}
			$out[] = array_merge( $clean, [ 'bytes' => $row['bytes'] ] );
		}
		return $out;
	}

	/**
	 * @param array<string, mixed> $opts
	 */
	public static function composite_imagick( \Imagick $im, array $opts ): void {
		$host_w = $im->getImageWidth();
		$host_h = $im->getImageHeight();
		foreach ( self::loaded_items( $opts ) as $item ) {
			$src = new \Imagick();
			try {
				$src->readImageBlob( (string) $item['bytes'] );
				if ( method_exists( $src, 'autoOrient' ) ) {
					$src->autoOrient();
				}
				$src->setImageColorspace( \Imagick::COLORSPACE_SRGB );
				if ( method_exists( $src, 'setImageBackgroundColor' ) ) {
					$src->setImageBackgroundColor( new \ImagickPixel( 'transparent' ) );
				}
				$piece = self::shaped_imagick( $src, $item, $host_w, $host_h );
				self::apply_opacity_imagick( $piece['im'], (int) ( $item['opacity'] ?? 100 ) );
				$piece = self::rotate_imagick_piece( $piece, (float) ( $item['rotation'] ?? 0 ) );
				// Keep visual center when rotation expands the bounding box.
				$base  = self::box( $host_w, $host_h, $item, $piece['ow'], $piece['oh'] );
				$cx    = $base[0] + (int) floor( $piece['ow'] / 2 );
				$cy    = $base[1] + (int) floor( $piece['oh'] / 2 );
				$x     = (int) round( $cx - $piece['w'] / 2 );
				$y     = (int) round( $cy - $piece['h'] / 2 );
				// Drop shadow UNDER the overlay piece (visible around logo, not behind host only).
				self::drop_shadow_imagick( $im, $piece['im'], $x, $y, $item );
				$im->compositeImage( $piece['im'], \Imagick::COMPOSITE_OVER, $x, $y );
				$piece['im']->clear();
				$piece['im']->destroy();
			} catch ( StudioException $e ) {
				throw $e;
			} catch ( \Throwable $e ) {
				throw new StudioException( 'Image overlay failed: ' . $e->getMessage(), 'overlay_image_failed', 0, $e );
			}
		}
	}

	/**
	 * @param resource|\GdImage $im
	 * @param array<string, mixed> $opts
	 */
	public static function composite_gd( $im, array $opts ): void {
		$host_w = imagesx( $im );
		$host_h = imagesy( $im );
		foreach ( self::loaded_items( $opts ) as $item ) {
			$src = @imagecreatefromstring( (string) $item['bytes'] );
			if ( $src === false ) {
				throw new StudioException( 'Could not decode overlay image.', 'overlay_decode' );
			}
			imagepalettetotruecolor( $src );
			$ow = imagesx( $src );
			$oh = imagesy( $src );
			$dim = self::dest_size( $ow, $oh, $item, $host_w, $host_h );
			$crop = self::cover_crop( $ow, $oh, $dim[0], $dim[1], (float) $item['scale'], (float) $item['fit_x'], (float) $item['fit_y'] );
			$tile = imagecreatetruecolor( $dim[0], $dim[1] );
			imagealphablending( $tile, false );
			imagesavealpha( $tile, true );
			$clear = imagecolorallocatealpha( $tile, 0, 0, 0, 127 );
			imagefilledrectangle( $tile, 0, 0, $dim[0], $dim[1], $clear );
			imagealphablending( $tile, true );
			imagecopyresampled( $tile, $src, 0, 0, $crop[0], $crop[1], $dim[0], $dim[1], $crop[2], $crop[3] );
			imagedestroy( $src );
			self::mask_gd( $tile, $item );
			self::apply_opacity_gd( $tile, (int) ( $item['opacity'] ?? 100 ) );
			$rot = (float) ( $item['rotation'] ?? 0 );
			$ow_box = $dim[0];
			$oh_box = $dim[1];
			if ( abs( $rot ) > 0.01 && abs( $rot - 360.0 ) > 0.01 ) {
				// imagerotate: positive = counter-clockwise → negate for clockwise.
				$rotated = imagerotate( $tile, -$rot, imagecolorallocatealpha( $tile, 0, 0, 0, 127 ) );
				if ( $rotated !== false ) {
					imagedestroy( $tile );
					$tile = $rotated;
					imagealphablending( $tile, false );
					imagesavealpha( $tile, true );
					$dim = [ imagesx( $tile ), imagesy( $tile ) ];
				}
			}
			$base = self::box( imagesx( $im ), imagesy( $im ), $item, $ow_box, $oh_box );
			$cx   = $base[0] + (int) floor( $ow_box / 2 );
			$cy   = $base[1] + (int) floor( $oh_box / 2 );
			$x    = (int) round( $cx - $dim[0] / 2 );
			$y    = (int) round( $cy - $dim[1] / 2 );
			imagealphablending( $im, true );
			// Drop shadow UNDER the overlay piece (same order as Imagick path).
			self::drop_shadow_gd( $im, $tile, $x, $y, $item );
			imagecopy( $im, $tile, $x, $y, 0, 0, $dim[0], $dim[1] );
			imagedestroy( $tile );
		}
	}

	private static function apply_opacity_imagick( \Imagick $im, int $opacity ): void {
		$opacity = max( 0, min( 100, $opacity ) );
		if ( $opacity >= 100 ) {
			return;
		}
		$a = $opacity / 100.0;
		if ( method_exists( $im, 'setImageAlphaChannel' ) ) {
			try {
				$im->setImageAlphaChannel( \Imagick::ALPHACHANNEL_ACTIVATE );
			} catch ( \Throwable $e ) {
			}
		}
		if ( method_exists( $im, 'evaluateImage' ) && defined( 'Imagick::EVALUATE_MULTIPLY' ) && defined( 'Imagick::CHANNEL_ALPHA' ) ) {
			try {
				$im->evaluateImage( \Imagick::EVALUATE_MULTIPLY, $a, \Imagick::CHANNEL_ALPHA );
				return;
			} catch ( \Throwable $e ) {
			}
		}
		// setImageOpacity is deprecated in modern Imagick — do not call it.
		if ( method_exists( $im, 'setImageAlpha' ) ) {
			try {
				$im->setImageAlpha( $a );
			} catch ( \Throwable $e ) {
			}
		}
	}

	/**
	 * @param resource|\GdImage $tile
	 */
	private static function apply_opacity_gd( $tile, int $opacity ): void {
		$opacity = max( 0, min( 100, $opacity ) );
		if ( $opacity >= 100 ) {
			return;
		}
		$factor = $opacity / 100.0;
		$w = imagesx( $tile );
		$h = imagesy( $tile );
		imagealphablending( $tile, false );
		imagesavealpha( $tile, true );
		for ( $y = 0; $y < $h; $y++ ) {
			for ( $x = 0; $x < $w; $x++ ) {
				$rgba = imagecolorat( $tile, $x, $y );
				$a    = ( $rgba >> 24 ) & 0x7F;
				if ( $a >= 127 ) {
					continue;
				}
				$r     = ( $rgba >> 16 ) & 0xFF;
				$g     = ( $rgba >> 8 ) & 0xFF;
				$b     = $rgba & 0xFF;
				$vis   = ( 127 - $a ) / 127.0;
				$new_a = (int) round( 127 - ( $vis * $factor * 127 ) );
				if ( $new_a > 127 ) {
					$new_a = 127;
				}
				if ( $new_a < 0 ) {
					$new_a = 0;
				}
				imagesetpixel( $tile, $x, $y, imagecolorallocatealpha( $tile, $r, $g, $b, $new_a ) );
			}
		}
	}

	/**
	 * @param array<string, mixed> $item
	 * @return array{im:\Imagick,w:int,h:int}
	 */
	private static function shaped_imagick( \Imagick $src, array $item, int $host_w = 0, int $host_h = 0 ): array {
		$ow  = $src->getImageWidth();
		$oh  = $src->getImageHeight();
		$dim = self::dest_size( $ow, $oh, $item, $host_w, $host_h );
		$dw  = $dim[0];
		$dh  = $dim[1];
		$crop = self::cover_crop( $ow, $oh, $dw, $dh, (float) $item['scale'], (float) $item['fit_x'], (float) $item['fit_y'] );
		$src->cropImage( $crop[2], $crop[3], $crop[0], $crop[1] );
		if ( method_exists( $src, 'setImagePage' ) ) {
			$src->setImagePage( 0, 0, 0, 0 );
		}
		$src->resizeImage( $dw, $dh, \Imagick::FILTER_LANCZOS, 1 );
		if ( (string) $item['shape'] === 'circle' ) {
			self::round_imagick( $src, (int) max( $dw, $dh ) );
		} elseif ( (int) $item['radius'] > 0 ) {
			self::round_imagick( $src, (int) $item['radius'] );
		}
		return [ 'im' => $src, 'w' => $dw, 'h' => $dh ];
	}

	private static function round_imagick( \Imagick $src, int $radius ): void {
		if ( $radius < 1 ) {
			return;
		}
		if ( method_exists( $src, 'roundCorners' ) ) {
			try {
				$src->roundCorners( $radius, $radius );
				return;
			} catch ( \Throwable $e ) {
			}
		}
		$w = $src->getImageWidth();
		$h = $src->getImageHeight();
		$mask = new \Imagick();
		$mask->newImage( $w, $h, new \ImagickPixel( 'transparent' ) );
		$draw = new \ImagickDraw();
		$draw->setFillColor( new \ImagickPixel( 'white' ) );
		if ( (string) $src->getImageFormat() !== '' && $w === $h && $radius >= (int) ( $w / 2 ) ) {
			$draw->circle( $w / 2, $h / 2, $w / 2, 0 );
		} else {
			$r = min( $radius, (int) floor( min( $w, $h ) / 2 ) );
			$draw->roundRectangle( 0, 0, $w - 1, $h - 1, $r, $r );
		}
		$mask->drawImage( $draw );
		$src->setImageMatte( true );
		$src->compositeImage( $mask, \Imagick::COMPOSITE_DSTIN, 0, 0 );
		$mask->clear();
		$mask->destroy();
		$draw->destroy();
	}

	/**
	 * @param resource|\GdImage $tile
	 * @param array<string, mixed> $item
	 */
	private static function mask_gd( $tile, array $item ): void {
		$w = imagesx( $tile );
		$h = imagesy( $tile );
		$circle = (string) $item['shape'] === 'circle';
		$radius = $circle ? (int) floor( min( $w, $h ) / 2 ) : (int) $item['radius'];
		if ( ! $circle && $radius < 1 ) {
			return;
		}
		$cx = $w / 2;
		$cy = $h / 2;
		for ( $y = 0; $y < $h; $y++ ) {
			for ( $x = 0; $x < $w; $x++ ) {
				$inside = true;
				if ( $circle ) {
					$dx = $x + 0.5 - $cx;
					$dy = $y + 0.5 - $cy;
					$inside = ( $dx * $dx + $dy * $dy ) <= ( $radius * $radius );
				} else {
					$inside = self::in_round_rect( $x, $y, $w, $h, $radius );
				}
				if ( $inside ) {
					continue;
				}
				imagesetpixel( $tile, $x, $y, imagecolorallocatealpha( $tile, 0, 0, 0, 127 ) );
			}
		}
	}

	private static function in_round_rect( int $x, int $y, int $w, int $h, int $r ): bool {
		if ( $x >= $r && $x < $w - $r ) {
			return true;
		}
		if ( $y >= $r && $y < $h - $r ) {
			return true;
		}
		$cx = $x < $r ? $r : $w - $r;
		$cy = $y < $r ? $r : $h - $r;
		if ( $x >= $r && $x < $w - $r ) {
			$cx = $x;
		}
		if ( $y >= $r && $y < $h - $r ) {
			$cy = $y;
		}
		$dx = $x - $cx;
		$dy = $y - $cy;
		return ( $dx * $dx + $dy * $dy ) <= ( $r * $r );
	}


	/**
	 * @param array{im:\Imagick,w:int,h:int} $piece
	 * @return array{im:\Imagick,w:int,h:int,ow:int,oh:int}
	 */
	private static function rotate_imagick_piece( array $piece, float $deg ): array {
		$ow = $piece['w'];
		$oh = $piece['h'];
		$deg = fmod( $deg, 360.0 );
		if ( $deg < 0 ) {
			$deg += 360.0;
		}
		if ( $deg < 0.01 || abs( $deg - 360.0 ) < 0.01 ) {
			return [ 'im' => $piece['im'], 'w' => $ow, 'h' => $oh, 'ow' => $ow, 'oh' => $oh ];
		}
		$im = $piece['im'];
		try {
			if ( method_exists( $im, 'setImageBackgroundColor' ) ) {
				$im->setImageBackgroundColor( new \ImagickPixel( 'transparent' ) );
			}
			if ( method_exists( $im, 'setImageVirtualPixelMethod' ) && defined( 'Imagick::VIRTUALPIXELMETHOD_TRANSPARENT' ) ) {
				$im->setImageVirtualPixelMethod( \Imagick::VIRTUALPIXELMETHOD_TRANSPARENT );
			}
			if ( method_exists( $im, 'setImageAlphaChannel' ) && defined( 'Imagick::ALPHACHANNEL_ACTIVATE' ) ) {
				try {
					$im->setImageAlphaChannel( \Imagick::ALPHACHANNEL_ACTIVATE );
				} catch ( \Throwable $e ) {
					// ignore — some formats already have alpha
				}
			}
			// ImageMagick: positive angle = counter-clockwise. We want clockwise (same as UI / GD path).
			$im->rotateImage( new \ImagickPixel( 'transparent' ), -$deg );
			if ( method_exists( $im, 'setImagePage' ) ) {
				$im->setImagePage( 0, 0, 0, 0 );
			}
			// Trim virtual canvas noise without cropping opaque pixels.
			if ( method_exists( $im, 'resetImagePage' ) ) {
				try {
					$im->resetImagePage( '0x0+0+0' );
				} catch ( \Throwable $e ) {
					// ignore
				}
			}
			return [
				'im' => $im,
				'w'  => $im->getImageWidth(),
				'h'  => $im->getImageHeight(),
				'ow' => $ow,
				'oh' => $oh,
			];
		} catch ( \Throwable $e ) {
			// Leave unrotated rather than fail the whole pipeline.
			return [ 'im' => $piece['im'], 'w' => $ow, 'h' => $oh, 'ow' => $ow, 'oh' => $oh ];
		}
	}

	/**
	 * Final overlay box on the host. For circle, width/height become the diameter
	 * (one side alone = that diameter; both = min). Then scale/fit crop inside this box.
	 * rel_width / rel_height (% of host) win over px width/height when > 0 — used by image_set slots.
	 *
	 * @param array<string, mixed> $item
	 * @return array{0:int,1:int}
	 */
	private static function dest_size( int $ow, int $oh, array $item, int $host_w = 0, int $host_h = 0 ): array {
		$ow = max( 1, $ow );
		$oh = max( 1, $oh );
		$circle = (string) $item['shape'] === 'circle';

		$rel_w = isset( $item['rel_width'] ) ? (float) $item['rel_width'] : 0.0;
		$rel_h = isset( $item['rel_height'] ) ? (float) $item['rel_height'] : 0.0;
		$use_rel = ( $rel_w > 0 || $rel_h > 0 ) && $host_w > 0 && $host_h > 0;

		if ( (string) $item['size'] !== 'custom' && ! $use_rel ) {
			$w = $ow;
			$h = $oh;
		} else {
			if ( $use_rel ) {
				$w = $rel_w > 0 ? (int) max( 1, round( $host_w * ( $rel_w / 100.0 ) ) ) : 0;
				$h = $rel_h > 0 ? (int) max( 1, round( $host_h * ( $rel_h / 100.0 ) ) ) : 0;
			} else {
				$w = (int) $item['width'];
				$h = (int) $item['height'];
			}
			if ( $circle ) {
				// Diameter: prefer the explicit side; both set → min (fits inside the box).
				if ( $w > 0 && $h > 0 ) {
					$d = (int) min( $w, $h );
				} elseif ( $w > 0 ) {
					$d = $w;
				} elseif ( $h > 0 ) {
					$d = $h;
				} else {
					$d = (int) min( $ow, $oh );
				}
				return [ max( 1, $d ), max( 1, $d ) ];
			}
			if ( $w < 1 && $h < 1 ) {
				$w = $ow;
				$h = $oh;
			} elseif ( $w < 1 ) {
				$w = (int) round( $h * ( $ow / $oh ) );
			} elseif ( $h < 1 ) {
				$h = (int) round( $w * ( $oh / $ow ) );
			}
		}

		if ( $circle ) {
			$d = (int) min( max( 1, $w ), max( 1, $h ) );
			return [ $d, $d ];
		}
		return [ max( 1, $w ), max( 1, $h ) ];
	}

	/**
	 * Crop window inside the source so the content fills the shape viewport (cover),
	 * then zoom with $scale (>=1) and pan with fit_x/fit_y (0–100, object-position).
	 * Applied for every shape (rect, rounded rect, circle) before the mask.
	 *
	 * @return array{0:int,1:int,2:int,3:int} sx,sy,sw,sh
	 */
	private static function cover_crop( int $ow, int $oh, int $dw, int $dh, float $scale, float $fit_x, float $fit_y ): array {
		$ow = max( 1, $ow );
		$oh = max( 1, $oh );
		$dw = max( 1, $dw );
		$dh = max( 1, $dh );
		// Cover the shape box, then zoom in. scale 1 = exact cover; 2 = 2× into the shape.
		$scale = max( 1.0, $scale );
		$cover = max( $dw / $ow, $dh / $oh );
		$zoom  = $cover * $scale;
		$sw    = (int) max( 1, (int) round( $dw / $zoom ) );
		$sh    = (int) max( 1, (int) round( $dh / $zoom ) );
		if ( $sw > $ow ) {
			$sw = $ow;
		}
		if ( $sh > $oh ) {
			$sh = $oh;
		}
		// Keep cover aspect of the viewport so the shape is fully filled after resize.
		$view_aspect = $dw / $dh;
		$crop_aspect = $sw / max( 1, $sh );
		if ( $crop_aspect > $view_aspect ) {
			$sw = (int) max( 1, (int) round( $sh * $view_aspect ) );
			if ( $sw > $ow ) {
				$sw = $ow;
			}
		} elseif ( $crop_aspect < $view_aspect ) {
			$sh = (int) max( 1, (int) round( $sw / $view_aspect ) );
			if ( $sh > $oh ) {
				$sh = $oh;
			}
		}
		$max_x = max( 0, $ow - $sw );
		$max_y = max( 0, $oh - $sh );
		$fit_x = max( 0.0, min( 100.0, $fit_x ) );
		$fit_y = max( 0.0, min( 100.0, $fit_y ) );
		$sx    = (int) round( $max_x * ( $fit_x / 100.0 ) );
		$sy    = (int) round( $max_y * ( $fit_y / 100.0 ) );
		return [ $sx, $sy, $sw, $sh ];
	}

	/**
	 * @param array<string, mixed> $item
	 * @return array{0:int,1:int}
	 */
	private static function box( int $host_w, int $host_h, array $item, int $dw, int $dh ): array {
		$left = (float) $item['left'];
		$top  = (float) $item['top'];
		if ( (string) $item['mode'] === 'fixed' ) {
			$x = (int) round( $left );
			$y = (int) round( $top );
		} else {
			$x = (int) round( $host_w * ( $left / 100 ) );
			$y = (int) round( $host_h * ( $top / 100 ) );
		}
		if ( ! empty( $item['float_pos'] ) ) {
			$xmin = (int) ( $item['float_x_min'] ?? 0 );
			$xmax = (int) ( $item['float_x_max'] ?? 0 );
			$ymin = (int) ( $item['float_y_min'] ?? 0 );
			$ymax = (int) ( $item['float_y_max'] ?? 0 );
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
				// ignore
			}
		}
		$x = max( 0, min( max( 0, $host_w - 1 ), $x ) );
		$y = max( 0, min( max( 0, $host_h - 1 ), $y ) );
		return [ $x, $y ];
	}

	/**
	 * Soft drop-shadow under an overlay piece (shadow is behind the piece, above the host).
	 *
	 * @param array<string, mixed> $item
	 */
	private static function drop_shadow_imagick( \Imagick $host, \Imagick $piece, int $x, int $y, array $item ): void {
		$strength = isset( $item['shadow'] ) ? (int) $item['shadow'] : 0;
		if ( $strength <= 0 ) {
			return;
		}
		$strength = max( 0, min( 100, $strength ) );
		$angle    = isset( $item['shadow_angle'] ) ? (float) $item['shadow_angle'] : 135.0;
		$blur     = isset( $item['shadow_blur'] ) ? (int) $item['shadow_blur'] : 8;
		// Keep blur=0 valid (hard offset shadow); only clamp upper bound.
		$blur = max( 0, min( 40, $blur ) );
		$rad  = deg2rad( $angle );
		// Explicit shadow_offset px along angle; minimum 3px when strength > 0.
		if ( isset( $item['shadow_offset'] ) && (int) $item['shadow_offset'] >= 0 ) {
			$dist = max( 3, min( 80, (int) $item['shadow_offset'] ) );
		} else {
			$dist = max( 3, (int) round( 3 + $strength / 5 ) );
		}
		$ox = (int) round( cos( $rad ) * $dist );
		$oy = (int) round( sin( $rad ) * $dist );
		if ( $ox === 0 && $oy === 0 ) {
			$ox = (int) ( cos( $rad ) >= 0 ? 1 : -1 );
			$oy = (int) ( sin( $rad ) >= 0 ? 1 : -1 );
		}
		// strength 30 ≈ 0.35, 60 ≈ 0.65, 100 ≈ 0.95 — keep readable on light hosts.
		$alpha = max( 0.25, min( 0.95, $strength / 100.0 * 0.95 ) );
		try {
			$pw = $piece->getImageWidth();
			$ph = $piece->getImageHeight();
			if ( $pw < 1 || $ph < 1 ) {
				return;
			}
			// Pad so gaussian blur is not clipped to the piece bounds (was making shadow invisible/hard).
			$pad = max( 4, (int) ceil( $blur * 2.2 ) + abs( $ox ) + abs( $oy ) );
			$sw  = $pw + $pad * 2;
			$shH = $ph + $pad * 2;

			// Reliable silhouette: clone piece → force RGB black, keep alpha, then scale alpha by strength.
			$sil = clone $piece;
			if ( method_exists( $sil, 'setImageAlphaChannel' ) && defined( 'Imagick::ALPHACHANNEL_ACTIVATE' ) ) {
				try {
					$sil->setImageAlphaChannel( \Imagick::ALPHACHANNEL_ACTIVATE );
				} catch ( \Throwable $e ) {
				}
			}
			$sil->setImageBackgroundColor( new \ImagickPixel( 'transparent' ) );
			$sil->setImageColorspace( \Imagick::COLORSPACE_SRGB );
			if ( method_exists( $sil, 'evaluateImage' ) ) {
				$sil->evaluateImage( \Imagick::EVALUATE_SET, 0, \Imagick::CHANNEL_RED );
				$sil->evaluateImage( \Imagick::EVALUATE_SET, 0, \Imagick::CHANNEL_GREEN );
				$sil->evaluateImage( \Imagick::EVALUATE_SET, 0, \Imagick::CHANNEL_BLUE );
				if ( defined( 'Imagick::CHANNEL_ALPHA' ) ) {
					$sil->evaluateImage( \Imagick::EVALUATE_MULTIPLY, $alpha, \Imagick::CHANNEL_ALPHA );
				}
			}

			$sh = new \Imagick();
			$sh->newImage( $sw, $shH, new \ImagickPixel( 'transparent' ) );
			if ( method_exists( $sh, 'setImageAlphaChannel' ) && defined( 'Imagick::ALPHACHANNEL_ACTIVATE' ) ) {
				try {
					$sh->setImageAlphaChannel( \Imagick::ALPHACHANNEL_ACTIVATE );
				} catch ( \Throwable $e ) {
				}
			}
			$sh->setImageBackgroundColor( new \ImagickPixel( 'transparent' ) );
			$sh->setImageColorspace( \Imagick::COLORSPACE_SRGB );
			$sh->compositeImage( $sil, \Imagick::COMPOSITE_OVER, $pad, $pad );
			$sil->clear();
			$sil->destroy();

			if ( $blur > 0 ) {
				$radb = (float) min( 28, max( 1, $blur ) );
				$sig  = max( 0.6, $radb / 2.0 );
				try {
					$sh->blurImage( $radb, $sig );
				} catch ( \Throwable $e ) {
					try {
						$sh->gaussianBlurImage( $radb, $sig );
					} catch ( \Throwable $e2 ) {
					}
				}
			}

			// Place padded shadow so piece origin maps to host (x,y); offset shifts the soft blob.
			$host->compositeImage( $sh, \Imagick::COMPOSITE_OVER, $x + $ox - $pad, $y + $oy - $pad );
			$sh->clear();
			$sh->destroy();
		} catch ( \Throwable $e ) {
			// Shadow is cosmetic — never fail the overlay.
		}
	}

	/**
	 * Soft drop-shadow under an overlay piece (GD path).
	 *
	 * @param resource|\GdImage $host
	 * @param resource|\GdImage $piece
	 * @param array<string, mixed> $item
	 */
	private static function drop_shadow_gd( $host, $piece, int $x, int $y, array $item ): void {
		$strength = isset( $item['shadow'] ) ? (int) $item['shadow'] : 0;
		if ( $strength <= 0 ) {
			return;
		}
		$strength = max( 0, min( 100, $strength ) );
		$angle    = isset( $item['shadow_angle'] ) ? (float) $item['shadow_angle'] : 135.0;
		$blur     = isset( $item['shadow_blur'] ) ? (int) $item['shadow_blur'] : 8;
		// Keep blur=0 valid (hard offset); only clamp upper bound.
		$blur = max( 0, min( 40, $blur ) );
		$rad  = deg2rad( $angle );
		// Explicit shadow_offset px along angle; minimum 3px when strength > 0.
		if ( isset( $item['shadow_offset'] ) && (int) $item['shadow_offset'] >= 0 ) {
			$dist = max( 3, min( 80, (int) $item['shadow_offset'] ) );
		} else {
			$dist = max( 3, (int) round( 3 + $strength / 5 ) );
		}
		$ox   = (int) round( cos( $rad ) * $dist );
		$oy   = (int) round( sin( $rad ) * $dist );
		if ( $ox === 0 && $oy === 0 ) {
			$ox = (int) ( cos( $rad ) >= 0 ? 1 : -1 );
			$oy = (int) ( sin( $rad ) >= 0 ? 1 : -1 );
		}
		try {
			$pw = imagesx( $piece );
			$ph = imagesy( $piece );
			// Expand canvas so blur/offset is not clipped.
			$pad = max( 4, (int) ceil( max( 1, $blur ) * 1.5 ) + abs( $ox ) + abs( $oy ) );
			$sw  = $pw + $pad * 2;
			$sh  = $ph + $pad * 2;
			$shadow = imagecreatetruecolor( $sw, $sh );
			if ( $shadow === false ) {
				return;
			}
			imagealphablending( $shadow, false );
			imagesavealpha( $shadow, true );
			$clear = imagecolorallocatealpha( $shadow, 0, 0, 0, 127 );
			imagefilledrectangle( $shadow, 0, 0, $sw, $sh, $clear );
			// Silhouette: black where piece is opaque; stronger alpha curve for visibility.
			$target_a = (int) round( 127 - ( max( 0.25, min( 0.95, $strength / 100 * 0.95 ) ) * 127 ) );
			for ( $py = 0; $py < $ph; $py++ ) {
				for ( $px = 0; $px < $pw; $px++ ) {
					$rgba = imagecolorat( $piece, $px, $py );
					$a    = ( $rgba >> 24 ) & 0x7F;
					if ( $a >= 127 ) {
						continue;
					}
					$vis   = ( 127 - $a ) / 127.0;
					$new_a = (int) round( 127 - ( $vis * ( 127 - $target_a ) / 127.0 * 127 ) );
					if ( $new_a > 126 ) {
						continue;
					}
					imagesetpixel( $shadow, $px + $pad, $py + $pad, imagecolorallocatealpha( $shadow, 0, 0, 0, max( 0, min( 127, $new_a ) ) ) );
				}
			}
			if ( $blur > 0 && function_exists( 'imagefilter' ) ) {
				$passes = max( 1, min( 8, (int) ceil( $blur / 3 ) ) );
				for ( $i = 0; $i < $passes; $i++ ) {
					imagefilter( $shadow, IMG_FILTER_GAUSSIAN_BLUR );
				}
			}
			imagealphablending( $host, true );
			imagecopy( $host, $shadow, $x + $ox - $pad, $y + $oy - $pad, 0, 0, $sw, $sh );
			imagedestroy( $shadow );
		} catch ( \Throwable $e ) {
			// Shadow is cosmetic — never fail the overlay.
		}
	}

}
