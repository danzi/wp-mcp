<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Application\Interactor;

use EasyMCP\ImageStudio\Domain\ApiResponse;
use EasyMCP\ImageStudio\Domain\Exception\StudioException;
use EasyMCP\ImageStudio\Domain\Logger\LoggerInterface;
use EasyMCP\ImageStudio\Domain\Pipeline\RequestFlags;
use EasyMCP\ImageStudio\Domain\Repository\HistoryRepositoryInterface;
use EasyMCP\ImageStudio\Domain\Repository\MediaRepositoryInterface;

final class UploadMediaInteractor {

	private MediaRepositoryInterface $media;
	private HistoryRepositoryInterface $history;
	private PrepareMediaInteractor $prepare;
	private LoggerInterface $logger;

	public function __construct(
		MediaRepositoryInterface $media,
		HistoryRepositoryInterface $history,
		PrepareMediaInteractor $prepare,
		LoggerInterface $logger
	) {
		$this->media   = $media;
		$this->history = $history;
		$this->prepare = $prepare;
		$this->logger  = $logger;
	}

	/**
	 * @param array<string, mixed> $input
	 * @return array<string, mixed>
	 */
	public function execute( array $input ): array {
		try {
			$bytes    = isset( $input['bytes'] ) ? (string) $input['bytes'] : '';
			$filename = isset( $input['filename'] ) ? sanitize_file_name( (string) $input['filename'] ) : '';
			$title    = isset( $input['title'] ) ? sanitize_text_field( (string) $input['title'] ) : '';
			$alt      = isset( $input['alt'] ) ? sanitize_text_field( (string) $input['alt'] ) : $title;
			$parent   = isset( $input['post_id'] ) ? (int) $input['post_id'] : 0;
			if ( $bytes === '' ) {
				throw new StudioException( 'Image file is required.', 'upload_empty' );
			}
			if ( $filename === '' ) {
				$filename = 'upload.jpg';
			}
			$ft   = wp_check_filetype( $filename );
			$mime = is_array( $ft ) && ! empty( $ft['type'] ) ? (string) $ft['type'] : 'image/jpeg';
			if ( strpos( $mime, 'image/' ) !== 0 ) {
				$mime = 'image/jpeg';
			}
			if ( $title === '' ) {
				$title = pathinfo( $filename, PATHINFO_FILENAME );
			}
			$this->logger->info( 'upload overlay input.', RequestFlags::debug_snapshot( $input ) );
			$flags = RequestFlags::from_input( $input );
			$prepared = $this->prepare->execute(
				$bytes,
				$filename,
				$mime,
				$title,
				$flags,
				true,
				'library'
			);
			$saved = $this->media->sideload_from_bytes(
				$prepared['bytes'],
				$prepared['filename'],
				$prepared['mime'],
				$alt,
				$parent
			);
			$this->history->remember( 'upload', 'upload', [ 'filename' => $filename, 'title' => $title ], $saved );
			$this->history->push(
				[
					'kind'    => 'upload',
					'service' => 'upload',
					'params'  => [ 'filename' => $filename, 'title' => $title ],
					'result'  => [
						'media_id'      => $saved['media_id'],
						'attachment_id' => $saved['attachment_id'],
						'url'           => $saved['url'],
						'large_url'     => $saved['large_url'],
					],
				]
			);
			$this->logger->info( 'Uploaded image to media.', [ 'attachment_id' => $saved['attachment_id'] ] );
			return ApiResponse::ok(
				array_merge(
					$saved,
					[ 'message' => 'Uploaded to media library. Use media_id / url on the site.' ]
				)
			);
		} catch ( StudioException $e ) {
			return ApiResponse::fail( $e->getMessage(), $e->error_code() );
		} catch ( \Throwable $e ) {
			$this->logger->error( $e->getMessage() );
			return ApiResponse::fail( $e->getMessage(), 'upload_failed' );
		}
	}
}
