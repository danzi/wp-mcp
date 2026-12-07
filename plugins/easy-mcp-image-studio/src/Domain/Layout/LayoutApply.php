<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Domain\Layout;

/**
 * Enrich captions[] / caption_images[] with geometry & styles from a resolved preset.
 * Content (text, url, media_id) stays on the items; role marks which preset zone applies.
 */
final class LayoutApply {

	/**
	 * @param array<string, mixed>|null  $preset
	 * @param list<array<string, mixed>> $caption_items
	 * @param list<array<string, mixed>> $image_items
	 * @return array{
	 *   caption_items: list<array<string, mixed>>,
	 *   image_items: list<array<string, mixed>>,
	 *   applied: bool,
	 *   preset_id: string,
	 *   role_hits: list<string>
	 * }
	 */
	public static function enrich( ?array $preset, array $caption_items, array $image_items ): array {
		if ( $preset === null || empty( $preset['elements'] ) || ! is_array( $preset['elements'] ) ) {
			return [
				'caption_items' => $caption_items,
				'image_items'   => $image_items,
				'applied'       => false,
				'preset_id'     => '',
				'role_hits'     => [],
			];
		}

		$text_zones = [];
		$image_zones = [];
		$set_zones = [];
		foreach ( $preset['elements'] as $el ) {
			if ( ! is_array( $el ) || empty( $el['role'] ) ) {
				continue;
			}
			$role = (string) $el['role'];
			$type = isset( $el['type'] ) ? (string) $el['type'] : 'text';
			if ( $type === 'image_set' ) {
				$set_zones[ $role ] = $el;
			} elseif ( $type === 'image' ) {
				if ( ! isset( $image_zones[ $role ] ) ) {
					$image_zones[ $role ] = [];
				}
				$image_zones[ $role ][] = $el;
			} else {
				if ( ! isset( $text_zones[ $role ] ) ) {
					$text_zones[ $role ] = [];
				}
				$text_zones[ $role ][] = $el;
			}
		}

		$hits = [];
		$caps_by_role = [];
		$free_caps = [];
		foreach ( $caption_items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$role = isset( $item['role'] ) ? strtolower( trim( (string) $item['role'] ) ) : '';
			if ( $role === '' || ! isset( $text_zones[ $role ] ) ) {
				$free_caps[] = $item;
				continue;
			}
			if ( ! isset( $caps_by_role[ $role ] ) ) {
				$caps_by_role[ $role ] = [];
			}
			$caps_by_role[ $role ][] = $item;
		}

		$out_caps = $free_caps;
		foreach ( $text_zones as $role => $zones ) {
			$items = $caps_by_role[ $role ] ?? [];
			// More items than zones with the same role → random candidates for the slots.
			$picked = self::pick_for_slots( $items, count( $zones ) );
			foreach ( $zones as $i => $zone ) {
				if ( ! isset( $picked['bound'][ $i ] ) ) {
					continue;
				}
				$hits[] = $role;
				$out_caps[] = self::merge_text_item( $picked['bound'][ $i ], $zone );
			}
			foreach ( $picked['free'] as $extra ) {
				$out_caps[] = $extra;
			}
		}

		$imgs_by_role = [];
		$free_imgs = [];
		foreach ( $image_items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$role = isset( $item['role'] ) ? strtolower( trim( (string) $item['role'] ) ) : '';
			if ( $role === '' ) {
				$free_imgs[] = $item;
				continue;
			}
			if ( isset( $set_zones[ $role ] ) || isset( $image_zones[ $role ] ) ) {
				if ( ! isset( $imgs_by_role[ $role ] ) ) {
					$imgs_by_role[ $role ] = [];
				}
				$imgs_by_role[ $role ][] = $item;
			} else {
				$free_imgs[] = $item;
			}
		}

		$out_imgs = $free_imgs;

		foreach ( $image_zones as $role => $zones ) {
			$items = $imgs_by_role[ $role ] ?? [];
			$picked = self::pick_for_slots( $items, count( $zones ) );
			foreach ( $zones as $i => $zone ) {
				if ( ! isset( $picked['bound'][ $i ] ) ) {
					continue;
				}
				$hits[] = $role;
				$out_imgs[] = self::merge_image_item( $picked['bound'][ $i ], $zone );
			}
			foreach ( $picked['free'] as $extra ) {
				$out_imgs[] = $extra;
			}
			unset( $imgs_by_role[ $role ] );
		}

		foreach ( $set_zones as $role => $zone ) {
			$items = $imgs_by_role[ $role ] ?? [];
			if ( $items === [] ) {
				continue;
			}
			$hits[] = $role;
			$placed = self::place_image_set( $items, $zone );
			foreach ( $placed as $row ) {
				$out_imgs[] = $row;
			}
			unset( $imgs_by_role[ $role ] );
		}

		// Leftover role images that were not set/single zones.
		foreach ( $imgs_by_role as $items ) {
			foreach ( $items as $item ) {
				$out_imgs[] = $item;
			}
		}

		$adaptive = isset( $preset['kind'] ) && (string) $preset['kind'] === 'adaptive';
		if ( $adaptive ) {
			foreach ( $out_caps as $i => $row ) {
				if ( is_array( $row ) && ! empty( $row['role'] ) && ! empty( $row['_layout_bound'] ) ) {
					$out_caps[ $i ]['adaptive'] = true;
					unset( $out_caps[ $i ]['_layout_bound'] );
				} elseif ( is_array( $row ) && isset( $row['_layout_bound'] ) ) {
					unset( $out_caps[ $i ]['_layout_bound'] );
				}
			}
		} else {
			foreach ( $out_caps as $i => $row ) {
				if ( is_array( $row ) && isset( $row['_layout_bound'] ) ) {
					unset( $out_caps[ $i ]['_layout_bound'] );
				}
			}
		}

		return [
			'caption_items' => $out_caps,
			'image_items'   => $out_imgs,
			'applied'       => $hits !== [],
			'preset_id'     => isset( $preset['id'] ) ? (string) $preset['id'] : '',
			'role_hits'     => array_values( array_unique( $hits ) ),
		];
	}

