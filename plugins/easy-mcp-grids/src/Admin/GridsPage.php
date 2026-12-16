<?php
declare(strict_types=1);

namespace EasyMCP\Grids\Admin;

final class GridsPage {

	private const SLUG = 'emg-grids';

	public function register(): void {
		add_action( 'admin_menu', [ $this, 'add_menu' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_assets' ] );
		add_filter( 'admin_body_class', [ $this, 'body_class' ] );
	}

	public function body_class( string $classes ): string {
		if ( isset( $_GET['page'] ) && sanitize_key( (string) wp_unslash( $_GET['page'] ) ) === self::SLUG ) {
			$classes .= ' emg-admin';
		}
		return $classes;
	}

	public function add_menu(): void {
		add_menu_page(
			'Grids',
			'Grids',
			'edit_posts',
			self::SLUG,
			[ $this, 'render' ],
			'dashicons-grid-view',
			58
		);
	}

	public function enqueue_assets( string $hook ): void {
		if ( strpos( $hook, self::SLUG ) === false ) {
			return;
		}
		wp_enqueue_style(
			'emg-admin',
			EMG_PLUGIN_URL . 'assets/admin.css',
			[],
			EMG_VERSION
		);
		wp_enqueue_script(
			'emg-admin',
			EMG_PLUGIN_URL . 'assets/admin.js',
			[],
			EMG_VERSION,
			true
		);
		wp_localize_script(
			'emg-admin',
			'EMG',
			[
				'root'  => rest_url( 'easy-mcp-grids/v1/' ),
				'nonce' => wp_create_nonce( 'wp_rest' ),
			]
		);
	}

	public function render(): void {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return;
		}
		?>
		<div class="wrap emg-page">
			<div class="emg-head">
				<h1><?php echo esc_html__( 'Grids', 'easy-mcp-grids' ); ?></h1>
			</div>
			<hr class="wp-header-end" />
			<p><?php echo esc_html__( 'Named sheets in the database. Edit locally, then save. Import and export CSV, Excel, or JSON.', 'easy-mcp-grids' ); ?></p>
			<p class="emg-status" id="emg-status"></p>
			<div class="emg-layout">
				<aside class="emg-side">
					<div class="emg-side-create">
						<div class="emg-side-bar">
							<input type="text" id="emg-new-name" class="emg-side-input" placeholder="<?php echo esc_attr__( 'New grid name', 'easy-mcp-grids' ); ?>" />
							<button type="button" class="button button-primary" id="emg-new"><?php echo esc_html__( 'Add', 'easy-mcp-grids' ); ?></button>
						</div>
						<div class="emg-side-import">
							<button type="button" class="button emg-side-import-btn" id="emg-import-btn"><?php echo esc_html__( 'Import', 'easy-mcp-grids' ); ?></button>
							<input type="file" id="emg-import" class="emg-import-input" accept=".csv,.xlsx,.json,text/csv,application/json,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" />
							<p class="emg-side-import-hint"><?php echo esc_html__( 'CSV, Excel, or JSON — new grid from a file.', 'easy-mcp-grids' ); ?></p>
						</div>
					</div>
					<ul class="emg-list" id="emg-list"></ul>
				</aside>
				<section class="emg-main">
					<div class="emg-filebar" id="emg-filebar">
						<button type="button" class="button button-primary" id="emg-save" disabled>
							<span class="emg-save__label"><?php echo esc_html__( 'Save', 'easy-mcp-grids' ); ?></span>
							<span id="emg-saved-label" class="emg-save__unsaved" aria-hidden="true">unsaved</span>
						</button>
						<button type="button" class="button" id="emg-undo" disabled title="Ctrl/⌘+Z"><?php echo esc_html__( 'Undo', 'easy-mcp-grids' ); ?></button>
						<button type="button" class="button" id="emg-redo" disabled title="Ctrl/⌘+Shift+Z"><?php echo esc_html__( 'Redo', 'easy-mcp-grids' ); ?></button>
						<input type="text" id="emg-rename" class="regular-text" disabled />
						<span class="emg-toolbar-gap"></span>
						<div class="emg-io">
							<select id="emg-export-fmt" disabled>
								<option value="csv">CSV</option>
								<option value="xlsx">Excel</option>
								<option value="json">JSON</option>
							</select>
							<button type="button" class="button" id="emg-export" disabled><?php echo esc_html__( 'Export', 'easy-mcp-grids' ); ?></button>
							<button type="button" class="button emg-danger" id="emg-del-grid" disabled><?php echo esc_html__( 'Delete grid', 'easy-mcp-grids' ); ?></button>
						</div>
					</div>
					<div class="emg-filterbar" id="emg-filterbar">
						<span class="emg-bar-label"><?php echo esc_html__( 'Filter', 'easy-mcp-grids' ); ?></span>
						<label><?php echo esc_html__( 'Column', 'easy-mcp-grids' ); ?>
							<select id="emg-filter-col" disabled>
								<option value=""><?php echo esc_html__( 'All columns', 'easy-mcp-grids' ); ?></option>
							</select>
						</label>
						<select id="emg-filter-op" disabled>
							<option value="contains"><?php echo esc_html__( 'contains', 'easy-mcp-grids' ); ?></option>
							<option value="equals"><?php echo esc_html__( 'equals', 'easy-mcp-grids' ); ?></option>
							<option value="not_equals"><?php echo esc_html__( 'not equals', 'easy-mcp-grids' ); ?></option>
							<option value="empty"><?php echo esc_html__( 'is empty', 'easy-mcp-grids' ); ?></option>
							<option value="not_empty"><?php echo esc_html__( 'is not empty', 'easy-mcp-grids' ); ?></option>
						</select>
						<input type="text" id="emg-filter-val" placeholder="<?php echo esc_attr__( 'Value', 'easy-mcp-grids' ); ?>" disabled />
						<button type="button" class="button" id="emg-filter-clear" disabled><?php echo esc_html__( 'Clear filter', 'easy-mcp-grids' ); ?></button>
						<span class="emg-filter-count" id="emg-filter-count"></span>
					</div>
					<div class="emg-opsbar" id="emg-opsbar">
						<span class="emg-bar-label"><?php echo esc_html__( 'Table', 'easy-mcp-grids' ); ?></span>
						<button type="button" class="button" id="emg-add-col" disabled><?php echo esc_html__( 'Add column', 'easy-mcp-grids' ); ?></button>
						<button type="button" class="button" id="emg-add-row" disabled><?php echo esc_html__( 'Add row', 'easy-mcp-grids' ); ?></button>
						<button type="button" class="button" id="emg-row-before" disabled><?php echo esc_html__( 'Insert before', 'easy-mcp-grids' ); ?></button>
						<button type="button" class="button" id="emg-row-after" disabled><?php echo esc_html__( 'Insert after', 'easy-mcp-grids' ); ?></button>
						<button type="button" class="button emg-danger" id="emg-del-rows" disabled><?php echo esc_html__( 'Delete rows', 'easy-mcp-grids' ); ?></button>
						<span class="emg-toolbar-gap"></span>
						<button type="button" class="button" id="emg-esc" disabled title="<?php echo esc_attr__( 'Clear selection (Esc)', 'easy-mcp-grids' ); ?>"><?php echo esc_html__( 'Esc', 'easy-mcp-grids' ); ?></button>
						<div class="emg-zoom" title="<?php echo esc_attr__( 'Table zoom', 'easy-mcp-grids' ); ?>">
							<button type="button" class="button emg-icon-btn" id="emg-zoom-out" disabled title="<?php echo esc_attr__( 'Zoom out', 'easy-mcp-grids' ); ?>">
								<span class="dashicons dashicons-minus"></span>
							</button>
							<span class="emg-zoom-label" id="emg-zoom-label">100%</span>
							<button type="button" class="button emg-icon-btn" id="emg-zoom-in" disabled title="<?php echo esc_attr__( 'Zoom in', 'easy-mcp-grids' ); ?>">
								<span class="dashicons dashicons-plus-alt2"></span>
							</button>
						</div>
					</div>
					<div class="emg-cellbar" id="emg-cellbar">
						<span class="emg-bar-label"><?php echo esc_html__( 'Style', 'easy-mcp-grids' ); ?></span>
						<label><?php echo esc_html__( 'Fill', 'easy-mcp-grids' ); ?>
							<button type="button" class="emg-color-swatch" id="emg-bg-btn" disabled title="#ffffff" style="background:#ffffff"></button>
							<input type="hidden" id="emg-bg" value="#ffffff" />
						</label>
						<label><?php echo esc_html__( 'Text', 'easy-mcp-grids' ); ?>
							<button type="button" class="emg-color-swatch" id="emg-fg-btn" disabled title="#1d2327" style="background:#1d2327"></button>
							<input type="hidden" id="emg-fg" value="#1d2327" />
						</label>
						<label class="emg-check">
							<input type="checkbox" id="emg-bold" disabled />
							<?php echo esc_html__( 'Bold', 'easy-mcp-grids' ); ?>
						</label>
						<button type="button" class="button emg-icon-btn" id="emg-clear-style" disabled title="<?php echo esc_attr__( 'Clear style', 'easy-mcp-grids' ); ?>">
							<span class="dashicons dashicons-editor-removeformatting"></span>
						</button>
						<button type="button" class="button emg-icon-btn" id="emg-paint" disabled title="<?php echo esc_attr__( 'Paint format', 'easy-mcp-grids' ); ?>">
							<svg class="emg-icon-svg" viewBox="0 0 20 20" width="18" height="18" aria-hidden="true">
								<path fill="currentColor" d="M2 3.5h12.5A1.5 1.5 0 0 1 16 5v1.2h1.2A1.8 1.8 0 0 1 19 8v2.2h-2.2V8.6H16V12c0 .7-.4 1.3-1.1 1.5l-3.4 1.1V16a2 2 0 1 1-2.2 0v-1.6l-2.5-.8A1.6 1.6 0 0 1 5.6 12V8H4v7H2V3.5zm12.5 1.5H4V6.7h10.5V5z"/>
							</svg>
						</button>
					</div>
					<div class="emg-sheet-wrap" id="emg-sheet-wrap">
						<p class="emg-empty" id="emg-empty"><?php echo esc_html__( 'Select or create a grid.', 'easy-mcp-grids' ); ?></p>
						<table class="emg-sheet is-hidden" id="emg-sheet">
							<thead></thead>
							<tbody></tbody>
						</table>
					</div>
				</section>
			<div id="emg-col-pop" class="emg-col-pop is-hidden" role="dialog" aria-label="<?php echo esc_attr__( 'Column settings', 'easy-mcp-grids' ); ?>">
				<p class="emg-col-pop__name" id="emg-col-pop-name"></p>
				<label><?php echo esc_html__( 'Type', 'easy-mcp-grids' ); ?>
					<select id="emg-col-pop-type">
						<option value="text">text</option>
						<option value="number">number</option>
						<option value="date">date</option>
						<option value="bool">bool</option>
					</select>
				</label>
				<div class="emg-col-pop__row">
					<button type="button" class="button" id="emg-col-pop-left" title="<?php echo esc_attr__( 'Move left', 'easy-mcp-grids' ); ?>">‹</button>
					<button type="button" class="button" id="emg-col-pop-right" title="<?php echo esc_attr__( 'Move right', 'easy-mcp-grids' ); ?>">›</button>
					<button type="button" class="button emg-danger" id="emg-col-pop-del" title="<?php echo esc_attr__( 'Delete column', 'easy-mcp-grids' ); ?>">×</button>
				</div>
			</div>
			<div id="emg-color-pop" class="emg-color-pop is-hidden" role="dialog">
				<p class="emg-color-pop__name" id="emg-color-pop-title"><?php echo esc_html__( 'Fill', 'easy-mcp-grids' ); ?></p>
				<div class="emg-color-sv" id="emg-color-sv">
					<span class="emg-color-sv__cursor" id="emg-color-sv-cur"></span>
				</div>
				<div class="emg-color-hue" id="emg-color-hue">
					<span class="emg-color-hue__cursor" id="emg-color-hue-cur"></span>
				</div>
				<div class="emg-color-pop__meta">
					<span class="emg-color-preview" id="emg-color-preview"></span>
					<input type="text" id="emg-color-pop-hex" class="emg-color-pop__hex" maxlength="7" spellcheck="false" />
				</div>
				<div class="emg-color-pop__foot">
					<div class="emg-palette" id="emg-palette" title="<?php echo esc_attr__( 'Recent colors', 'easy-mcp-grids' ); ?>"></div>
					<button type="button" class="button emg-pick-btn" id="emg-color-pop-pick">
						<span class="dashicons dashicons-yes"></span>
						<?php echo esc_html__( 'Pick', 'easy-mcp-grids' ); ?>
					</button>
				</div>
			</div>
			</div>
			<label class="emg-debug">
				<input type="checkbox" id="emg-debug" />
				<?php echo esc_html__( 'Debug log', 'easy-mcp-grids' ); ?>
			</label>
		</div>
		<?php
	}
}
