<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Domain\Layout;

use EasyMCP\ImageStudio\Domain\Pipeline\CaptionConfig;

/**
 * One zone inside a layout preset.
 */
final class LayoutElement {

	/**
	 * @return array<string, mixed>
	 */
	public static function defaults( string $type = 'text' ): array {
		$base = [
			'id'          => '',
			'role'        => 'title',
			'type'        => 'text',
			'label'       => '',
			'placeholder' => '',
			'active'      => true,
			'required'    => false,
			'z'           => 0,
			'mode'        => 'relative',
			'left'        => 4.0,
			'top'         => 4.0,
			'box_w'       => null,
			'box_h'       => null,
			// Random position jitter in px (same as free caption/image overlays).
			'float_pos'   => false,
			'float_x_min' => -8,
			'float_x_max' => 8,
			'float_y_min' => -8,
			'float_y_max' => 8,
		];
		if ( $type === 'image' || $type === 'image_set' ) {
			$base['type'] = $type;
			$base['role'] = $type === 'image_set' ? 'ingredients' : 'hero';
			$base['item_style'] = [
				'opacity'       => 100,
				'shape'         => 'rect',
				'radius'        => 0,
				'scale'         => 1.0,
				'rotation'      => 0.0,
				'shadow'        => 0,
				'shadow_angle'  => 135.0,
				'shadow_blur'   => 8,
				'shadow_offset' => 6,
				'h_align'       => 'center',
				'v_align'       => 'middle',
			];
		}
		if ( $type === 'image_set' ) {
			$base['slot_w']    = 18.0;
			$base['slot_h']    = 18.0;
			$base['gap']       = 2.0;
			$base['direction'] = 'row';
			$base['columns']   = 4;
			$base['max_items'] = 8;
			$base['align']     = 'start';
			$base['wrap']      = true;
			$base['order']     = 'as_given';
			$base['box_w']     = 92.0;
			$base['box_h']     = 22.0;
			$base['left']      = 4.0;
			$base['top']       = 72.0;
		}
		if ( $type === 'text' ) {
			$item = CaptionConfig::item_defaults();
			unset( $item['text'] );
			$base = array_merge( $base, $item );
			$base['max_chars']       = 48;
			$base['max_lines']       = 2;
			$base['text_direction']  = 'horizontal';
			$base['text_overflow']   = 'wrap';
			$base['size_to_content'] = false;
			$base['h_align']         = 'left';
			$base['v_align']         = 'top';
			$base['letter_spacing']  = 0;
			$base['line_height']     = 1.25;
		}
		return $base;
	}

