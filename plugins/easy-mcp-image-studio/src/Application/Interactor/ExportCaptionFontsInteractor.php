<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Application\Interactor;

use EasyMCP\ImageStudio\Domain\ApiResponse;
use EasyMCP\ImageStudio\Domain\Exception\StudioException;
use EasyMCP\ImageStudio\Infrastructure\Image\CaptionFontStore;

final class ExportCaptionFontsInteractor {

	private CaptionFontStore $store;

	public function __construct( CaptionFontStore $store ) {
		$this->store = $store;
	}

	/**
	 * @param array<string, mixed> $input
	 * @return array<string, mixed>
	 */
	public function execute( array $input = [] ): array {
		if ( ! current_user_can( 'manage_options' ) ) {
			return ApiResponse::fail( 'You cannot export caption fonts.', 'forbidden' );
		}

		$want = [];
		if ( isset( $input['filenames'] ) && is_array( $input['filenames'] ) ) {
			foreach ( $input['filenames'] as $n ) {
				$n = is_scalar( $n ) ? (string) $n : '';
				if ( $n !== '' ) {
					$want[] = $n;
				}
			}
		}

		$names = $want !== [] ? $want : $this->store->list_names();
		$files = [];
		$errors = [];
		foreach ( $names as $name ) {
			try {
				$bytes = $this->store->read_bytes( (string) $name );
				$files[] = [
					'filename' => (string) $name,
					'size'     => strlen( $bytes ),
					'encoding' => 'base64',
					'data'     => base64_encode( $bytes ),
				];
			} catch ( StudioException $e ) {
				$errors[] = [ 'filename' => (string) $name, 'error' => $e->getMessage() ];
			}
		}

		if ( $files === [] && $errors !== [] ) {
			return ApiResponse::fail( 'Could not read any fonts.', 'font_export_empty' );
		}

		return ApiResponse::ok(
			[
				'format'         => 'easy-mcp-image-studio-fonts',
				'version'        => 1,
				'exported_at'    => gmdate( 'c' ),
				'plugin_version' => defined( 'EMIS_VERSION' ) ? EMIS_VERSION : '',
				'fonts'          => $files,
				'errors'         => $errors,
				'count'          => count( $files ),
				'note'           => 'TTF/OTF only. Import on the target site under Settings → Caption fonts.',
			]
		);
	}
}
