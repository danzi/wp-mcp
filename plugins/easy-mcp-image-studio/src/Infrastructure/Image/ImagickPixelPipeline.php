<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Infrastructure\Image;

use EasyMCP\ImageStudio\Domain\Exception\StudioException;
use EasyMCP\ImageStudio\Domain\Repository\PixelPipelineInterface;

final class ImagickPixelPipeline implements PixelPipelineInterface {

	public function is_available(): bool {
		return class_exists( '\Imagick' );
	}

	public function process( string $bytes, array $opts ): array {
		if ( $bytes === '' ) {
			throw new StudioException( 'Empty image bytes.', 'unify_empty' );
		}
		if ( ! empty( $opts['caption'] ) || TextOverlay::should_draw( $opts ) || ImageOverlay::should_draw( $opts ) ) {
			if ( function_exists( 'set_time_limit' ) ) {
				@set_time_limit( 300 );
			}
		}
		$pipe_t0 = microtime( true );
		try {
			$im = new \Imagick();
			$im->readImageBlob( $bytes );
			if ( method_exists( $im, 'autoOrient' ) ) {
				$im->autoOrient();
			}
			$im->setImageColorspace( \Imagick::COLORSPACE_SRGB );
			if ( ! empty( $opts['unify'] ) && ! empty( $opts['crop'] ) ) {
				$this->crop_edges( $im, $opts );
			}
			if ( ! empty( $opts['unify'] ) && ! empty( $opts['rotate'] ) ) {
				$this->rotate_trim( $im, $opts );
			}
			if ( ! empty( $opts['unify'] ) && ! empty( $opts['resize'] ) ) {
				$this->resize_offsize( $im, $opts );
			}
			if ( ! empty( $opts['unify'] ) && ! empty( $opts['color'] ) ) {
				$this->color_shift( $im, $opts );
			}
			if ( ! empty( $opts['unify'] ) && ! empty( $opts['highlights'] ) ) {
				$this->highlights( $im, $opts );
			}
			if ( ! empty( $opts['unify'] ) && ! empty( $opts['grain'] ) ) {
				$this->luma_grain( $im, $opts );
			}
			// Image overlays first, then text (so caption shadow sits above logos).
			if ( ImageOverlay::should_draw( $opts ) ) {
				$ov_t0 = microtime( true );
				ImageOverlay::composite_imagick( $im, $opts );
				if ( defined( 'EMIS_DEBUG' ) ? EMIS_DEBUG : (bool) get_option( 'emis_debug', false ) ) {
					error_log( '[EMIS][debug][pipeline] imagick overlay ms=' . (int) round( ( microtime( true ) - $ov_t0 ) * 1000 ) );
				}
			}
			if ( TextOverlay::should_draw( $opts ) ) {
				$cap_t0 = microtime( true );
				if ( defined( 'EMIS_DEBUG' ) ? EMIS_DEBUG : (bool) get_option( 'emis_debug', false ) ) {
					error_log(
						'[EMIS][debug][pipeline] imagick caption start mem_mb='
						. round( memory_get_usage( true ) / 1048576, 2 )
						. ' peak_mb=' . round( memory_get_peak_usage( true ) / 1048576, 2 )
						. ' size=' . $im->getImageWidth() . 'x' . $im->getImageHeight()
					);
				}
				TextOverlay::annotate_imagick( $im, $opts );
				if ( defined( 'EMIS_DEBUG' ) ? EMIS_DEBUG : (bool) get_option( 'emis_debug', false ) ) {
					error_log(
						'[EMIS][debug][pipeline] imagick caption end ms='
						. (int) round( ( microtime( true ) - $cap_t0 ) * 1000 )
						. ' mem_mb=' . round( memory_get_usage( true ) / 1048576, 2 )
						. ' peak_mb=' . round( memory_get_peak_usage( true ) / 1048576, 2 )
					);
				}
			}
			$im->stripImage();
			$im->setImageFormat( 'jpeg' );
			$im->setImageCompression( \Imagick::COMPRESSION_JPEG );
			[ $qmin, $qmax ] = PipelineRanges::int_pair( $opts, 'jpeg_min', 'jpeg_max', 86, 91, 60, 95 );
			$quality = ! empty( $opts['unify'] ) ? PipelineRanges::rand_int( $qmin, $qmax ) : $qmax;
			$im->setImageCompressionQuality( $quality );
			if ( method_exists( $im, 'setSamplingFactors' ) ) {
				$im->setSamplingFactors( [ '2x2', '1x1', '1x1' ] );
			}
			$out = $im->getImageBlob();
			$im->clear();
			$im->destroy();
		} catch ( StudioException $e ) {
			throw $e;
		} catch ( \Throwable $e ) {
			throw new StudioException( 'Imagick unify failed: ' . $e->getMessage(), 'unify_failed', 0, $e );
		}
		if ( $out === '' ) {
			throw new StudioException( 'Imagick produced empty JPEG.', 'unify_empty' );
		}
		if ( defined( 'EMIS_DEBUG' ) ? EMIS_DEBUG : (bool) get_option( 'emis_debug', false ) ) {
			error_log(
				'[EMIS][debug][pipeline] imagick process total_ms='
				. (int) round( ( microtime( true ) - $pipe_t0 ) * 1000 )
				. ' out_kb=' . round( strlen( $out ) / 1024, 1 )
				. ' peak_mb=' . round( memory_get_peak_usage( true ) / 1048576, 2 )
			);
		}
		return [ 'bytes' => $out, 'mime' => 'image/jpeg' ];
	}

