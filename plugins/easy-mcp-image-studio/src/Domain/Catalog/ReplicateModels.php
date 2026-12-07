<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Domain\Catalog;

final class ReplicateModels {

	/** @return string[] */
	public static function aspect_options(): array {
		return [ '1:1', '16:9', '9:16', '3:2', '2:3', '4:3', '3:4' ];
	}

	/** @return string[] */
	public static function pixel_menu(): array {
		return [ '0.25', '0.5', '0.75', '1', '1.25', '1.5', '1.75', '2' ];
	}

	/**
	 * @return array<string, array<string, mixed>>
	 */
	public static function all(): array {
		$aspects = self::aspect_options();
		$full    = self::pixel_menu();
		return [
			'black-forest-labs/flux-2-klein-4b' => [
				'slug'               => 'black-forest-labs/flux-2-klein-4b',
				'label'              => 'FLUX.2 Klein 4B',
				'owner'              => 'black-forest-labs',
				'name'               => 'flux-2-klein-4b',
				'pixels_param'       => 'output_megapixels',
				'aspects'            => $aspects,
				'pixels'             => $full,
				'default_aspect'     => '1:1',
				'default_pixels'     => '1',
				'price_mode'         => 'per_mp',
				'price_usd_per_mp'   => 0.001,
				'price_usd_per_image'=> 0.0,
				'price_label'        => '~$0.001/MP',
				'is_default'         => true,
			],
			'black-forest-labs/flux-schnell'    => [
				'slug'               => 'black-forest-labs/flux-schnell',
				'label'              => 'FLUX.1 Schnell',
				'owner'              => 'black-forest-labs',
				'name'               => 'flux-schnell',
				'pixels_param'       => 'megapixels',
				'aspects'            => $aspects,
				'pixels'             => [ '0.25', '1' ],
				'default_aspect'     => '1:1',
				'default_pixels'     => '1',
				'price_mode'         => 'per_image',
				'price_usd_per_mp'   => 0.0,
				'price_usd_per_image'=> 0.003,
				'price_label'        => '~$0.003/img',
				'is_default'         => false,
			],
		];
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public static function of( string $slug ): ?array {
		$list = self::all();
		return isset( $list[ $slug ] ) ? $list[ $slug ] : null;
	}

	public static function default_slug(): string {
		return 'black-forest-labs/flux-2-klein-4b';
	}

	public static function normalize_pixels( string $raw ): string {
		$raw = strtolower( trim( $raw ) );
		$map = [
			'0.25' => '0.25',
			'0.50' => '0.5',
			'0.5'  => '0.5',
			'0.75' => '0.75',
			'1'    => '1',
			'1.0'  => '1',
			'1.00' => '1',
			'1.25' => '1.25',
			'1.5'  => '1.5',
			'1.50' => '1.5',
			'1.75' => '1.75',
			'2'    => '2',
			'2.0'  => '2',
			'2.00' => '2',
		];
		return isset( $map[ $raw ] ) ? $map[ $raw ] : '1';
	}

	public static function normalize_aspect( string $raw ): string {
		$raw = trim( $raw );
		return in_array( $raw, self::aspect_options(), true ) ? $raw : '1:1';
	}

	/**
	 * @param array<string, mixed> $model
	 */
	public static function pick_pixels( array $model, string $want ): string {
		$want    = self::normalize_pixels( $want );
		$allowed = isset( $model['pixels'] ) && is_array( $model['pixels'] ) ? $model['pixels'] : self::pixel_menu();
		if ( in_array( $want, $allowed, true ) ) {
			return $want;
		}
		return isset( $model['default_pixels'] ) ? (string) $model['default_pixels'] : '1';
	}

	/**
	 * @param array<string, mixed> $model
	 */
	public static function pick_aspect( array $model, string $want ): string {
		$want    = self::normalize_aspect( $want );
		$allowed = isset( $model['aspects'] ) && is_array( $model['aspects'] ) ? $model['aspects'] : self::aspect_options();
		if ( in_array( $want, $allowed, true ) ) {
			return $want;
		}
		return isset( $model['default_aspect'] ) ? (string) $model['default_aspect'] : '1:1';
	}

	/**
	 * @param array<string, mixed> $model
	 */
	public static function estimate_usd( array $model, string $pixels ): float {
		$mode = isset( $model['price_mode'] ) ? (string) $model['price_mode'] : 'per_image';
		if ( $mode === 'per_mp' ) {
			$rate = isset( $model['price_usd_per_mp'] ) ? (float) $model['price_usd_per_mp'] : 0.001;
			return (float) self::normalize_pixels( $pixels ) * $rate;
		}
		return isset( $model['price_usd_per_image'] ) ? (float) $model['price_usd_per_image'] : 0.003;
	}

	/**
	 * @return array{aspect:string,pixels:string}
	 */
	public static function parse_size( string $size ): array {
		$size = trim( $size );
		if ( preg_match( '/^(\d+:\d+)@([0-9.]+)$/', $size, $m ) ) {
			return [
				'aspect' => self::normalize_aspect( $m[1] ),
				'pixels' => self::normalize_pixels( $m[2] ),
			];
		}
		if ( in_array( $size, self::aspect_options(), true ) ) {
			return [ 'aspect' => $size, 'pixels' => '1' ];
		}
		return [ 'aspect' => '1:1', 'pixels' => '1' ];
	}

	public static function size_id( string $aspect, string $pixels ): string {
		return self::normalize_aspect( $aspect ) . '@' . self::normalize_pixels( $pixels );
	}

	/**
	 * Approximate real WxH for aspect @ megapixels (FLUX snaps to multiples of 16).
	 *
	 * @return array{width:int,height:int,label:string}
	 */
	public static function dimensions_for( string $aspect, string $pixels ): array {
		$aspect  = self::normalize_aspect( $aspect );
		$mp      = (float) self::normalize_pixels( $pixels );
		if ( $mp <= 0 ) {
			$mp = 1.0;
		}
		$parts = explode( ':', $aspect, 2 );
		$rw    = max( 1.0, (float) ( $parts[0] ?? 1 ) );
		$rh    = max( 1.0, (float) ( $parts[1] ?? 1 ) );
		$target = $mp * 1000000.0;
		$multiple = 16;
		// Prefer known square sizes for clean catalog numbers.
		if ( abs( $rw - $rh ) < 0.001 ) {
			$side = (int) ( round( sqrt( $target ) / $multiple ) * $multiple );
			if ( abs( $mp - 1.0 ) < 0.01 ) {
				$side = 1024;
			} elseif ( abs( $mp - 0.25 ) < 0.01 ) {
				$side = 512;
			} elseif ( abs( $mp - 2.0 ) < 0.01 ) {
				$side = 1408;
			}
			if ( $side < $multiple ) {
				$side = $multiple;
			}
			return [
				'width'  => $side,
				'height' => $side,
				'label'  => $side . ' × ' . $side,
			];
		}
		$scale = sqrt( $target / ( $rw * $rh ) );
		$w     = (int) ( round( $rw * $scale / $multiple ) * $multiple );
		$h     = (int) ( round( $rh * $scale / $multiple ) * $multiple );
		if ( $w < $multiple ) {
			$w = $multiple;
		}
		if ( $h < $multiple ) {
			$h = $multiple;
		}
		return [
			'width'  => $w,
			'height' => $h,
			'label'  => $w . ' × ' . $h,
		];
	}

	/**
	 * Pixel map for every aspect × allowed megapixel of a model.
	 *
	 * @param array<string, mixed>|null $model
	 * @return array<string, array{width:int,height:int,label:string,megapixels:string}>
	 */
	public static function dimension_map( ?array $model = null ): array {
		$aspects = isset( $model['aspects'] ) && is_array( $model['aspects'] ) ? $model['aspects'] : self::aspect_options();
		$pixels  = isset( $model['pixels'] ) && is_array( $model['pixels'] ) ? $model['pixels'] : self::pixel_menu();
		$out     = [];
		foreach ( $aspects as $aspect ) {
			$aspect = (string) $aspect;
			foreach ( $pixels as $pix ) {
				$pix  = self::normalize_pixels( (string) $pix );
				$key  = self::size_id( $aspect, $pix );
				$dim  = self::dimensions_for( $aspect, $pix );
				$out[ $key ] = [
					'width'      => $dim['width'],
					'height'     => $dim['height'],
					'label'      => $dim['label'],
					'megapixels' => $pix,
				];
			}
		}
		return $out;
	}

	/**
	 * One picture card per aspect. Megapixels stay a separate control.
	 * resolution / width / height are the real pixels at the model default MP.
	 *
	 * @param array<string, mixed>|null $model
	 * @return array<int, array{id:string,label:string,caption:string,ratio_w:int,ratio_h:int,aspect:string,resolution:string,width:int,height:int,pixels:string}>
	 */
	public static function size_cards( ?array $model = null ): array {
		$aspects = isset( $model['aspects'] ) && is_array( $model['aspects'] ) ? $model['aspects'] : self::aspect_options();
		$default_pixels = isset( $model['default_pixels'] ) ? self::normalize_pixels( (string) $model['default_pixels'] ) : '1';
		$names   = [
			'1:1'  => 'Square',
			'16:9' => 'Wide',
			'9:16' => 'Tall',
			'3:2'  => 'Photo',
			'2:3'  => 'Photo tall',
			'4:3'  => 'Landscape',
			'3:4'  => 'Portrait',
		];
		$out = [];
		foreach ( $aspects as $aspect ) {
			$aspect = (string) $aspect;
			$parts  = explode( ':', $aspect, 2 );
			$w      = isset( $parts[0] ) ? (int) $parts[0] : 1;
			$h      = isset( $parts[1] ) ? (int) $parts[1] : 1;
			if ( $w < 1 ) {
				$w = 1;
			}
			if ( $h < 1 ) {
				$h = 1;
			}
			$name = isset( $names[ $aspect ] ) ? $names[ $aspect ] : $aspect;
			$dim  = self::dimensions_for( $aspect, $default_pixels );
			$out[] = [
				'id'         => $aspect,
				'label'      => $name,
				'caption'    => $aspect . ' · ' . $dim['label'] . ' @' . $default_pixels . 'MP',
				'ratio_w'    => $w,
				'ratio_h'    => $h,
				'aspect'     => $aspect,
				'resolution' => $dim['label'],
				'width'      => $dim['width'],
				'height'     => $dim['height'],
				'pixels'     => $default_pixels,
			];
		}
		return $out;
	}
}
