<?php
declare(strict_types=1);

namespace EasyMCP\Grids\Domain;

final class CellNormalizer {

	/**
	 * @param mixed $raw
	 * @return array{v:string,bg:string,color:string,bold:bool}
	 */
	public static function cell( $raw ): array {
		$base = [
			'v'     => '',
			'bg'    => '',
			'color' => '',
			'bold'  => false,
		];
		if ( ! is_array( $raw ) ) {
			$base['v'] = is_scalar( $raw ) ? (string) $raw : '';
			return $base;
		}
		if ( array_key_exists( 'v', $raw ) ) {
			$base['v'] = is_scalar( $raw['v'] ) ? (string) $raw['v'] : '';
		} elseif ( array_key_exists( 'value', $raw ) ) {
			$base['v'] = is_scalar( $raw['value'] ) ? (string) $raw['value'] : '';
		}
		if ( ! empty( $raw['bg'] ) && is_string( $raw['bg'] ) ) {
			$base['bg'] = self::color( $raw['bg'] );
		}
		if ( ! empty( $raw['color'] ) && is_string( $raw['color'] ) ) {
			$base['color'] = self::color( $raw['color'] );
		}
		$base['bold'] = ! empty( $raw['bold'] );
		return $base;
	}

	/**
	 * @param mixed $raw
	 * @return array<string, array{v:string,bg:string,color:string,bold:bool}>
	 */
	public static function cells( $raw ): array {
		if ( ! is_array( $raw ) ) {
			return [];
		}
		$out = [];
		foreach ( $raw as $key => $cell ) {
			$col = sanitize_key( (string) $key );
			if ( $col === '' ) {
				continue;
			}
			$out[ $col ] = self::cell( $cell );
		}
		return $out;
	}

	/**
	 * @param array<string, array{v:string,bg:string,color:string,bold:bool}> $current
	 * @param mixed                                                          $patch
	 * @return array<string, array{v:string,bg:string,color:string,bold:bool}>
	 */
	public static function merge( array $current, $patch ): array {
		if ( ! is_array( $patch ) ) {
			return $current;
		}
		foreach ( $patch as $key => $cell ) {
			$col = sanitize_key( (string) $key );
			if ( $col === '' ) {
				continue;
			}
			$prev = isset( $current[ $col ] ) ? $current[ $col ] : self::cell( [] );
			if ( ! is_array( $cell ) ) {
				$prev['v']        = is_scalar( $cell ) ? (string) $cell : '';
				$current[ $col ]  = $prev;
				continue;
			}
			if ( array_key_exists( 'v', $cell ) || array_key_exists( 'value', $cell ) ) {
				$src       = array_key_exists( 'v', $cell ) ? $cell['v'] : $cell['value'];
				$prev['v'] = is_scalar( $src ) ? (string) $src : '';
			}
			if ( array_key_exists( 'bg', $cell ) ) {
				$prev['bg'] = self::color( is_string( $cell['bg'] ) ? $cell['bg'] : '' );
			}
			if ( array_key_exists( 'color', $cell ) ) {
				$prev['color'] = self::color( is_string( $cell['color'] ) ? $cell['color'] : '' );
			}
			if ( array_key_exists( 'bold', $cell ) ) {
				$prev['bold'] = (bool) $cell['bold'];
			}
			$current[ $col ] = $prev;
		}
		return $current;
	}

	public static function color( string $value ): string {
		$value = trim( $value );
		if ( $value === '' ) {
			return '';
		}
		if ( preg_match( '/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $value ) ) {
			if ( strlen( $value ) === 4 ) {
				return '#' . $value[1] . $value[1] . $value[2] . $value[2] . $value[3] . $value[3];
			}
			return strtolower( $value );
		}
		if ( preg_match( '/^[0-9a-fA-F]{6}$/', $value ) ) {
			return '#' . strtolower( $value );
		}
		if ( preg_match( '/^[0-9a-fA-F]{8}$/', $value ) ) {
			return '#' . strtolower( substr( $value, 2 ) );
		}
		return '';
	}
}
