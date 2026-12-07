<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Domain\Pipeline;

final class ChannelConfig {

	/**
	 * @return list<string>
	 */
	public static function channels(): array {
		return [ 'pick', 'generate', 'library' ];
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function strength_defaults(): array {
		return [
			'unify_crop'        => true,
			'unify_rotate'      => true,
			'unify_resize'      => true,
			'unify_color'       => true,
			'unify_grain'       => true,
			'unify_highlights'  => true,
			'crop_min'          => 2.0,
			'crop_max'          => 4.0,
			'rotate_min'        => 0.3,
			'rotate_max'        => 0.8,
			'resize_min'        => 1480,
			'resize_max'        => 1680,
			'jpeg_min'          => 86,
			'jpeg_max'          => 91,
			'grain_min'         => 1.0,
			'grain_max'         => 2.5,
			'color_amount'      => 6,
			'highlights_amount' => 5,
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function channel_defaults( string $channel = '' ): array {
		$rename = $channel === 'pick' || $channel === 'generate';
		return array_merge(
			[
				'strip_meta'       => true,
				'unify'            => true,
				'rename_file'      => $rename,
				'create_new_file'  => false,
			],
			CaptionConfig::defaults(),
			ImageOverlayConfig::defaults(),
			self::strength_defaults(),
			self::layout_defaults()
		);
	}

	/**
	 * Smart Layout channel flags (Part 1). Apply engine lands in Part 3.
	 *
	 * @return array<string, mixed>
	 */
	public static function layout_defaults(): array {
		return [
			'layout_enabled' => false,
			'layout_preset'  => '',
			'layout_resolve' => 'aspect_default',
		];
	}
}