	/**
	 * @param array<string, mixed> $item
	 * @param array<string, mixed> $zone
	 * @return array<string, mixed>
	 */
	private static function merge_text_item( array $item, array $zone ): array {
		// Role-bound: preset zone is the base. Fields the caller actually sent
		// ($item['_provided']) win; everything else comes from the zone so MCP can
		// pass only { role, text } and inherit the full preset look.
		$provided = [];
		if ( isset( $item['_provided'] ) && is_array( $item['_provided'] ) ) {
			$provided = $item['_provided'];
		}
		$owned = \EasyMCP\ImageStudio\Domain\Layout\LayoutElement::preset_owned_fields( 'text' );
		foreach ( $owned as $key ) {
			if ( isset( $provided[ $key ] ) ) {
				continue; // explicit request field keeps its value
			}
			if ( array_key_exists( $key, $zone ) && $zone[ $key ] !== null ) {
				$item[ $key ] = $zone[ $key ];
			}
		}
		// Geometry always from zone when role-bound (position is the point of roles),
		// unless the caller explicitly sent left/top/mode/box_*.
		foreach ( [ 'mode', 'left', 'top', 'box_w', 'box_h', 'z' ] as $key ) {
			if ( isset( $provided[ $key ] ) ) {
				continue;
			}
			if ( array_key_exists( $key, $zone ) && $zone[ $key ] !== null ) {
				$item[ $key ] = $zone[ $key ];
			}
		}
		// Part 4: hard cap characters from preset (skip when expand — matches canvas).
		$overflow = isset( $item['text_overflow'] ) ? (string) $item['text_overflow'] : 'wrap';
		$max_chars = isset( $item['max_chars'] ) ? (int) $item['max_chars'] : 0;
		if ( $overflow !== 'expand' && $max_chars > 0 && isset( $item['text'] ) && is_string( $item['text'] ) ) {
			$item['text'] = self::truncate_chars( (string) $item['text'], $max_chars );
		}
		unset( $item['_provided'] );
		$item['_layout_bound'] = true;
		return $item;
	}

	/**
	 * Map content items onto N zone slots. If there are more items than slots,
	 * pick a random subset for the zones; leftovers stay free (no preset lock).
	 *
	 * @param list<array<string, mixed>> $items
	 * @return array{bound:list<array<string,mixed>>, free:list<array<string,mixed>>}
	 */
	private static function pick_for_slots( array $items, int $slots ): array {
		$items = array_values( $items );
		$slots = max( 0, $slots );
		$n     = count( $items );
		if ( $slots <= 0 || $n === 0 ) {
			return [ 'bound' => [], 'free' => $items ];
		}
		if ( $n <= $slots ) {
			return [ 'bound' => $items, 'free' => [] ];
		}
		// Shuffle a copy, take first $slots as bound, rest free.
		$shuffled = $items;
		// Fisher–Yates so we do not depend on shuffle() seed quirks in tests.
		for ( $i = $n - 1; $i > 0; $i-- ) {
			$j = random_int( 0, $i );
			$tmp           = $shuffled[ $i ];
			$shuffled[ $i ] = $shuffled[ $j ];
			$shuffled[ $j ] = $tmp;
		}
		return [
			'bound' => array_slice( $shuffled, 0, $slots ),
			'free'  => array_slice( $shuffled, $slots ),
		];
	}

