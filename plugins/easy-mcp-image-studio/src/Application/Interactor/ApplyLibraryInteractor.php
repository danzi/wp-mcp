<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Application\Interactor;

use EasyMCP\ImageStudio\Domain\ApiResponse;
use EasyMCP\ImageStudio\Domain\Exception\StudioException;
use EasyMCP\ImageStudio\Domain\Logger\LoggerInterface;
use EasyMCP\ImageStudio\Domain\Pipeline\RequestFlags;
use EasyMCP\ImageStudio\Domain\Repository\HistoryRepositoryInterface;
use EasyMCP\ImageStudio\Domain\Repository\MediaRepositoryInterface;

final class ApplyLibraryInteractor {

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
			$ids = isset( $input['ids'] ) && is_array( $input['ids'] ) ? $input['ids'] : [];
			$clean = [];
			foreach ( $ids as $id ) {
				$n = (int) $id;
				if ( $n > 0 ) {
					$clean[ $n ] = $n;
				}
			}
			$clean = array_values( $clean );
			if ( $clean === [] ) {
				throw new StudioException( 'Select at least one media item.', 'ids_required' );
			}
			if ( count( $clean ) > 50 ) {
				throw new StudioException( 'Apply at most 50 items at once.', 'ids_limit' );
			}
			$flags   = RequestFlags::from_input( $input );
			$updated = [];
			$failed  = [];
			foreach ( $clean as $id ) {
				try {
					$src = $this->media->read_bytes( $id );
					$prepared = $this->prepare->execute(
						$src['bytes'],
						$src['filename'],
						$src['mime'],
						$src['title'],
						$flags,
						false,
						'library'
					);
					$updated[] = $this->media->replace_bytes(
						$id,
						$prepared['bytes'],
						$prepared['filename'],
						$prepared['mime']
					);
				} catch ( \Throwable $e ) {
					$failed[] = [
						'media_id' => $id,
						'error'    => $e->getMessage(),
					];
				}
			}
			if ( $updated === [] ) {
				$hint = isset( $failed[0]['error'] ) ? (string) $failed[0]['error'] : '';
				throw new StudioException(
					$hint !== '' ? 'No items were updated. ' . $hint : 'No items were updated.',
					'apply_empty'
				);
			}
			$first = $updated[0];
			$this->history->remember(
				'apply',
				'library',
				[ 'ids' => $clean ],
				$first
			);
			$this->history->push(
				[
					'kind'    => 'apply',
					'service' => 'library',
					'params'  => [ 'ids' => $clean, 'count' => count( $updated ) ],
					'result'  => [
						'media_id'      => $first['media_id'],
						'attachment_id' => $first['attachment_id'],
						'url'           => $first['url'],
						'large_url'     => $first['large_url'],
						'updated'       => count( $updated ),
					],
				]
			);
			$this->logger->info(
				'Applied pipeline to library items.',
				[ 'updated' => count( $updated ), 'failed' => count( $failed ) ]
			);
			return ApiResponse::ok(
				[
					'updated' => $updated,
					'failed'  => $failed,
					'count'   => count( $updated ),
					'message' => count( $updated ) . ' file(s) updated in the media library.',
				]
			);
		} catch ( StudioException $e ) {
			return ApiResponse::fail( $e->getMessage(), $e->error_code() );
		} catch ( \Throwable $e ) {
			$this->logger->error( $e->getMessage() );
			return ApiResponse::fail( $e->getMessage(), 'apply_failed' );
		}
	}
}
