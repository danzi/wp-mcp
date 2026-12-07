<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Application\Interactor;

use EasyMCP\ImageStudio\Domain\ApiResponse;
use EasyMCP\ImageStudio\Domain\Exception\StudioException;
use EasyMCP\ImageStudio\Domain\Logger\LoggerInterface;
use EasyMCP\ImageStudio\Infrastructure\Image\CaptionFontStore;

final class ImportCaptionFontsInteractor {

	private CaptionFontStore $store;
	private LoggerInterface $logger;

	public function __construct( CaptionFontStore $store, LoggerInterface $logger ) {
		$this->store  = $store;
		$this->logger = $logger;
	}

	/**
	 * Import fonts from export envelope.
	 * mode: merge (overwrite same names) | skip (keep existing names)
	 *
	 * @param array<string, mixed> $input
	 * @return array<string, mixed>
	 */
	public function execute( array $input ): array {
		if ( ! current_user_can( 'manage_options' ) ) {
			return ApiResponse::fail( 'You cannot import caption fonts.', 'forbidden' );
		}

		$mode = isset( $input['mode'] ) ? sanitize_key( (string) $input['mode'] ) : 'merge';
		if ( ! in_array( $mode, [ 'merge', 'skip' ], true ) ) {
			$mode = 'merge';
		}

		$list = [];
		if ( isset( $input['fonts'] ) && is_array( $input['fonts'] ) ) {
			$list = $input['fonts'];
		} elseif ( isset( $input['data']['fonts'] ) && is_array( $input['data']['fonts'] ) ) {
			$list = $input['data']['fonts'];
		}

		if ( $list === [] ) {
			return ApiResponse::fail( 'No fonts found in import payload.', 'font_import_empty' );
		}

		$existing = array_flip( $this->store->list_names() );
		$created  = 0;
		$updated  = 0;
		$skipped  = 0;
		$failed   = [];

		foreach ( $list as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$name = isset( $row['filename'] ) ? (string) $row['filename'] : ( isset( $row['name'] ) ? (string) $row['name'] : '' );
			$data = isset( $row['data'] ) ? (string) $row['data'] : '';
			$enc  = isset( $row['encoding'] ) ? (string) $row['encoding'] : 'base64';
			if ( $name === '' || $data === '' ) {
				$failed[] = [ 'filename' => $name, 'error' => 'Missing filename or data' ];
				continue;
			}
			if ( isset( $existing[ $name ] ) && $mode === 'skip' ) {
				$skipped++;
				continue;
			}
			if ( $enc === 'base64' ) {
				$bytes = base64_decode( $data, true );
				if ( $bytes === false ) {
					$failed[] = [ 'filename' => $name, 'error' => 'Invalid base64' ];
					continue;
				}
			} else {
				$failed[] = [ 'filename' => $name, 'error' => 'Unsupported encoding' ];
				continue;
			}
			try {
				$was = isset( $existing[ $name ] );
				$this->store->save( $name, $bytes );
				$existing[ $name ] = true;
				if ( $was ) {
					$updated++;
				} else {
					$created++;
				}
			} catch ( StudioException $e ) {
				$failed[] = [ 'filename' => $name, 'error' => $e->getMessage() ];
			}
		}

		$this->logger->info(
			'Caption fonts imported.',
			[ 'mode' => $mode, 'created' => $created, 'updated' => $updated, 'skipped' => $skipped, 'failed' => count( $failed ) ]
		);

		return ApiResponse::ok(
			[
				'message'   => sprintf(
					'Fonts import (%s): %d created, %d updated, %d skipped, %d failed.',
					$mode,
					$created,
					$updated,
					$skipped,
					count( $failed )
				),
				'mode'      => $mode,
				'created'   => $created,
				'updated'   => $updated,
				'skipped'   => $skipped,
				'failed'    => $failed,
				'fonts'     => $this->store->list_names(),
				'fonts_dir' => $this->store->status(),
			]
		);
	}
}
