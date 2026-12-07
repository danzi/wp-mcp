<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Application\Interactor;

use EasyMCP\ImageStudio\Domain\ApiResponse;
use EasyMCP\ImageStudio\Domain\Repository\SettingsRepositoryInterface;

final class ExportSettingsInteractor {

	private SettingsRepositoryInterface $settings;

	public function __construct( SettingsRepositoryInterface $settings ) {
		$this->settings = $settings;
	}

	/**
	 * @param array<string, mixed> $input
	 * @return array<string, mixed>
	 */
	public function execute( array $input = [] ): array {
		if ( ! current_user_can( 'manage_options' ) ) {
			return ApiResponse::fail( 'You cannot export settings.', 'forbidden' );
		}

		$view = $this->settings->public_view();
		// Never put secrets in export files.
		unset( $view['credentials'], $view['engines'] );

		$include_meta = ! isset( $input['raw'] ) || ! $input['raw'];
		if ( $include_meta ) {
			return ApiResponse::ok(
				[
					'format'         => 'easy-mcp-image-studio-settings',
					'version'        => 1,
					'exported_at'    => gmdate( 'c' ),
					'plugin_version' => defined( 'EMIS_VERSION' ) ? EMIS_VERSION : '',
					'settings'       => $view,
					'note'           => 'API keys are not included. Re-enter credentials on the target site after import.',
				]
			);
		}

		return ApiResponse::ok( [ 'settings' => $view ] );
	}
}
