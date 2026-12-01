<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Infrastructure\Image;

use EasyMCP\ImageStudio\Domain\Exception\StudioException;
use EasyMCP\ImageStudio\Domain\Repository\PixelPipelineInterface;

final class PixelPipelineFactory {

	private ImagickPixelPipeline $imagick;
	private GdPixelPipeline $gd;

	public function __construct( ImagickPixelPipeline $imagick, GdPixelPipeline $gd ) {
		$this->imagick = $imagick;
		$this->gd      = $gd;
	}

	public function get(): PixelPipelineInterface {
		if ( $this->imagick->is_available() ) {
			return $this->imagick;
		}
		if ( $this->gd->is_available() ) {
			return $this->gd;
		}
		throw new StudioException( 'Need Imagick or GD to unify/strip images.', 'unify_engine_missing' );
	}

	/**
	 * @param array<string, mixed> $opts
	 * @return array{bytes:string,mime:string}
	 */
	public function process( string $bytes, array $opts ): array {
		$last = null;
		if ( $this->imagick->is_available() ) {
			try {
				return $this->imagick->process( $bytes, $opts );
			} catch ( \Throwable $e ) {
				$last = $e;
			}
		}
		if ( $this->gd->is_available() ) {
			return $this->gd->process( $bytes, $opts );
		}
		if ( $last instanceof \Throwable ) {
			throw $last;
		}
		throw new StudioException( 'Need Imagick or GD to unify/strip images.', 'unify_engine_missing' );
	}
}
