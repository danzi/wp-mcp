<?php
declare(strict_types=1);

namespace EasyMCP\Grids\Admin;

use EasyMCP\Grids\Domain\Logger\LoggerInterface;

final class HelperApp {

	public const QUERY_VAR = 'emg_app';
	private const REWRITE_OPTION = 'emg_helper_rewrite';
	private const REWRITE_VER    = 1;

	private LoggerInterface $logger;

	public function __construct( LoggerInterface $logger ) {
		$this->logger = $logger;
	}

	public function register(): void {
		add_action( 'init', [ $this, 'register_rewrite' ] );
		add_filter( 'query_vars', [ $this, 'query_vars' ] );
		add_action( 'template_redirect', [ $this, 'dispatch' ], 0 );
		add_filter( 'login_redirect', [ $this, 'login_redirect' ], 10, 3 );
		add_action( 'login_init', [ $this, 'login_noindex' ] );
	}

	public function register_rewrite(): void {
		add_rewrite_rule( '^emg-app/?$', 'index.php?' . self::QUERY_VAR . '=app', 'top' );
		add_rewrite_rule( '^emg-app/manifest\.webmanifest$', 'index.php?' . self::QUERY_VAR . '=manifest', 'top' );
		add_rewrite_rule( '^emg-app/sw\.js$', 'index.php?' . self::QUERY_VAR . '=sw', 'top' );
		if ( (int) get_option( self::REWRITE_OPTION, 0 ) < self::REWRITE_VER ) {
			flush_rewrite_rules( false );
			update_option( self::REWRITE_OPTION, self::REWRITE_VER, false );
			$this->logger->debug( 'Flushed helper app rewrite rules.' );
		}
	}

	/**
	 * @param array<int, string> $vars
	 * @return array<int, string>
	 */
	public function query_vars( array $vars ): array {
		$vars[] = self::QUERY_VAR;
		return $vars;
	}

	public function dispatch(): void {
		$mode = $this->mode();
		if ( $mode === '' ) {
			return;
		}
		if ( $mode === 'manifest' ) {
			$this->send_manifest();
		}
		if ( $mode === 'sw' ) {
			$this->send_sw();
		}
		if ( $mode === 'app' ) {
			$this->send_app();
		}
	}

	public function login_redirect( $redirect, $requested, $user ) {
		$to = is_string( $requested ) ? $requested : '';
		if ( $to !== '' && $this->url_is_helper( $to ) ) {
			return $to;
		}
		return $redirect;
	}

	public function login_noindex(): void {
		$to = isset( $_REQUEST['redirect_to'] ) ? esc_url_raw( wp_unslash( (string) $_REQUEST['redirect_to'] ) ) : '';
		if ( $to !== '' && $this->url_is_helper( $to ) ) {
			nocache_headers();
			header( 'X-Robots-Tag: noindex, nofollow', true );
		}
	}

	public static function app_url(): string {
		if ( (string) get_option( 'permalink_structure' ) !== '' ) {
			return home_url( '/emg-app/' );
		}
		return add_query_arg( self::QUERY_VAR, 'app', home_url( '/' ) );
	}

	public static function manifest_url(): string {
		if ( (string) get_option( 'permalink_structure' ) !== '' ) {
			return home_url( '/emg-app/manifest.webmanifest' );
		}
		return add_query_arg( self::QUERY_VAR, 'manifest', home_url( '/' ) );
	}

	public static function sw_url(): string {
		if ( (string) get_option( 'permalink_structure' ) !== '' ) {
			return home_url( '/emg-app/sw.js' );
		}
		return add_query_arg( self::QUERY_VAR, 'sw', home_url( '/' ) );
	}

