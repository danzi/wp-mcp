<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Application\Interactor;

use EasyMCP\ImageStudio\Domain\ApiResponse;
use EasyMCP\ImageStudio\Domain\Exception\StudioException;
use EasyMCP\ImageStudio\Domain\Logger\LoggerInterface;
use EasyMCP\ImageStudio\Domain\Pipeline\RequestFlags;
use EasyMCP\ImageStudio\Domain\Repository\HistoryRepositoryInterface;

final class DeleteHistoryInteractor {

	private HistoryRepositoryInterface $history;
	private LoggerInterface $logger;

	public function __construct( HistoryRepositoryInterface $history, LoggerInterface $logger ) {
		$this->history = $history;
		$this->logger  = $logger;
	}

	/**
	 * @param array<string, mixed> $input
	 * @return array<string, mixed>
	 */
	public function execute( array $input ): array {
		try {
			$clear = RequestFlags::as_bool( $input['clear'] ?? false );
			if ( $clear ) {
				if ( ! current_user_can( 'manage_options' ) ) {
					throw new StudioException( 'You cannot clear Image Studio history.', 'forbidden' );
				}
				$this->history->clear();
				$this->logger->info( 'History cleared.' );
				return ApiResponse::ok(
					[
						'deleted' => 0,
						'cleared' => true,
						'message' => 'History cleared.',
					]
				);
			}
			$ids = isset( $input['ids'] ) && is_array( $input['ids'] ) ? $input['ids'] : [];
			$clean = [];
			foreach ( $ids as $id ) {
				$key = sanitize_text_field( (string) $id );
				if ( $key !== '' ) {
					$clean[] = $key;
				}
			}
			if ( $clean === [] ) {
				throw new StudioException( 'Select history rows to delete.', 'ids_required' );
			}
			$deleted = $this->history->delete_ids( $clean );
			$this->logger->info( 'History rows deleted.', [ 'deleted' => $deleted ] );
			return ApiResponse::ok(
				[
					'deleted' => $deleted,
					'cleared' => false,
					'message' => $deleted . ' history row(s) deleted.',
				]
			);
		} catch ( StudioException $e ) {
			return ApiResponse::fail( $e->getMessage(), $e->error_code() );
		} catch ( \Throwable $e ) {
			$this->logger->error( $e->getMessage() );
			return ApiResponse::fail( $e->getMessage(), 'history_delete_failed' );
		}
	}
}
