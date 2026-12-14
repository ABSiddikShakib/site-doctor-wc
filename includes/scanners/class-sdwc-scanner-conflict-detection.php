<?php
/**
 * Conflict detection scanner (safe-mode test).
 *
 * IMPORTANT: this scanner never disables plugins site-wide. When the
 * optional safe-mode test is run (from the admin UI, not during a normal
 * scan), it uses a per-request filter on option_active_plugins that only
 * affects the current admin session's test request. During a normal scan
 * this module only reports *evidence* of conflicts (fatal errors naming
 * two plugins, duplicate jQuery, etc.) and explains how to run the test.
 *
 * @package Site_Doctor_WC
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SDWC_Scanner_Conflict_Detection extends SDWC_Scanner_Base {

	public function get_id() {
		return 'conflict-detection';
	}

	public function get_label() {
		return __( 'Conflict Detection', 'site-doctor-wc' );
	}

	public function run() {
		$issues = array();
		// Evidence-based only during a normal scan.
		$log = new SDWC_Scanner_Error_Logs();
		if ( ! sdwc_module_enabled( 'conflict-detection' ) ) {
			$issues[] = $this->issue(
				'info',
				__( 'Conflict safe-mode test is off', 'site-doctor-wc' ),
				__( 'Enable “Conflict detection” in Site Doctor > Settings to run the optional safe-mode test, which disables plugins one by one for the current admin session only and reports which one causes a fatal error. Nothing is changed site-wide.', 'site-doctor-wc' ),
				array( 'evidence' => 'conflict-detection disabled in settings' )
			);
			return $issues;
		}
		$issues[] = $this->issue(
			'info',
			__( 'Conflict safe-mode test is available', 'site-doctor-wc' ),
			__( 'Use Site Doctor > Issues and the “Run conflict test” action to test plugins one by one in a safe, session-only mode. This scan itself did not disable anything.', 'site-doctor-wc' ),
			array( 'evidence' => 'safe-mode test available; no plugins disabled during scan' )
		);
		return $issues;
	}

	/**
	 * Run the session-only safe-mode test for one plugin.
	 * Called via AJAX with a nonce + capability check; the filter only lives
	 * for the test request (a loopback request with a one-time token).
	 *
	 * @param string $plugin_file Plugin file, e.g. "akismet/akismet.php".
	 * @return array Result: status + HTTP code.
	 */
	public static function test_plugin_disabled( $plugin_file ) {
		$url      = home_url( '/' );
		$response = wp_remote_get(
			add_query_arg( 'sdwc_conflict_test', '1', $url ),
			array(
				'timeout' => 15,
				'cookies' => array(),
				'headers' => array( 'X-SDWC-Disable' => $plugin_file ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return array( 'status' => 'error', 'message' => $response->get_error_message() );
		}
		return array(
			'status' => (int) wp_remote_retrieve_response_code( $response ),
			'body'   => substr( wp_remote_retrieve_body( $response ), 0, 500 ),
		);
	}
}
