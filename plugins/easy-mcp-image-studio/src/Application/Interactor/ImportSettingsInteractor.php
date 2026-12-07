<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Application\Interactor;

use EasyMCP\ImageStudio\Domain\ApiResponse;
use EasyMCP\ImageStudio\Domain\Logger\LoggerInterface;
use EasyMCP\ImageStudio\Domain\Repository\SettingsRepositoryInterface;

final class ImportSettingsInteractor {

	private SettingsRepositoryInterface $settings;
	private LoggerInterface $logger;

	public function __construct( SettingsRepositoryInterface $settings, LoggerInterface $logger ) {
		$this->settings = $settings;
		$this->logger   = $logger;
	}

	/**
	 * Import settings from an export envelope or flat settings object.
	 *
	 * Credentials are NEVER imported by default. Pass include_credentials:true
	 * and real non-masked values only if you intentionally transfer secrets.
	 *
	 * @param array<string, mixed> $input
	 * @return array<string, mixed>
	 */
	public function execute( array $input ): array {
		if ( ! current_user_can( 'manage_options' ) ) {
			return ApiResponse::fail( 'You cannot import settings.', 'forbidden' );
		}

		$payload = $input;
		if ( isset( $input['settings'] ) && is_array( $input['settings'] ) ) {
			$payload = $input['settings'];
		} elseif ( isset( $input['data'] ) && is_array( $input['data'] ) ) {
			$payload = $input['data'];
		}

		// Envelope from export may nest again
		if ( isset( $payload['settings'] ) && is_array( $payload['settings'] ) && ! isset( $payload['pipelines'] ) ) {
			$payload = $payload['settings'];
		}

		if ( ! is_array( $payload ) || $payload === [] ) {
			return ApiResponse::fail( 'No settings found in import payload.', 'settings_import_empty' );
		}

		$include_creds = ! empty( $input['include_credentials'] );
		$save_input    = $this->filter_for_save( $payload, $include_creds );

		if ( $save_input === [] ) {
			return ApiResponse::fail( 'Import payload had no applicable settings keys.', 'settings_import_invalid' );
		}

		$this->settings->save( $save_input );
		$this->logger->info(
			'Settings imported.',
			[
				'keys'               => array_keys( $save_input ),
				'include_credentials'=> $include_creds,
			]
		);

		$view = $this->settings->public_view();
		return ApiResponse::ok(
			[
				'message'  => 'Settings imported' . ( $include_creds ? ' (including credentials where provided).' : ' (credentials left unchanged).' ),
				'settings' => $view,
			]
		);
	}

	/**
	 * @param array<string, mixed> $payload
	 * @return array<string, mixed>
	 */
	private function filter_for_save( array $payload, bool $include_creds ): array {
		$allowed = [
			'pick_service',
			'pick_per_page',
			'pick_orientation',
			'generate_provider',
			'generate_model',
			'generate_size',
			'generate_aspect',
			'generate_pixels',
			'save_to_media',
			'pick_strip_meta',
			'pick_unify',
			'generate_strip_meta',
			'generate_unify',
			'library_strip_meta',
			'library_unify',
			'pick_rename_file',
			'generate_rename_file',
			'library_rename_file',
			'pick_create_new_file',
			'generate_create_new_file',
			'library_create_new_file',
			'pick_caption',
			'generate_caption',
			'library_caption',
			'pipelines',
			'history_limit',
			'debug',
			'strip_meta',
			'unify',
			'unify_crop',
			'unify_rotate',
			'unify_resize',
			'unify_color',
			'unify_grain',
			'unify_highlights',
			'crop_min',
			'crop_max',
			'rotate_min',
			'rotate_max',
			'resize_min',
			'resize_max',
			'jpeg_min',
			'jpeg_max',
			'grain_min',
			'grain_max',
			'color_amount',
			'highlights_amount',
		];

		$out = [];
		foreach ( $allowed as $key ) {
			if ( array_key_exists( $key, $payload ) ) {
				$out[ $key ] = $payload[ $key ];
			}
		}

		if ( $include_creds && isset( $payload['credentials'] ) && is_array( $payload['credentials'] ) ) {
			$creds = [];
			foreach ( $payload['credentials'] as $service => $fields ) {
				if ( ! is_array( $fields ) ) {
					continue;
				}
				$svc = sanitize_key( (string) $service );
				if ( $svc === '' ) {
					continue;
				}
				$row = [];
				foreach ( $fields as $field => $value ) {
					if ( ! is_scalar( $value ) ) {
						continue;
					}
					$raw = trim( (string) $value );
					// Skip empty / masked export placeholders.
					if ( $raw === '' || $raw === '********' || strpos( $raw, '***' ) === 0 ) {
						continue;
					}
					$fname = sanitize_key( (string) $field );
					if ( $fname === '' ) {
						continue;
					}
					$row[ $fname ] = $raw;
				}
				if ( $row !== [] ) {
					$creds[ $svc ] = $row;
				}
			}
			if ( $creds !== [] ) {
				$out['credentials'] = $creds;
			}
		}

		return $out;
	}
}
