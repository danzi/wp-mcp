<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Application\Interactor;

use EasyMCP\ImageStudio\Domain\ApiResponse;
use EasyMCP\ImageStudio\Domain\Exception\StudioException;
use EasyMCP\ImageStudio\Domain\Logger\LoggerInterface;
use EasyMCP\ImageStudio\Domain\Pipeline\RequestFlags;
use EasyMCP\ImageStudio\Domain\Repository\HistoryRepositoryInterface;
use EasyMCP\ImageStudio\Domain\Repository\HttpClientInterface;
use EasyMCP\ImageStudio\Domain\Repository\MediaRepositoryInterface;

final class SaveMediaInteractor {

	private MediaRepositoryInterface $media;
	private HistoryRepositoryInterface $history;
	private HttpClientInterface $http;
	private PrepareMediaInteractor $prepare;
	private LoggerInterface $logger;

	public function __construct(
		MediaRepositoryInterface $media,
		HistoryRepositoryInterface $history,
		HttpClientInterface $http,
		PrepareMediaInteractor $prepare,
		LoggerInterface $logger
	) {
		$this->media   = $media;
		$this->history = $history;
		$this->http    = $http;
		$this->prepare = $prepare;
		$this->logger  = $logger;
	}

	/**
	 * @param array<string, mixed> $input
	 * @return array<string, mixed>
	 */
	public function execute( array $input ): array {
		try {
			$url = isset( $input['url'] ) ? esc_url_raw( trim( (string) $input['url'] ) ) : '';
			if ( $url === '' || strpos( $url, 'http' ) !== 0 ) {
				throw new StudioException( 'A public image URL is required.', 'url_required' );
			}
			$title = isset( $input['title'] ) ? sanitize_text_field( (string) $input['title'] ) : '';
			$alt   = isset( $input['alt'] ) ? sanitize_text_field( (string) $input['alt'] ) : $title;
			$parent = isset( $input['post_id'] ) ? (int) $input['post_id'] : 0;
			$path   = (string) wp_parse_url( $url, PHP_URL_PATH );
			$base   = $path !== '' ? basename( $path ) : 'image.jpg';
			if ( $base === '' || strpos( $base, '.' ) === false ) {
				$base = 'image-' . time() . '.jpg';
			}
			$bytes = $this->http->download( $url );
			$ft    = wp_check_filetype( $base );
			$mime  = is_array( $ft ) && ! empty( $ft['type'] ) ? (string) $ft['type'] : 'image/jpeg';
			$prepared = $this->prepare->execute(
				$bytes,
				$base,
				$mime,
				$title !== '' ? $title : $base,
				RequestFlags::from_input( $input ),
				true,
				'pick'
			);
			$saved = $this->media->sideload_from_bytes(
				$prepared['bytes'],
				$prepared['filename'],
				$prepared['mime'],
				$alt,
				$parent
			);
			$source = isset( $input['source'] ) ? sanitize_key( (string) $input['source'] ) : 'url';
			$this->history->remember(
				'save',
				$source,
				[ 'url' => $url, 'title' => $title ],
				$saved
			);
			$this->history->push(
				[
					'kind'    => 'save',
					'service' => isset( $input['source'] ) ? sanitize_key( (string) $input['source'] ) : 'url',
					'params'  => [ 'url' => $url, 'title' => $title ],
					'result'  => [
						'media_id'      => $saved['media_id'],
						'attachment_id' => $saved['attachment_id'],
						'url'           => $saved['url'],
					],
				]
			);
			$this->logger->info( 'Saved pick to media.', [ 'attachment_id' => $saved['attachment_id'] ] );
			return ApiResponse::ok(
				array_merge(
					$saved,
					[ 'message' => 'Saved to media library. Use media_id / url on the site, do not re-upload.' ]
				)
			);
		} catch ( StudioException $e ) {
			return ApiResponse::fail( $e->getMessage(), $e->error_code() );
		} catch ( \Throwable $e ) {
			$this->logger->error( $e->getMessage() );
			return ApiResponse::fail( $e->getMessage(), 'save_media_failed' );
		}
	}
}