	private function mode(): string {
		$raw = get_query_var( self::QUERY_VAR, '' );
		if ( ! is_string( $raw ) || $raw === '' ) {
			if ( isset( $_GET[ self::QUERY_VAR ] ) ) {
				$raw = (string) wp_unslash( $_GET[ self::QUERY_VAR ] );
			}
		}
		$mode = sanitize_key( $raw );
		if ( $mode === 'app' || $mode === 'manifest' || $mode === 'sw' ) {
			return $mode;
		}
		return '';
	}

	private function url_is_helper( string $url ): bool {
		return strpos( $url, 'emg-app' ) !== false || strpos( $url, self::QUERY_VAR . '=' ) !== false;
	}

	private function send_manifest(): void {
		nocache_headers();
		header( 'Content-Type: application/manifest+json; charset=utf-8' );
		header( 'X-Robots-Tag: noindex, nofollow', true );
		$icon = EMG_PLUGIN_URL . 'assets/helper/icons/icon128.png';
		echo wp_json_encode(
			[
				'name'             => 'Grid Helper',
				'short_name'       => 'Grids',
				'start_url'        => self::app_url(),
				'scope'            => self::app_url(),
				'display'          => 'standalone',
				'background_color' => '#1a1a1a',
				'theme_color'      => '#1a1a1a',
				'icons'            => [
					[
						'src'   => $icon,
						'sizes' => '128x128',
						'type'  => 'image/png',
					],
				],
			]
		);
		exit;
	}

	private function send_sw(): void {
		$path = EMG_PLUGIN_DIR . 'assets/helper/sw.js';
		if ( ! is_readable( $path ) ) {
			status_header( 404 );
			exit;
		}
		header( 'Content-Type: application/javascript; charset=utf-8' );
		header( 'X-Robots-Tag: noindex, nofollow', true );
		header( 'Service-Worker-Allowed: /emg-app/' );
		header( 'Cache-Control: no-cache' );
		$js = (string) file_get_contents( $path );
		$js = str_replace(
			'__EMG_HELPER_CACHE__',
			'emg-helper-' . EMG_VERSION,
			$js
		);
		echo $js;
		exit;
	}

	private function send_app(): void {
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow', true );
		if ( ! is_user_logged_in() ) {
			wp_safe_redirect( wp_login_url( self::app_url() ) );
			exit;
		}
		if ( ! current_user_can( 'edit_posts' ) ) {
			status_header( 403 );
			$this->logger->debug( 'Helper app denied.', [ 'user' => get_current_user_id() ] );
			$this->render_denied();
			exit;
		}
		$this->render_app();
		exit;
	}

	private function render_denied(): void {
		echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8" /><meta name="robots" content="noindex,nofollow" /><meta name="viewport" content="width=device-width,initial-scale=1" /><title>Grid Helper</title></head><body style="background:#1a1a1a;color:#eee;font-family:system-ui;padding:24px">';
		echo '<p>' . esc_html__( 'This app needs a WordPress account that can edit posts.', 'easy-mcp-grids' ) . '</p>';
		echo '</body></html>';
	}

