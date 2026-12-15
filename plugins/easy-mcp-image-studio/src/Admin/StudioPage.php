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
		add_submenu_page( self::SLUG, 'Smart Layout', 'Smart Layout', 'upload_files', self::SLUG . '-layout', [ $this, 'render_layout' ] );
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
						<p class="description"><?php echo esc_html__( 'Bulk select → tick files → Apply. By default the same media ID is rewritten as JPEG. Enable “Create new file” to keep the original and add a new attachment.', 'easy-mcp-image-studio' ); ?></p>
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

	public function render_layout(): void {
		$this->shell(
			'Smart Layout',
			__( 'Named presets for text and image zones. Mark captions with a role; geometry comes from the preset when enabled on the channel. Drag zones on the canvas or edit properties on the right. Kind adaptive adjusts text contrast on the image.', 'easy-mcp-image-studio' )
		);
		?>
			<section class="emis-panel" data-panel="layout">
				<div class="emis-lib-layout emis-layout-page">
					<div class="emis-lib-main">
						<div class="emis-layout-list-panel">
							<h2><?php echo esc_html__( 'Presets', 'easy-mcp-image-studio' ); ?></h2>
							<p class="emis-layout-list-actions">
								<button type="button" class="button button-primary" id="emis-layout-new"><?php echo esc_html__( 'New preset', 'easy-mcp-image-studio' ); ?></button>
								<button type="button" class="button" id="emis-layout-duplicate" title="<?php echo esc_attr__( 'Duplicate the preset open in the editor (new id/name)', 'easy-mcp-image-studio' ); ?>"><?php echo esc_html__( 'Duplicate preset', 'easy-mcp-image-studio' ); ?></button>
								<button type="button" class="button" id="emis-layout-refresh"><?php echo esc_html__( 'Refresh', 'easy-mcp-image-studio' ); ?></button>
								<button type="button" class="button" id="emis-layout-export-all" title="<?php echo esc_attr__( 'Download all presets as JSON', 'easy-mcp-image-studio' ); ?>"><?php echo esc_html__( 'Export all', 'easy-mcp-image-studio' ); ?></button>
								<button type="button" class="button" id="emis-layout-export-one" title="<?php echo esc_attr__( 'Download the preset open in the editor', 'easy-mcp-image-studio' ); ?>"><?php echo esc_html__( 'Export current', 'easy-mcp-image-studio' ); ?></button>
								<button type="button" class="button" id="emis-layout-import" title="<?php echo esc_attr__( 'Import presets from a JSON file', 'easy-mcp-image-studio' ); ?>"><?php echo esc_html__( 'Import…', 'easy-mcp-image-studio' ); ?></button>
								<input type="file" id="emis-layout-import-file" accept="application/json,.json" hidden />
							</p>
							<p class="description"><?php echo esc_html__( 'Export/import transfers Smart Layout presets (zones, roles, styles). Custom fonts: use Settings → Caption fonts → Export/Import fonts.', 'easy-mcp-image-studio' ); ?></p>
							<div id="emis-layout-list" class="emis-dynamic is-busy"></div>
						</div>
					</div>
					<aside class="emis-lib-side emis-layout-editor-side">
						<div id="emis-layout-editor" class="emis-layout-editor">
							<div class="emis-layout-header">
								<div class="emis-layout-header__fields">
									<label class="emis-layout-field"><?php echo esc_html__( 'Name', 'easy-mcp-image-studio' ); ?>
										<input type="text" id="emis-layout-name" class="regular-text" placeholder="Recipe 1:1" />
									</label>
									<label class="emis-layout-field"><?php echo esc_html__( 'Slug', 'easy-mcp-image-studio' ); ?>
										<input type="text" id="emis-layout-id" class="regular-text" placeholder="auto from name" />
									</label>
									<label class="emis-layout-field emis-layout-field--narrow"><?php echo esc_html__( 'Aspect', 'easy-mcp-image-studio' ); ?>
										<select id="emis-layout-aspect">
											<option value="*">* (global)</option>
											<option value="1:1">1:1</option>
											<option value="16:9">16:9</option>
											<option value="9:16">9:16</option>
											<option value="4:3">4:3</option>
											<option value="3:4">3:4</option>
											<option value="3:2">3:2</option>
											<option value="2:3">2:3</option>
										</select>
									</label>
									<label class="emis-layout-field emis-layout-field--narrow"><?php echo esc_html__( 'Kind', 'easy-mcp-image-studio' ); ?>
										<select id="emis-layout-kind">
											<option value="fixed">fixed</option>
											<option value="adaptive">adaptive</option>
										</select>
									</label>
									<div class="emis-layout-field emis-layout-field--checks">
										<label class="emis-layout-check"><input type="checkbox" id="emis-layout-default-aspect" /> <?php echo esc_html__( 'Default for aspect', 'easy-mcp-image-studio' ); ?></label>
										<label class="emis-layout-check"><input type="checkbox" id="emis-layout-default-global" /> <?php echo esc_html__( 'Global default', 'easy-mcp-image-studio' ); ?></label>
									</div>
								</div>
								<div class="emis-layout-header__actions">
									<button type="button" class="button" id="emis-layout-undo" title="Ctrl+Z" disabled><?php echo esc_html__( 'Undo', 'easy-mcp-image-studio' ); ?></button>
									<button type="button" class="button" id="emis-layout-redo" title="Ctrl+Y" disabled><?php echo esc_html__( 'Redo', 'easy-mcp-image-studio' ); ?></button>
									<button type="button" class="button button-primary" id="emis-layout-save">
										<span class="emis-layout-save__label"><?php echo esc_html__( 'Save', 'easy-mcp-image-studio' ); ?></span>
										<span id="emis-layout-unsaved" class="emis-layout-save__unsaved" aria-hidden="true">unsaved</span>
									</button>
									<button type="button" class="button" id="emis-layout-reset" title="<?php echo esc_attr__( 'Discard edits and restore the last saved version of this preset', 'easy-mcp-image-studio' ); ?>" disabled><?php echo esc_html__( 'Reset', 'easy-mcp-image-studio' ); ?></button>
									<button type="button" class="button" id="emis-layout-delete"><?php echo esc_html__( 'Delete', 'easy-mcp-image-studio' ); ?></button>
								</div>
							</div>

							<div class="emis-layout-workspace">
								<div class="emis-layout-canvas-wrap">
									<div class="emis-layout-canvas-toolbar">
										<div class="emis-layout-canvas-label"><?php echo esc_html__( 'Canvas — drag to move, handles to resize. Placeholder text shows style.', 'easy-mcp-image-studio' ); ?></div>
										<button type="button" class="button button-small" id="emis-layout-canvas-bg" title="<?php echo esc_attr__( 'Cycle canvas background to check shadows / contrast', 'easy-mcp-image-studio' ); ?>"><?php echo esc_html__( 'BG: white', 'easy-mcp-image-studio' ); ?></button>
										<button type="button" class="button button-small" id="emis-layout-canvas-alt" title="<?php echo esc_attr__( 'Toggle primary vs alternate colors / stroke / shadow on the canvas preview', 'easy-mcp-image-studio' ); ?>" aria-pressed="false"><?php echo esc_html__( 'Style: primary', 'easy-mcp-image-studio' ); ?></button>
									</div>
									<div id="emis-layout-canvas" class="emis-layout-canvas" data-bg="white" data-style="primary"></div>
								</div>
								<div class="emis-layout-props-col">
									<div class="emis-layout-zones-box">
										<div class="emis-layout-zones-toolbar">
											<strong><?php echo esc_html__( 'Zones', 'easy-mcp-image-studio' ); ?></strong>
											<span class="emis-layout-add-btns">
												<button type="button" class="button button-small" id="emis-layout-add-text"><?php echo esc_html__( '+ Text', 'easy-mcp-image-studio' ); ?></button>
												<button type="button" class="button button-small" id="emis-layout-add-image"><?php echo esc_html__( '+ Image', 'easy-mcp-image-studio' ); ?></button>
												<button type="button" class="button button-small" id="emis-layout-add-set"><?php echo esc_html__( '+ Image set', 'easy-mcp-image-studio' ); ?></button>
												<button type="button" class="button button-small emis-layout-paste-zone" id="emis-layout-zone-paste" title="<?php echo esc_attr__( 'Paste zone from clipboard into this preset', 'easy-mcp-image-studio' ); ?>" aria-label="<?php echo esc_attr__( 'Paste zone', 'easy-mcp-image-studio' ); ?>">📥 <?php echo esc_html__( 'Paste zone', 'easy-mcp-image-studio' ); ?></button>
											</span>
										</div>
										<div id="emis-layout-zone-list" class="emis-layout-zone-list"></div>
									</div>

									<div id="emis-layout-zone-form" class="emis-layout-zone-form" hidden>
										<div class="emis-layout-zone-form-head">
											<h3 id="emis-layout-zone-form-title"><?php echo esc_html__( 'Zone properties', 'easy-mcp-image-studio' ); ?></h3>
											<span class="emis-layout-zone-form-icons">
												<button type="button" class="button-link emis-layout-icon-btn" id="emis-layout-zone-copy" title="<?php echo esc_attr__( 'Copy zone (paste into another preset)', 'easy-mcp-image-studio' ); ?>" aria-label="<?php echo esc_attr__( 'Copy zone', 'easy-mcp-image-studio' ); ?>">📋</button>
												<button type="button" class="button-link emis-layout-icon-btn" id="emis-layout-zone-dup" title="<?php echo esc_attr__( 'Duplicate zone', 'easy-mcp-image-studio' ); ?>" aria-label="<?php echo esc_attr__( 'Duplicate', 'easy-mcp-image-studio' ); ?>">⧉</button>
												<button type="button" class="button-link emis-layout-icon-btn is-danger" id="emis-layout-zone-delete" title="<?php echo esc_attr__( 'Remove zone', 'easy-mcp-image-studio' ); ?>" aria-label="<?php echo esc_attr__( 'Remove', 'easy-mcp-image-studio' ); ?>">×</button>
											</span>
										</div>

										<div class="emis-layout-zone-grid">
											<label class="emis-layout-span-2 emis-inline">
												<input type="checkbox" id="emis-lz-active" checked />
												<?php echo esc_html__( 'Active (render content for this role)', 'easy-mcp-image-studio' ); ?>
											</label>
											<label><?php echo esc_html__( 'Role', 'easy-mcp-image-studio' ); ?>
												<select id="emis-lz-role">
													<option value="title">title</option>
													<option value="subtitle">subtitle</option>
													<option value="time">time</option>
													<option value="cta">cta</option>
													<option value="badge">badge</option>
													<option value="ingredient">ingredient</option>
													<option value="ingredients">ingredients</option>
													<option value="hero">hero</option>
													<option value="custom">custom…</option>
												</select>
											</label>
											<label id="emis-lz-role-custom-wrap" hidden><?php echo esc_html__( 'Custom role', 'easy-mcp-image-studio' ); ?>
												<input type="text" id="emis-lz-role-custom" class="regular-text" placeholder="my_role" />
											</label>
											<label><?php echo esc_html__( 'Type', 'easy-mcp-image-studio' ); ?>
												<select id="emis-lz-type">
													<option value="text">text</option>
													<option value="image">image</option>
													<option value="image_set">image_set</option>
												</select>
											</label>
											<label><?php echo esc_html__( 'Label', 'easy-mcp-image-studio' ); ?>
												<input type="text" id="emis-lz-label" class="regular-text" />
											</label>
											<label class="emis-layout-span-2" id="emis-lz-placeholder-wrap"><span id="emis-lz-placeholder-label"><?php echo esc_html__( 'Placeholder (canvas preview)', 'easy-mcp-image-studio' ); ?></span>
												<input type="text" id="emis-lz-placeholder" class="regular-text" placeholder="Type sample text to preview wrap / expand" />
												<span class="description" id="emis-lz-placeholder-hint"></span>
											</label>
											<label><?php echo esc_html__( 'Left %', 'easy-mcp-image-studio' ); ?>
												<input type="number" id="emis-lz-left" step="0.1" min="-200" max="300" />
											</label>
											<label><?php echo esc_html__( 'Top %', 'easy-mcp-image-studio' ); ?>
												<input type="number" id="emis-lz-top" step="0.1" min="-200" max="300" />
											</label>
											<label><?php echo esc_html__( 'Box W %', 'easy-mcp-image-studio' ); ?>
												<input type="number" id="emis-lz-box-w" step="0.1" min="1" max="100" />
											</label>
											<label><?php echo esc_html__( 'Box H %', 'easy-mcp-image-studio' ); ?>
												<input type="number" id="emis-lz-box-h" step="0.1" min="1" max="100" />
											</label>
											<label class="emis-layout-span-2 emis-inline">
												<input type="checkbox" id="emis-lz-float-pos" />
												<?php echo esc_html__( 'Floating position (random px each render)', 'easy-mcp-image-studio' ); ?>
											</label>
											<label><?php echo esc_html__( 'Float X min px', 'easy-mcp-image-studio' ); ?>
												<input type="number" id="emis-lz-float-x-min" step="1" min="-500" max="500" />
											</label>
											<label><?php echo esc_html__( 'Float X max px', 'easy-mcp-image-studio' ); ?>
												<input type="number" id="emis-lz-float-x-max" step="1" min="-500" max="500" />
											</label>
											<label><?php echo esc_html__( 'Float Y min px', 'easy-mcp-image-studio' ); ?>
												<input type="number" id="emis-lz-float-y-min" step="1" min="-500" max="500" />
											</label>
											<label><?php echo esc_html__( 'Float Y max px', 'easy-mcp-image-studio' ); ?>
												<input type="number" id="emis-lz-float-y-max" step="1" min="-500" max="500" />
											</label>
										</div>

										<div id="emis-lz-text-fields" hidden>
											<div class="emis-lz-group">
												<div class="emis-lz-group__title"><?php echo esc_html__( 'Type', 'easy-mcp-image-studio' ); ?></div>
												<div class="emis-layout-zone-grid">
													<label><?php echo esc_html__( 'Size px', 'easy-mcp-image-studio' ); ?>
														<input type="number" id="emis-lz-size" min="8" max="200" />
													</label>
													<label><?php echo esc_html__( 'Color (primary)', 'easy-mcp-image-studio' ); ?>
														<input type="color" id="emis-lz-color" />
													</label>
													<label><?php echo esc_html__( 'Color (alternate)', 'easy-mcp-image-studio' ); ?>
														<input type="color" id="emis-lz-color-alt" />
													</label>
													<label class="emis-inline"><input type="checkbox" id="emis-lz-adaptive-color" /> <?php echo esc_html__( 'Adaptive color', 'easy-mcp-image-studio' ); ?></label>
													<label class="emis-inline"><input type="checkbox" id="emis-lz-auto-alt" /> <?php echo esc_html__( 'Auto-pick alternates', 'easy-mcp-image-studio' ); ?></label>
													<button type="button" class="button-link" id="emis-lz-recalc-alt" title="<?php echo esc_attr__( 'Recalculate alternate colors from primary', 'easy-mcp-image-studio' ); ?>">↻ <?php echo esc_html__( 'Recalc', 'easy-mcp-image-studio' ); ?></button>
													<label><?php echo esc_html__( 'Font', 'easy-mcp-image-studio' ); ?>
														<select id="emis-lz-font"></select>
													</label>
													<label class="emis-font-custom-row" id="emis-lz-font-custom-row"><?php echo esc_html__( 'Custom file', 'easy-mcp-image-studio' ); ?>
														<select id="emis-lz-font-custom"></select>
													</label>
													<label class="emis-inline"><input type="checkbox" id="emis-lz-bold" /> <?php echo esc_html__( 'Bold', 'easy-mcp-image-studio' ); ?></label>
													<label class="emis-inline"><input type="checkbox" id="emis-lz-italic" /> <?php echo esc_html__( 'Italic', 'easy-mcp-image-studio' ); ?></label>
													<label class="emis-inline"><input type="checkbox" id="emis-lz-underline" /> <?php echo esc_html__( 'Underline', 'easy-mcp-image-studio' ); ?></label>
													<label><?php echo esc_html__( 'Opacity %', 'easy-mcp-image-studio' ); ?>
														<input type="number" id="emis-lz-opacity" min="0" max="100" />
													</label>
													<label><?php echo esc_html__( 'Direction', 'easy-mcp-image-studio' ); ?>
														<select id="emis-lz-text-direction">
															<option value="horizontal">horizontal →</option>
															<option value="vertical">vertical — one letter per line</option>
														</select>
													</label>
												</div>
											</div>
											<div class="emis-lz-group">
												<div class="emis-lz-group__title"><?php echo esc_html__( 'Stroke', 'easy-mcp-image-studio' ); ?></div>
												<div class="emis-layout-zone-grid">
													<label><?php echo esc_html__( 'Stroke px (primary)', 'easy-mcp-image-studio' ); ?>
														<input type="number" id="emis-lz-stroke" min="0" max="60" />
													</label>
													<label><?php echo esc_html__( 'Stroke color (primary)', 'easy-mcp-image-studio' ); ?>
														<input type="color" id="emis-lz-stroke-color" />
													</label>
													<label><?php echo esc_html__( 'Stroke px (alternate)', 'easy-mcp-image-studio' ); ?>
														<input type="number" id="emis-lz-stroke-alt" min="0" max="60" />
													</label>
													<label><?php echo esc_html__( 'Stroke color (alternate)', 'easy-mcp-image-studio' ); ?>
														<input type="color" id="emis-lz-stroke-color-alt" />
													</label>
													<label><?php echo esc_html__( 'Stroke opacity % (primary)', 'easy-mcp-image-studio' ); ?>
														<input type="number" id="emis-lz-stroke-opacity" min="0" max="100" />
													</label>
													<label><?php echo esc_html__( 'Stroke opacity % (alternate)', 'easy-mcp-image-studio' ); ?>
														<input type="number" id="emis-lz-stroke-opacity-alt" min="0" max="100" />
													</label>
												</div>
												<p class="description"><?php echo esc_html__( 'Stroke opacity is independent of fill opacity. Adaptive may use stroke (when stroke px &gt; 0, thickness at least 5px) instead of soft background — never both at once.', 'easy-mcp-image-studio' ); ?></p>
											</div>
											<div class="emis-lz-group">
												<div class="emis-lz-group__title"><?php echo esc_html__( 'Shadow', 'easy-mcp-image-studio' ); ?></div>
												<div class="emis-layout-zone-grid">
													<label><?php echo esc_html__( 'Shadow % (primary)', 'easy-mcp-image-studio' ); ?>
														<input type="number" id="emis-lz-shadow" min="0" max="100" />
													</label>
													<label><?php echo esc_html__( 'Angle (primary)', 'easy-mcp-image-studio' ); ?>
														<input type="number" id="emis-lz-shadow-angle" min="0" max="360" step="1" />
													</label>
													<label><?php echo esc_html__( 'Blur (primary)', 'easy-mcp-image-studio' ); ?>
														<input type="number" id="emis-lz-shadow-blur" min="0" max="80" />
													</label>
													<label><?php echo esc_html__( 'Offset (primary)', 'easy-mcp-image-studio' ); ?>
														<input type="number" id="emis-lz-shadow-offset" min="0" max="80" />
													</label>
													<label><?php echo esc_html__( 'Shadow % (alternate)', 'easy-mcp-image-studio' ); ?>
														<input type="number" id="emis-lz-shadow-alt" min="0" max="100" />
													</label>
													<label><?php echo esc_html__( 'Angle (alternate)', 'easy-mcp-image-studio' ); ?>
														<input type="number" id="emis-lz-shadow-angle-alt" min="0" max="360" step="1" />
													</label>
													<label><?php echo esc_html__( 'Blur (alternate)', 'easy-mcp-image-studio' ); ?>
														<input type="number" id="emis-lz-shadow-blur-alt" min="0" max="80" />
													</label>
													<label><?php echo esc_html__( 'Offset (alternate)', 'easy-mcp-image-studio' ); ?>
														<input type="number" id="emis-lz-shadow-offset-alt" min="0" max="80" />
													</label>
												</div>
											</div>
											<div class="emis-lz-group">
												<div class="emis-lz-group__title"><?php echo esc_html__( 'Align & spacing', 'easy-mcp-image-studio' ); ?></div>
												<div class="emis-layout-zone-grid">
													<label><?php echo esc_html__( 'H align', 'easy-mcp-image-studio' ); ?>
														<select id="emis-lz-h-align">
															<option value="left">left</option>
															<option value="center">center</option>
															<option value="right">right</option>
														</select>
													</label>
													<label><?php echo esc_html__( 'V align', 'easy-mcp-image-studio' ); ?>
														<select id="emis-lz-v-align">
															<option value="top">top</option>
															<option value="middle">middle</option>
															<option value="bottom">bottom</option>
														</select>
													</label>
													<label><?php echo esc_html__( 'Letter spacing px', 'easy-mcp-image-studio' ); ?>
														<input type="number" id="emis-lz-letter-spacing" min="-20" max="100" step="1" />
													</label>
													<label><?php echo esc_html__( 'Line height', 'easy-mcp-image-studio' ); ?>
														<input type="number" id="emis-lz-line-height" min="0.8" max="3" step="0.05" />
													</label>
												</div>
											</div>
											<div class="emis-lz-group">
												<div class="emis-lz-group__title"><?php echo esc_html__( 'Background', 'easy-mcp-image-studio' ); ?></div>
												<div class="emis-layout-zone-grid">
													<label class="emis-inline"><input type="checkbox" id="emis-lz-bg" /> <?php echo esc_html__( 'Enable background', 'easy-mcp-image-studio' ); ?></label>
													<label><?php echo esc_html__( 'BG color (primary)', 'easy-mcp-image-studio' ); ?>
														<input type="color" id="emis-lz-bg-color" />
													</label>
													<label><?php echo esc_html__( 'BG color (alternate)', 'easy-mcp-image-studio' ); ?>
														<input type="color" id="emis-lz-bg-color-alt" />
													</label>
													<label><?php echo esc_html__( 'BG opacity %', 'easy-mcp-image-studio' ); ?>
														<input type="number" id="emis-lz-bg-opacity" min="0" max="100" />
													</label>
													<label><?php echo esc_html__( 'Padding', 'easy-mcp-image-studio' ); ?>
														<input type="number" id="emis-lz-bg-padding" min="0" max="80" />
													</label>
													<label><?php echo esc_html__( 'Radius', 'easy-mcp-image-studio' ); ?>
														<input type="number" id="emis-lz-bg-radius" min="0" max="80" />
													</label>
													<label><?php echo esc_html__( 'BG rotation °', 'easy-mcp-image-studio' ); ?>
														<input type="number" id="emis-lz-bg-rotation" min="0" max="360" step="1" />
													</label>
												</div>
											</div>
											<div class="emis-lz-group">
												<div class="emis-lz-group__title"><?php echo esc_html__( 'Transform', 'easy-mcp-image-studio' ); ?></div>
												<div class="emis-layout-zone-grid">
													<label><?php echo esc_html__( 'Rotation °', 'easy-mcp-image-studio' ); ?>
														<input type="number" id="emis-lz-rotation" min="0" max="360" step="1" />
													</label>
													<label class="emis-layout-span-2 emis-inline"><input type="checkbox" id="emis-lz-apply-rot-bg" /> <?php echo esc_html__( 'Apply rotation to background (syncs BG rotation °)', 'easy-mcp-image-studio' ); ?></label>
												</div>
											</div>
											<div class="emis-lz-group">
												<div class="emis-lz-group__title"><?php echo esc_html__( 'Overflow', 'easy-mcp-image-studio' ); ?></div>
												<div class="emis-layout-zone-grid">
													<label class="emis-layout-span-2 emis-inline"><input type="checkbox" id="emis-lz-size-to-content" /> <?php echo esc_html__( 'Size by content — ON: border/bg wrap the text; OFF: border/bg fill the whole zone (padding may stick out either way)', 'easy-mcp-image-studio' ); ?></label>
													<label class="emis-layout-span-2"><?php echo esc_html__( 'When text is longer than the box', 'easy-mcp-image-studio' ); ?>
														<select id="emis-lz-text-overflow">
															<option value="wrap">wrap — zone fixed; text clipped at zone edges (padding can still stick out)</option>
															<option value="expand">expand — zone grows downward to canvas limit when text needs room</option>
														</select>
													</label>
													<label id="emis-lz-wrap-limits-max-chars"><?php echo esc_html__( 'Max chars', 'easy-mcp-image-studio' ); ?>
														<input type="number" id="emis-lz-max-chars" min="0" max="500" />
													</label>
													<label id="emis-lz-wrap-limits-max-lines"><?php echo esc_html__( 'Max lines', 'easy-mcp-image-studio' ); ?>
														<input type="number" id="emis-lz-max-lines" min="0" max="20" />
													</label>
												</div>
												<p class="description emis-lz-overflow-hint" id="emis-lz-overflow-hint"></p>
											</div>
										</div>

										<div id="emis-lz-image-fields" hidden>
											<div class="emis-lz-group">
												<div class="emis-lz-group__title"><?php echo esc_html__( 'Image style', 'easy-mcp-image-studio' ); ?></div>
												<p class="emis-layout-set-hint"><?php echo esc_html__( 'Applies to hero image or each slot in an image_set.', 'easy-mcp-image-studio' ); ?></p>
												<div class="emis-layout-zone-grid">
													<label><?php echo esc_html__( 'Opacity %', 'easy-mcp-image-studio' ); ?>
														<input type="number" id="emis-lz-img-opacity" min="0" max="100" />
													</label>
													<label><?php echo esc_html__( 'Shape', 'easy-mcp-image-studio' ); ?>
														<select id="emis-lz-img-shape">
															<option value="rect">rect</option>
															<option value="rounded">rounded</option>
															<option value="circle">circle</option>
														</select>
													</label>
													<label><?php echo esc_html__( 'Radius px', 'easy-mcp-image-studio' ); ?>
														<input type="number" id="emis-lz-img-radius" min="0" max="200" />
													</label>
													<label><?php echo esc_html__( 'Scale', 'easy-mcp-image-studio' ); ?>
														<input type="number" id="emis-lz-img-scale" min="0.05" max="5" step="0.05" />
													</label>
													<label><?php echo esc_html__( 'Rotation °', 'easy-mcp-image-studio' ); ?>
														<input type="number" id="emis-lz-img-rotation" min="0" max="360" step="1" />
													</label>
													<label><?php echo esc_html__( 'H align', 'easy-mcp-image-studio' ); ?>
														<select id="emis-lz-img-h-align">
															<option value="left">left</option>
															<option value="center">center</option>
															<option value="right">right</option>
														</select>
													</label>
													<label><?php echo esc_html__( 'V align', 'easy-mcp-image-studio' ); ?>
														<select id="emis-lz-img-v-align">
															<option value="top">top</option>
															<option value="middle">middle</option>
															<option value="bottom">bottom</option>
														</select>
													</label>
												</div>
											</div>
											<div class="emis-lz-group">
												<div class="emis-lz-group__title"><?php echo esc_html__( 'Image shadow', 'easy-mcp-image-studio' ); ?></div>
												<div class="emis-layout-zone-grid">
													<label><?php echo esc_html__( 'Shadow %', 'easy-mcp-image-studio' ); ?>
														<input type="number" id="emis-lz-img-shadow" min="0" max="100" />
													</label>
													<label><?php echo esc_html__( 'Angle', 'easy-mcp-image-studio' ); ?>
														<input type="number" id="emis-lz-img-shadow-angle" min="0" max="360" step="1" />
													</label>
													<label><?php echo esc_html__( 'Blur', 'easy-mcp-image-studio' ); ?>
														<input type="number" id="emis-lz-img-shadow-blur" min="0" max="80" />
													</label>
													<label><?php echo esc_html__( 'Offset', 'easy-mcp-image-studio' ); ?>
														<input type="number" id="emis-lz-img-shadow-offset" min="0" max="80" />
													</label>
												</div>
											</div>
										</div>

										<div id="emis-lz-set-fields" hidden>
											<div class="emis-lz-group">
												<div class="emis-lz-group__title"><?php echo esc_html__( 'Image set layout', 'easy-mcp-image-studio' ); ?></div>
												<p class="emis-layout-set-hint"><?php echo esc_html__( 'Only for multiple images in one zone (e.g. ingredients).', 'easy-mcp-image-studio' ); ?></p>
												<div class="emis-layout-zone-grid">
													<label><?php echo esc_html__( 'Slot W %', 'easy-mcp-image-studio' ); ?>
														<input type="number" id="emis-lz-slot-w" step="0.1" min="1" max="100" />
													</label>
													<label><?php echo esc_html__( 'Slot H %', 'easy-mcp-image-studio' ); ?>
														<input type="number" id="emis-lz-slot-h" step="0.1" min="1" max="100" />
													</label>
													<label><?php echo esc_html__( 'Gap %', 'easy-mcp-image-studio' ); ?>
														<input type="number" id="emis-lz-gap" step="0.1" min="0" max="50" />
													</label>
													<label><?php echo esc_html__( 'Direction', 'easy-mcp-image-studio' ); ?>
														<select id="emis-lz-direction">
															<option value="row">row</option>
															<option value="column">column</option>
															<option value="grid">grid</option>
														</select>
													</label>
													<label id="emis-lz-columns-wrap"><?php echo esc_html__( 'Columns', 'easy-mcp-image-studio' ); ?>
														<input type="number" id="emis-lz-columns" min="1" max="12" />
													</label>
													<label><?php echo esc_html__( 'Max items', 'easy-mcp-image-studio' ); ?>
														<input type="number" id="emis-lz-max-items" min="1" max="32" />
													</label>
													<label class="emis-inline"><input type="checkbox" id="emis-lz-wrap" checked /> <?php echo esc_html__( 'Wrap', 'easy-mcp-image-studio' ); ?></label>
													<label><?php echo esc_html__( 'Order', 'easy-mcp-image-studio' ); ?>
														<select id="emis-lz-order">
															<option value="as_given">as given</option>
															<option value="reverse">reverse</option>
														</select>
													</label>
												</div>
											</div>
										</div>
<details class="emis-layout-json-details">
										<summary><?php echo esc_html__( 'Elements JSON', 'easy-mcp-image-studio' ); ?></summary>
										<textarea id="emis-layout-elements" rows="6" class="large-text code" placeholder='[{"role":"title","type":"text","left":4,"top":4,"size":32}]'></textarea>
										<p class="description"><?php echo esc_html__( 'Synced with the form. Prefer the zone form above.', 'easy-mcp-image-studio' ); ?></p>
									</details>
								</div><!-- props-col -->
							</div><!-- workspace -->
						</div>
					</aside>
				</div>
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
				<p class="emis-settings-actions">
					<button type="button" class="button button-primary" id="emis-settings-save"><?php echo esc_html__( 'Save settings', 'easy-mcp-image-studio' ); ?></button>
					<button type="button" class="button" id="emis-settings-export" title="<?php echo esc_attr__( 'Download pipelines and options as JSON (no API keys)', 'easy-mcp-image-studio' ); ?>"><?php echo esc_html__( 'Export settings', 'easy-mcp-image-studio' ); ?></button>
					<button type="button" class="button" id="emis-settings-import" title="<?php echo esc_attr__( 'Import settings from a JSON file', 'easy-mcp-image-studio' ); ?>"><?php echo esc_html__( 'Import settings…', 'easy-mcp-image-studio' ); ?></button>
					<input type="file" id="emis-settings-import-file" accept="application/json,.json" hidden />
				</p>
				<p class="description"><?php echo esc_html__( 'Export/import transfers pipeline options, captions, layout flags and unify strengths. API keys are not exported. After import, credentials stay as they are on this site unless the file explicitly includes real secrets and you confirm.', 'easy-mcp-image-studio' ); ?></p>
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
			self::SLUG . '-layout'    => 'layout',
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
		$id = 'emis-' . $prefix;
		?>
		<div class="emis-group emis-pipe-box">
			<h2><?php echo esc_html( $title ); ?></h2>
			<p class="description"><?php echo esc_html( $explain ); ?></p>
			<div class="emis-pipe-run">
				<label>
					<input type="checkbox" id="<?php echo esc_attr( $id ); ?>-strip" checked />
					<span>
						<strong><?php echo esc_html__( 'Strip metadata', 'easy-mcp-image-studio' ); ?></strong>
						<span class="description"><?php echo esc_html__( 'Drop EXIF, XMP, IPTC, ICC, C2PA. Empty WordPress description. Re-encode JPEG.', 'easy-mcp-image-studio' ); ?></span>
					</span>
				</label>
				<label>
					<input type="checkbox" id="<?php echo esc_attr( $id ); ?>-unify" checked />
					<span>
						<strong><?php echo esc_html__( 'Unify pixels', 'easy-mcp-image-studio' ); ?></strong>
						<span class="description"><?php echo esc_html__( 'Crop, micro-rotate, off-standard size, light color/grain so reverse-search is not a 1:1 copy. Strength is in Settings.', 'easy-mcp-image-studio' ); ?></span>
					</span>
				</label>
				<label>
					<input type="checkbox" id="<?php echo esc_attr( $id ); ?>-rename" />
					<span>
						<strong><?php echo esc_html__( 'Change filename', 'easy-mcp-image-studio' ); ?></strong>
						<span class="description"><?php echo esc_html__( 'Off: keep the name (extension may become .jpg). On: new unique filename so CDN/browser cache cannot reuse the old path.', 'easy-mcp-image-studio' ); ?></span>
					</span>
				</label>
				<label>
					<input type="checkbox" id="<?php echo esc_attr( $id ); ?>-create-new" />
					<span>
						<strong><?php echo esc_html__( 'Create new file', 'easy-mcp-image-studio' ); ?></strong>
						<span class="description"><?php echo esc_html__( 'Keep the original (raw generated or existing media). Write the processed image as a new media attachment. On Generate this also forces Save to media.', 'easy-mcp-image-studio' ); ?></span>
					</span>
				</label>
				<div class="emis-layout-switch">
					<strong><?php echo esc_html__( 'Smart Layout', 'easy-mcp-image-studio' ); ?></strong>
					<div class="emis-layout-switch__row">
						<label>
							<input type="checkbox" id="<?php echo esc_attr( $id ); ?>-layout-enabled" />
							<?php echo esc_html__( 'Use layout preset', 'easy-mcp-image-studio' ); ?>
						</label>
						<label><?php echo esc_html__( 'Preset', 'easy-mcp-image-studio' ); ?>
							<select id="<?php echo esc_attr( $id ); ?>-layout-preset">
								<option value=""><?php echo esc_html__( 'Auto resolve', 'easy-mcp-image-studio' ); ?></option>
							</select>
						</label>
						<button type="button" class="button emis-layout-pull" id="<?php echo esc_attr( $id ); ?>-layout-pull" title="<?php echo esc_attr__( 'Copy position, size and style from the selected preset into overlays that have matching roles (no page reload).', 'easy-mcp-image-studio' ); ?>"><?php echo esc_html__( 'Pull preset settings', 'easy-mcp-image-studio' ); ?></button>
						<button type="button" class="button emis-layout-create" id="<?php echo esc_attr( $id ); ?>-layout-create" title="<?php echo esc_attr__( 'Create missing caption/image overlays for each role in the selected preset (or Auto: first matching). Existing roles are left alone.', 'easy-mcp-image-studio' ); ?>"><?php echo esc_html__( 'Create elements for preset', 'easy-mcp-image-studio' ); ?></button>
						<p class="description"><?php echo esc_html__( 'When on, roles on overlays take position/size from the preset. Pull copies geometry into existing roles; Create elements adds any missing roles from the preset. Edit presets under Smart Layout.', 'easy-mcp-image-studio' ); ?></p>
					</div>
				</div>
				<label>
					<input type="checkbox" id="<?php echo esc_attr( $id ); ?>-caption" />
					<span>
						<strong><?php echo esc_html__( 'Text overlays', 'easy-mcp-image-studio' ); ?></strong>
						<span class="description"><?php echo esc_html__( 'Draw captions[] from the list below (max 8). Off = no text for this page (overrides Settings). Empty list while on = no text.', 'easy-mcp-image-studio' ); ?></span>
					</span>
				</label>
				<div class="emis-pipe-sub emis-page-overlays" data-parent="<?php echo esc_attr( $id ); ?>-caption" id="<?php echo esc_attr( $id ); ?>-caption-fields">
					<div class="emis-overlay-list" id="<?php echo esc_attr( $id ); ?>-text-list"></div>
					<p class="emis-overlay-actions">
						<button type="button" class="button" data-add-text-list="<?php echo esc_attr( $id ); ?>"><?php echo esc_html__( '+ Text', 'easy-mcp-image-studio' ); ?></button>
						<button type="button" class="button" data-reset-text-list="<?php echo esc_attr( $id ); ?>" title="<?php echo esc_attr__( 'Reload text overlays from Settings for this channel', 'easy-mcp-image-studio' ); ?>"><?php echo esc_html__( 'Reset', 'easy-mcp-image-studio' ); ?></button>
					</p>
				</div>
				<label>
					<input type="checkbox" id="<?php echo esc_attr( $id ); ?>-caption-image" />
					<span>
						<strong><?php echo esc_html__( 'Image overlays', 'easy-mcp-image-studio' ); ?></strong>
						<span class="description"><?php echo esc_html__( 'Draw caption_images[] from the list below (max 8). Off = none for this page (overrides Settings). Empty list while on = none.', 'easy-mcp-image-studio' ); ?></span>
					</span>
				</label>
				<div class="emis-pipe-sub emis-page-overlays" data-parent="<?php echo esc_attr( $id ); ?>-caption-image" id="<?php echo esc_attr( $id ); ?>-image-fields">
					<div class="emis-overlay-list" id="<?php echo esc_attr( $id ); ?>-image-list"></div>
					<p class="emis-overlay-actions">
						<button type="button" class="button" data-add-image-list="<?php echo esc_attr( $id ); ?>"><?php echo esc_html__( '+ Image', 'easy-mcp-image-studio' ); ?></button>
						<button type="button" class="button" data-reset-image-list="<?php echo esc_attr( $id ); ?>" title="<?php echo esc_attr__( 'Reload image overlays from Settings for this channel', 'easy-mcp-image-studio' ); ?>"><?php echo esc_html__( 'Reset', 'easy-mcp-image-studio' ); ?></button>
					</p>
				</div>
			</div>
		</div>
		<?php
	}
}
