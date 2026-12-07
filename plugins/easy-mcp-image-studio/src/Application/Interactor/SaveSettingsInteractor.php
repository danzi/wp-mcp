<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Application\Interactor;

use EasyMCP\ImageStudio\Domain\ApiResponse;
use EasyMCP\ImageStudio\Domain\Exception\StudioException;
use EasyMCP\ImageStudio\Domain\Logger\LoggerInterface;
use EasyMCP\ImageStudio\Domain\Repository\SettingsRepositoryInterface;

final class SaveSettingsInteractor {

	private SettingsRepositoryInterface $settings;
	private LoggerInterface $logger;

	public function __construct( SettingsRepositoryInterface $settings, LoggerInterface $logger ) {
		$this->settings = $settings;
		$this->logger   = $logger;
	}

	/**
	 * @param array<string, mixed> $input
	 * @return array<string, mixed>
	 */
	public function execute( array $input ): array {
		try {
			if ( ! current_user_can( 'upload_files' ) ) {
				throw new StudioException( 'You cannot change Image Studio settings.', 'forbidden' );
			}
			if ( ! current_user_can( 'manage_options' ) ) {
				// Editors with upload_files may change pipeline flags (including create_new_file)
				// and channel pipelines; credentials / debug stay admin-only.
				$allow = [
					'pick_service'            => true,
					'pick_per_page'           => true,
					'pick_orientation'        => true,
					'generate_provider'       => true,
					'generate_model'          => true,
					'generate_size'           => true,
					'generate_aspect'         => true,
					'generate_pixels'         => true,
					'save_to_media'           => true,
					'pick_strip_meta'         => true,
					'pick_unify'              => true,
					'generate_strip_meta'     => true,
					'generate_unify'          => true,
					'library_strip_meta'      => true,
					'library_unify'           => true,
					'pick_rename_file'        => true,
					'generate_rename_file'    => true,
					'library_rename_file'     => true,
					'pick_create_new_file'    => true,
					'generate_create_new_file'=> true,
					'library_create_new_file' => true,
					'pick_caption'            => true,
					'generate_caption'        => true,
					'library_caption'         => true,
					'pipelines'               => true,
					'history_limit'           => true,
				];
				$filtered = [];
				foreach ( $input as $key => $value ) {
					if ( ! empty( $allow[ $key ] ) ) {
						$filtered[ $key ] = $value;
					}
				}
				$input = $filtered;
			}
			$this->settings->save( $input );
			$this->logger->info( 'Settings saved.' );
			return ApiResponse::ok(
				[
					'settings' => $this->settings->public_view(),
					'message'  => 'Settings saved.',
				]
			);
		} catch ( StudioException $e ) {
			return ApiResponse::fail( $e->getMessage(), $e->error_code() );
		} catch ( \Throwable $e ) {
			$this->logger->error( $e->getMessage() );
			return ApiResponse::fail( $e->getMessage(), 'settings_failed' );
		}
	}
}
