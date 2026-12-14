<?php
/**
 * WP-CLI commands: wp sdwc scan / issues / fix.
 * Registered only when WP_CLI is defined.
 *
 * @package Site_Doctor_WC
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SDWC_CLI {

	/**
	 * Register commands.
	 */
	public static function register() {
		if ( ! class_exists( 'WP_CLI' ) ) {
			return;
		}
		WP_CLI::add_command( 'sdwc scan', array( __CLASS__, 'scan' ) );
		WP_CLI::add_command( 'sdwc issues', array( __CLASS__, 'issues' ) );
		WP_CLI::add_command( 'sdwc fix', array( __CLASS__, 'fix' ) );
	}

	/**
	 * Run a scan.
	 *
	 * ## OPTIONS
	 *
	 * [--module=<id>]
	 * : Run only this scanner module.
	 *
	 * [--format=<format>]
	 * : Output format: table or json. Default: table.
	 *
	 * ## EXAMPLES
	 *
	 *     wp sdwc scan --module=environment --format=json
	 *
	 * @param array $args Positional args.
	 * @param array $assoc_args Associative args.
	 */
	public static function scan( $args, $assoc_args ) {
		$modules = null;
		if ( ! empty( $assoc_args['module'] ) ) {
			$modules = array( sanitize_key( $assoc_args['module'] ) );
		}
		$result = SDWC_Scan_Engine::instance()->run_scan( $modules );
		if ( false === $result ) {
			WP_CLI::error( __( 'Scan could not start.', 'site-doctor-wc' ) );
		}
		$format = isset( $assoc_args['format'] ) ? $assoc_args['format'] : 'table';
		if ( 'json' === $format ) {
			WP_CLI::print_value( $result, array( 'format' => 'json' ) );
			return;
		}
		WP_CLI::success( sprintf( 'Health score: %d/100 — %d issue(s) (%d critical, %d high).', $result['health_score'], $result['total_issues'], $result['critical_count'], $result['high_count'] ) );
		$rows = array();
		foreach ( $result['issues'] as $issue ) {
			$rows[] = array(
				'severity' => $issue['severity'],
				'module'   => $issue['module'],
				'title'    => $issue['title'],
			);
		}
		if ( ! empty( $rows ) ) {
			WP_CLI\Utils\format_items( 'table', $rows, array( 'severity', 'module', 'title' ) );
		}
	}

	/**
	 * List issues from the latest scan.
	 *
	 * ## OPTIONS
	 *
	 * [--severity=<severity>]
	 * : Filter by severity.
	 *
	 * [--format=<format>]
	 * : Output format: table or json. Default: table.
	 *
	 * ## EXAMPLES
	 *
	 *     wp sdwc issues list --severity=critical --format=json
	 *
	 * @param array $args Positional args.
	 * @param array $assoc_args Associative args.
	 */
	public static function issues( $args, $assoc_args ) {
		global $wpdb;
		$scan = SDWC_Scan_Engine::instance()->latest_scan();
		if ( ! $scan ) {
			WP_CLI::error( __( 'No scan has run yet. Run: wp sdwc scan', 'site-doctor-wc' ) );
		}
		$where  = array( 'scan_id = %d' );
		$params = array( (int) $scan['id'] );
		if ( ! empty( $assoc_args['severity'] ) ) {
			$where[]  = 'severity = %s';
			$params[] = sanitize_key( $assoc_args['severity'] );
		}
		$sql    = "SELECT issue_id, severity, module, status, title FROM {$wpdb->prefix}" . SDWC_TABLE_ISSUES . ' WHERE ' . implode( ' AND ', $where ) . ' ORDER BY id DESC';
		$rows   = $wpdb->get_results( $wpdb->prepare( $sql, $params ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$format = isset( $assoc_args['format'] ) ? $assoc_args['format'] : 'table';
		if ( 'json' === $format ) {
			WP_CLI::print_value( $rows, array( 'format' => 'json' ) );
			return;
		}
		WP_CLI\Utils\format_items( 'table', $rows, array( 'issue_id', 'severity', 'module', 'status', 'title' ) );
	}

	/**
	 * Apply a one-click fix to an issue.
	 *
	 * ## OPTIONS
	 *
	 * <issue-id>
	 * : The issue id (from `wp sdwc issues list`).
	 *
	 * ## EXAMPLES
	 *
	 *     wp sdwc fix <issue-id>
	 *
	 * @param array $args Positional args.
	 * @param array $assoc_args Associative args.
	 */
	public static function fix( $args, $assoc_args ) {
		global $wpdb;
		if ( empty( $args[0] ) ) {
			WP_CLI::error( __( 'Provide an issue id. Usage: wp sdwc fix <issue-id>', 'site-doctor-wc' ) );
		}
		$issue_id = sanitize_text_field( $args[0] );
		$row      = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}" . SDWC_TABLE_ISSUES . ' WHERE issue_id = %s ORDER BY id DESC LIMIT 1', $issue_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! $row ) {
			WP_CLI::error( __( 'Issue not found.', 'site-doctor-wc' ) );
		}
		if ( empty( $row['fix_callback'] ) || '1' !== (string) $row['auto_fixable'] ) {
			WP_CLI::error( __( 'This issue has no safe one-click fix. Follow the fix steps shown in the admin.', 'site-doctor-wc' ) );
		}
		$result = SDWC_Fixes::instance()->apply( $row['fix_callback'], $issue_id );
		if ( $result['success'] ) {
			WP_CLI::success( $result['message'] );
		} else {
			WP_CLI::error( $result['message'] );
		}
	}
}
