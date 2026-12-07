<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Application\Interactor;

use EasyMCP\ImageStudio\Domain\ApiResponse;
use EasyMCP\ImageStudio\Domain\Logger\LoggerInterface;
use EasyMCP\ImageStudio\Domain\Repository\LayoutPresetRepositoryInterface;

final class DeleteLayoutPresetInteractor {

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
		$id = isset( $input['id'] ) ? trim( (string) $input['id'] ) : '';
		if ( $id === '' ) {
			return ApiResponse::fail( 'Preset id is required.', 'layout_preset_id_missing' );
		}
		$ok = $this->repo->delete( $id );
		if ( ! $ok ) {
			return ApiResponse::fail( 'Preset not found.', 'layout_preset_missing' );
		}
		$this->logger->info( 'Layout preset deleted.', [ 'id' => $id ] );
		return ApiResponse::ok(
			[
				'deleted' => $id,
				'presets' => $this->repo->all(),
				'roles'   => $this->repo->roles(),
			]
		);
	}
}
