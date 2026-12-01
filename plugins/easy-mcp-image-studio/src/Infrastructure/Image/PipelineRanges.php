<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Infrastructure\Image;

final class PipelineRanges {

	/**
	 * @param array<string, mixed> $opts
	 * @return array{0:int,1:int}
	 */
	public static function int_pair( array $opts, string $min_key, string $max_key, int $fallback_min, int $fallback_max, int $floor, int $ceil ): array {
		$a = isset( $opts[ $min_key ] ) ? (int) $opts[ $min_key ] : $fallback_min;
		$b = isset( $opts[ $max_key ] ) ? (int) $opts[ $max_key ] : $fallback_max;
		$a = self::clamp_int( $a, $floor, $ceil );
		$b = self::clamp_int( $b, $floor, $ceil );
		if ( $a > $b ) {
			$t = $a;
			$a = $b;
			$b = $t;
		}
		return [ $a, $b ];
	}

	/**
	 * @param array<string, mixed> $opts
	 * @return array{0:float,1:float}
	 */
	public static function float_pair( array $opts, string $min_key, string $max_key, float $fallback_min, float $fallback_max, float $floor, float $ceil ): array {
		$a = isset( $opts[ $min_key ] ) ? (float) $opts[ $min_key ] : $fallback_min;
		$b = isset( $opts[ $max_key ] ) ? (float) $opts[ $max_key ] : $fallback_max;
		$a = self::clamp_float( $a, $floor, $ceil );
		$b = self::clamp_float( $b, $floor, $ceil );
		if ( $a > $b ) {
			$t = $a;
			$a = $b;
			$b = $t;
		}
		return [ $a, $b ];
	}

	public static function rand_int( int $min, int $max ): int {
		if ( $min >= $max ) {
			return $min;
		}
		return random_int( $min, $max );
	}

	public static function rand_float( float $min, float $max ): float {
		if ( $min >= $max ) {
			return $min;
		}
		$scale = 1000;
		return self::rand_int( (int) round( $min * $scale ), (int) round( $max * $scale ) ) / $scale;
	}

	public static function amount( array $opts, string $key, int $fallback, int $floor, int $ceil ): int {
		$n = isset( $opts[ $key ] ) ? (int) $opts[ $key ] : $fallback;
		return self::clamp_int( $n, $floor, $ceil );
	}

	private static function clamp_int( int $n, int $min, int $max ): int {
		if ( $n < $min ) {
			return $min;
		}
		if ( $n > $max ) {
			return $max;
		}
		return $n;
	}

	private static function clamp_float( float $n, float $min, float $max ): float {
		if ( $n < $min ) {
			return $min;
		}
		if ( $n > $max ) {
			return $max;
		}
		return $n;
	}
}
