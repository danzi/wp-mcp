<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Infrastructure\Repository;

use EasyMCP\ImageStudio\Domain\Layout\LayoutPreset;
use EasyMCP\ImageStudio\Domain\Layout\LayoutRoles;
use EasyMCP\ImageStudio\Domain\Repository\LayoutPresetRepositoryInterface;

final class WpLayoutPresetRepository implements LayoutPresetRepositoryInterface {

	private const OPTION_PRESETS = 'emis_layout_presets';
	private const OPTION_ROLES   = 'emis_layout_roles';

	/**
	 * @return list<array<string, mixed>>
	 */
	public function all(): array {
		$raw = get_option( self::OPTION_PRESETS, [] );
		if ( ! is_array( $raw ) ) {
			return [];
		}
		$out = [];
		foreach ( $raw as $row ) {
			if ( is_array( $row ) && ! empty( $row['id'] ) ) {
				$out[] = $row;
			}
		}
		return $out;
	}

	public function get( string $id ): ?array {
		$id = LayoutPreset::normalize_id( $id );
		foreach ( $this->all() as $p ) {
			if ( (string) $p['id'] === $id ) {
				return $p;
			}
		}
		return null;
	}

	/**
	 * @param array<string, mixed> $preset
	 * @return array<string, mixed>
	 */
	public function save( array $preset ): array {
		$clean = LayoutPreset::sanitize( $preset );
		$list  = $this->all();
		$found = false;
		foreach ( $list as $i => $p ) {
			if ( (string) $p['id'] === $clean['id'] ) {
				$list[ $i ] = $clean;
				$found       = true;
				break;
			}
		}
		if ( ! $found ) {
			$list[] = $clean;
		}
		// Enforce single global default / single default per aspect.
		$list = $this->normalize_defaults( $list, $clean );
		update_option( self::OPTION_PRESETS, $list, false );
		return $clean;
	}

	public function delete( string $id ): bool {
		$id   = LayoutPreset::normalize_id( $id );
		$list = $this->all();
		$next = [];
		$ok   = false;
		foreach ( $list as $p ) {
			if ( (string) $p['id'] === $id ) {
				$ok = true;
				continue;
			}
			$next[] = $p;
		}
		if ( $ok ) {
			update_option( self::OPTION_PRESETS, $next, false );
		}
		return $ok;
	}

	/**
	 * @param list<array<string, mixed>> $presets
	 * @return list<array<string, mixed>>
	 */
	public function replace_all( array $presets ): array {
		$clean = [];
		$seen  = [];
		foreach ( $presets as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$one = LayoutPreset::sanitize( $row );
			$id  = (string) $one['id'];
			if ( $id === '' || isset( $seen[ $id ] ) ) {
				continue;
			}
			$seen[ $id ] = true;
			$clean[]     = $one;
		}
		// Re-apply default uniqueness across the full set.
		$global = false;
		$aspect_defaults = [];
		foreach ( $clean as $i => $p ) {
			if ( ! empty( $p['is_global_default'] ) ) {
				if ( $global ) {
					$clean[ $i ]['is_global_default'] = false;
				} else {
					$global = true;
				}
			}
			$aspect = (string) ( $p['aspect'] ?? '*' );
			if ( ! empty( $p['is_default_for_aspect'] ) ) {
				if ( isset( $aspect_defaults[ $aspect ] ) ) {
					$clean[ $i ]['is_default_for_aspect'] = false;
				} else {
					$aspect_defaults[ $aspect ] = true;
				}
			}
		}
		update_option( self::OPTION_PRESETS, $clean, false );
		return $clean;
	}

	/**
	 * @return list<array{id:string,label:string,default_type:string}>
	 */
	public function roles(): array {
		$custom = get_option( self::OPTION_ROLES, [] );
		if ( ! is_array( $custom ) ) {
			$custom = [];
		}
		return LayoutRoles::merge_custom( $custom );
	}

	/**
	 * @param list<array{id?:string,label?:string,default_type?:string}> $custom
	 * @return list<array{id:string,label:string,default_type:string}>
	 */
	public function save_custom_roles( array $custom ): array {
		$clean = [];
		$seen  = array_flip( LayoutRoles::ids() );
		foreach ( $custom as $row ) {
			if ( ! is_array( $row ) || empty( $row['id'] ) ) {
				continue;
			}
			$id = LayoutRoles::normalize( (string) $row['id'] );
			if ( $id === '' || isset( $seen[ $id ] ) ) {
				continue;
			}
			$seen[ $id ] = true;
			$type        = isset( $row['default_type'] ) ? (string) $row['default_type'] : 'text';
			if ( ! in_array( $type, [ 'text', 'image', 'image_set' ], true ) ) {
				$type = 'text';
			}
			$clean[] = [
				'id'           => $id,
				'label'        => isset( $row['label'] ) ? sanitize_text_field( (string) $row['label'] ) : $id,
				'default_type' => $type,
			];
		}
		update_option( self::OPTION_ROLES, $clean, false );
		return LayoutRoles::merge_custom( $clean );
	}

	/**
	 * @param list<array<string, mixed>> $list
	 * @param array<string, mixed>       $just_saved
	 * @return list<array<string, mixed>>
	 */
	private function normalize_defaults( array $list, array $just_saved ): array {
		$id = (string) $just_saved['id'];
		foreach ( $list as $i => $p ) {
			if ( (string) $p['id'] === $id ) {
				continue;
			}
			if ( ! empty( $just_saved['is_global_default'] ) && ! empty( $p['is_global_default'] ) ) {
				$list[ $i ]['is_global_default'] = false;
			}
			if (
				! empty( $just_saved['is_default_for_aspect'] )
				&& isset( $p['aspect'], $just_saved['aspect'] )
				&& (string) $p['aspect'] === (string) $just_saved['aspect']
				&& ! empty( $p['is_default_for_aspect'] )
			) {
				$list[ $i ]['is_default_for_aspect'] = false;
			}
		}
		return $list;
	}
}
