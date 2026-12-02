<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Admin;

final class StudioPage {

	private const SLUG = 'emis-image-studio';

	public function register(): void {
		add_action( 'admin_menu', [ $this, 'add_menu' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_assets' ] );
		add_filter( 'admin_body_class', [ $this, 'body_class' ] );
	}

	public function body_class( string $classes ): string {
		if ( $this->current_page() === 'library' ) {
			$classes .= ' upload-php media-grid-view';
		}
		return $classes;
	}

	public function add_menu(): void {
		add_menu_page(
			'Image Studio',
			'Image Studio',
			'upload_files',
			self::SLUG,
			[ $this, 'render_pick' ],
			'dashicons-format-image',
			58
		);
		add_submenu_page( self::SLUG, 'Pick', 'Pick', 'upload_files', self::SLUG, [ $this, 'render_pick' ] );
		add_submenu_page( self::SLUG, 'Generate', 'Generate', 'upload_files', self::SLUG . '-generate', [ $this, 'render_generate' ] );
		add_submenu_page( self::SLUG, 'Library', 'Library', 'upload_files', self::SLUG . '-library', [ $this, 'render_library' ] );
		add_submenu_page( self::SLUG, 'History', 'History', 'upload_files', self::SLUG . '-history', [ $this, 'render_history' ] );
		add_submenu_page( self::SLUG, 'Settings', 'Settings', 'manage_options', self::SLUG . '-settings', [ $this, 'render_settings' ] );
	}

	public function enqueue_assets( string $hook ): void {
		if ( strpos( $hook, 'emis-image-studio' ) === false ) {
			return;
		}
		$page = $this->current_page();
		$deps = [];
		if ( $page === 'library' ) {
			wp_enqueue_media();
			wp_enqueue_script( 'media-grid' );
			wp_enqueue_script( 'media' );
			$admin_path = wp_parse_url( self_admin_url(), PHP_URL_PATH );
			wp_localize_script(
				'media-grid',
				'_wpMediaGridSettings',
				[
					'adminUrl'  => is_string( $admin_path ) ? $admin_path : '/wp-admin/',
					'queryVars' => (object) [],
				]
			);
			wp_add_inline_script(
				'media-grid',
				'if(window.wp&&wp.media&&wp.media.view&&wp.media.view.MediaFrame&&wp.media.view.MediaFrame.Manage){wp.media.view.MediaFrame.Manage.prototype.startHistory=function(){};wp.media.view.MediaFrame.Manage.prototype.fixPosition=function(){};}',
				'after'
			);
			$deps = [ 'jquery', 'wp-plupload', 'media-grid', 'media' ];
		}
		wp_enqueue_style(
			'emis-admin',
			EMIS_PLUGIN_URL . 'assets/admin.css',
			[],
			EMIS_VERSION
		);
		wp_enqueue_script(
			'emis-admin',
			EMIS_PLUGIN_URL . 'assets/admin.js',
			$deps,
			EMIS_VERSION,
			true
		);
		wp_localize_script(
			'emis-admin',
			'EMIS',
			[
				'root'      => rest_url( 'easy-mcp-image-studio/v1/' ),
				'nonce'     => wp_create_nonce( 'wp_rest' ),
				'page'      => $this->current_page(),
				'pluginUrl' => EMIS_PLUGIN_URL,
			]
		);
	}

	public function render_pick(): void {
		$this->shell(
			'Pick',
			__( 'Search Wikimedia or Unsplash. Save to the WordPress media library with strip/unify for this run.', 'easy-mcp-image-studio' )
		);
		?>
			<section class="emis-panel" data-panel="pick">
				<div class="emis-lib-layout">
					<div class="emis-lib-main">
						<div class="emis-row">
							<label><?php echo esc_html__( 'Service', 'easy-mcp-image-studio' ); ?>
								<select id="emis-pick-service"></select>
							</label>
							<label><?php echo esc_html__( 'Count', 'easy-mcp-image-studio' ); ?>
								<input type="number" id="emis-pick-count" min="1" max="30" value="12" />
							</label>
							<label><?php echo esc_html__( 'Orientation', 'easy-mcp-image-studio' ); ?>
								<select id="emis-pick-orientation">
									<option value="landscape">landscape</option>
									<option value="portrait">portrait</option>
									<option value="squarish">squarish</option>
								</select>
							</label>
						</div>
						<label class="emis-block"><?php echo esc_html__( 'Search words', 'easy-mcp-image-studio' ); ?>
							<input type="text" class="regular-text" id="emis-pick-query" placeholder="berlin night rain" />
						</label>
						<p><button type="button" class="button button-primary" id="emis-pick-go"><?php echo esc_html__( 'Search', 'easy-mcp-image-studio' ); ?></button></p>
						<div class="emis-grid emis-dynamic" id="emis-pick-grid"></div>
					</div>
					<aside class="emis-lib-side">
						<?php
						$this->pipe_flags(
							'pick',
							__( 'When you save a result to media', 'easy-mcp-image-studio' ),
							__( 'These options run only when you click Save to media on a card. Search itself does not change files. Unsplash credit stays in the caption, not in the file.', 'easy-mcp-image-studio' )
						);
						?>
					</aside>
				</div>
			</section>
		<?php
		$this->shell_end();
	}

	public function render_generate(): void {
		$this->shell(
			'Generate',
			__( 'OpenAI, Grok, or Replicate. Size as a picture. Strip/unify run when saving to media.', 'easy-mcp-image-studio' )
		);
		?>
			<section class="emis-panel" data-panel="generate">
				<div class="emis-lib-layout">
					<div class="emis-lib-main">
						<div class="emis-row">
							<label><?php echo esc_html__( 'Provider', 'easy-mcp-image-studio' ); ?>
								<select id="emis-gen-provider"></select>
							</label>
							<label><?php echo esc_html__( 'Model', 'easy-mcp-image-studio' ); ?>
								<select id="emis-gen-model"></select>
							</label>
						</div>
						<label class="emis-block"><?php echo esc_html__( 'Prompt', 'easy-mcp-image-studio' ); ?>
							<textarea id="emis-gen-prompt" rows="8" class="large-text"></textarea>
						</label>
						<p class="description" id="emis-gen-size-hint"><?php echo esc_html__( 'Size as a picture. OpenAI uses pixels. Grok: frame, then 1k/2k. Replicate: frame, then megapixels.', 'easy-mcp-image-studio' ); ?></p>
						<div class="emis-sizes emis-dynamic is-busy" id="emis-gen-sizes"></div>
						<div class="emis-row emis-grok-geo is-hidden" id="emis-gen-res">
							<label><?php echo esc_html__( 'Resolution', 'easy-mcp-image-studio' ); ?>
								<select id="emis-gen-k"></select>
							</label>
						</div>
						<div class="emis-row emis-replicate-geo is-hidden" id="emis-gen-replicate">
							<label><?php echo esc_html__( 'Megapixels', 'easy-mcp-image-studio' ); ?>
								<select id="emis-gen-pixels"></select>
							</label>
							<p class="emis-cost" id="emis-gen-cost"></p>
						</div>
						<div class="emis-actions">
							<button type="button" class="button button-primary" id="emis-gen-go"><?php echo esc_html__( 'Generate', 'easy-mcp-image-studio' ); ?></button>
							<label class="emis-inline emis-save-flag">
								<input type="checkbox" id="emis-gen-save" checked />
								<?php echo esc_html__( 'Save to media library', 'easy-mcp-image-studio' ); ?>
							</label>
						</div>
						<p class="description"><?php echo esc_html__( 'Off: generate only, no file in the library. On: save and run the pipeline on the right.', 'easy-mcp-image-studio' ); ?></p>
						<div class="emis-result emis-dynamic" id="emis-gen-result"></div>
					</div>
					<aside class="emis-lib-side">
						<?php
						$this->pipe_flags(
							'gen',
							__( 'When you save a result to media', 'easy-mcp-image-studio' ),
							__( 'Strip and unify run only if the file is written to the WordPress media library. Amounts are in Settings. The API preview is the raw image until it is saved.', 'easy-mcp-image-studio' )
						);
						?>
					</aside>
				</div>
			</section>
		<?php
		$this->shell_end();
	}

	public function render_library(): void {
		$this->shell(
			'Library',
			__( 'Same media library as Media → Library. Upload and browse here. Pipeline runs on new uploads (if checked) and on Bulk select → Apply.', 'easy-mcp-image-studio' ),
			true
		);
		?>
			<section class="emis-panel" data-panel="library">
				<div class="emis-lib-layout">
					<div class="emis-lib-main">
						<div id="wp-media-grid" class="emis-dynamic"></div>
					</div>
					<aside class="emis-lib-side">
						<?php
						$this->pipe_flags(
							'lib',
							__( 'When you save a result to media', 'easy-mcp-image-studio' ),
							__( 'Runs on files you drop/upload here, and when you click Bulk select, choose items, then Apply pipeline. Attachment IDs stay. Images become JPEG. Strength is in Settings.', 'easy-mcp-image-studio' )
						);
						?>
						<div class="emis-actions">
							<button type="button" class="button button-primary" id="emis-lib-apply"><?php echo esc_html__( 'Apply pipeline to selected', 'easy-mcp-image-studio' ); ?></button>
						</div>
						<div id="emis-lib-apply-result"></div>
						<p class="description"><?php echo esc_html__( 'Bulk select → tick files → Apply. The same media ID stays; the file on disk is rewritten as JPEG (not a new attachment).', 'easy-mcp-image-studio' ); ?></p>
					</aside>
				</div>
			</section>
		<?php
		$this->shell_end();
	}

	public function render_history(): void {
		$this->shell(
			'History',
			__( 'Studio log only. Does not delete media files. Wipe everything from Settings.', 'easy-mcp-image-studio' )
		);
		?>
			<section class="emis-panel" data-panel="history">
				<div class="emis-hist-bar">
					<div class="emis-hist-filters" id="emis-hist-filters"></div>
					<div class="emis-hist-pager" id="emis-hist-pager"></div>
				</div>
				<div class="emis-hist-list-head">
					<label class="emis-hist-select-head">
						<input type="checkbox" id="emis-hist-all" />
						<?php echo esc_html__( 'Select', 'easy-mcp-image-studio' ); ?>
					</label>
					<button type="button" class="button emis-danger is-hidden" id="emis-hist-delete"><?php echo esc_html__( 'Delete', 'easy-mcp-image-studio' ); ?></button>
				</div>
				<div id="emis-history" class="emis-dynamic is-busy"></div>
			</section>
		<?php
		$this->shell_end();
	}

	public function render_settings(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$this->shell(
			'Settings',
			__( 'Keys stay on the server. Constants EMIS_* in wp-config override dashboard values. Empty key fields keep the stored secret.', 'easy-mcp-image-studio' )
		);
		?>
			<section class="emis-panel" data-panel="settings">
				<div id="emis-settings-form" class="emis-dynamic is-busy"></div>
				<p><button type="button" class="button button-primary" id="emis-settings-save"><?php echo esc_html__( 'Save settings', 'easy-mcp-image-studio' ); ?></button></p>
			</section>
		<?php
		$this->shell_end();
	}

	private function current_page(): string {
		$page = isset( $_GET['page'] ) ? sanitize_key( (string) wp_unslash( $_GET['page'] ) ) : self::SLUG;
		$map  = [
			self::SLUG                => 'pick',
			self::SLUG . '-generate'  => 'generate',
			self::SLUG . '-library'   => 'library',
			self::SLUG . '-history'   => 'history',
			self::SLUG . '-settings'  => 'settings',
		];
		return isset( $map[ $page ] ) ? $map[ $page ] : 'pick';
	}

	private function shell( string $title, string $lead, bool $add_media = false ): void {
		if ( ! current_user_can( 'upload_files' ) ) {
			return;
		}
		?>
		<div class="wrap emis-page<?php echo $add_media ? ' emis-page-library' : ''; ?>">
			<?php if ( $add_media ) : ?>
				<h1 class="wp-heading-inline"><?php echo esc_html( $title ); ?></h1>
				<a href="<?php echo esc_url( admin_url( 'media-new.php' ) ); ?>" class="page-title-action aria-button-if-js"><?php echo esc_html__( 'Add Media File', 'easy-mcp-image-studio' ); ?></a>
			<?php else : ?>
				<div class="emis-head">
					<h1><?php echo esc_html( $title ); ?></h1>
				</div>
			<?php endif; ?>
			<hr class="wp-header-end" />
			<p><?php echo esc_html( $lead ); ?></p>
			<p class="emis-status" id="emis-status"></p>
		<?php
	}

	private function shell_end(): void {
		echo '</div>';
	}

	private function pipe_flags( string $prefix, string $title, string $explain ): void {
		?>
		<div class="emis-group emis-pipe-box">
			<h2><?php echo esc_html( $title ); ?></h2>
			<p class="description"><?php echo esc_html( $explain ); ?></p>
			<div class="emis-pipe-run">
				<label>
					<input type="checkbox" id="emis-<?php echo esc_attr( $prefix ); ?>-strip" checked />
					<span>
						<strong><?php echo esc_html__( 'Strip metadata', 'easy-mcp-image-studio' ); ?></strong>
						<span class="description"><?php echo esc_html__( 'Drop EXIF, XMP, IPTC, ICC, C2PA. Empty WordPress description. Re-encode JPEG.', 'easy-mcp-image-studio' ); ?></span>
					</span>
				</label>
				<label>
					<input type="checkbox" id="emis-<?php echo esc_attr( $prefix ); ?>-unify" checked />
					<span>
						<strong><?php echo esc_html__( 'Unify pixels', 'easy-mcp-image-studio' ); ?></strong>
						<span class="description"><?php echo esc_html__( 'Crop, micro-rotate, off-standard size, light color/grain so reverse-search is not a 1:1 copy. Strength is in Settings.', 'easy-mcp-image-studio' ); ?></span>
					</span>
				</label>
				<label>
					<input type="checkbox" id="emis-<?php echo esc_attr( $prefix ); ?>-rename" />
					<span>
						<strong><?php echo esc_html__( 'Change filename', 'easy-mcp-image-studio' ); ?></strong>
						<span class="description"><?php echo esc_html__( 'Off: keep the name (extension may become .jpg). On: new unique filename so CDN/browser cache cannot reuse the old path.', 'easy-mcp-image-studio' ); ?></span>
					</span>
				</label>
				<label>
					<input type="checkbox" id="emis-<?php echo esc_attr( $prefix ); ?>-caption" />
					<span>
						<strong><?php echo esc_html__( 'Caption text', 'easy-mcp-image-studio' ); ?></strong>
						<span class="description"><?php echo esc_html__( 'Draw default text from Settings for this page (font, size, color, stroke, relative % or fixed px). MCP caption_* on a call replaces those defaults.', 'easy-mcp-image-studio' ); ?></span>
					</span>
				</label>
				<label class="emis-caption-override">
					<span><?php echo esc_html__( 'Custom caption', 'easy-mcp-image-studio' ); ?></span>
					<textarea id="emis-<?php echo esc_attr( $prefix ); ?>-caption-text" rows="6" placeholder="<?php echo esc_attr__( 'Empty = use Settings default', 'easy-mcp-image-studio' ); ?>"></textarea>
				</label>
			</div>
		</div>
		<?php
	}
}
