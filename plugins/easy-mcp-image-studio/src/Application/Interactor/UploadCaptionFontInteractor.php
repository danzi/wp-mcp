<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Application\Interactor;

use EasyMCP\ImageStudio\Domain\ApiResponse;
use EasyMCP\ImageStudio\Domain\Exception\StudioException;
use EasyMCP\ImageStudio\Domain\Logger\LoggerInterface;
use EasyMCP\ImageStudio\Infrastructure\Image\CaptionFontStore;

final class UploadCaptionFontInteractor {

	private CaptionFontStore $store;
	private LoggerInterface $logger;

	public function __construct( CaptionFontStore $store, LoggerInterface $logger ) {
		$this->store  = $store;
		$this->logger = $logger;
	}

	/**
	 * @param array<string, mixed> $input
	 * @return array<string, mixed>
	 */
	public function execute( array $input ): array {
		try {
			if ( ! current_user_can( 'manage_options' ) ) {
				throw new StudioException( 'You cannot upload caption fonts.', 'forbidden' );
			}
			$bytes    = isset( $input['bytes'] ) ? (string) $input['bytes'] : '';
			$filename = isset( $input['filename'] ) ? (string) $input['filename'] : '';
			$name     = $this->store->save( $filename, $bytes );
			$this->logger->info( 'Caption font uploaded.', [ 'file' => $name ] );
			return ApiResponse::ok(
				[
					'filename'  => $name,
					'fonts'     => $this->store->list_names(),
					'fonts_dir' => $this->store->status(),
					'message'   => 'Font uploaded. Use this filename as Caption custom file.',
				]
			);
		} catch ( StudioException $e ) {
			return ApiResponse::fail( $e->getMessage(), $e->error_code() );
		} catch ( \Throwable $e ) {
			$this->logger->error( $e->getMessage() );
			return ApiResponse::fail( $e->getMessage(), 'font_upload_failed' );
		}
	}
}