	/**
	 * UTF-8 safe hard truncate (no ellipsis).
	 */
	private static function truncate_chars( string $text, int $max ): string {
		$max = max( 1, $max );
		if ( function_exists( 'mb_strlen' ) && function_exists( 'mb_substr' ) ) {
			if ( mb_strlen( $text, 'UTF-8' ) <= $max ) {
				return $text;
			}
			// Hard cut only — no ellipsis.
			return (string) mb_substr( $text, 0, $max, 'UTF-8' );
		}
		if ( strlen( $text ) <= $max ) {
			return $text;
		}
		return substr( $text, 0, $max );
	}

	/**
	 * @param array<string, mixed> $item
	 * @param array<string, mixed> $zone
	 * @return array<string, mixed>
	 */

	/**
	 * @param array<string, mixed> $item
	 * @param array<string, mixed> $style
	 * @return array<string, mixed>
	 */
	private static function apply_image_style( array $item, array $style ): array {
		$map = [
			'opacity'       => 'int',
			'radius'        => 'int',
			'shadow'        => 'int',
			'shadow_blur'   => 'int',
			'shadow_offset' => 'int',
			'shadow_angle'  => 'float',
			'rotation'      => 'float',
			'scale'         => 'float',
			'shape'         => 'string',
			'h_align'       => 'string',
			'v_align'       => 'string',
		];
		foreach ( $map as $key => $kind ) {
			if ( ! array_key_exists( $key, $style ) ) {
				continue;
			}
			if ( $kind === 'int' ) {
				$item[ $key ] = (int) $style[ $key ];
			} elseif ( $kind === 'float' ) {
				$item[ $key ] = (float) $style[ $key ];
			} else {
				$item[ $key ] = (string) $style[ $key ];
			}
		}
		if ( isset( $style['radius'] ) && (int) $style['radius'] > 0 && empty( $item['shape'] ) ) {
			$item['shape'] = 'rect';
		}
		return $item;
	}

	private static function merge_image_item( array $item, array $zone ): array {
		$item['mode'] = isset( $zone['mode'] ) ? (string) $zone['mode'] : 'relative';
		$item['left'] = isset( $zone['left'] ) ? (float) $zone['left'] : (float) ( $item['left'] ?? 4 );
		$item['top']  = isset( $zone['top'] ) ? (float) $zone['top'] : (float) ( $item['top'] ?? 4 );
		// Zone box as % of canvas → relative size resolved at draw time (survives unify resize).
		$box_w = isset( $zone['box_w'] ) && $zone['box_w'] !== null ? (float) $zone['box_w'] : 0.0;
		$box_h = isset( $zone['box_h'] ) && $zone['box_h'] !== null ? (float) $zone['box_h'] : 0.0;
		if ( $box_w > 0 || $box_h > 0 ) {
			$item['size']       = 'custom';
			$item['rel_width']  = $box_w > 0 ? $box_w : 0.0;
			$item['rel_height'] = $box_h > 0 ? $box_h : 0.0;
			$item['width']      = 0;
			$item['height']     = 0;
		}
		// Style from zone for keys the caller did not send (_provided). Explicit opacity etc. stick.
		$provided = [];
		if ( isset( $item['_provided'] ) && is_array( $item['_provided'] ) ) {
			$provided = $item['_provided'];
		}
		if ( isset( $zone['item_style'] ) && is_array( $zone['item_style'] ) ) {
			$fill = [];
			foreach ( $zone['item_style'] as $k => $v ) {
				if ( isset( $provided[ $k ] ) ) {
					continue;
				}
				// Sticky: keep an explicit non-zero rotation already on the item
				// (UI / MCP set 60° must not be wiped by zone default 0).
				if ( $k === 'rotation' && isset( $item['rotation'] ) && abs( (float) $item['rotation'] ) > 0.01 ) {
					continue;
				}
				$fill[ $k ] = $v;
			}
			if ( $fill !== [] ) {
				$item = self::apply_image_style( $item, $fill );
			}
		}
		unset( $item['_provided'] );
		$item['_layout_bound'] = true;
		return $item;
	}