	/**
	 * @param array<string, mixed> $opts
	 */
	private function crop_edges( \Imagick $im, array $opts ): void {
		$w  = $im->getImageWidth();
		$h  = $im->getImageHeight();
		$l  = $this->pct( $w, $opts );
		$r  = $this->pct( $w, $opts );
		$t  = $this->pct( $h, $opts );
		$b  = $this->pct( $h, $opts );
		$nw = $w - $l - $r;
		$nh = $h - $t - $b;
		if ( $nw < 32 || $nh < 32 ) {
			return;
		}
		$im->cropImage( $nw, $nh, $l, $t );
		$im->setImagePage( 0, 0, 0, 0 );
	}

	/**
	 * @param array<string, mixed> $opts
	 */
	private function rotate_trim( \Imagick $im, array $opts ): void {
		[ $rmin, $rmax ] = PipelineRanges::float_pair( $opts, 'rotate_min', 'rotate_max', 0.3, 0.8, 0, 15 );
		$deg = PipelineRanges::rand_float( $rmin, $rmax ) * ( random_int( 0, 1 ) === 1 ? 1 : -1 );
		$im->rotateImage( new \ImagickPixel( 'black' ), $deg );
		$w     = $im->getImageWidth();
		$h     = $im->getImageHeight();
		$cut_x = (int) max( 2, round( $w * 0.012 ) );
		$cut_y = (int) max( 2, round( $h * 0.012 ) );
		$im->cropImage( $w - 2 * $cut_x, $h - 2 * $cut_y, $cut_x, $cut_y );
		$im->setImagePage( 0, 0, 0, 0 );
	}

	/**
	 * @param array<string, mixed> $opts
	 */
	private function resize_offsize( \Imagick $im, array $opts ): void {
		$w  = $im->getImageWidth();
		$h  = $im->getImageHeight();
		$long = max( $w, $h );
		[ $tmin, $tmax ] = PipelineRanges::int_pair( $opts, 'resize_min', 'resize_max', 1480, 1680, 400, 4096 );
		$target = PipelineRanges::rand_int( $tmin, $tmax );
		if ( $long === $target && $tmax > $tmin ) {
			$target = $target === $tmin ? $tmin + 1 : $target - 1;
		}
		$scale = $target / $long;
		$nw    = max( 32, (int) round( $w * $scale ) );
		$nh    = max( 32, (int) round( $h * $scale ) );
		$im->resizeImage( $nw, $nh, \Imagick::FILTER_LANCZOS, 1 );
	}

