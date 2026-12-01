<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Domain\Pipeline;

final class RequestFlags {

	/**
	 * Optional strip/unify overlay from a request. Missing keys stay on settings.
	 *
	 * @param array<string, mixed> $input
	 * @return array<string, bool>
	 */
	public static function from_input( array $input ): array {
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
		return array_merge( $out, CaptionConfig::from_input( $input ) );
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