	/**
	 * @param array<string, mixed> $raw
	 * @return array<string, mixed>
	 */
	public static function sanitize( array $raw ): array {
		$type = isset( $raw['type'] ) ? (string) $raw['type'] : 'text';
		if ( ! in_array( $type, [ 'text', 'image', 'image_set' ], true ) ) {
			$type = 'text';
		}
		$base = self::defaults( $type );
		$id   = isset( $raw['id'] ) ? preg_replace( '/[^a-zA-Z0-9_\-]/', '', (string) $raw['id'] ) : '';
		if ( $id === null || $id === '' ) {
			$id = 'el_' . substr( md5( uniqid( (string) mt_rand(), true ) ), 0, 10 );
		}
		$role = LayoutRoles::normalize( isset( $raw['role'] ) ? (string) $raw['role'] : $base['role'] );
		if ( $role === '' ) {
			$role = (string) $base['role'];
		}
		$out = [
			'id'          => $id,
			'role'        => $role,
			'type'        => $type,
			'label'       => isset( $raw['label'] ) ? sanitize_text_field( (string) $raw['label'] ) : '',
			'placeholder' => isset( $raw['placeholder'] ) ? sanitize_text_field( (string) $raw['placeholder'] ) : '',
			// When false, MCP/params content for this role is not drawn.
			'active'      => array_key_exists( 'active', $raw ) ? ! empty( $raw['active'] ) : true,
			'required'    => ! empty( $raw['required'] ),
			'z'           => isset( $raw['z'] ) ? (int) $raw['z'] : 0,
			'mode'     => isset( $raw['mode'] ) && (string) $raw['mode'] === 'fixed' ? 'fixed' : 'relative',
			'left'     => isset( $raw['left'] ) ? (float) $raw['left'] : (float) $base['left'],
			'top'      => isset( $raw['top'] ) ? (float) $raw['top'] : (float) $base['top'],
			'box_w'    => array_key_exists( 'box_w', $raw ) && $raw['box_w'] !== null && $raw['box_w'] !== ''
				? (float) $raw['box_w'] : ( $base['box_w'] ?? null ),
			'box_h'    => array_key_exists( 'box_h', $raw ) && $raw['box_h'] !== null && $raw['box_h'] !== ''
				? (float) $raw['box_h'] : ( $base['box_h'] ?? null ),
			// Floating position (random px each render) — same contract as free overlays.
			'float_pos'   => array_key_exists( 'float_pos', $raw ) ? ! empty( $raw['float_pos'] ) : ! empty( $base['float_pos'] ),
			'float_x_min' => max( -500, min( 500, array_key_exists( 'float_x_min', $raw ) ? (int) $raw['float_x_min'] : (int) ( $base['float_x_min'] ?? -8 ) ) ),
			'float_x_max' => max( -500, min( 500, array_key_exists( 'float_x_max', $raw ) ? (int) $raw['float_x_max'] : (int) ( $base['float_x_max'] ?? 8 ) ) ),
			'float_y_min' => max( -500, min( 500, array_key_exists( 'float_y_min', $raw ) ? (int) $raw['float_y_min'] : (int) ( $base['float_y_min'] ?? -8 ) ) ),
			'float_y_max' => max( -500, min( 500, array_key_exists( 'float_y_max', $raw ) ? (int) $raw['float_y_max'] : (int) ( $base['float_y_max'] ?? 8 ) ) ),
		];
		if ( $type === 'text' ) {
			$item = CaptionConfig::item_defaults();
			unset( $item['text'] );
			foreach ( $item as $k => $default ) {
				if ( ! array_key_exists( $k, $raw ) ) {
					$out[ $k ] = $default;
					continue;
				}
				$out[ $k ] = $raw[ $k ];
			}
			// Normalize common types.
			$out['font']         = isset( $out['font'] ) ? (string) $out['font'] : 'sans';
			$out['font_custom']  = isset( $out['font_custom'] ) ? (string) $out['font_custom'] : '';
			$out['bold']         = ! empty( $out['bold'] );
			$out['italic']       = ! empty( $out['italic'] );
			$out['underline']    = ! empty( $out['underline'] );
			$out['size']         = isset( $out['size'] ) ? (int) $out['size'] : 28;
			$out['color']        = isset( $out['color'] ) ? (string) $out['color'] : '#ffffff';
			$out['color_alt']    = isset( $out['color_alt'] ) ? (string) $out['color_alt'] : '';
			$out['adaptive_color'] = ! empty( $out['adaptive_color'] ) || ! empty( $raw['adaptive_color'] );
			$out['stroke']       = isset( $out['stroke'] ) ? max( 0, min( 60, (int) $out['stroke'] ) ) : 0;
			$out['stroke_color'] = isset( $out['stroke_color'] ) ? (string) $out['stroke_color'] : '#000000';
			$out['stroke_opacity'] = isset( $out['stroke_opacity'] ) ? max( 0, min( 100, (int) $out['stroke_opacity'] ) ) : 100;
			$out['stroke_alt']   = array_key_exists( 'stroke_alt', $out ) && $out['stroke_alt'] !== null && $out['stroke_alt'] !== ''
				? max( 0, min( 60, (int) $out['stroke_alt'] ) ) : '';
			$out['stroke_color_alt'] = isset( $out['stroke_color_alt'] ) && (string) $out['stroke_color_alt'] !== ''
				? (string) $out['stroke_color_alt'] : '';
			$out['stroke_opacity_alt'] = array_key_exists( 'stroke_opacity_alt', $out ) && $out['stroke_opacity_alt'] !== null && $out['stroke_opacity_alt'] !== ''
				? max( 0, min( 100, (int) $out['stroke_opacity_alt'] ) ) : '';
			$out['bg']            = ! empty( $out['bg'] );
			$out['bg_color']      = isset( $out['bg_color'] ) ? (string) $out['bg_color'] : '#000000';
			$out['bg_color_alt']  = isset( $out['bg_color_alt'] ) ? (string) $out['bg_color_alt'] : '';
			$out['bg_opacity']    = isset( $out['bg_opacity'] ) ? max( 0, min( 100, (int) $out['bg_opacity'] ) ) : 55;
			$out['bg_padding']    = isset( $out['bg_padding'] ) ? max( 0, (int) $out['bg_padding'] ) : 8;
			$out['bg_radius']     = isset( $out['bg_radius'] ) ? max( 0, (int) $out['bg_radius'] ) : 4;
			$out['bg_rotation']   = isset( $out['bg_rotation'] ) ? (float) $out['bg_rotation'] : 0.0;
			$out['opacity']       = isset( $out['opacity'] ) ? max( 0, min( 100, (int) $out['opacity'] ) ) : 100;
			$out['shadow']        = isset( $out['shadow'] ) ? max( 0, (int) $out['shadow'] ) : 0;
			$out['shadow_angle']  = isset( $out['shadow_angle'] ) ? (float) $out['shadow_angle'] : 135.0;
			$out['shadow_blur']   = isset( $out['shadow_blur'] ) ? max( 0, (int) $out['shadow_blur'] ) : 0;
			$out['shadow_offset'] = isset( $out['shadow_offset'] ) ? max( 0, (int) $out['shadow_offset'] ) : 4;
			$out['shadow_alt'] = array_key_exists( 'shadow_alt', $out ) && $out['shadow_alt'] !== null && $out['shadow_alt'] !== ''
				? max( 0, min( 100, (int) $out['shadow_alt'] ) ) : '';
			$out['shadow_angle_alt'] = array_key_exists( 'shadow_angle_alt', $out ) && $out['shadow_angle_alt'] !== null && $out['shadow_angle_alt'] !== ''
				? (float) $out['shadow_angle_alt'] : '';
			$out['shadow_blur_alt'] = array_key_exists( 'shadow_blur_alt', $out ) && $out['shadow_blur_alt'] !== null && $out['shadow_blur_alt'] !== ''
				? max( 0, (int) $out['shadow_blur_alt'] ) : '';
			$out['shadow_offset_alt'] = array_key_exists( 'shadow_offset_alt', $out ) && $out['shadow_offset_alt'] !== null && $out['shadow_offset_alt'] !== ''
				? max( 0, (int) $out['shadow_offset_alt'] ) : '';
			$out['rotation']      = isset( $out['rotation'] ) ? (float) $out['rotation'] : 0.0;
			$out['apply_rot_overlay'] = ! empty( $out['apply_rot_overlay'] ) || ! empty( $raw['apply_rot_overlay'] );
			if ( ! empty( $out['apply_rot_overlay'] ) ) {
				$out['bg_rotation'] = $out['rotation'];
			}
			$out['max_chars']     = isset( $raw['max_chars'] ) ? max( 0, (int) $raw['max_chars'] ) : 48;
			$out['max_lines']     = isset( $raw['max_lines'] ) ? max( 0, (int) $raw['max_lines'] ) : 2;
			$dir_t = isset( $raw['text_direction'] ) ? (string) $raw['text_direction'] : ( isset( $out['text_direction'] ) ? (string) $out['text_direction'] : 'horizontal' );
			$out['text_direction'] = $dir_t === 'vertical' ? 'vertical' : 'horizontal';
			$ov = isset( $raw['text_overflow'] ) ? (string) $raw['text_overflow'] : ( isset( $out['text_overflow'] ) ? (string) $out['text_overflow'] : 'wrap' );
						$out['text_overflow'] = $ov === 'expand' ? 'expand' : 'wrap';
			$out['size_to_content'] = array_key_exists( 'size_to_content', $raw )
				? ! empty( $raw['size_to_content'] )
				: ! empty( $out['size_to_content'] );
			$ha = isset( $raw['h_align'] ) ? (string) $raw['h_align'] : ( isset( $out['h_align'] ) ? (string) $out['h_align'] : 'left' );
			$ha = strtolower( $ha );
			$out['h_align'] = in_array( $ha, [ 'left', 'center', 'right', 'start', 'end' ], true )
				? ( $ha === 'start' ? 'left' : ( $ha === 'end' ? 'right' : $ha ) )
				: 'left';
			$va = isset( $raw['v_align'] ) ? (string) $raw['v_align'] : ( isset( $out['v_align'] ) ? (string) $out['v_align'] : 'top' );
			$va = strtolower( $va );
			$out['v_align'] = in_array( $va, [ 'top', 'middle', 'bottom', 'center' ], true )
				? ( $va === 'center' ? 'middle' : $va )
				: 'top';
			$out['letter_spacing'] = isset( $raw['letter_spacing'] )
				? max( -20, min( 100, (int) $raw['letter_spacing'] ) )
				: ( isset( $out['letter_spacing'] ) ? max( -20, min( 100, (int) $out['letter_spacing'] ) ) : 0 );
			$out['line_height'] = isset( $raw['line_height'] )
				? max( 0.8, min( 3.0, (float) $raw['line_height'] ) )
				: ( isset( $out['line_height'] ) ? max( 0.8, min( 3.0, (float) $out['line_height'] ) ) : 1.25 );
		}
		if ( $type === 'image' || $type === 'image_set' ) {
			$style = isset( $raw['item_style'] ) && is_array( $raw['item_style'] ) ? $raw['item_style'] : [];
			// Allow flat keys on the zone as shortcuts into item_style.
			foreach ( [ 'opacity', 'shape', 'radius', 'scale', 'rotation', 'shadow', 'shadow_angle', 'shadow_blur', 'shadow_offset' ] as $sk ) {
				if ( ! array_key_exists( $sk, $style ) && array_key_exists( $sk, $raw ) ) {
					$style[ $sk ] = $raw[ $sk ];
				}
			}
			$shape = isset( $style['shape'] ) ? (string) $style['shape'] : 'rect';
			if ( ! in_array( $shape, [ 'rect', 'circle', 'rounded' ], true ) ) {
				$shape = 'rect';
			}
			$out['item_style'] = [
				'opacity'       => isset( $style['opacity'] ) ? max( 0, min( 100, (int) $style['opacity'] ) ) : 100,
				'shape'         => $shape,
				'radius'        => isset( $style['radius'] ) ? max( 0, (int) $style['radius'] ) : 0,
				'scale'         => isset( $style['scale'] ) ? max( 0.05, (float) $style['scale'] ) : 1.0,
				'rotation'      => isset( $style['rotation'] ) ? (float) $style['rotation'] : 0.0,
				'shadow'        => isset( $style['shadow'] ) ? max( 0, (int) $style['shadow'] ) : 0,
				'shadow_angle'  => isset( $style['shadow_angle'] ) ? (float) $style['shadow_angle'] : 135.0,
				'shadow_blur'   => isset( $style['shadow_blur'] ) ? max( 0, (int) $style['shadow_blur'] ) : 8,
				'shadow_offset' => isset( $style['shadow_offset'] ) ? max( 0, (int) $style['shadow_offset'] ) : 6,
				'h_align'       => isset( $style['h_align'] ) && in_array( (string) $style['h_align'], [ 'left', 'center', 'right' ], true ) ? (string) $style['h_align'] : 'center',
				'v_align'       => isset( $style['v_align'] ) && in_array( str_replace( 'center', 'middle', (string) $style['v_align'] ), [ 'top', 'middle', 'bottom' ], true )
					? ( (string) $style['v_align'] === 'center' ? 'middle' : (string) $style['v_align'] )
					: 'middle',
			];
		}
		if ( $type === 'image_set' ) {
			$out['slot_w']    = isset( $raw['slot_w'] ) ? (float) $raw['slot_w'] : 18.0;
			$out['slot_h']    = isset( $raw['slot_h'] ) ? (float) $raw['slot_h'] : 18.0;
			$out['gap']       = isset( $raw['gap'] ) ? (float) $raw['gap'] : 2.0;
			$dir              = isset( $raw['direction'] ) ? (string) $raw['direction'] : 'row';
			$out['direction'] = in_array( $dir, [ 'row', 'column', 'grid' ], true ) ? $dir : 'row';
			$out['columns']   = isset( $raw['columns'] ) ? max( 1, (int) $raw['columns'] ) : 4;
			$out['max_items'] = isset( $raw['max_items'] ) ? max( 1, (int) $raw['max_items'] ) : 8;
			$align            = isset( $raw['align'] ) ? (string) $raw['align'] : 'start';
			$out['align']     = in_array( $align, [ 'start', 'center', 'end' ], true ) ? $align : 'start';
			$out['wrap']      = ! array_key_exists( 'wrap', $raw ) || ! empty( $raw['wrap'] );
			$order            = isset( $raw['order'] ) ? (string) $raw['order'] : 'as_given';
			$out['order']     = $order === 'reverse' ? 'reverse' : 'as_given';
		}
		return $out;
	}

