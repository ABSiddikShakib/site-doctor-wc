<?php
/**
 * REST API endpoints (permission callbacks restrict to manage_options).
 *
 * @package Site_Doctor_WC
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SDWC_Rest {

	/** @var SDWC_Rest|null */
	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	public function register_routes() {
		register_rest_route(
			'site-doctor-wc/v1',
			'/scan',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'run_scan' ),
				'permission_callback' => array( $this, 'can' ),
			)
		);
		register_rest_route(
			'site-doctor-wc/v1',
			'/issues',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'list_issues' ),
				'permission_callback' => array( $this, 'can' ),
				'args'                => array(
					'severity' => array( 'sanitize_callback' => 'sanitize_key' ),
					'module'   => array( 'sanitize_callback' => 'sanitize_key' ),
					'status'   => array( 'sanitize_callback' => 'sanitize_key' ),
				),
			)
		);
		register_rest_route(
			'site-doctor-wc/v1',
			'/health',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'health' ),
				'permission_callback' => array( $this, 'can' ),
			)
		);
	}

	/**
	 * Permission callback.
	 *
	 * @return bool
	 */
	public function can() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * POST /scan.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function run_scan( $request ) {
		$modules = $request->get_param( 'modules' );
		$result  = SDWC_Scan_Engine::instance()->run_scan( is_array( $modules ) ? array_map( 'sanitize_key', $modules ) : null );
		if ( false === $result ) {
			return new WP_REST_Response( array( 'message' => 'Scan could not start.' ), 500 );
		}
		return new WP_REST_Response( $result, 200 );
	}

	/**
	 * GET /issues.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function list_issues( $request ) {
		global $wpdb;
		$where  = array( '1=1' );
		$params = array();
		foreach ( array( 'severity', 'module', 'status' ) as $field ) {
			$value = $request->get_param( $field );
			if ( $value ) {
				$where[]  = "{$field} = %s";
				$params[] = sanitize_key( $value );
			}
		}
		$latest = SDWC_Scan_Engine::instance()->latest_scan();
		if ( $latest ) {
			$where[]  = 'scan_id = %d';
			$params[] = (int) $latest['id'];
		}
		$sql    = "SELECT * FROM {$wpdb->prefix}" . SDWC_TABLE_ISSUES . ' WHERE ' . implode( ' AND ', $where ) . ' ORDER BY FIELD(severity, "critical","high","medium","low","info"), id DESC LIMIT 200';
		$issues = $wpdb->get_results( $wpdb->prepare( $sql, $params ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		return new WP_REST_Response( $issues, 200 );
	}

	/**
	 * GET /health.
	 *
	 * @return WP_REST_Response
	 */
	public function health() {
		$scan = SDWC_Scan_Engine::instance()->latest_scan();
		if ( ! $scan ) {
			return new WP_REST_Response( array( 'health_score' => null, 'message' => 'No scan has run yet.' ), 200 );
		}
		return new WP_REST_Response( $scan, 200 );
	}
}