	/**
	 * Layout image_set items into a grid/row/column inside the zone box.
	 *
	 * @param list<array<string, mixed>> $items
	 * @param array<string, mixed>       $zone
	 * @return list<array<string, mixed>>
	 */
	private static function place_image_set( array $items, array $zone ): array {
		$max = isset( $zone['max_items'] ) ? max( 1, (int) $zone['max_items'] ) : 8;
		if ( isset( $zone['order'] ) && (string) $zone['order'] === 'reverse' ) {
			$items = array_reverse( $items );
		}
		$items = array_slice( array_values( $items ), 0, $max );
		$n     = count( $items );

		$box_left = isset( $zone['left'] ) ? (float) $zone['left'] : 4.0;
		$box_top  = isset( $zone['top'] ) ? (float) $zone['top'] : 70.0;
		$box_w    = isset( $zone['box_w'] ) && $zone['box_w'] !== null ? (float) $zone['box_w'] : 92.0;
		$box_h    = isset( $zone['box_h'] ) && $zone['box_h'] !== null ? (float) $zone['box_h'] : 22.0;
		$slot_w   = isset( $zone['slot_w'] ) ? (float) $zone['slot_w'] : 18.0;
		$slot_h   = isset( $zone['slot_h'] ) ? (float) $zone['slot_h'] : 18.0;
		$gap      = isset( $zone['gap'] ) ? (float) $zone['gap'] : 2.0;
		$dir      = isset( $zone['direction'] ) ? (string) $zone['direction'] : 'row';
		$columns  = isset( $zone['columns'] ) ? max( 1, (int) $zone['columns'] ) : 4;
		$wrap     = ! array_key_exists( 'wrap', $zone ) || ! empty( $zone['wrap'] );

		if ( $dir === 'grid' ) {
			$cols = $columns;
		} elseif ( $dir === 'column' ) {
			$cols = 1;
		} else {
			// row: how many fit in box_w
			$cols = max( 1, (int) floor( ( $box_w + $gap ) / max( 0.1, $slot_w + $gap ) ) );
			if ( ! $wrap ) {
				$cols = max( $cols, $n );
			}
		}

		// Part 4 densify: shrink slots until grid fits inside box_h (and box_w for row/grid).
		if ( $n > 0 && $wrap && $box_h > 0 ) {
			for ( $attempt = 0; $attempt < 12; $attempt++ ) {
				$rows_needed = (int) ceil( $n / max( 1, $cols ) );
				$need_h      = $rows_needed * $slot_h + max( 0, $rows_needed - 1 ) * $gap;
				$need_w      = $cols * $slot_w + max( 0, $cols - 1 ) * $gap;
				if ( $need_h <= $box_h + 0.01 && $need_w <= $box_w + 0.01 ) {
					break;
				}
				$scale = 1.0;
				if ( $need_h > $box_h && $box_h > 0 ) {
					$scale = min( $scale, $box_h / max( 0.1, $need_h ) );
				}
				if ( $need_w > $box_w && $box_w > 0 ) {
					$scale = min( $scale, $box_w / max( 0.1, $need_w ) );
				}
				if ( $scale >= 0.999 ) {
					break;
				}
				$slot_w = max( 2.0, $slot_w * $scale );
				$slot_h = max( 2.0, $slot_h * $scale );
				$gap    = max( 0.0, $gap * $scale );
				if ( $dir === 'row' ) {
					$cols = max( 1, (int) floor( ( $box_w + $gap ) / max( 0.1, $slot_w + $gap ) ) );
				}
			}
		}

		$style = isset( $zone['item_style'] ) && is_array( $zone['item_style'] ) ? $zone['item_style'] : [];
		$out   = [];
		foreach ( $items as $i => $item ) {
			$col = $i % $cols;
			$row = (int) floor( $i / $cols );
			$left = $box_left + $col * ( $slot_w + $gap );
			$top  = $box_top + $row * ( $slot_h + $gap );
			if ( $dir === 'column' ) {
				$left = $box_left;
				$top  = $box_top + $i * ( $slot_h + $gap );
			}
			// Clip items that still overflow the zone box (after densify / no-wrap).
			if ( $box_h > 0 && ( $top - $box_top ) + $slot_h > $box_h + 0.5 ) {
				continue;
			}
			if ( $box_w > 0 && ( $left - $box_left ) + $slot_w > $box_w + 0.5 ) {
				continue;
			}
			$item['mode'] = 'relative';
			$item['left'] = $left;
			$item['top']  = $top;
			// Slot size as % of host canvas (resolved in ImageOverlay at draw time after unify).
			$item['size']       = 'custom';
			$item['rel_width']  = $slot_w;
			$item['rel_height'] = $slot_h;
			$item['width']      = 0;
			$item['height']     = 0;
			// Prefer item style when set; fill gaps from zone template only.
			$fill = [];
			foreach ( $style as $k => $v ) {
				if ( ! array_key_exists( $k, $item ) || $item[ $k ] === null || $item[ $k ] === '' ) {
					$fill[ $k ] = $v;
				}
			}
			if ( $fill !== [] ) {
				$item = self::apply_image_style( $item, $fill );
			}
			$item['_layout_bound'] = true;
			$out[] = $item;
		}
		return $out;
	}
}
