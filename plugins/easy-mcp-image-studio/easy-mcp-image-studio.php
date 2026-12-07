<?php
/**
 * Plugin Name:       Easy MCP Image Studio
 * Plugin URI:        https://notatabooo.com
 * Description:       Pick stock photos (Wikimedia, Unsplash) or generate images (OpenAI, Grok, Replicate). MCP + REST proxy, dashboard, history, save to media.
 * Version:           1.1.139
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Site Owner
 * License:           GPL-2.0-or-later
 * Text Domain:       easy-mcp-image-studio
 */

declare(strict_types=1);

namespace EasyMCP\ImageStudio;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'EMIS_VERSION', '1.1.139' );
define( 'EMIS_PLUGIN_FILE', __FILE__ );
define( 'EMIS_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'EMIS_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once EMIS_PLUGIN_DIR . 'src/Infrastructure/Autoloader.php';
Autoloader::register();

add_action( 'plugins_loaded', static function (): void {
	$container = new Infrastructure\Container();
	$container->boot();
} );
