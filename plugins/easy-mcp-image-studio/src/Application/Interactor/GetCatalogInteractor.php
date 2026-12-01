<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Application\Interactor;

use EasyMCP\ImageStudio\Domain\ApiResponse;
use EasyMCP\ImageStudio\Domain\Catalog\ServiceCatalog;
use EasyMCP\ImageStudio\Domain\Logger\LoggerInterface;
use EasyMCP\ImageStudio\Domain\Repository\HistoryRepositoryInterface;
use EasyMCP\ImageStudio\Domain\Repository\SettingsRepositoryInterface;
use EasyMCP\ImageStudio\Infrastructure\Image\CaptionFontStore;

final class GetCatalogInteractor {

	private ServiceCatalog $catalog;
	private SettingsRepositoryInterface $settings;
	private HistoryRepositoryInterface $history;
	private CaptionFontStore $fonts;
	private LoggerInterface $logger;

	public function __construct(
		ServiceCatalog $catalog,
		SettingsRepositoryInterface $settings,
		HistoryRepositoryInterface $history,
		CaptionFontStore $fonts,
		LoggerInterface $logger
	) {
		$this->catalog  = $catalog;
		$this->settings = $settings;
		$this->history  = $history;
		$this->fonts    = $fonts;
		$this->logger   = $logger;
	}

	/**
	 * @return array<string, mixed>
	 */
	public function execute(): array {
		$this->logger->debug( 'Catalog requested.' );
		$last = $this->history->last();
		return ApiResponse::ok(
			array_merge(
				$this->catalog->all(),
				[
					'settings' => $this->settings->public_view(),
					'last'     => $last,
					'fonts'     => $this->fonts->list_names(),
					'fonts_dir' => $this->fonts->status(),
				]
			)
		);
	}
}
