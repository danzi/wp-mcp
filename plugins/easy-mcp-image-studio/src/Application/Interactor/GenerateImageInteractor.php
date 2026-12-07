<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Application\Interactor;

use EasyMCP\ImageStudio\Domain\ApiResponse;
use EasyMCP\ImageStudio\Domain\Catalog\ReplicateModels;
use EasyMCP\ImageStudio\Domain\Catalog\ServiceCatalog;
use EasyMCP\ImageStudio\Domain\Exception\StudioException;
use EasyMCP\ImageStudio\Domain\Logger\LoggerInterface;
use EasyMCP\ImageStudio\Domain\Repository\HistoryRepositoryInterface;
use EasyMCP\ImageStudio\Domain\Pipeline\RequestFlags;
use EasyMCP\ImageStudio\Domain\Repository\MediaRepositoryInterface;
use EasyMCP\ImageStudio\Domain\Repository\SettingsRepositoryInterface;
use EasyMCP\ImageStudio\Infrastructure\Image\MediaFilename;
use EasyMCP\ImageStudio\Infrastructure\Service\GenerateServiceFactory;

final class GenerateImageInteractor {

	private GenerateServiceFactory $factory;
	private SettingsRepositoryInterface $settings;
	private HistoryRepositoryInterface $history;
	private MediaRepositoryInterface $media;
	private PrepareMediaInteractor $prepare;
	private ServiceCatalog $catalog;
	private LoggerInterface $logger;

	public function __construct(
		GenerateServiceFactory $factory,
		SettingsRepositoryInterface $settings,
		HistoryRepositoryInterface $history,
		MediaRepositoryInterface $media,
		PrepareMediaInteractor $prepare,
		ServiceCatalog $catalog,
		LoggerInterface $logger
	) {
		$this->factory  = $factory;
		$this->settings = $settings;
		$this->history  = $history;
		$this->media    = $media;
		$this->prepare  = $prepare;
		$this->catalog  = $catalog;
		$this->logger   = $logger;
	}

