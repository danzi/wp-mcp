<?php
/**
 * Plugin Name:       Easy MCP Grids
 * Plugin URI:        https://notatabooo.com
 * Description:       Named spreadsheets in the database. Admin sheet editor, MCP cell/column/row/style tools, CSV / Excel / JSON import and export.
 * Version:           1.3.15
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Site Owner
 * License:           GPL-2.0-or-later
 * Text Domain:       easy-mcp-grids
 */

declare(strict_types=1);

namespace EasyMCP\Grids;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'EMG_VERSION', '1.3.15' );
define( 'EMG_PLUGIN_FILE', __FILE__ );
define( 'EMG_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'EMG_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once EMG_PLUGIN_DIR . 'src/Infrastructure/Autoloader.php';
Autoloader::register();

register_activation_hook(
	__FILE__,
	static function (): void {
		( new Infrastructure\Schema\InstallSchema() )->install();
	}
);

add_action(
	'plugins_loaded',
	static function (): void {
		$container = new Infrastructure\Container();
		$container->boot();
	}
);
