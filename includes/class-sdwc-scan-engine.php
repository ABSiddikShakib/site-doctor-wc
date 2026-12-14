<?php
/**
 * Scan engine: registry, batching, storage, health score, history compare.
 *
 * @package Site_Doctor_WC
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SDWC_Scan_Engine {

	/** @var SDWC_Scan_Engine|null */
	private static $instance = null;

	/** @var SDWC_Scanner_Interface[] */
	private $scanners = array();

	/**
	 * Singleton.
	 *
	 * @return SDWC_Scan_Engine
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'init', array( $this, 'register_scanners' ), 5 );
		$this->register_scanners();
	}

	/**
	 * Register all bundled scanners (filterable).
	 */
	public function register_scanners() {
		if ( ! empty( $this->scanners ) ) {
			return;
		}
		$map = array(
			'environment'         => 'SDWC_Scanner_Environment',
			'error-logs'          => 'SDWC_Scanner_Error_Logs',
			'plugins-themes'      => 'SDWC_Scanner_Plugins_Themes',
			'conflict-detection'  => 'SDWC_Scanner_Conflict_Detection',
			'database'            => 'SDWC_Scanner_Database',
			'performance'         => 'SDWC_Scanner_Performance',
			'security'            => 'SDWC_Scanner_Security',
			'rest-cron'           => 'SDWC_Scanner_Rest_Cron',
			'frontend-js'         => 'SDWC_Scanner_Frontend_Js',
			'woocommerce-core'    => 'SDWC_Scanner_WooCommerce_Core',
			'woocommerce-checkout' => 'SDWC_Scanner_WooCommerce_Checkout',
			'woocommerce-data'    => 'SDWC_Scanner_WooCommerce_Data',
			'emails-smtp'         => 'SDWC_Scanner_Emails_Smtp',
			'code-scanner'        => 'SDWC_Scanner_Code',
		);
		foreach ( $map as $id => $class ) {
			if ( class_exists( $class ) ) {
				$this->scanners[ $id ] = new $class();
			}
		}
		/**
		 * Register additional scanners.
		 *
		 * @param SDWC_Scanner_Interface[] $scanners Registered scanners, keyed by id.
		 */
		$this->scanners = apply_filters( 'sdwc_register_scanner', $this->scanners );
	}

	/**
	 * All registered scanners.
	 *
	 * @return SDWC_Scanner_Interface[]
	 */
	public function get_scanners() {
		return $this->scanners;
	}

	/**
	 * Normalise a raw scanner issue into the canonical format.
	 *
	 * @param array  $raw Raw issue.
	 * @param string $module Module id.
	 * @return array
	 */
	public static function normalize_issue( $raw, $module ) {
		$issue = array(
			'id'                 => isset( $raw['id'] ) ? $raw['id'] : '',
			'module'             => $module,
			'severity'           => isset( $raw['severity'] ) ? $raw['severity'] : 'low',
			'title'              => isset( $raw['title'] ) ? $raw['title'] : __( 'Unknown issue', 'site-doctor-wc' ),
			'description'        => isset( $raw['description'] ) ? $raw['description'] : '',
			'evidence'           => isset( $raw['evidence'] ) ? $raw['evidence'] : '',
			'affected_component' => isset( $raw['affected_component'] ) ? $raw['affected_component'] : '',
			'detected_at'        => current_time( 'mysql' ),
			'fix_steps'          => isset( $raw['fix_steps'] ) ? $raw['fix_steps'] : array(),
			'docs_links'         => isset( $raw['docs_links'] ) ? $raw['docs_links'] : array(),
			'auto_fixable'       => ! empty( $raw['auto_fixable'] ),
			'fix_callback'       => isset( $raw['fix_callback'] ) ? $raw['fix_callback'] : '',
			'fix_key'            => isset( $raw['fix_key'] ) ? $raw['fix_key'] : '',
		);
		$allowed = array( 'critical', 'high', 'medium', 'low', 'info' );
		if ( ! in_array( $issue['severity'], $allowed, true ) ) {
			$issue['severity'] = 'low';
		}
		$issue['evidence'] = sdwc_mask_secrets( (string) $issue['evidence'] );
		if ( '' === $issue['id'] ) {
			$issue['id'] = sdwc_issue_id( $module, $issue['title'], $issue['evidence'] );
		}
		// Enrich from the fix library.
		$issue = SDWC_Fix_Library::instance()->enrich( $issue );
		return $issue;
	}

	/**
	 * Run a scan. $only_modules limits to specific ids (chunked AJAX uses this).
	 *
	 * @param array|null $only_modules Module ids, or null for all enabled.
	 * @return array|false Scan summary array, or false on failure.
	 */
	public function run_scan( $only_modules = null ) {
		global $wpdb;
		SDWC_Install::maybe_migrate();
		$time_limit = (int) ini_get( 'max_execution_time' );
		$started    = time();
		$scan_id    = (int) $wpdb->insert(
			$wpdb->prefix . SDWC_TABLE_SCANS,
			array(
				'started_at'  => current_time( 'mysql' ),
				'status'      => 'running',
				'modules_run' => wp_json_encode( array() ),
			),
			array( '%s', '%s', '%s' )
		);
		if ( ! $scan_id ) {
			return false;
		}
		$scan_id   = (int) $wpdb->insert_id;
		$all_issues = array();
		$ran        = array();
		foreach ( $this->scanners as $id => $scanner ) {
			// Respect time budget: stop batching if nearly out of time.
			if ( $time_limit > 0 && ( time() - $started ) > max( 5, $time_limit - 10 ) ) {
				break;
			}
			if ( null !== $only_modules && ! in_array( $id, $only_modules, true ) ) {
				continue;
			}
			if ( null === $only_modules && ! sdwc_module_enabled( $id ) ) {
				continue;
			}
			if ( $scanner->requires_woocommerce() && ! sdwc_woocommerce_active() ) {
				continue;
			}
			$ran[] = $id;
			try {
				$raw = $scanner->run();
				if ( ! is_array( $raw ) ) {
					$raw = array();
				}
				foreach ( $raw as $item ) {
					$issue = self::normalize_issue( (array) $item, $id );
					$all_issues[] = $issue;
					/**
					 * Fires for every issue found.
					 *
					 * @param array $issue Issue array.
					 */
					do_action( 'sdwc_issue_found', $issue );
				}
			} catch ( Exception $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
				$all_issues[] = self::normalize_issue(
					array(
						'severity' => 'info',
						/* translators: %s: value. */
						'title'    => sprintf( /* translators: %s: scanner label. */ __( 'Scanner “%s” failed to run', 'site-doctor-wc' ), $scanner->get_label() ),
						'description' => __( 'The scanner stopped with an error. Other scanners still ran. Check the server error log for details.', 'site-doctor-wc' ),
						'evidence' => get_class( $e ) . ': ' . $e->getMessage(),
					),
					$id
				);
			} catch ( Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
				$all_issues[] = self::normalize_issue(
					array(
						'severity' => 'info',
						/* translators: %s: value. */
						'title'    => sprintf( /* translators: %s: scanner label. */ __( 'Scanner “%s” failed to run', 'site-doctor-wc' ), $scanner->get_label() ),
						'description' => __( 'The scanner stopped with an error. Other scanners still ran.', 'site-doctor-wc' ),
						'evidence' => get_class( $e ) . ': ' . $e->getMessage(),
					),
					$id
				);
			}
			set_transient( 'sdwc_scan_progress', array( 'done' => count( $ran ), 'total' => count( $this->scanners ), 'scan_id' => $scan_id ), MINUTE_IN_SECONDS );
		}
		$this->store_issues( $scan_id, $all_issues );
		$counts = $this->count_by_severity( $all_issues );
		$score  = $this->health_score( $counts );
		$wpdb->update(
			$wpdb->prefix . SDWC_TABLE_SCANS,
			array(
				'finished_at'    => current_time( 'mysql' ),
				'status'         => 'complete',
				'health_score'   => $score,
				'total_issues'   => count( $all_issues ),
				'critical_count' => $counts['critical'],
				'high_count'     => $counts['high'],
				'medium_count'   => $counts['medium'],
				'low_count'      => $counts['low'],
				'info_count'     => $counts['info'],
				'modules_run'    => wp_json_encode( $ran ),
			),
			array( 'id' => $scan_id ),
			array( '%s', '%s', '%d', '%d', '%d', '%d', '%d', '%d', '%d', '%s' ),
			array( '%d' )
		);
		update_option( 'sdwc_last_scan', array( 'id' => $scan_id, 'at' => current_time( 'mysql' ), 'score' => $score ), 'no' );
		delete_transient( 'sdwc_scan_progress' );
		return array(
			'scan_id'        => $scan_id,
			'health_score'   => $score,
			'total_issues'   => count( $all_issues ),
			'critical_count' => $counts['critical'],
			'high_count'     => $counts['high'],
			'medium_count'   => $counts['medium'],
			'low_count'      => $counts['low'],
			'info_count'     => $counts['info'],
			'modules_run'    => $ran,
			'issues'         => $all_issues,
		);
	}

	/**
	 * Store issues, preserving status (open/fixed/ignored) of identical issues.
	 *
	 * @param int   $scan_id Scan id.
	 * @param array $issues Normalised issues.
	 */
	private function store_issues( $scan_id, $issues ) {
		global $wpdb;
		$table = $wpdb->prefix . SDWC_TABLE_ISSUES;
		// Carry forward statuses of previously seen issues.
		$previous = $wpdb->get_results( "SELECT issue_id, status FROM {$table} WHERE status IN ('fixed','ignored')", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$status_map = array();
		foreach ( (array) $previous as $row ) {
			$status_map[ $row['issue_id'] ] = $row['status'];
		}
		foreach ( $issues as $issue ) {
			$wpdb->insert(
				$table,
				array(
					'issue_id'           => $issue['id'],
					'scan_id'            => $scan_id,
					'module'             => $issue['module'],
					'severity'           => $issue['severity'],
					'status'             => isset( $status_map[ $issue['id'] ] ) ? $status_map[ $issue['id'] ] : 'open',
					'title'              => $issue['title'],
					'description'        => $issue['description'],
					'evidence'           => $issue['evidence'],
					'affected_component' => $issue['affected_component'],
					'fix_steps'          => wp_json_encode( $issue['fix_steps'] ),
					'docs_links'         => wp_json_encode( $issue['docs_links'] ),
					'auto_fixable'       => $issue['auto_fixable'] ? 1 : 0,
					'fix_callback'       => $issue['fix_callback'],
					'detected_at'        => $issue['detected_at'],
					'updated_at'         => current_time( 'mysql' ),
				),
				array( '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s' )
			);
		}
	}

	/**
	 * Count issues by severity.
	 *
	 * @param array $issues Issues.
	 * @return array
	 */
	public function count_by_severity( $issues ) {
		$counts = array( 'critical' => 0, 'high' => 0, 'medium' => 0, 'low' => 0, 'info' => 0 );
		foreach ( $issues as $issue ) {
			$sev = isset( $issue['severity'] ) ? $issue['severity'] : 'low';
			if ( isset( $counts[ $sev ] ) ) {
				$counts[ $sev ]++;
			}
		}
		return $counts;
	}

	/**
	 * Health score 0-100.
	 *
	 * @param array $counts Severity counts.
	 * @return int
	 */
	public function health_score( $counts ) {
		$score = 100;
		$score -= (int) $counts['critical'] * 20;
		$score -= (int) $counts['high'] * 8;
		$score -= (int) $counts['medium'] * 3;
		$score -= (int) $counts['low'] * 1;
		return max( 0, min( 100, $score ) );
	}

	/**
	 * Compare the two latest scans: new / resolved / recurring issue ids.
	 *
	 * @return array
	 */
	public function compare_latest_scans() {
		global $wpdb;
		$scans = $wpdb->get_results( "SELECT id FROM {$wpdb->prefix}" . SDWC_TABLE_SCANS . " WHERE status='complete' ORDER BY id DESC LIMIT 2", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		if ( count( $scans ) < 2 ) {
			return array( 'new' => array(), 'resolved' => array(), 'recurring' => array() );
		}
		$get_ids = function ( $scan_id ) use ( $wpdb ) {
			return $wpdb->get_col( $wpdb->prepare( "SELECT issue_id FROM {$wpdb->prefix}" . SDWC_TABLE_ISSUES . ' WHERE scan_id = %d', (int) $scan_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		};
		$latest   = $get_ids( (int) $scans[0]['id'] );
		$previous = $get_ids( (int) $scans[1]['id'] );
		return array(
			'new'       => array_values( array_diff( $latest, $previous ) ),
			'resolved'  => array_values( array_diff( $previous, $latest ) ),
			'recurring' => array_values( array_intersect( $latest, $previous ) ),
		);
	}

	/**
	 * Latest scan row.
	 *
	 * @return array|null
	 */
	public function latest_scan() {
		global $wpdb;
		$row = $wpdb->get_row( "SELECT * FROM {$wpdb->prefix}" . SDWC_TABLE_SCANS . ' ORDER BY id DESC LIMIT 1', ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		return $row ? $row : null;
	}
}