	private function render_app(): void {
		$css_panel = EMG_PLUGIN_URL . 'assets/helper/panel.css?ver=' . rawurlencode( EMG_VERSION );
		$css_app   = EMG_PLUGIN_URL . 'assets/helper/app.css?ver=' . rawurlencode( EMG_VERSION );
		$js        = EMG_PLUGIN_URL . 'assets/helper/app.js?ver=' . rawurlencode( EMG_VERSION );
		$icon      = EMG_PLUGIN_URL . 'assets/helper/icons/icon128.png';
		$config    = [
			'root'    => rest_url( 'easy-mcp-grids/v1/' ),
			'nonce'   => wp_create_nonce( 'wp_rest' ),
			'swUrl'   => self::sw_url(),
			'appUrl'  => self::app_url(),
			'user'    => wp_get_current_user()->user_login,
		];
		$json = wp_json_encode( $config );
		if ( ! is_string( $json ) ) {
			throw new \RuntimeException( 'Helper config encode failed' );
		}
		?>
<!DOCTYPE html>
<html lang="en" class="emg-helper">
<head>
	<meta charset="utf-8" />
	<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover" />
	<meta name="robots" content="noindex, nofollow" />
	<meta name="apple-mobile-web-app-capable" content="yes" />
	<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent" />
	<meta name="theme-color" content="#1a1a1a" />
	<title>Grid Helper</title>
	<link rel="manifest" href="<?php echo esc_url( self::manifest_url() ); ?>" />
	<link rel="apple-touch-icon" href="<?php echo esc_url( $icon ); ?>" />
	<link rel="icon" href="<?php echo esc_url( $icon ); ?>" />
	<link rel="stylesheet" href="<?php echo esc_url( $css_panel ); ?>" />
	<link rel="stylesheet" href="<?php echo esc_url( $css_app ); ?>" />
</head>
<body class="emg-helper">
	<div class="fh-root emg-helper-root">
		<header class="fh-head emg-helper-head">
			<div class="fh-title">Grid Helper</div>
			<div class="fh-head-actions">
				<button type="button" class="fh-icon-btn" id="emg-helper-settings-btn" title="Grid">Grid</button>
				<button type="button" class="fh-icon-btn" id="emg-helper-reload" title="Reload">↻</button>
			</div>
		</header>
		<div class="emg-helper-body" id="emg-helper-body"></div>
		<section class="emg-helper-settings is-hidden" id="emg-helper-settings" hidden>
			<p class="fh-muted" style="font-weight:600">Anchor (last matching row)</p>
			<label>Field name
				<input class="fh-input" type="text" id="gridAnchorField" placeholder="done" />
			</label>
			<label>Operator
				<select class="fh-select" id="gridAnchorOp">
					<option value="eq">equals</option>
					<option value="neq">not equals</option>
					<option value="contains">contains</option>
					<option value="empty">is empty</option>
					<option value="notempty">is not empty</option>
				</select>
			</label>
			<label>Value
				<input class="fh-input" type="text" id="gridAnchorValue" placeholder="1" />
			</label>
			<div class="emg-helper-settings-row">
				<label>Rows before
					<input class="fh-input" type="number" id="gridWindowBefore" min="0" max="100" step="1" />
				</label>
				<label>Rows after
					<input class="fh-input" type="number" id="gridWindowAfter" min="0" max="100" step="1" />
				</label>
			</div>
			<p class="fh-muted" style="font-weight:600">List card</p>
			<label>Thumbnail field
				<input class="fh-input" type="text" id="gridThumbField" placeholder="pin_image_url" />
			</label>
			<label>Title field
				<input class="fh-input" type="text" id="gridTitleField" placeholder="title" />
			</label>
			<label>Description field
				<input class="fh-input" type="text" id="gridDescriptionField" placeholder="description" />
			</label>
			<p class="fh-muted" style="font-weight:600">Search and fields</p>
			<label>Search columns
				<textarea class="fh-input" id="gridSearchColumns" rows="2" placeholder="title, description"></textarea>
			</label>
			<label>Display fields order
				<textarea class="fh-input" id="gridDisplayFields" rows="3" placeholder="id, title, description, done"></textarea>
			</label>
			<label>Editable fields
				<input class="fh-input" type="text" id="gridEditableFields" placeholder="done" />
			</label>
			<label>Fetch per page
				<input class="fh-input" type="number" id="gridListPerPage" min="10" max="2000" step="10" />
			</label>
			<label>Refresh (seconds, 0 = off)
				<input class="fh-input" type="number" id="panelRefreshSec" min="0" max="300" step="1" />
			</label>
			<button type="button" class="fh-btn fh-btn-primary fh-btn-block" id="emg-helper-settings-save">Save</button>
		</section>
	</div>
	<script>window.EMG_HELPER = <?php echo $json; ?>;</script>
	<script src="<?php echo esc_url( $js ); ?>"></script>
</body>
</html>
		<?php
	}
}
