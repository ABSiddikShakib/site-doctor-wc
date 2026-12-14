<?php
/**
 * Database scanner.
 *
 * @package Site_Doctor_WC
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SDWC_Scanner_Database extends SDWC_Scanner_Base {

	public function get_id() {
		return 'database';
	}

	public function get_label() {
		return __( 'Database', 'site-doctor-wc' );
	}

	public function run() {
		global $wpdb;
		$issues = array();
		// Autoload size.
		$row = $wpdb->get_row( "SELECT SUM(LENGTH(option_value)) AS total FROM {$wpdb->options} WHERE autoload = 'yes'", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$total = $row && isset( $row['total'] ) ? (int) $row['total'] : 0;
		if ( $total > 1024 * 1024 ) {
			/* translators: %s: value. */
			$issues[] = $this->issue( 'medium', sprintf( __( 'Autoloaded options total %s', 'site-doctor-wc' ), sdwc_size_format( $total ) ), __( 'Autoloaded options load on every request. Over ~1 MB they slow every page.', 'site-doctor-wc' ), array( 'evidence' => 'autoload=' . sdwc_size_format( $total ), 'fix_key' => 'autoload_bloat' ) );
		}
		// Expired transients.
		$expired = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE '_transient_timeout_%' AND option_value < UNIX_TIMESTAMP()" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		if ( $expired > 50 ) {
			/* translators: %d: value. */
			$issues[] = $this->issue( 'low', sprintf( __( '%d expired transients in the database', 'site-doctor-wc' ), $expired ), __( 'Expired transients are stale cached values that were never cleaned up.', 'site-doctor-wc' ), array( 'evidence' => 'expired_transients=' . $expired, 'fix_key' => 'expired_transients', 'auto_fixable' => true, 'fix_callback' => 'delete_expired_transients' ) );
		}
		// Orphaned postmeta.
		$orphan_meta = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} pm LEFT JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.ID IS NULL" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		if ( $orphan_meta > 100 ) {
			/* translators: %d: value. */
			$issues[] = $this->issue( 'low', sprintf( __( '%d orphaned postmeta rows', 'site-doctor-wc' ), $orphan_meta ), __( 'Meta rows remain for posts that no longer exist.', 'site-doctor-wc' ), array( 'evidence' => 'orphaned_postmeta=' . $orphan_meta, 'fix_key' => 'orphaned_postmeta' ) );
		}
		// Orphaned termmeta.
		$orphan_term = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->termmeta} tm LEFT JOIN {$wpdb->terms} t ON t.term_id = tm.term_id WHERE t.term_id IS NULL" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		if ( $orphan_term > 100 ) {
			/* translators: %d: value. */
			$issues[] = $this->issue( 'low', sprintf( __( '%d orphaned termmeta rows', 'site-doctor-wc' ), $orphan_term ), __( 'Meta rows remain for terms that no longer exist.', 'site-doctor-wc' ), array( 'evidence' => 'orphaned_termmeta=' . $orphan_term, 'fix_key' => 'orphaned_postmeta' ) );
		}
		// Revisions bloat.
		$revisions = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'revision'" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		if ( $revisions > 1000 ) {
			/* translators: %d: value. */
			$issues[] = $this->issue( 'low', sprintf( __( '%d post revisions stored', 'site-doctor-wc' ), $revisions ), __( 'Old revisions bloat the database. Consider limiting revisions with WP_POST_REVISIONS.', 'site-doctor-wc' ), array( 'evidence' => 'revisions=' . $revisions ) );
		}
		// MyISAM tables.
		$db_name = $wpdb->get_var( 'SELECT DATABASE()' );
		if ( $db_name ) {
			$myisam = $wpdb->get_col( $wpdb->prepare( "SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = %s AND ENGINE = 'MyISAM'", $db_name ) );
			if ( ! empty( $myisam ) ) {
				/* translators: %d: value. */
				$issues[] = $this->issue( 'medium', sprintf( __( '%d table(s) use the MyISAM engine', 'site-doctor-wc' ), count( $myisam ) ), __( 'MyISAM locks whole tables on writes. Convert to InnoDB.', 'site-doctor-wc' ), array( 'evidence' => implode( ', ', array_slice( $myisam, 0, 10 ) ), 'fix_key' => 'myisam_tables' ) );
			}
			// Large tables without obvious need for an index check: flag very large tables.
			$large = $wpdb->get_results( $wpdb->prepare( "SELECT TABLE_NAME, ROUND((DATA_LENGTH + INDEX_LENGTH) / 1024 / 1024, 1) AS size_mb FROM information_schema.TABLES WHERE TABLE_SCHEMA = %s AND (DATA_LENGTH + INDEX_LENGTH) > 500 * 1024 * 1024 ORDER BY size_mb DESC LIMIT 5", $db_name ), ARRAY_A );
			foreach ( (array) $large as $table ) {
				/* translators: %1$s: value, %2$s: value. */
				$issues[] = $this->issue( 'info', sprintf( __( 'Large table: %1$s (%2$s MB)', 'site-doctor-wc' ), $table['TABLE_NAME'], $table['size_mb'] ), __( 'Very large tables deserve a review — check for bloat (revisions, transients, logs) before adding indexes.', 'site-doctor-wc' ), array( 'evidence' => $table['TABLE_NAME'] . '=' . $table['size_mb'] . 'MB' ) );
			}
		}
		// Action Scheduler stuck/failed.
		if ( $wpdb->get_var( "SHOW TABLES LIKE '{$wpdb->prefix}actionscheduler_actions'" ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$failed  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}actionscheduler_actions WHERE status = 'failed'" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$pending = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}actionscheduler_actions WHERE status = 'pending' AND scheduled_date_gmt < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 DAY)" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			if ( $failed > 10 ) {
				/* translators: %d: value. */
				$issues[] = $this->issue( 'high', sprintf( __( '%d failed Action Scheduler jobs', 'site-doctor-wc' ), $failed ), __( 'Background jobs (emails, webhooks, subscriptions) are failing.', 'site-doctor-wc' ), array( 'evidence' => 'failed_actions=' . $failed, 'fix_key' => 'stuck_action_scheduler' ) );
			}
			if ( $pending > 50 ) {
				/* translators: %d: value. */
				$issues[] = $this->issue( 'high', sprintf( __( '%d overdue scheduled actions', 'site-doctor-wc' ), $pending ), __( 'Scheduled actions are more than a day overdue — the queue is stuck.', 'site-doctor-wc' ), array( 'evidence' => 'overdue_actions=' . $pending, 'fix_key' => 'stuck_action_scheduler' ) );
			}
		}
		return $issues;
	}
}
