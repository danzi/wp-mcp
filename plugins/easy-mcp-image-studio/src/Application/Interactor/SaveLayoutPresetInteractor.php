<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Application\Interactor;

use EasyMCP\ImageStudio\Domain\ApiResponse;
use EasyMCP\ImageStudio\Domain\Logger\LoggerInterface;
use EasyMCP\ImageStudio\Domain\Repository\LayoutPresetRepositoryInterface;

final class SaveLayoutPresetInteractor {

	private LayoutPresetRepositoryInterface $repo;
	private LoggerInterface $logger;

	public function __construct( LayoutPresetRepositoryInterface $repo, LoggerInterface $logger ) {
		$this->repo   = $repo;
		$this->logger = $logger;
	}

	/**
	 * @param array<string, mixed> $input
	 * @return array<string, mixed>
	 */
	public function execute( array $input ): array {
		$preset = isset( $input['preset'] ) && is_array( $input['preset'] ) ? $input['preset'] : $input;
		if ( empty( $preset['name'] ) && empty( $preset['id'] ) ) {
			return ApiResponse::fail( 'Preset name or id is required.', 'layout_preset_invalid' );
		}
		$saved = $this->repo->save( $preset );
		$this->logger->info( 'Layout preset saved.', [ 'id' => $saved['id'] ] );
		return ApiResponse::ok(
			[
				'preset'  => $saved,
				'presets' => $this->repo->all(),
				'roles'   => $this->repo->roles(),
			]
		);
	}
}