	/**
	 * Fields taken from the preset when applying to a role-marked item (Part 3).
	 *
	 * @return list<string>
	 */
	public static function preset_owned_fields( string $type ): array {
		$common = [
			'mode',
			'left',
			'top',
			'box_w',
			'box_h',
			'z',
			'float_pos',
			'float_x_min',
			'float_x_max',
			'float_y_min',
			'float_y_max',
		];
		if ( $type === 'text' ) {
			return array_merge(
				$common,
				[
					'font',
					'font_custom',
					'bold',
					'italic',
					'underline',
					'size',
					'color',
					'color_alt',
					'adaptive_color',
					'stroke',
					'stroke_color',
					'stroke_alt',
					'stroke_color_alt',
					'stroke_opacity',
					'stroke_opacity_alt',
					'opacity',
					'rotation',
					'shadow',
					'shadow_angle',
					'shadow_blur',
					'shadow_offset',
					'shadow_alt',
					'shadow_angle_alt',
					'shadow_blur_alt',
					'shadow_offset_alt',
					'bg',
					'bg_color',
					'bg_color_alt',
					'bg_opacity',
					'bg_padding',
					'bg_radius',
					'bg_rotation',
					'apply_rot_overlay',
					'max_chars',
					'max_lines',
					'text_direction',
					'text_overflow',
					'size_to_content',
					'h_align',
					'v_align',
					'letter_spacing',
					'line_height',
				]
			);
		}
		if ( $type === 'image' || $type === 'image_set' ) {
			return array_merge( $common, [ 'item_style' ] );
		}
		return $common;
	}
}
