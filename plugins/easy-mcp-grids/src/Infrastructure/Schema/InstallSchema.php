<?php
declare(strict_types=1);

namespace EasyMCP\Grids\Infrastructure\Schema;

final class InstallSchema {

	private const VERSION = 1;

	public function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		$grids   = $wpdb->prefix . 'emg_grids';
		$cols    = $wpdb->prefix . 'emg_columns';
		$rows    = $wpdb->prefix . 'emg_rows';

		dbDelta(
			"CREATE TABLE {$grids} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				name varchar(190) NOT NULL,
				slug varchar(190) NOT NULL,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY slug (slug)
			) {$charset};\n"
		);
		dbDelta(
			"CREATE TABLE {$cols} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				grid_id bigint(20) unsigned NOT NULL,
				col_key varchar(64) NOT NULL,
				title varchar(190) NOT NULL,
				type varchar(20) NOT NULL DEFAULT 'text',
				width int unsigned NOT NULL DEFAULT 140,
				sort_order int NOT NULL DEFAULT 0,
				PRIMARY KEY  (id),
				UNIQUE KEY grid_col (grid_id, col_key),
				KEY grid_id (grid_id)
			) {$charset};\n"
		);
		dbDelta(
			"CREATE TABLE {$rows} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				grid_id bigint(20) unsigned NOT NULL,
				sort_order int NOT NULL DEFAULT 0,
				cells longtext NOT NULL,
				PRIMARY KEY  (id),
				KEY grid_order (grid_id, sort_order)
			) {$charset};\n"
		);
		update_option( 'emg_schema_version', self::VERSION );
	}

	public function maybe_upgrade(): void {
		$current = (int) get_option( 'emg_schema_version', 0 );
		if ( $current < self::VERSION ) {
			$this->install();
		}
	}
}
