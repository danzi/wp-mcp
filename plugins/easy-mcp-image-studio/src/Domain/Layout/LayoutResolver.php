<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Domain\Layout;

/**
 * Pick which preset applies for a channel request + target aspect.
 */
final class LayoutResolver {

	/**
	 * @param list<array<string, mixed>> $presets
	 * @return array<string, mixed>|null
	 */
	public static function resolve(
		array $presets,
		string $aspect,
		bool $layout_enabled,
		string $channel_preset_id,
		string $request_preset_id,
		string $resolve_mode = 'aspect_default'
	): ?array {
		$by_id = [];
		foreach ( $presets as $p ) {
			if ( ! is_array( $p ) || empty( $p['id'] ) ) {
				continue;
			}
			$by_id[ (string) $p['id'] ] = $p;
		}
		if ( $request_preset_id !== '' && isset( $by_id[ $request_preset_id ] ) ) {
			return $by_id[ $request_preset_id ];
		}
		if ( ! $layout_enabled ) {
			return null;
		}
		if ( $channel_preset_id !== '' && isset( $by_id[ $channel_preset_id ] ) ) {
			return $by_id[ $channel_preset_id ];
		}
		$aspect = self::normalize_aspect( $aspect );
		$for_aspect = [];
		foreach ( $presets as $p ) {
			if ( ! is_array( $p ) ) {
				continue;
			}
			$pa = isset( $p['aspect'] ) ? (string) $p['aspect'] : '*';
			if ( $pa === $aspect ) {
				$for_aspect[] = $p;
			}
		}
		foreach ( $for_aspect as $p ) {
			if ( ! empty( $p['is_default_for_aspect'] ) ) {
				return $p;
			}
		}
		if ( $for_aspect !== [] ) {
			usort(
				$for_aspect,
				static function ( $a, $b ) {
					return strcmp( (string) ( $a['id'] ?? '' ), (string) ( $b['id'] ?? '' ) );
				}
			);
			// resolve_mode first | aspect_default (already tried default)
			return $for_aspect[0];
		}
		foreach ( $presets as $p ) {
			if ( is_array( $p ) && ! empty( $p['is_global_default'] ) ) {
				return $p;
			}
		}
		foreach ( $presets as $p ) {
			if ( is_array( $p ) && isset( $p['aspect'] ) && (string) $p['aspect'] === '*' ) {
				return $p;
			}
		}
		return null;
	}

	public static function normalize_aspect( string $aspect ): string {
		$aspect = trim( $aspect );
		if ( $aspect === '*' || preg_match( '/^\d+:\d+$/', $aspect ) ) {
			return $aspect === '' ? '*' : $aspect;
		}
		// From size ids like 1024x1024 or 16:9@1k
		if ( preg_match( '/^(\d+):(\d+)/', $aspect, $m ) ) {
			return $m[1] . ':' . $m[2];
		}
		if ( preg_match( '/^(\d+)x(\d+)$/i', $aspect, $m ) ) {
			$w = (int) $m[1];
			$h = (int) $m[2];
			if ( $w > 0 && $h > 0 ) {
				$g = self::gcd( $w, $h );
				return ( $w / $g ) . ':' . ( $h / $g );
			}
		}
		return '1:1';
	}

	private static function gcd( int $a, int $b ): int {
		$a = abs( $a );
		$b = abs( $b );
		while ( $b !== 0 ) {
			$t = $b;
			$b = $a % $b;
			$a = $t;
		}
		return $a > 0 ? $a : 1;
	}
}
