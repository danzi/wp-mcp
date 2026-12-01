<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Infrastructure\Image;

final class MediaFilename {

	public static function from_title( string $title ): string {
		$words = preg_replace( '/[^\p{L}\p{N}\s-]+/u', '', $title );
		$slug  = sanitize_title( wp_trim_words( (string) $words, 4, '' ) );
		if ( strlen( $slug ) < 3 ) {
			$slug = 'photo';
		}
		if ( strlen( $slug ) > 40 ) {
			$slug = substr( $slug, 0, 40 );
		}
		return $slug . '-' . self::tail() . '.jpg';
	}

	public static function bust( string $filename ): string {
		$base = pathinfo( $filename, PATHINFO_FILENAME );
		$base = sanitize_file_name( (string) $base );
		$base = (string) preg_replace( '/-p[a-z0-9]{3,6}$/i', '', $base );
		if ( $base === '' ) {
			$base = 'image';
		}
		return $base . '-p' . self::tail() . '.jpg';
	}

	private static function tail(): string {
		try {
			$raw = random_bytes( 3 );
		} catch ( \Exception $e ) {
			$raw = (string) wp_rand( 1000, 9999 );
		}
		$tail = strtolower( substr( (string) preg_replace( '/[^a-z0-9]/', '', base64_encode( $raw ) ), 0, 4 ) );
		if ( strlen( $tail ) < 3 ) {
			$tail = (string) wp_rand( 100, 999 );
		}
		return $tail;
	}
}
