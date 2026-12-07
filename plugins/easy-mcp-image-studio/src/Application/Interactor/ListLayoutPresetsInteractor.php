<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Application\Interactor;

use EasyMCP\ImageStudio\Domain\ApiResponse;
use EasyMCP\ImageStudio\Domain\Layout\LayoutPreset;
use EasyMCP\ImageStudio\Domain\Repository\LayoutPresetRepositoryInterface;

final class ListLayoutPresetsInteractor {

	private LayoutPresetRepositoryInterface $repo;

	public function __construct( LayoutPresetRepositoryInterface $repo ) {
		$this->repo = $repo;
	}

	/**
	 * @param array<string, mixed> $input
	 * @return array<string, mixed>
	 */
	public function execute( array $input = [] ): array {
		$id = isset( $input['id'] ) ? trim( (string) $input['id'] ) : '';
		if ( $id !== '' ) {
			$one = $this->repo->get( $id );
			if ( $one === null ) {
				return ApiResponse::fail( 'Preset not found.', 'layout_preset_missing' );
			}
			return ApiResponse::ok(
				[
					'preset'  => $one,
					'roles'   => $this->repo->roles(),
				]
			);
		}
		$all = $this->repo->all();
		$catalog = [];
		foreach ( $all as $p ) {
			$catalog[] = LayoutPreset::catalog_row( $p );
		}
		return ApiResponse::ok(
			[
				'presets'         => $all,
				'presets_catalog' => $catalog,
				'roles'           => $this->repo->roles(),
			]
		);
	}
}
