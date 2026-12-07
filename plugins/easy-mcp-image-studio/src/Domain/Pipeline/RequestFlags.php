<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Domain\Pipeline;

final class RequestFlags {

	/**
	 * Optional strip/unify/overlay flags from a request. Missing keys stay on settings.
	 *
	 * Contract (arrays of objects only):
	 * - captions: [ { text, … }, … ] → these items
	 * - captions: []                 → off
	 * - omit captions                → Settings
	 * Same for caption_images.
	 * No caption_text, no JSON strings, no plain-string lists.
	 *
	 * @param array<string, mixed> $input
	 * @return array<string, mixed>
	 */
	public static function from_input( array $input ): array {
		$input = CaptionConfig::drop_schema_fillers( $input );
		$input = ImageOverlayConfig::drop_schema_fillers( $input );

		$out = [];
		if ( array_key_exists( 'strip_meta', $input ) ) {
			$out['strip_meta'] = self::as_bool( $input['strip_meta'] );
		}
		if ( array_key_exists( 'unify', $input ) ) {
			$out['unify'] = self::as_bool( $input['unify'] );
		}
		if ( array_key_exists( 'rename_file', $input ) ) {
			$out['rename_file'] = self::as_bool( $input['rename_file'] );
		}
		if ( array_key_exists( 'create_new_file', $input ) ) {
			$out['create_new_file'] = self::as_bool( $input['create_new_file'] );
		}
		// Smart Layout
		if ( array_key_exists( 'layout_enabled', $input ) ) {
			$out['layout_enabled'] = self::as_bool( $input['layout_enabled'] );
		}
		if ( array_key_exists( 'layout_preset', $input ) ) {
			$out['layout_preset'] = sanitize_key( (string) $input['layout_preset'] );
		}
		if ( array_key_exists( 'layout_aspect', $input ) ) {
			$out['layout_aspect'] = sanitize_text_field( (string) $input['layout_aspect'] );
		}
		if ( array_key_exists( 'size', $input ) && (string) $input['size'] !== '' ) {
			$out['size'] = sanitize_text_field( (string) $input['size'] );
		}
		return array_merge( $out, CaptionConfig::from_input( $input ), ImageOverlayConfig::from_input( $input ) );
	}

	/**
	 * Compact snapshot of overlay-related input for logs (safe size).
	 *
	 * @param array<string, mixed> $input
	 * @return array<string, mixed>
	 */
	public static function debug_snapshot( array $input ): array {
		$snap = [
			'keys' => array_keys( $input ),
		];
		foreach ( [ 'captions', 'caption_items', 'caption_images', 'caption_image_items', 'caption', 'caption_image', 'caption_text' ] as $key ) {
			if ( ! array_key_exists( $key, $input ) ) {
				continue;
			}
			$val = $input[ $key ];
			$snap[ $key ] = [
				'type'  => gettype( $val ),
				'is_array' => is_array( $val ),
				'count' => is_array( $val ) ? count( $val ) : null,
				'sample' => self::sample_value( $val ),
			];
		}
		return $snap;
	}

	/**
	 * @param mixed $val
	 * @return mixed
	 */
	private static function sample_value( $val ) {
		if ( is_string( $val ) ) {
			return strlen( $val ) > 200 ? substr( $val, 0, 200 ) . '…' : $val;
		}
		if ( is_bool( $val ) || is_int( $val ) || is_float( $val ) || $val === null ) {
			return $val;
		}
		if ( ! is_array( $val ) ) {
			return gettype( $val );
		}
		$out = [];
		$i   = 0;
		foreach ( $val as $row ) {
			if ( $i >= 3 ) {
				$out[] = '…';
				break;
			}
			if ( is_string( $row ) ) {
				$out[] = $row;
			} elseif ( is_array( $row ) ) {
				$slim = [];
				foreach ( [ 'text', 'role', 'url', 'media_id', 'size', 'color', 'left', 'top' ] as $k ) {
					if ( array_key_exists( $k, $row ) ) {
						$slim[ $k ] = $row[ $k ];
					}
				}
				$out[] = $slim !== [] ? $slim : array_slice( $row, 0, 5, true );
			} else {
				$out[] = gettype( $row );
			}
			++$i;
		}
		return $out;
	}

	/**
	 * @param mixed $value
	 */
	public static function as_bool( $value ): bool {
		if ( is_bool( $value ) ) {
			return $value;
		}
		if ( is_int( $value ) || is_float( $value ) ) {
			return (int) $value === 1;
		}
		$raw = strtolower( trim( (string) $value ) );
		return in_array( $raw, [ '1', 'true', 'on', 'yes' ], true );
	}
}
