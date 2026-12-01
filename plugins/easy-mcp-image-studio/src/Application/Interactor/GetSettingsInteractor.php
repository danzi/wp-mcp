<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Application\Interactor;

use EasyMCP\ImageStudio\Domain\ApiResponse;
use EasyMCP\ImageStudio\Domain\Repository\SettingsRepositoryInterface;

final class GetSettingsInteractor {

	private SettingsRepositoryInterface $settings;

	public function __construct( SettingsRepositoryInterface $settings ) {
		$this->settings = $settings;
	}

	/**
	 * @return array<string, mixed>
	 */
	public function execute(): array {
		return ApiResponse::ok( [ 'settings' => $this->settings->public_view() ] );
	}
}
