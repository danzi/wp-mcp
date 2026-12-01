<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Infrastructure\Image;

use EasyMCP\ImageStudio\Domain\Exception\StudioException;

final class CaptionFontStore {

	private const MAX_BYTES = 8388608;

	public function dir(): string {
		return EMIS_PLUGIN_DIR . 'assets/fonts';
	}

	/**
	 * @return list<string>
	 */
	public function list_names(): array {
		$dir = $this->dir();
		if ( ! is_dir( $dir ) ) {
			return [];
		}
		$out = [];
		foreach ( scandir( $dir ) ?: [] as $name ) {
			if ( $this->safe_name( $name ) === $name && is_readable( $dir . '/' . $name ) ) {
				$out[] = $name;
			}
		}
		sort( $out, SORT_NATURAL | SORT_FLAG_CASE );
		return $out;
	}

	public function save( string $filename, string $bytes ): string {
		$name = $this->safe_name( $filename );
		if ( $name === '' ) {
			throw new StudioException( 'Font must be a .ttf or .otf file (latin filename).', 'font_invalid' );
		}
		if ( $bytes === '' ) {
			throw new StudioException( 'Empty font file.', 'font_empty' );
		}
		if ( strlen( $bytes ) > self::MAX_BYTES ) {
			throw new StudioException( 'Font is larger than 8 MB.', 'font_too_big' );
		}
		if ( ! $this->looks_like_font( $bytes ) ) {
			throw new StudioException( 'Not a TTF/OTF font.', 'font_invalid' );
		}
		$dir = $this->dir();
		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			throw new StudioException( 'Could not create assets/fonts/. chmod 775 and chown to the PHP user.', 'font_write_failed' );
		}
		$path = $dir . '/' . $name;
		$real_dir = realpath( $dir );
		if ( $real_dir === false ) {
			throw new StudioException( 'Could not create assets/fonts/.', 'font_write_failed' );
		}
		if ( file_put_contents( $path, $bytes ) === false ) {
			throw new StudioException( 'Could not write font file. Folder must be writable by PHP (chmod 775, owner = PHP user).', 'font_write_failed' );
		}
		$real = realpath( $path );
		if ( $real === false || strpos( $real, $real_dir ) !== 0 ) {
			throw new StudioException( 'Could not write font file.', 'font_write_failed' );
		}
		return $name;
	}

	public function delete( string $filename ): void {
		$name = $this->safe_name( $filename );
		if ( $name === '' ) {
			throw new StudioException( 'Unknown font file.', 'font_missing' );
		}
		$dir  = realpath( $this->dir() );
		$path = $this->dir() . '/' . $name;
		$real = is_readable( $path ) ? realpath( $path ) : false;
		if ( $dir === false || $real === false || strpos( $real, $dir ) !== 0 ) {
			throw new StudioException( 'Font not found: ' . $name, 'font_missing' );
		}
		wp_delete_file( $real );
		if ( file_exists( $real ) ) {
			$ok = unlink( $real );
			if ( ! $ok || file_exists( $real ) ) {
				throw new StudioException( 'Could not delete font. Folder must be writable by PHP (chmod 775, owner = PHP user).', 'font_write_failed' );
			}
		}
	}

	/**
	 * @return array<string, mixed>
	 */
	public function status(): array {
		$dir     = $this->dir();
		$exists  = is_dir( $dir );
		$parent  = dirname( $dir );
		$writable = $exists ? is_writable( $dir ) : is_writable( $parent );
		$mode     = '';
		if ( $exists ) {
			$perms = fileperms( $dir );
			$mode  = $perms !== false ? substr( sprintf( '%o', $perms ), -4 ) : '';
		}
		return [
			'path'      => $dir,
			'relative'  => 'wp-content/plugins/easy-mcp-image-studio/assets/fonts/',
			'exists'    => $exists,
			'writable'  => $writable,
			'mode'      => $mode,
			'php_user'  => $this->php_user(),
			'need_mode' => '775',
			'need_user' => 'same as the PHP / web-server user (often www-data or nginx)',
		];
	}

	private function php_user(): string {
		if ( function_exists( 'posix_geteuid' ) && function_exists( 'posix_getpwuid' ) ) {
			$info = posix_getpwuid( posix_geteuid() );
			if ( is_array( $info ) && ! empty( $info['name'] ) ) {
				return (string) $info['name'];
			}
		}
		$user = function_exists( 'get_current_user' ) ? (string) get_current_user() : '';
		return $user !== '' ? $user : 'unknown';
	}

	public function safe_name( string $raw ): string {
		$name = basename( str_replace( '\\', '/', $raw ) );
		if ( ! preg_match( '/^[a-zA-Z0-9._-]+\.(ttf|otf)$/i', $name ) ) {
			return '';
		}
		return $name;
	}

	private function looks_like_font( string $bytes ): bool {
		$head = substr( $bytes, 0, 4 );
		return $head === "\x00\x01\x00\x00" || $head === 'OTTO' || $head === 'true' || $head === 'typ1';
	}
}
