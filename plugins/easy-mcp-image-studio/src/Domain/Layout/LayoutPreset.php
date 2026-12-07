<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Domain\Layout;

final class LayoutPreset {

	/**
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return [
			'id'                    => '',
			'name'                  => '',
			'kind'                  => 'fixed',
			'aspect'                => '*',
			'is_default_for_aspect' => false,
			'is_global_default'     => false,
			'elements'              => [],
			'meta'                  => [
				'notes'      => '',
				'updated_at' => '',
			],
		];
	}

	/**
	 * @param array<string, mixed> $raw
	 * @return array<string, mixed>
	 */
	public static function sanitize( array $raw ): array {
		$base = self::defaults();
		$id   = isset( $raw['id'] ) ? self::normalize_id( (string) $raw['id'] ) : '';
		if ( $id === '' ) {
			$name = isset( $raw['name'] ) ? (string) $raw['name'] : 'preset';
			$id   = self::normalize_id( $name );
			if ( $id === '' ) {
				$id = 'preset_' . substr( md5( uniqid( (string) mt_rand(), true ) ), 0, 8 );
			}
		}
		$kind = isset( $raw['kind'] ) && (string) $raw['kind'] === 'adaptive' ? 'adaptive' : 'fixed';
		$aspect = isset( $raw['aspect'] ) ? trim( (string) $raw['aspect'] ) : '*';
		if ( $aspect !== '*' && ! preg_match( '/^\d+:\d+$/', $aspect ) ) {
			$aspect = '*';
		}
		$elements = [];
		if ( isset( $raw['elements'] ) && is_array( $raw['elements'] ) ) {
			foreach ( $raw['elements'] as $el ) {
				if ( is_array( $el ) ) {
					$elements[] = LayoutElement::sanitize( $el );
				}
			}
		}
		$meta_in = isset( $raw['meta'] ) && is_array( $raw['meta'] ) ? $raw['meta'] : [];
		$name    = isset( $raw['name'] ) ? sanitize_text_field( (string) $raw['name'] ) : '';
		if ( $name === '' ) {
			$name = $id;
		}
		return [
			'id'                    => $id,
			'name'                  => $name,
			'kind'                  => $kind,
			'aspect'                => $aspect,
			'is_default_for_aspect' => ! empty( $raw['is_default_for_aspect'] ),
			'is_global_default'     => ! empty( $raw['is_global_default'] ),
			'elements'              => $elements,
			'meta'                  => [
				'notes'      => isset( $meta_in['notes'] ) ? sanitize_textarea_field( (string) $meta_in['notes'] ) : '',
				'updated_at' => gmdate( 'c' ),
			],
		];
	}

	public static function normalize_id( string $id ): string {
		$id = strtolower( trim( $id ) );
		$id = preg_replace( '/[^a-z0-9_\-]+/', '-', $id ) ?? '';
		$id = trim( $id, '-' );
		return $id;
	}

	/**
	 * Compact view for MCP catalog (no full style dump required).
	 *
	 * @param array<string, mixed> $preset
	 * @return array<string, mixed>
	 */
	public static function catalog_row( array $preset ): array {
		$els = [];
		if ( isset( $preset['elements'] ) && is_array( $preset['elements'] ) ) {
			foreach ( $preset['elements'] as $el ) {
				if ( ! is_array( $el ) ) {
					continue;
				}
				$row = [
					'role' => isset( $el['role'] ) ? (string) $el['role'] : '',
					'type' => isset( $el['type'] ) ? (string) $el['type'] : 'text',
				];
				if ( isset( $el['max_chars'] ) ) {
					$row['max_chars'] = (int) $el['max_chars'];
				}
				if ( isset( $el['max_lines'] ) ) {
					$row['max_lines'] = (int) $el['max_lines'];
				}
				if ( isset( $el['max_items'] ) ) {
					$row['max_items'] = (int) $el['max_items'];
				}
				if ( isset( $el['label'] ) && (string) $el['label'] !== '' ) {
					$row['hint'] = (string) $el['label'];
				}
				$els[] = $row;
			}
		}
		return [
			'id'                    => (string) ( $preset['id'] ?? '' ),
			'name'                  => (string) ( $preset['name'] ?? '' ),
			'kind'                  => (string) ( $preset['kind'] ?? 'fixed' ),
			'aspect'                => (string) ( $preset['aspect'] ?? '*' ),
			'is_default_for_aspect' => ! empty( $preset['is_default_for_aspect'] ),
			'is_global_default'     => ! empty( $preset['is_global_default'] ),
			'elements'              => $els,
		];
	}
}
