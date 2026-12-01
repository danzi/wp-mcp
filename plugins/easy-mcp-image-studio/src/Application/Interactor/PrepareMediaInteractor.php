<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Application\Interactor;

use EasyMCP\ImageStudio\Domain\Exception\StudioException;
use EasyMCP\ImageStudio\Domain\Logger\LoggerInterface;
use EasyMCP\ImageStudio\Domain\Pipeline\CaptionConfig;
use EasyMCP\ImageStudio\Domain\Repository\SettingsRepositoryInterface;
use EasyMCP\ImageStudio\Infrastructure\Image\MediaFilename;
use EasyMCP\ImageStudio\Infrastructure\Image\PixelPipelineFactory;

final class PrepareMediaInteractor {

	private SettingsRepositoryInterface $settings;
	private PixelPipelineFactory $factory;
	private LoggerInterface $logger;

	public function __construct(
		SettingsRepositoryInterface $settings,
		PixelPipelineFactory $factory,
		LoggerInterface $logger
	) {
		$this->settings = $settings;
		$this->factory  = $factory;
		$this->logger   = $logger;
	}

	/**
	 * @param array<string, mixed> $override
	 * @return array{bytes:string,mime:string,filename:string,strip_meta:bool,unify:bool,caption:bool}
	 */
	public function execute( string $bytes, string $filename, string $mime, string $title, array $override = [], bool $rename = true, string $channel = '' ): array {
		$cfg     = $this->settings->get();
		$channel = sanitize_key( $channel );
		$pipe    = [];
		if ( $channel !== '' && isset( $cfg['pipelines'][ $channel ] ) && is_array( $cfg['pipelines'][ $channel ] ) ) {
			$pipe = $cfg['pipelines'][ $channel ];
		}
		$def_strip = array_key_exists( 'strip_meta', $pipe ) ? ! empty( $pipe['strip_meta'] ) : ! empty( $cfg['strip_meta'] );
		$def_unify = array_key_exists( 'unify', $pipe ) ? ! empty( $pipe['unify'] ) : ! empty( $cfg['unify'] );
		$strip = array_key_exists( 'strip_meta', $override ) ? (bool) $override['strip_meta'] : $def_strip;
		$unify = array_key_exists( 'unify', $override ) ? (bool) $override['unify'] : $def_unify;
		$src      = $pipe !== [] ? $pipe : $cfg;
		$caption  = CaptionConfig::merge( $src, $override );
		$do_cap   = ! empty( $caption['caption'] ) && trim( (string) $caption['caption_text'] ) !== '';
		if ( ! $strip && ! $unify && ! $do_cap ) {
			return [
				'bytes'      => $bytes,
				'mime'       => $mime,
				'filename'   => $filename,
				'strip_meta' => false,
				'unify'      => false,
				'caption'    => false,
			];
		}
		if ( $bytes === '' ) {
			throw new StudioException( 'Empty image bytes.', 'unify_empty' );
		}
		$do_rename = $rename;
		if ( array_key_exists( 'rename_file', $pipe ) ) {
			$do_rename = ! empty( $pipe['rename_file'] );
		}
		if ( array_key_exists( 'rename_file', $override ) ) {
			$do_rename = (bool) $override['rename_file'];
		}
		$out = $this->factory->process(
			$bytes,
			array_merge(
				$caption,
				[
					'strip'             => $strip,
					'unify'             => $unify,
					'caption'           => $do_cap,
					'crop'              => ! empty( $src['unify_crop'] ),
					'rotate'            => ! empty( $src['unify_rotate'] ),
					'resize'            => ! empty( $src['unify_resize'] ),
					'color'             => ! empty( $src['unify_color'] ),
					'grain'             => ! empty( $src['unify_grain'] ),
					'highlights'        => ! empty( $src['unify_highlights'] ),
					'crop_min'          => $src['crop_min'],
					'crop_max'          => $src['crop_max'],
					'rotate_min'        => $src['rotate_min'],
					'rotate_max'        => $src['rotate_max'],
					'resize_min'        => $src['resize_min'],
					'resize_max'        => $src['resize_max'],
					'jpeg_min'          => $src['jpeg_min'],
					'jpeg_max'          => $src['jpeg_max'],
					'grain_min'         => $src['grain_min'],
					'grain_max'         => $src['grain_max'],
					'color_amount'      => $src['color_amount'],
					'highlights_amount' => $src['highlights_amount'],
				]
			)
		);
		if ( $do_rename ) {
			$name = $channel === 'library'
				? MediaFilename::bust( $filename )
				: MediaFilename::from_title( $title !== '' ? $title : pathinfo( $filename, PATHINFO_FILENAME ) );
		} else {
			$base = pathinfo( $filename, PATHINFO_FILENAME );
			$base = sanitize_file_name( (string) $base );
			$name = ( $base !== '' ? $base : 'image' ) . '.jpg';
		}
		$this->logger->debug(
			'Prepared media pixels.',
			[ 'unify' => $unify, 'strip' => $strip, 'caption' => $do_cap, 'filename' => $name ]
		);
		return [
			'bytes'      => $out['bytes'],
			'mime'       => $out['mime'],
			'filename'   => $name,
			'strip_meta' => $strip,
			'unify'      => $unify,
			'caption'    => $do_cap,
		];
	}
}
