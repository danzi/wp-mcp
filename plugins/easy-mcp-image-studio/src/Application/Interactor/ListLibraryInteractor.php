<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Application\Interactor;

use EasyMCP\ImageStudio\Domain\ApiResponse;
use EasyMCP\ImageStudio\Domain\Exception\StudioException;
use EasyMCP\ImageStudio\Domain\Logger\LoggerInterface;
use EasyMCP\ImageStudio\Domain\Repository\MediaRepositoryInterface;

final class ListLibraryInteractor {

	private MediaRepositoryInterface $media;
	private LoggerInterface $logger;

	public function __construct( MediaRepositoryInterface $media, LoggerInterface $logger ) {
		$this->media  = $media;
		$this->logger = $logger;
	}

	/**
	 * @param array<string, mixed> $input
	 * @return array<string, mixed>
	 */
	public function execute( array $input = [] ): array {
		try {
			$search   = isset( $input['search'] ) ? sanitize_text_field( (string) $input['search'] ) : '';
			$page     = isset( $input['page'] ) ? (int) $input['page'] : 1;
			$per_page = isset( $input['per_page'] ) ? (int) $input['per_page'] : 18;
			$out      = $this->media->list_images( $search, $page, $per_page );
			$this->logger->debug( 'Listed media library.', [ 'count' => $out['count'] ] );
			return ApiResponse::ok( $out );
		} catch ( StudioException $e ) {
			return ApiResponse::fail( $e->getMessage(), $e->error_code() );
		} catch ( \Throwable $e ) {
			$this->logger->error( $e->getMessage() );
			return ApiResponse::fail( $e->getMessage(), 'library_list_failed' );
		}
	}
}
