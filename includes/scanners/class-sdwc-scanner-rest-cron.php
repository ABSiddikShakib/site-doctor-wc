<?php
/**
 * REST API & Cron scanner.
 *
 * @package Site_Doctor_WC
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SDWC_Scanner_Rest_Cron extends SDWC_Scanner_Base {

	public function get_id() {
		return 'rest-cron';
	}

	public function get_label() {
		return __( 'REST API & Cron', 'site-doctor-wc' );
	}

	public function run() {
		$issues = array();
		// REST root.
		$response = wp_remote_get( rest_url( '/' ), array( 'timeout' => 10, 'sslverify' => false ) );
		if ( is_wp_error( $response ) ) {
			/* translators: %s: value. */
			$issues[] = $this->issue( 'high', __( 'REST API loopback failed', 'site-doctor-wc' ), sprintf( __( 'The site could not reach its own REST API: %s', 'site-doctor-wc' ), $response->get_error_message() ), array( 'evidence' => 'rest_url error: ' . $response->get_error_message(), 'fix_key' => 'rest_api_401_403' ) );
		} else {
			$code = (int) wp_remote_retrieve_response_code( $response );
			if ( 401 === $code || 403 === $code ) {
				/* translators: %d: value. */
				$issues[] = $this->issue( 'high', sprintf( __( 'REST API returns HTTP %d', 'site-doctor-wc' ), $code ), __( 'The block editor, WooCommerce blocks and apps need the REST API. A 401/403 usually means a security plugin or host firewall is blocking wp-json.', 'site-doctor-wc' ), array( 'evidence' => rest_url( '/' ) . ' -> ' . $code, 'fix_key' => 'rest_api_401_403' ) );
			} elseif ( $code >= 400 ) {
				/* translators: %d: HTTP status code. */
				$issues[] = $this->issue( 'medium', sprintf( __( 'REST API returns HTTP %d', 'site-doctor-wc' ), $code ), __( 'The REST API root did not return a successful response.', 'site-doctor-wc' ), array( 'evidence' => rest_url( '/' ) . ' -> ' . $code ) );
			}
		}
		// wp-json blocked check: compare with a plain request.
		// Missed cron events.
		$cron = _get_cron_array();
		if ( is_array( $cron ) ) {
			$missed = 0;
			$now    = time();
			foreach ( $cron as $timestamp => $hooks ) {
				if ( $timestamp < $now - HOUR_IN_SECONDS ) {
					$missed += count( $hooks );
				}
			}
			if ( $missed > 5 ) {
				/* translators: %d: value. */
				$issues[] = $this->issue( 'medium', sprintf( __( '%d missed cron event(s)', 'site-doctor-wc' ), $missed ), __( 'Cron events are overdue by more than an hour — WP-Cron may not be firing.', 'site-doctor-wc' ), array( 'evidence' => 'missed_cron=' . $missed, 'fix_key' => 'wp_cron_broken' ) );
			}
		}
		if ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON && ! defined( 'ALTERNATE_WP_CRON' ) ) {
			$issues[] = $this->issue( 'medium', __( 'WP-Cron disabled with no server cron configured (in code)', 'site-doctor-wc' ), __( 'DISABLE_WP_CRON is set. Confirm a real server cron calls wp-cron.php every 5 minutes.', 'site-doctor-wc' ), array( 'evidence' => 'DISABLE_WP_CRON=true', 'fix_key' => 'wp_cron_broken' ) );
		}
		// Action Scheduler overdue (light check; database scanner covers counts).
		return $issues;
	}
}
