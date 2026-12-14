<?php
/**
 * Installation: tables, defaults, migrations.
 *
 * @package Site_Doctor_WC
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SDWC_Install {

	/**
	 * Activation routine.
	 */
	public static function activate() {
		self::create_tables();
		if ( false === get_option( 'sdwc_settings' ) ) {
			add_option( 'sdwc_settings', sdwc_default_settings(), '', 'no' );
		}
		update_option( 'sdwc_db_version', SDWC_DB_VERSION, 'no' );
		if ( ! wp_next_scheduled( 'sdwc_scheduled_scan' ) ) {
			$settings = sdwc_get_settings();
			if ( ! empty( $settings['schedule'] ) && 'off' !== $settings['schedule'] ) {
				wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily' === $settings['schedule'] ? 'daily' : 'weekly', 'sdwc_scheduled_scan' );
			}
		}
	}

	/**
	 * Create / migrate custom tables with dbDelta().
	 */
	public static function create_tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		$issues  = $wpdb->prefix . SDWC_TABLE_ISSUES;
		$scans   = $wpdb->prefix . SDWC_TABLE_SCANS;
		$sql     = "CREATE TABLE {$issues} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			issue_id varchar(32) NOT NULL,
			scan_id bigint(20) unsigned NOT NULL DEFAULT 0,
			module varchar(64) NOT NULL,
			severity varchar(16) NOT NULL DEFAULT 'low',
			status varchar(16) NOT NULL DEFAULT 'open',
			title text NOT NULL,
			description longtext NOT NULL,
			evidence longtext NOT NULL,
			affected_component varchar(128) NOT NULL DEFAULT '',
			fix_steps longtext NOT NULL,
			docs_links longtext NOT NULL,
			auto_fixable tinyint(1) NOT NULL DEFAULT 0,
			fix_callback varchar(128) NOT NULL DEFAULT '',
			detected_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY (id),
			KEY issue_id (issue_id),
			KEY scan_id (scan_id),
			KEY severity (severity),
			KEY status (status),
			KEY module (module)
		) {$charset};";
		$sql    .= "CREATE TABLE {$scans} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			started_at datetime NOT NULL,
			finished_at datetime DEFAULT NULL,
			status varchar(16) NOT NULL DEFAULT 'running',
			health_score smallint NOT NULL DEFAULT 0,
			total_issues int NOT NULL DEFAULT 0,
			critical_count int NOT NULL DEFAULT 0,
			high_count int NOT NULL DEFAULT 0,
			medium_count int NOT NULL DEFAULT 0,
			low_count int NOT NULL DEFAULT 0,
			info_count int NOT NULL DEFAULT 0,
			modules_run longtext NOT NULL,
			PRIMARY KEY (id),
			KEY status (status)
		) {$charset};";
		dbDelta( $sql );
	}

	/**
	 * Run pending migrations on version change.
	 */
	public static function maybe_migrate() {
		$installed = get_option( 'sdwc_db_version', '0' );
		if ( version_compare( $installed, SDWC_DB_VERSION, '<' ) ) {
			self::create_tables();
			update_option( 'sdwc_db_version', SDWC_DB_VERSION, 'no' );
		}
	}

	/**
	 * Drop all plugin data (only when the user enabled it).
	 */
	public static function uninstall_data() {
		global $wpdb;
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}" . SDWC_TABLE_ISSUES ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}" . SDWC_TABLE_SCANS ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		delete_option( 'sdwc_settings' );
		delete_option( 'sdwc_db_version' );
		delete_option( 'sdwc_last_scan' );
		delete_option( 'sdwc_last_digest' );
		delete_option( 'sdwc_fix_log' );
		delete_option( 'sdwc_js_errors' );
		delete_transient( 'sdwc_scan_progress' );
		wp_clear_scheduled_hook( 'sdwc_scheduled_scan' );
	}
}
