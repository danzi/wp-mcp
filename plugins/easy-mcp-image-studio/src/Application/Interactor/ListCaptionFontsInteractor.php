<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Application\Interactor;

use EasyMCP\ImageStudio\Domain\ApiResponse;
use EasyMCP\ImageStudio\Infrastructure\Image\CaptionFontStore;

final class ListCaptionFontsInteractor {

	private CaptionFontStore $store;

	public function __construct( CaptionFontStore $store ) {
		$this->store = $store;
	}

	/**
	 * @return array<string, mixed>
	 */
	public function execute(): array {
		return ApiResponse::ok(
			[
				'fonts'     => $this->store->list_names(),
				'fonts_dir' => $this->store->status(),
			]
		);
	}
}
