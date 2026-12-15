<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Infrastructure\Image;

use EasyMCP\ImageStudio\Domain\Exception\StudioException;
use EasyMCP\ImageStudio\Domain\Repository\PixelPipelineInterface;

final class GdPixelPipeline implements PixelPipelineInterface {

	public function is_available(): bool {
		return function_exists( 'imagecreatefromstring' ) && function_exists( 'imagejpeg' );
	}

	public function process( string $bytes, array $opts ): array {
		if ( ! empty( $opts['caption'] ) || TextOverlay::should_draw( $opts ) || ImageOverlay::should_draw( $opts ) ) {
			if ( function_exists( 'set_time_limit' ) ) {
				@set_time_limit( 300 );
			}
		}
		$pipe_t0 = microtime( true );
		$im = @imagecreatefromstring( $bytes );
		if ( $im === false ) {
			throw new StudioException( 'Could not decode image for unify.', 'unify_decode' );
		}
		imagepalettetotruecolor( $im );
		if ( ! empty( $opts['unify'] ) && ! empty( $opts['crop'] ) ) {
			$im = $this->crop_edges( $im, $opts );
		}
		if ( ! empty( $opts['unify'] ) && ! empty( $opts['rotate'] ) ) {
			$im = $this->rotate_trim( $im, $opts );
		}
		if ( ! empty( $opts['unify'] ) && ! empty( $opts['resize'] ) ) {
			$im = $this->resize_offsize( $im, $opts );
		}
		if ( ! empty( $opts['unify'] ) && ! empty( $opts['color'] ) ) {
			$amt = PipelineRanges::amount( $opts, 'color_amount', 6, 1, 30 );
			imagefilter( $im, IMG_FILTER_COLORIZE, PipelineRanges::rand_int( -$amt, $amt ), 0, PipelineRanges::rand_int( -$amt, $amt ), 8 );
			imagefilter( $im, IMG_FILTER_CONTRAST, PipelineRanges::rand_int( -$amt, (int) max( 1, $amt / 2 ) ) );
		}
		if ( ! empty( $opts['unify'] ) && ! empty( $opts['highlights'] ) ) {
			$amt = PipelineRanges::amount( $opts, 'highlights_amount', 5, 1, 20 );
			imagefilter( $im, IMG_FILTER_BRIGHTNESS, -PipelineRanges::rand_int( $amt, $amt * 2 ) );
			imagefilter( $im, IMG_FILTER_CONTRAST, -PipelineRanges::rand_int( $amt, $amt * 2 ) );
		}
		if ( ! empty( $opts['unify'] ) && ! empty( $opts['grain'] ) ) {
			$this->luma_grain( $im, $opts );
		}
		// Image overlays first, then text (so caption shadow sits above logos).
		if ( ImageOverlay::should_draw( $opts ) ) {
			$ov_t0 = microtime( true );
			ImageOverlay::composite_gd( $im, $opts );
			if ( defined( 'EMIS_DEBUG' ) ? EMIS_DEBUG : (bool) get_option( 'emis_debug', false ) ) {
				error_log( '[EMIS][debug][pipeline] gd overlay ms=' . (int) round( ( microtime( true ) - $ov_t0 ) * 1000 ) );
			}
		}
		if ( TextOverlay::should_draw( $opts ) ) {
			$cap_t0 = microtime( true );
			if ( defined( 'EMIS_DEBUG' ) ? EMIS_DEBUG : (bool) get_option( 'emis_debug', false ) ) {
				error_log(
					'[EMIS][debug][pipeline] gd caption start mem_mb='
					. round( memory_get_usage( true ) / 1048576, 2 )
					. ' peak_mb=' . round( memory_get_peak_usage( true ) / 1048576, 2 )
					. ' size=' . imagesx( $im ) . 'x' . imagesy( $im )
				);
			}
			TextOverlay::annotate_gd( $im, $opts );
			if ( defined( 'EMIS_DEBUG' ) ? EMIS_DEBUG : (bool) get_option( 'emis_debug', false ) ) {
				error_log(
					'[EMIS][debug][pipeline] gd caption end ms='
					. (int) round( ( microtime( true ) - $cap_t0 ) * 1000 )
					. ' mem_mb=' . round( memory_get_usage( true ) / 1048576, 2 )
					. ' peak_mb=' . round( memory_get_peak_usage( true ) / 1048576, 2 )
				);
			}
		}
		[ $qmin, $qmax ] = PipelineRanges::int_pair( $opts, 'jpeg_min', 'jpeg_max', 86, 91, 60, 95 );
		$quality = ! empty( $opts['unify'] ) ? PipelineRanges::rand_int( $qmin, $qmax ) : $qmax;
		ob_start();
		imagejpeg( $im, null, $quality );
		$out = (string) ob_get_clean();
		imagedestroy( $im );
		if ( $out === '' ) {
			throw new StudioException( 'GD produced empty JPEG.', 'unify_empty' );
		}
		if ( defined( 'EMIS_DEBUG' ) ? EMIS_DEBUG : (bool) get_option( 'emis_debug', false ) ) {
			error_log(
				'[EMIS][debug][pipeline] gd process total_ms='
				. (int) round( ( microtime( true ) - $pipe_t0 ) * 1000 )
				. ' out_kb=' . round( strlen( $out ) / 1024, 1 )
				. ' peak_mb=' . round( memory_get_peak_usage( true ) / 1048576, 2 )
			);
		}
		return [ 'bytes' => $out, 'mime' => 'image/jpeg' ];
	}

