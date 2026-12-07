<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Application\Interactor;

use EasyMCP\ImageStudio\Domain\ApiResponse;
use EasyMCP\ImageStudio\Domain\Catalog\ServiceCatalog;
use EasyMCP\ImageStudio\Domain\Layout\LayoutPreset;
use EasyMCP\ImageStudio\Domain\Logger\LoggerInterface;
use EasyMCP\ImageStudio\Domain\Repository\HistoryRepositoryInterface;
use EasyMCP\ImageStudio\Domain\Repository\LayoutPresetRepositoryInterface;
use EasyMCP\ImageStudio\Domain\Repository\SettingsRepositoryInterface;
use EasyMCP\ImageStudio\Infrastructure\Image\CaptionFontStore;
use EasyMCP\ImageStudio\Infrastructure\Image\FontResolver;

final class GetCatalogInteractor {

	private ServiceCatalog $catalog;
	private SettingsRepositoryInterface $settings;
	private HistoryRepositoryInterface $history;
	private CaptionFontStore $fonts;
	private LayoutPresetRepositoryInterface $layouts;
	private LoggerInterface $logger;

	public function __construct(
		ServiceCatalog $catalog,
		SettingsRepositoryInterface $settings,
		HistoryRepositoryInterface $history,
		CaptionFontStore $fonts,
		LayoutPresetRepositoryInterface $layouts,
		LoggerInterface $logger
	) {
		$this->catalog  = $catalog;
		$this->settings = $settings;
		$this->history  = $history;
		$this->fonts    = $fonts;
		$this->layouts  = $layouts;
		$this->logger   = $logger;
	}

	/**
	 * @return array<string, mixed>
	 */
	public function execute(): array {
		$this->logger->debug( 'Catalog requested.' );
		$last    = $this->history->last();
		$presets = $this->layouts->all();
		$catalog_rows = [];
		foreach ( $presets as $p ) {
			$catalog_rows[] = LayoutPreset::catalog_row( $p );
		}
		return ApiResponse::ok(
			array_merge(
				$this->catalog->all(),
				[
					'settings'      => $this->settings->public_view(),
					'last'          => $last,
					'fonts'         => $this->fonts->list_names(),
					'fonts_dir'     => $this->fonts->status(),
					'font_builtins' => FontResolver::available_builtins(),
					'layouts'       => [
						'resolve_order' => 'explicit > channel_fixed > aspect_default > aspect_first > global',
						'roles'         => $this->layouts->roles(),
						'presets'       => $catalog_rows,
						'note'          => 'Mark captions[] / caption_images[] items with role. layout_preset selects the preset; geometry/font for role items come from the preset (apply in Part 3).',
					],
				]
			)
		);
	}
}
