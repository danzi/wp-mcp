<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Domain\Layout;

/**
 * Built-in roles that mark captions[] / caption_images[] items for a preset zone.
 */
final class LayoutRoles {

	/**
	 * @return list<array{id:string,label:string,default_type:string}>
	 */
	public static function builtins(): array {
		return [
			[ 'id' => 'title', 'label' => 'Title', 'default_type' => 'text' ],
			[ 'id' => 'subtitle', 'label' => 'Subtitle', 'default_type' => 'text' ],
			[ 'id' => 'time', 'label' => 'Time', 'default_type' => 'text' ],
			[ 'id' => 'cta', 'label' => 'CTA', 'default_type' => 'text' ],
			[ 'id' => 'badge', 'label' => 'Badge', 'default_type' => 'text' ],
			[ 'id' => 'ingredient', 'label' => 'Ingredient (single)', 'default_type' => 'text' ],
			[ 'id' => 'ingredients', 'label' => 'Ingredients (set)', 'default_type' => 'image_set' ],
			[ 'id' => 'hero', 'label' => 'Hero image', 'default_type' => 'image' ],
		];
	}

	/**
	 * @return list<string>
	 */
	public static function ids(): array {
		$out = [];
		foreach ( self::builtins() as $row ) {
			$out[] = $row['id'];
		}
		return $out;
	}

	public static function is_known( string $role ): bool {
		$role = self::normalize( $role );
		return $role !== '' && in_array( $role, self::ids(), true );
	}

	public static function normalize( string $role ): string {
		$role = strtolower( trim( $role ) );
		$role = preg_replace( '/[^a-z0-9_\-]/', '', $role ) ?? '';
		return $role;
	}

	/**
	 * @param list<array{id?:string,label?:string,default_type?:string}> $custom
	 * @return list<array{id:string,label:string,default_type:string}>
	 */
	public static function merge_custom( array $custom ): array {
		$by = [];
		foreach ( self::builtins() as $row ) {
			$by[ $row['id'] ] = $row;
		}
		foreach ( $custom as $row ) {
			if ( ! is_array( $row ) || empty( $row['id'] ) ) {
				continue;
			}
			$id = self::normalize( (string) $row['id'] );
			if ( $id === '' || isset( $by[ $id ] ) ) {
				continue;
			}
			$type = isset( $row['default_type'] ) ? (string) $row['default_type'] : 'text';
			if ( ! in_array( $type, [ 'text', 'image', 'image_set' ], true ) ) {
				$type = 'text';
			}
			$by[ $id ] = [
				'id'           => $id,
				'label'        => isset( $row['label'] ) && (string) $row['label'] !== '' ? (string) $row['label'] : $id,
				'default_type' => $type,
			];
		}
		return array_values( $by );
	}
}
