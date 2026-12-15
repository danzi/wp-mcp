<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Infrastructure\Image;

use EasyMCP\ImageStudio\Domain\Exception\StudioException;

final class CaptionFontStore {

	private const MAX_BYTES = 8388608;

	private static bool $migrated = false;

	public function dir(): string {
		$uploads = wp_upload_dir();
		$base    = isset( $uploads['basedir'] ) ? (string) $uploads['basedir'] : '';
		if ( $base === '' ) {
			return WP_CONTENT_DIR . '/uploads/easy-mcp-image-studio/fonts';
		}
		return rtrim( $base, '/\\' ) . '/easy-mcp-image-studio/fonts';
	}

	public function legacy_dir(): string {
		return rtrim( EMIS_PLUGIN_DIR, '/\\' ) . '/assets/fonts';
	}

	public function url(): string {
		$uploads = wp_upload_dir();
		$base    = isset( $uploads['baseurl'] ) ? (string) $uploads['baseurl'] : '';
		if ( $base === '' ) {
			return content_url( 'uploads/easy-mcp-image-studio/fonts' );
		}
		return rtrim( $base, '/' ) . '/easy-mcp-image-studio/fonts';
	}

	/**
	 * @return list<string>
	 */
	public function list_names(): array {
		$this->migrate_from_plugin();
		$out = [];
		foreach ( [ $this->dir(), $this->legacy_dir() ] as $dir ) {
			if ( ! is_dir( $dir ) ) {
				continue;
			}
			foreach ( scandir( $dir ) ?: [] as $name ) {
				if ( $this->safe_name( $name ) === $name && is_readable( $dir . '/' . $name ) ) {
					$out[ $name ] = $name;
				}
			}
		}
		$out = array_values( $out );
		sort( $out, SORT_NATURAL | SORT_FLAG_CASE );
		return $out;
	}

