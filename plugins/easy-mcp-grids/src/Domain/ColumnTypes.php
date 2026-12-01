<?php
declare(strict_types=1);

namespace EasyMCP\Grids\Domain;

final class ColumnTypes {

	/** @return string[] */
	public static function all(): array {
		return [ 'text', 'number', 'date', 'bool' ];
	}

	public static function normalize( string $type ): string {
		$type = strtolower( trim( $type ) );
		return in_array( $type, self::all(), true ) ? $type : 'text';
	}
}