	/**
	 * @param array<string, mixed> $input
	 * @return array<string, mixed>
	 */
	public function execute( array $input ): array {
		try {
			$cfg      = $this->settings->get();
			$provider = isset( $input['provider'] ) && trim( (string) $input['provider'] ) !== ''
				? sanitize_key( (string) $input['provider'] )
				: (string) $cfg['generate_provider'];
			$prompt = isset( $input['prompt'] ) ? trim( (string) $input['prompt'] ) : '';
			if ( $prompt === '' ) {
				throw new StudioException( 'Prompt is required.', 'empty_prompt' );
			}
			$raw_model = isset( $input['model'] ) && trim( (string) $input['model'] ) !== ''
				? trim( (string) $input['model'] )
				: (string) $cfg['generate_model'];
			$model = $this->catalog->resolve_model( $provider, $raw_model );
			$size = isset( $input['size'] ) && trim( (string) $input['size'] ) !== ''
				? trim( (string) $input['size'] )
				: ( (string) $cfg['generate_size'] !== '' ? (string) $cfg['generate_size'] : $this->catalog->default_size( $provider ) );
			$aspect = isset( $input['aspect_ratio'] ) ? trim( (string) $input['aspect_ratio'] ) : '';
			$pixels = isset( $input['pixels'] ) ? trim( (string) $input['pixels'] ) : '';
			if ( $provider === 'replicate' ) {
				$parsed = ReplicateModels::parse_size( $size );
				$size_has_geo = (bool) preg_match( '/^\d+:\d+@[0-9.]+$/', $size ) || in_array( $size, ReplicateModels::aspect_options(), true );
				if ( $aspect === '' ) {
					if ( $size_has_geo ) {
						$aspect = $parsed['aspect'];
					} elseif ( isset( $cfg['generate_aspect'] ) && (string) $cfg['generate_aspect'] !== '' ) {
						$aspect = (string) $cfg['generate_aspect'];
					} else {
						$aspect = $parsed['aspect'];
					}
				}
				if ( $pixels === '' ) {
					if ( preg_match( '/^\d+:\d+@[0-9.]+$/', $size ) ) {
						$pixels = $parsed['pixels'];
					} elseif ( isset( $cfg['generate_pixels'] ) && (string) $cfg['generate_pixels'] !== '' ) {
						$pixels = (string) $cfg['generate_pixels'];
					} else {
						$pixels = $parsed['pixels'];
					}
				}
				$size = ReplicateModels::size_id( $aspect, $pixels );
			}

			$save = array_key_exists( 'save_to_media', $input ) ? (bool) $input['save_to_media'] : (bool) $cfg['save_to_media'];
			$parent = isset( $input['post_id'] ) ? (int) $input['post_id'] : 0;

			// Pipeline flags: request wins; otherwise generate pipeline settings (same as Library Apply).
			$flags = RequestFlags::from_input( $input );
			$pipe  = ( isset( $cfg['pipelines']['generate'] ) && is_array( $cfg['pipelines']['generate'] ) )
				? $cfg['pipelines']['generate']
				: [];
			if ( ! array_key_exists( 'create_new_file', $flags ) ) {
				$flags['create_new_file'] = array_key_exists( 'create_new_file', $pipe )
					? ! empty( $pipe['create_new_file'] )
					: ! empty( $cfg['generate_create_new_file'] );
			}
			if ( ! array_key_exists( 'rename_file', $flags ) ) {
				$flags['rename_file'] = array_key_exists( 'rename_file', $pipe )
					? ! empty( $pipe['rename_file'] )
					: ! empty( $cfg['generate_rename_file'] );
			}

			// create_new_file keeps the raw original → force save to media.
			$as_new = ! empty( $flags['create_new_file'] );
			if ( $as_new ) {
				$save = true;
			}

			$params = [
				'prompt'       => $prompt,
				'model'        => $model,
				'size'         => $size,
				'aspect_ratio' => $aspect,
				'pixels'       => $pixels,
			];
			$made = $this->factory->get( $provider )->generate( $params );

			$media          = null;
			$original_media = null;
			$prepared       = [
				'caption'       => false,
				'caption_image' => false,
			];

			if ( $save ) {
				$this->logger->info( 'generate overlay input.', RequestFlags::debug_snapshot( $input ) );
				$this->logger->info(
					'generate overlay flags.',
					[
						'flag_keys'       => array_keys( $flags ),
						'create_new_file' => $as_new,
						'rename_file'     => ! empty( $flags['rename_file'] ),
						'caption'         => $flags['caption'] ?? null,
						'caption_items'   => isset( $flags['caption_items'] ) && is_array( $flags['caption_items'] )
							? count( $flags['caption_items'] )
							: null,
						'caption_image'   => $flags['caption_image'] ?? null,
						'image_items'     => isset( $flags['caption_image_items'] ) && is_array( $flags['caption_image_items'] )
							? count( $flags['caption_image_items'] )
							: null,
					]
				);

				$alt = wp_trim_words( $prompt, 12, '' );
				$raw_bytes    = (string) $made['bytes'];
				$raw_filename = (string) $made['filename'];
				$raw_mime     = (string) $made['mime'];

				if ( $as_new ) {
					// 1) Persist the raw original so the source is kept in the library.
					$orig_name = ! empty( $flags['rename_file'] )
						? MediaFilename::from_title( $prompt !== '' ? $prompt : pathinfo( $raw_filename, PATHINFO_FILENAME ) )
						: $this->keep_raw_filename( $raw_filename, $raw_mime );
					$original_media = $this->media->sideload_from_bytes(
						$raw_bytes,
						$orig_name,
						$raw_mime,
						$alt,
						$parent
					);

					// 2) Pipeline on the same raw bytes → new attachment (original untouched).
					$prepared = $this->prepare->execute(
						$raw_bytes,
						$raw_filename,
						$raw_mime,
						$prompt,
						$flags,
						true,
						'generate'
					);
					$fname = (string) ( $prepared['filename'] ?? $raw_filename );
					// Always unique path so the new file never collides with the original.
					if ( empty( $flags['rename_file'] ) ) {
						$fname = MediaFilename::bust( $fname );
					}
					$media = $this->media->sideload_from_bytes(
						$prepared['bytes'],
						$fname,
						$prepared['mime'],
						$alt,
						$parent
					);
					$media['created_new']     = true;
					$media['source_media_id'] = $original_media['media_id'] ?? $original_media['attachment_id'] ?? null;
				} else {
					// No create_new: pipeline on raw → single processed attachment.
					$prepared = $this->prepare->execute(
						$raw_bytes,
						$raw_filename,
						$raw_mime,
						$prompt,
						$flags,
						true,
						'generate'
					);
					$media = $this->media->sideload_from_bytes(
						$prepared['bytes'],
						$prepared['filename'],
						$prepared['mime'],
						$alt,
						$parent
					);
				}
			}

			$card = $media ? $media : [
				'media_id'      => null,
				'attachment_id' => null,
				'url'           => '',
				'source_url'    => '',
				'large_url'     => '',
				'mime'          => '',
				'filename'      => '',
				'edit_link'     => null,
			];
			$prefs = [
				'generate_provider' => $provider,
				'generate_model'    => $model,
				'generate_size'     => $size,
				'save_to_media'     => $save,
			];
			if ( $provider === 'replicate' ) {
				$prefs['generate_aspect'] = $aspect;
				$prefs['generate_pixels'] = $pixels;
			}
			$this->settings->save( $prefs );
			$params['provider'] = $provider;
			$this->history->remember(
				'generate',
				$provider,
				$params,
				array_merge(
					$card,
					[
						'prompt'   => $prompt,
						'provider' => $provider,
						'model'    => $model,
						'size'     => $size,
						'saved'    => $media !== null,
					]
				)
			);
			$api = array_merge(
				[
					'success'  => true,
					'provider' => $provider,
					'model'    => $model,
					'size'     => $size,
					'prompt'   => $prompt,
					'saved'    => $media !== null,
					'caption'       => $media ? ! empty( $prepared['caption'] ) : false,
					'caption_image' => $media ? ! empty( $prepared['caption_image'] ) : false,
				],
				$card
			);
			$this->history->push(
				[
					'kind'    => 'generate',
					'service' => $provider,
					'params'  => $params,
					'result'  => [
						'media_id'      => $media ? $media['media_id'] : 0,
						'attachment_id' => $media ? $media['attachment_id'] : 0,
						'url'           => $media ? $media['url'] : '',
						'large_url'     => $media ? $media['large_url'] : '',
					],
					'api'     => $api,
				]
			);
			$this->logger->info(
				'Generate done.',
				[
					'provider'        => $provider,
					'saved'           => $save,
					'create_new_file' => $as_new,
					'source_media_id' => $original_media['media_id'] ?? null,
				]
			);

			$message = 'Image generated but not saved to media.';
			if ( $media && $as_new ) {
				$message = 'Image generated: original kept and processed copy saved as new media. Use media_id / url on the site, do not re-upload.';
			} elseif ( $media ) {
				$message = 'Image generated and saved to media. Use media_id / url on the site, do not re-upload.';
			}

			$extra = [
				'provider'             => $provider,
				'model'                => $model,
				'size'                 => $size,
				'aspect_ratio'         => $aspect,
				'pixels'               => $pixels,
				'prompt'               => $prompt,
				'meta'                 => $made['meta'],
				'saved'                => $media !== null,
				'created_new'          => $as_new && $media !== null,
				'source_media_id'      => $original_media['media_id'] ?? null,
				'caption'              => $media ? ! empty( $prepared['caption'] ) : false,
				'caption_image'        => $media ? ! empty( $prepared['caption_image'] ) : false,
				'caption_texts'        => $media && isset( $prepared['caption_texts'] ) && is_array( $prepared['caption_texts'] ) ? $prepared['caption_texts'] : [],
				'caption_image_count'  => $media && isset( $prepared['caption_image_count'] ) ? (int) $prepared['caption_image_count'] : 0,
				'caption_source'       => $media && isset( $prepared['caption_source'] ) ? (string) $prepared['caption_source'] : 'none',
				'caption_image_source' => $media && isset( $prepared['caption_image_source'] ) ? (string) $prepared['caption_image_source'] : 'none',
				'message'              => $message,
			];
			return ApiResponse::ok( array_merge( $extra, $card ) );
		} catch ( StudioException $e ) {
			return ApiResponse::fail( $e->getMessage(), $e->error_code() );
		} catch ( \Throwable $e ) {
			$this->logger->error( $e->getMessage() );
			return ApiResponse::fail( $e->getMessage(), 'generate_failed' );
		}
	}

	/**
	 * Keep provider basename; only force a sensible extension when missing.
	 */
	private function keep_raw_filename( string $filename, string $mime ): string {
		$name = sanitize_file_name( $filename );
		if ( $name === '' ) {
			$name = 'generated';
		}
		$ext = strtolower( (string) pathinfo( $name, PATHINFO_EXTENSION ) );
		if ( $ext !== '' ) {
			return $name;
		}
		$map = [
			'image/jpeg' => 'jpg',
			'image/jpg'  => 'jpg',
			'image/png'  => 'png',
			'image/webp' => 'webp',
			'image/gif'  => 'gif',
		];
		$add = $map[ strtolower( $mime ) ] ?? 'jpg';
		return $name . '.' . $add;
	}
}