	public function absolute_path( string $filename ): string {
		$name = $this->safe_name( $filename );
		if ( $name === '' ) {
			throw new StudioException( 'Custom font must be a .ttf or .otf filename in uploads/easy-mcp-image-studio/fonts/.', 'caption_font_invalid' );
		}
		$this->migrate_from_plugin();
		foreach ( [ $this->dir(), $this->legacy_dir() ] as $dir ) {
			$full = $dir . '/' . $name;
			$real_dir = is_dir( $dir ) ? realpath( $dir ) : false;
			$real     = is_readable( $full ) ? realpath( $full ) : false;
			if ( $real_dir !== false && $real !== false && strpos( $real, $real_dir ) === 0 ) {
				return $real;
			}
		}
		throw new StudioException( 'Custom font not found: ' . $name, 'caption_font_missing' );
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
		$dir = $this->ensure_dir();
		$path = $dir . '/' . $name;
		$real_dir = realpath( $dir );
		if ( $real_dir === false ) {
			throw new StudioException( 'Could not create uploads/easy-mcp-image-studio/fonts/.', 'font_write_failed' );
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


	/**
	 * Read font file bytes for export.
	 */
	public function read_bytes( string $filename ): string {
		$path = $this->absolute_path( $filename );
		$bytes = file_get_contents( $path );
		if ( $bytes === false || $bytes === '' ) {
			throw new StudioException( 'Could not read font: ' . $filename, 'font_read_failed' );
		}
		return $bytes;
	}

	public function delete( string $filename ): void {
		$name = $this->safe_name( $filename );
		if ( $name === '' ) {
			throw new StudioException( 'Unknown font file.', 'font_missing' );
		}
		$removed = false;
		$write_fail = false;
		foreach ( [ $this->dir(), $this->legacy_dir() ] as $dir ) {
			$result = $this->delete_in( $dir, $name );
			if ( $result === 'ok' ) {
				$removed = true;
			} elseif ( $result === 'denied' ) {
				$write_fail = true;
			}
		}
		if ( $removed ) {
			return;
		}
		if ( $write_fail ) {
			throw new StudioException( 'Could not delete font. Folder must be writable by PHP (chmod 775, owner = PHP user).', 'font_write_failed' );
		}
		throw new StudioException( 'Font not found: ' . $name, 'font_missing' );
	}

	/**
	 * @return array<string, mixed>
	 */
	public function status(): array {
		$this->migrate_from_plugin();
		$dir      = $this->dir();
		$exists   = is_dir( $dir );
		$parent   = dirname( $dir );
		$writable = $exists ? is_writable( $dir ) : is_writable( $parent );
		$mode     = '';
		if ( $exists ) {
			$perms = fileperms( $dir );
			$mode  = $perms !== false ? substr( sprintf( '%o', $perms ), -4 ) : '';
		}
		return [
			'path'      => $dir,
			'relative'  => $this->relative( $dir ),
			'url'       => $this->url(),
			'exists'    => $exists,
			'writable'  => $writable,
			'mode'      => $mode,
			'php_user'  => $this->php_user(),
			'need_mode' => '775',
			'need_user' => 'same as the PHP / web-server user (often www-data or nginx)',
		];
	}

	private function ensure_dir(): string {
		$this->migrate_from_plugin();
		$dir = $this->dir();
		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			throw new StudioException( 'Could not create uploads/easy-mcp-image-studio/fonts/. chmod 775 and chown to the PHP user.', 'font_write_failed' );
		}
		$this->silence_dir( dirname( $dir ) );
		$this->silence_dir( $dir );
		return $dir;
	}

	/**
	 * Copy bundled symbol/emoji fallback fonts from plugin assets/fonts/
	 * into uploads. Safe to call repeatedly; skips files that already exist.
	 * Called on activation and once per request via migrate_from_plugin.
	 */
	public function ensure_bundled_fonts(): void {
		$this->migrate_from_plugin();
	}

	private function migrate_from_plugin(): void {
		if ( self::$migrated ) {
			return;
		}
		self::$migrated = true;
		$src = $this->legacy_dir();
		if ( ! is_dir( $src ) ) {
			return;
		}
		$names = [];
		foreach ( scandir( $src ) ?: [] as $name ) {
			if ( $this->safe_name( $name ) === $name && is_readable( $src . '/' . $name ) ) {
				$names[] = $name;
			}
		}
		if ( $names === [] ) {
			return;
		}
		$dest = $this->dir();
		if ( ! is_dir( $dest ) && ! wp_mkdir_p( $dest ) ) {
			return;
		}
		$this->silence_dir( dirname( $dest ) );
		$this->silence_dir( $dest );
		foreach ( $names as $name ) {
			$to = $dest . '/' . $name;
			if ( is_file( $to ) ) {
				continue;
			}
			@copy( $src . '/' . $name, $to );
		}
	}

	/**
	 * @return 'ok'|'missing'|'denied'
	 */
	private function delete_in( string $dir, string $name ): string {
		$path = $dir . '/' . $name;
		$real_dir = is_dir( $dir ) ? realpath( $dir ) : false;
		$real     = is_readable( $path ) ? realpath( $path ) : false;
		if ( $real_dir === false || $real === false || strpos( $real, $real_dir ) !== 0 ) {
			return 'missing';
		}
		wp_delete_file( $real );
		if ( ! file_exists( $real ) ) {
			return 'ok';
		}
		$ok = @unlink( $real );
		if ( $ok && ! file_exists( $real ) ) {
			return 'ok';
		}
		return 'denied';
	}

	private function silence_dir( string $dir ): void {
		$index = rtrim( $dir, '/\\' ) . '/index.php';
		if ( is_dir( $dir ) && ! file_exists( $index ) ) {
			file_put_contents( $index, "<?php\n// Silence is golden.\n" );
		}
	}

	private function relative( string $dir ): string {
		$abs = (string) ( defined( 'ABSPATH' ) ? ABSPATH : '' );
		if ( $abs !== '' && strpos( $dir, $abs ) === 0 ) {
			return ltrim( str_replace( '\\', '/', substr( $dir, strlen( $abs ) ) ), '/' ) . '/';
		}
		return 'wp-content/uploads/easy-mcp-image-studio/fonts/';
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
