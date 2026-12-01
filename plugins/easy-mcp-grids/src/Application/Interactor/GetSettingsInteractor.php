<?php
declare(strict_types=1);

namespace EasyMCP\Grids\Application\Interactor;

use EasyMCP\Grids\Domain\ApiResponse;
use EasyMCP\Grids\Domain\Logger\LoggerInterface;

final class GetSettingsInteractor {

	private LoggerInterface $logger;

	public function __construct( LoggerInterface $logger ) {
		$this->logger = $logger;
	}

	/**
	 * @return array<string, mixed>
	 */
	public function execute(): array {
		return ApiResponse::ok(
			[
				'settings' => [
					'debug' => $this->logger->is_debug_enabled(),
				],
			]
		);
	}
}
