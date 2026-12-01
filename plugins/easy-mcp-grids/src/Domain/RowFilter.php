<?php
declare(strict_types=1);

namespace EasyMCP\Grids\Domain;

final class RowFilter {

	/** @return string[] */
	public static function ops(): array {
		return [ 'contains', 'equals', 'not_equals', 'empty', 'not_empty' ];
	}

	public static function normalize_op( string $op ): string {
		$op = strtolower( trim( $op ) );
		return in_array( $op, self::ops(), true ) ? $op : 'contains';
	}

	/**
	 * @param array<string, mixed> $row
	 * @param string[]             $keys
	 */
	public static function match( array $row, array $keys, string $op, string $value ): bool {
		$op     = self::normalize_op( $op );
		$needle = strtolower( trim( $value ) );
		$vals   = [];
		$cells  = isset( $row['cells'] ) && is_array( $row['cells'] ) ? $row['cells'] : [];
		foreach ( $keys as $key ) {
			$cell   = isset( $cells[ $key ] ) ? CellNormalizer::cell( $cells[ $key ] ) : CellNormalizer::cell( [] );
			$vals[] = strtolower( trim( $cell['v'] ) );
		}
		if ( $vals === [] ) {
			return $op === 'empty' || ( $op === 'not_equals' && $needle !== '' );
		}
		if ( $op === 'empty' ) {
			return count( $keys ) === 1 ? $vals[0] === '' : self::all_empty( $vals );
		}
		if ( $op === 'not_empty' ) {
			return count( $keys ) === 1 ? $vals[0] !== '' : ! self::all_empty( $vals );
		}
		if ( $needle === '' && ( $op === 'contains' || $op === 'equals' ) ) {
			return true;
		}
		if ( $op === 'not_equals' ) {
			foreach ( $vals as $val ) {
				if ( $val === $needle ) {
					return false;
				}
			}
			return true;
		}
		foreach ( $vals as $val ) {
			if ( $op === 'contains' && strpos( $val, $needle ) !== false ) {
				return true;
			}
			if ( $op === 'equals' && $val === $needle ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @param string[] $vals
	 */
	private static function all_empty( array $vals ): bool {
		foreach ( $vals as $val ) {
			if ( $val !== '' ) {
				return false;
			}
		}
		return true;
	}
}