	/**
	 * @param array<string, mixed> $opts
	 */
	private function color_shift( \Imagick $im, array $opts ): void {
		$amt = PipelineRanges::amount( $opts, 'color_amount', 6, 1, 30 );
		try {
			$sat   = 100 + PipelineRanges::rand_int( -$amt, $amt );
			$im->modulateImage( 100, $sat, 100 );
			$warm  = PipelineRanges::rand_int( -$amt, $amt );
			$color = sprintf( 'rgb(%d,%d,%d)', 128 + $warm, 128, 128 - $warm );
			$overlay = new \Imagick();
			$overlay->newImage( $im->getImageWidth(), $im->getImageHeight(), new \ImagickPixel( $color ) );
			$this->fade( $overlay, 0.04 );
			$im->compositeImage( $overlay, \Imagick::COMPOSITE_OVERLAY, 0, 0 );
			$overlay->destroy();
		} catch ( \Throwable $e ) {
			$im->modulateImage( 100, 100 + (int) max( 1, $amt / 2 ), 102 );
		}
	}

	/**
	 * @param array<string, mixed> $opts
	 */
	private function highlights( \Imagick $im, array $opts ): void {
		$amt = PipelineRanges::amount( $opts, 'highlights_amount', 5, 1, 20 );
		if ( method_exists( $im, 'brightnessContrastImage' ) ) {
			$im->brightnessContrastImage( -$amt * 0.9, -$amt * 1.2 );
			return;
		}
		if ( method_exists( $im, 'modulateImage' ) ) {
			$im->modulateImage( 100 - $amt, 100, 100 );
		}
	}

	/**
	 * @param array<string, mixed> $opts
	 */
	private function luma_grain( \Imagick $im, array $opts ): void {
		try {
			[ $gmin, $gmax ] = PipelineRanges::float_pair( $opts, 'grain_min', 'grain_max', 1.0, 2.5, 0.2, 8.0 );
			$alpha = PipelineRanges::rand_float( $gmin, $gmax ) / 100;
			$noise = clone $im;
			$noise->modulateImage( 100, 0, 100 );
			$noise->addNoiseImage( \Imagick::NOISE_GAUSSIAN );
			$noise->modulateImage( 100, 0, 100 );
			$this->fade( $noise, $alpha );
			$im->compositeImage( $noise, \Imagick::COMPOSITE_SOFTLIGHT, 0, 0 );
			$noise->destroy();
		} catch ( \Throwable $e ) {
			return;
		}
	}

	private function fade( \Imagick $im, float $alpha ): void {
		$alpha = max( 0.0, min( 1.0, $alpha ) );
		// Prefer multiply on alpha channel (ImageMagick 7 / modern Imagick).
		// Avoid setImageOpacity — deprecated and triggers PHP notices.
		if ( method_exists( $im, 'setImageAlphaChannel' ) && defined( 'Imagick::ALPHACHANNEL_ACTIVATE' ) ) {
			try {
				$im->setImageAlphaChannel( \Imagick::ALPHACHANNEL_ACTIVATE );
			} catch ( \Throwable $e ) {
			}
		}
		if ( method_exists( $im, 'evaluateImage' ) && defined( 'Imagick::EVALUATE_MULTIPLY' ) && defined( 'Imagick::CHANNEL_ALPHA' ) ) {
			try {
				$im->evaluateImage( \Imagick::EVALUATE_MULTIPLY, $alpha, \Imagick::CHANNEL_ALPHA );
				return;
			} catch ( \Throwable $e ) {
			}
		}
		if ( method_exists( $im, 'setImageAlpha' ) ) {
			try {
				$im->setImageAlpha( $alpha );
				return;
			} catch ( \Throwable $e ) {
			}
		}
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
