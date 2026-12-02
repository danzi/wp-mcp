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
			$params = [
				'prompt'       => $prompt,
				'model'        => $model,
				'size'         => $size,
				'aspect_ratio' => $aspect,
				'pixels'       => $pixels,
			];
			$made = $this->factory->get( $provider )->generate( $params );
			$media = null;
			if ( $save ) {
				$prepared = $this->prepare->execute(
					(string) $made['bytes'],
					(string) $made['filename'],
					(string) $made['mime'],
					$prompt,
					RequestFlags::from_input( $input ),
					true,
					'generate'
				);
				$alt = wp_trim_words( $prompt, 12, '' );
				$media = $this->media->sideload_from_bytes(
					$prepared['bytes'],
					$prepared['filename'],
					$prepared['mime'],
					$alt,
					$parent
				);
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
					'caption'  => $media ? ! empty( $prepared['caption'] ) : false,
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
			$this->logger->info( 'Generate done.', [ 'provider' => $provider, 'saved' => $save ] );
			return ApiResponse::ok(
				array_merge(
					[
						'provider' => $provider,
						'model'    => $model,
						'size'     => $size,
						'aspect_ratio' => $aspect,
						'pixels'   => $pixels,
						'prompt'   => $prompt,
						'meta'     => $made['meta'],
						'saved'    => $media !== null,
						'caption'  => $media ? ! empty( $prepared['caption'] ) : false,
						'message'  => $media
							? 'Image generated and saved to media. Use media_id / url on the site, do not re-upload.'
							: 'Image generated but not saved to media.',
					],
					$card
				)
			);
		} catch ( StudioException $e ) {
			return ApiResponse::fail( $e->getMessage(), $e->error_code() );
		} catch ( \Throwable $e ) {
			$this->logger->error( $e->getMessage() );
			return ApiResponse::fail( $e->getMessage(), 'generate_failed' );
		}
	}
}
