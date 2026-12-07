<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Domain\Layout;

/**
 * Shared MCP/REST ability property fragments for Smart Layout.
 */
final class LayoutAbility {

	/**
	 * @return array<string, mixed>
	 */
	public static function request_properties(): array {
		return [
			'layout_preset'  => [
				'type'        => 'string',
				'description' => 'Smart Layout preset id from catalog.layouts.presets. Overrides channel Auto/fixed. Empty + layout_enabled in settings = resolve by aspect.',
			],
			'layout_enabled' => [
				'type'        => 'boolean',
				'description' => 'Force layout on/off for this request (overrides channel setting).',
			],
			'layout_aspect'  => [
				'type'        => 'string',
				'description' => 'Optional aspect hint for resolve (e.g. 1:1). Default from size or image dimensions.',
			],
		];
	}
}
