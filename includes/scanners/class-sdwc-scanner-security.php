<?php
/**
 * Security scanner.
 *
 * @package Site_Doctor_WC
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SDWC_Scanner_Security extends SDWC_Scanner_Base {

	public function get_id() {
		return 'security';
	}

	public function get_label() {
		return __( 'Security', 'site-doctor-wc' );
	}

	public function run() {
		$issues = array();
		// Outdated core/plugins are reported by the plugins scanner; here we check
		// exposure and configuration.
		$root = ABSPATH;
		foreach ( array( 'wp-config.php.bak', 'wp-config.php.old', 'wp-config.php.txt', 'wp-config.php~', '.env', 'wp-config.bak' ) as $suspect ) {
			if ( file_exists( $root . $suspect ) ) {
				/* translators: %s: value. */
				$issues[] = $this->issue( 'critical', sprintf( __( 'Exposed backup file: %s', 'site-doctor-wc' ), $suspect ), __( 'A backup copy of a sensitive file sits in the web root and may be publicly downloadable.', 'site-doctor-wc' ), array( 'evidence' => $suspect, 'fix_key' => 'exposed_wp_config_backup' ) );
			}
		}
		// Directory listing: try the uploads URL.
		$uploads  = wp_upload_dir();
		$response = wp_remote_get( trailingslashit( $uploads['baseurl'] ), array( 'timeout' => 8, 'sslverify' => false ) );
		if ( ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response ) ) {
			$body = wp_remote_retrieve_body( $response );
			if ( false !== stripos( $body, 'Index of' ) ) {
				$issues[] = $this->issue( 'medium', __( 'Directory listing is enabled', 'site-doctor-wc' ), __( 'Visitors can browse folder contents such as wp-content/uploads.', 'site-doctor-wc' ), array( 'evidence' => $uploads['baseurl'], 'fix_key' => 'directory_listing' ) );
			}
		}
		// XML-RPC.
		if ( ! has_filter( 'xmlrpc_enabled', '__return_false' ) ) {
			$xmlrpc = wp_remote_post( site_url( '/xmlrpc.php' ), array( 'timeout' => 8, 'body' => '<?xml version="1.0"?><methodCall><methodName>system.listMethods</methodName></methodCall>' ) );
			if ( ! is_wp_error( $xmlrpc ) && 200 === (int) wp_remote_retrieve_response_code( $xmlrpc ) ) {
				$issues[] = $this->issue( 'medium', __( 'XML-RPC is enabled', 'site-doctor-wc' ), __( 'xmlrpc.php responds to requests. It is a common brute-force target; disable it if no app needs it.', 'site-doctor-wc' ), array( 'evidence' => site_url( '/xmlrpc.php' ) . ' -> 200', 'fix_key' => 'xmlrpc_enabled' ) );
			}
		}
		// Admin username.
		$admin = get_user_by( 'login', 'admin' );
		if ( $admin ) {
			$issues[] = $this->issue( 'medium', __( 'A user account named “admin” exists', 'site-doctor-wc' ), __( '“admin” is the first username attackers try.', 'site-doctor-wc' ), array( 'evidence' => 'username: admin', 'fix_key' => 'admin_username' ) );
		}
		// File permissions.
		$wp_config = ABSPATH . 'wp-config.php';
		if ( file_exists( $wp_config ) ) {
			$perms = fileperms( $wp_config ) & 0777;
			if ( $perms & 0002 ) {
				$issues[] = $this->issue( 'high', __( 'wp-config.php is world-writable', 'site-doctor-wc' ), __( 'Anyone on the server can modify your database credentials file.', 'site-doctor-wc' ), array( 'evidence' => sprintf( 'wp-config.php perms %o', $perms ), 'fix_key' => 'weak_file_permissions' ) );
			}
		}
		// Debug visible (also in environment scanner; kept here as the security angle).
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_DISPLAY' ) && WP_DEBUG_DISPLAY ) {
			$issues[] = $this->issue( 'high', __( 'Debug output visible to visitors (security)', 'site-doctor-wc' ), __( 'PHP warnings, including file paths, are shown to every visitor.', 'site-doctor-wc' ), array( 'evidence' => 'WP_DEBUG_DISPLAY=true', 'fix_key' => 'debug_visible' ) );
		}
		// Security headers via loopback.
		$home = wp_remote_get( home_url( '/' ), array( 'timeout' => 10, 'sslverify' => false ) );
		if ( ! is_wp_error( $home ) ) {
			$headers  = wp_remote_retrieve_headers( $home );
			$missing  = array();
			foreach ( array( 'x-content-type-options', 'x-frame-options' ) as $h ) {
				if ( empty( $headers[ $h ] ) ) {
					$missing[] = $h;
				}
			}
			if ( ! empty( $missing ) ) {
				/* translators: %s: value. */
				$issues[] = $this->issue( 'low', __( 'Missing security headers', 'site-doctor-wc' ), sprintf( __( 'Missing headers: %s.', 'site-doctor-wc' ), implode( ', ', $missing ) ), array( 'evidence' => 'missing: ' . implode( ', ', $missing ), 'fix_key' => 'missing_security_headers' ) );
			}
		}
		// User enumeration via REST (logged-out request).
		$users = wp_remote_get( rest_url( 'wp/v2/users' ), array( 'timeout' => 8, 'sslverify' => false ) );
		if ( ! is_wp_error( $users ) && 200 === (int) wp_remote_retrieve_response_code( $users ) ) {
			$body = json_decode( wp_remote_retrieve_body( $users ), true );
			if ( is_array( $body ) && ! empty( $body ) ) {
				$issues[] = $this->issue( 'medium', __( 'User enumeration possible via the REST API', 'site-doctor-wc' ), __( 'Logged-out visitors can list usernames through /wp-json/wp/v2/users.', 'site-doctor-wc' ), array( 'evidence' => rest_url( 'wp/v2/users' ) . ' -> 200', 'fix_key' => 'user_enumeration' ) );
			}
		}
		// Exposed debug.log.
		$debug_url = content_url( 'debug.log' );
		$debug     = wp_remote_get( $debug_url, array( 'timeout' => 8, 'sslverify' => false ) );
		if ( ! is_wp_error( $debug ) && 200 === (int) wp_remote_retrieve_response_code( $debug ) && strlen( wp_remote_retrieve_body( $debug ) ) > 0 ) {
			$issues[] = $this->issue( 'critical', __( 'debug.log is publicly accessible', 'site-doctor-wc' ), __( 'Anyone can read your error log, which may contain paths and data. Block access to wp-content/debug.log.', 'site-doctor-wc' ), array( 'evidence' => $debug_url . ' -> 200' ) );
		}
		return $issues;
	}
}