	/**
	 * @param resource|\GdImage $im
	 * @param array<string, mixed> $opts
	 * @return resource|\GdImage
	 */
	private function crop_edges( $im, array $opts ) {
		$w  = imagesx( $im );
		$h  = imagesy( $im );
		$l  = $this->pct( $w, $opts );
		$r  = $this->pct( $w, $opts );
		$t  = $this->pct( $h, $opts );
		$b  = $this->pct( $h, $opts );
		$nw = $w - $l - $r;
		$nh = $h - $t - $b;
		if ( $nw < 32 || $nh < 32 ) {
			return $im;
		}
		$dst = imagecreatetruecolor( $nw, $nh );
		imagecopy( $dst, $im, 0, 0, $l, $t, $nw, $nh );
		imagedestroy( $im );
		return $dst;
	}

	/**
	 * @param resource|\GdImage $im
	 * @param array<string, mixed> $opts
	 * @return resource|\GdImage
	 */
	private function rotate_trim( $im, array $opts ) {
		[ $rmin, $rmax ] = PipelineRanges::float_pair( $opts, 'rotate_min', 'rotate_max', 0.3, 0.8, 0, 15 );
		$deg = PipelineRanges::rand_float( $rmin, $rmax ) * ( random_int( 0, 1 ) === 1 ? 1 : -1 );
		$rot = imagerotate( $im, $deg, 0 );
		imagedestroy( $im );
		if ( $rot === false ) {
			throw new StudioException( 'GD rotate failed.', 'unify_rotate' );
		}
		$w   = imagesx( $rot );
		$h   = imagesy( $rot );
		$cx  = (int) max( 2, round( $w * 0.012 ) );
		$cy  = (int) max( 2, round( $h * 0.012 ) );
		$nw  = $w - 2 * $cx;
		$nh  = $h - 2 * $cy;
		$dst = imagecreatetruecolor( $nw, $nh );
		imagecopy( $dst, $rot, 0, 0, $cx, $cy, $nw, $nh );
		imagedestroy( $rot );
		return $dst;
	}

	/**
	 * @param resource|\GdImage $im
	 * @param array<string, mixed> $opts
	 * @return resource|\GdImage
	 */
	private function resize_offsize( $im, array $opts ) {
		$w    = imagesx( $im );
		$h    = imagesy( $im );
		$long = max( $w, $h );
		[ $tmin, $tmax ] = PipelineRanges::int_pair( $opts, 'resize_min', 'resize_max', 1480, 1680, 400, 4096 );
		$target = PipelineRanges::rand_int( $tmin, $tmax );
		if ( $long === $target && $tmax > $tmin ) {
			$target -= 1;
		}
		$scale = $target / $long;
		$nw    = max( 32, (int) round( $w * $scale ) );
		$nh    = max( 32, (int) round( $h * $scale ) );
		$dst   = imagecreatetruecolor( $nw, $nh );
		imagecopyresampled( $dst, $im, 0, 0, 0, 0, $nw, $nh, $w, $h );
		imagedestroy( $im );
		return $dst;
	}

	/**
	 * @param resource|\GdImage $im
	 * @param array<string, mixed> $opts
	 */
	private function luma_grain( $im, array $opts ): void {
		[ $gmin, $gmax ] = PipelineRanges::float_pair( $opts, 'grain_min', 'grain_max', 1.0, 2.5, 0.2, 8.0 );
		$pct = (int) max( 1, min( 40, round( PipelineRanges::rand_float( $gmin, $gmax ) * 4.8 ) ) );
		$w   = imagesx( $im );
		$h   = imagesy( $im );
		$nw  = max( 48, (int) round( $w / 4 ) );
		$nh  = max( 48, (int) round( $h / 4 ) );
		$noise = imagecreatetruecolor( $nw, $nh );
		for ( $y = 0; $y < $nh; $y++ ) {
			for ( $x = 0; $x < $nw; $x++ ) {
				$g = random_int( 0, 255 );
				imagesetpixel( $noise, $x, $y, imagecolorallocate( $noise, $g, $g, $g ) );
			}
		}
		$full = imagecreatetruecolor( $w, $h );
		imagecopyresampled( $full, $noise, 0, 0, 0, 0, $w, $h, $nw, $nh );
		imagedestroy( $noise );
		imagecopymerge( $im, $full, 0, 0, 0, 0, $w, $h, $pct );
		imagedestroy( $full );
	}

	/**
	 * @param array<string, mixed> $opts
	 */
	private function pct( int $len, array $opts ): int {
		[ $min, $max ] = PipelineRanges::float_pair( $opts, 'crop_min', 'crop_max', 2.0, 4.0, 0.5, 20.0 );
		$p = PipelineRanges::rand_float( $min, $max ) / 100;
		return (int) max( 1, round( $len * $p ) );
	}
}
