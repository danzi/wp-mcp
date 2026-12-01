<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio;

final class Autoloader {

	public static function register(): void {
		spl_autoload_register( static function ( string $class ): void {
			$prefix = 'EasyMCP\\ImageStudio\\';
			if ( strpos( $class, $prefix ) !== 0 ) {
				return;
			}
			$relative = substr( $class, strlen( $prefix ) );
			$file     = EMIS_PLUGIN_DIR . 'src/' . str_replace( '\\', '/', $relative ) . '.php';
			if ( is_readable( $file ) ) {
				require_once $file;
			}
		} );
	}
}
