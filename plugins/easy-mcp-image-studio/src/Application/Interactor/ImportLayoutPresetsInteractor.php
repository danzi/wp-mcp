<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Application\Interactor;

use EasyMCP\ImageStudio\Domain\ApiResponse;
use EasyMCP\ImageStudio\Domain\Layout\LayoutPreset;
use EasyMCP\ImageStudio\Domain\Logger\LoggerInterface;
use EasyMCP\ImageStudio\Domain\Repository\LayoutPresetRepositoryInterface;

final class ImportLayoutPresetsInteractor {

	private LayoutPresetRepositoryInterface $repo;
	private LoggerInterface $logger;

	public function __construct( LayoutPresetRepositoryInterface $repo, LoggerInterface $logger ) {
		$this->repo   = $repo;
		$this->logger = $logger;
	}

	/**
	 * Import layout presets from a JSON payload.
	 *
	 * Body:
	 * - presets: array of preset objects (or single preset under "preset")
	 * - mode: "merge" (default) overwrite same ids, keep others
	 *         "replace" wipe all then import
	 *         "skip" merge but do not overwrite existing ids
	 *
	 * Also accepts a full export envelope: { format, presets: [...] }.
	 *
	 * @param array<string, mixed> $input
	 * @return array<string, mixed>
	 */
	public function execute( array $input ): array {
		if ( ! current_user_can( 'manage_options' ) ) {
			return ApiResponse::fail( 'You cannot import layout presets.', 'forbidden' );
		}

		$mode = isset( $input['mode'] ) ? sanitize_key( (string) $input['mode'] ) : 'merge';
		if ( ! in_array( $mode, [ 'merge', 'replace', 'skip' ], true ) ) {
			$mode = 'merge';
		}

		$raw_list = [];
		if ( isset( $input['presets'] ) && is_array( $input['presets'] ) ) {
			$raw_list = $input['presets'];
		} elseif ( isset( $input['preset'] ) && is_array( $input['preset'] ) ) {
			$raw_list = [ $input['preset'] ];
		} elseif ( isset( $input['data'] ) && is_array( $input['data'] ) ) {
			// Nested export under data
			if ( isset( $input['data']['presets'] ) && is_array( $input['data']['presets'] ) ) {
				$raw_list = $input['data']['presets'];
			}
		}

		if ( $raw_list === [] ) {
			return ApiResponse::fail( 'No presets found in import payload.', 'layout_import_empty' );
		}

		$incoming = [];
		foreach ( $raw_list as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$incoming[] = LayoutPreset::sanitize( $row );
		}
		if ( $incoming === [] ) {
			return ApiResponse::fail( 'Import payload had no valid presets.', 'layout_import_invalid' );
		}

		$created = 0;
		$updated = 0;
		$skipped = 0;

		if ( $mode === 'replace' ) {
			$saved = $this->repo->replace_all( $incoming );
			$created = count( $saved );
			$this->logger->info(
				'Layout presets replaced via import.',
				[ 'count' => $created ]
			);
			return ApiResponse::ok(
				[
					'message'  => sprintf( 'Replaced library with %d preset(s).', $created ),
					'mode'     => $mode,
					'created'  => $created,
					'updated'  => 0,
					'skipped'  => 0,
					'presets'  => $this->repo->all(),
					'roles'    => $this->repo->roles(),
				]
			);
		}

		$existing_ids = [];
		foreach ( $this->repo->all() as $p ) {
			$existing_ids[ (string) $p['id'] ] = true;
		}

		foreach ( $incoming as $preset ) {
			$id = (string) $preset['id'];
			$exists = isset( $existing_ids[ $id ] );
			if ( $exists && $mode === 'skip' ) {
				$skipped++;
				continue;
			}
			$this->repo->save( $preset );
			if ( $exists ) {
				$updated++;
			} else {
				$created++;
				$existing_ids[ $id ] = true;
			}
		}

		$this->logger->info(
			'Layout presets imported.',
			[ 'mode' => $mode, 'created' => $created, 'updated' => $updated, 'skipped' => $skipped ]
		);

		return ApiResponse::ok(
			[
				'message' => sprintf(
					'Import done (%s): %d created, %d updated, %d skipped.',
					$mode,
					$created,
					$updated,
					$skipped
				),
				'mode'    => $mode,
				'created' => $created,
				'updated' => $updated,
				'skipped' => $skipped,
				'presets' => $this->repo->all(),
				'roles'   => $this->repo->roles(),
			]
		);
	}
}
