<?php
/**
 * Environment scanner.
 *
 * @package Site_Doctor_WC
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SDWC_Scanner_Environment extends SDWC_Scanner_Base {

	public function get_id() {
		return 'environment';
	}

	public function get_label() {
		return __( 'Environment', 'site-doctor-wc' );
	}

	public function run() {
		$issues = array();
		// PHP version / EOL.
		$php = PHP_VERSION;
		if ( version_compare( $php, '7.4', '<' ) ) {
			/* translators: %s: value. */
			$issues[] = $this->issue( 'critical', sprintf( __( 'PHP %s is below the minimum (7.4)', 'site-doctor-wc' ), $php ), __( 'This PHP version is unsupported and may not run modern plugins.', 'site-doctor-wc' ), array( 'evidence' => 'PHP ' . $php, 'fix_key' => 'php_version_eol' ) );
		} elseif ( version_compare( $php, '8.0', '<' ) ) {
			/* translators: %s: PHP version. */
			$issues[] = $this->issue( 'high', sprintf( __( 'PHP %s is end-of-life', 'site-doctor-wc' ), $php ), __( 'PHP 7.4 receives no security fixes. Upgrade to PHP 8.1 or newer.', 'site-doctor-wc' ), array( 'evidence' => 'PHP ' . $php, 'fix_key' => 'php_version_eol' ) );
		}
		// Extensions.
		$required = array( 'curl', 'gd', 'mbstring', 'xml', 'zip', 'intl' );
		$optional = array( 'imagick' );
		foreach ( $required as $ext ) {
			if ( ! extension_loaded( $ext ) ) {
				/* translators: %s: value. */
				$issues[] = $this->issue( 'high', sprintf( __( 'Missing PHP extension: %s', 'site-doctor-wc' ), $ext ), __( 'WordPress or WooCommerce needs this extension. Some features will fail without it.', 'site-doctor-wc' ), array( 'evidence' => 'extension: ' . $ext ) );
			}
		}
		foreach ( $optional as $ext ) {
			if ( ! extension_loaded( $ext ) ) {
				/* translators: %s: value. */
				$issues[] = $this->issue( 'low', sprintf( __( 'Optional PHP extension missing: %s', 'site-doctor-wc' ), $ext ), __( 'Image handling falls back to GD. Installing imagick improves image quality and PDF thumbnails.', 'site-doctor-wc' ), array( 'evidence' => 'extension: ' . $ext ) );
			}
		}
		// Limits.
		$memory = sdwc_shorthand_to_bytes( ini_get( 'memory_limit' ) );
		if ( $memory > 0 && $memory < 256 * 1024 * 1024 ) {
			/* translators: %s: value. */
			$issues[] = $this->issue( 'medium', __( 'PHP memory_limit is low', 'site-doctor-wc' ), sprintf( __( 'memory_limit is %s. WooCommerce stores should use at least 256M (512M recommended).', 'site-doctor-wc' ), ini_get( 'memory_limit' ) ), array( 'evidence' => 'memory_limit=' . ini_get( 'memory_limit' ), 'fix_key' => 'php_memory_exhausted', 'auto_fixable' => true, 'fix_callback' => 'raise_memory_limit' ) );
		}
		$max_time = (int) ini_get( 'max_execution_time' );
		if ( $max_time > 0 && $max_time < 60 ) {
			/* translators: %d: value. */
			$issues[] = $this->issue( 'low', __( 'max_execution_time is low', 'site-doctor-wc' ), sprintf( __( 'max_execution_time is %d seconds. Imports and exports may time out.', 'site-doctor-wc' ), $max_time ), array( 'evidence' => 'max_execution_time=' . $max_time, 'fix_key' => 'max_execution_time' ) );
		}
		$upload = sdwc_shorthand_to_bytes( ini_get( 'upload_max_filesize' ) );
		if ( $upload > 0 && $upload < 8 * 1024 * 1024 ) {
			/* translators: %s: value. */
			$issues[] = $this->issue( 'low', __( 'upload_max_filesize is small', 'site-doctor-wc' ), sprintf( __( 'upload_max_filesize is %s. Large product images or imports may fail to upload.', 'site-doctor-wc' ), ini_get( 'upload_max_filesize' ) ), array( 'evidence' => 'upload_max_filesize=' . ini_get( 'upload_max_filesize' ) ) );
		}
		$max_input = (int) ini_get( 'max_input_vars' );
		if ( $max_input > 0 && $max_input < 1000 ) {
			/* translators: %d: value. */
			$issues[] = $this->issue( 'medium', __( 'max_input_vars is low', 'site-doctor-wc' ), sprintf( __( 'max_input_vars is %d. Saving products with many variations can silently lose data.', 'site-doctor-wc' ), $max_input ), array( 'evidence' => 'max_input_vars=' . $max_input ) );
		}
		// MySQL version.
		global $wpdb;
		$db_version = $wpdb->db_version();
		if ( $db_version && version_compare( $db_version, '5.7', '<' ) && false === stripos( (string) $wpdb->db_server_info(), 'MariaDB' ) ) {
			/* translators: %s: value. */
			$issues[] = $this->issue( 'medium', sprintf( __( 'MySQL %s is old', 'site-doctor-wc' ), $db_version ), __( 'Old MySQL versions miss performance and security improvements.', 'site-doctor-wc' ), array( 'evidence' => 'MySQL ' . $db_version ) );
		}
		// HTTPS.
		if ( ! is_ssl() && 0 !== strpos( home_url(), 'https://' ) ) {
			$issues[] = $this->issue( 'high', __( 'Site is not served over HTTPS', 'site-doctor-wc' ), __( 'Logins and checkout data travel unencrypted, and browsers warn visitors.', 'site-doctor-wc' ), array( 'evidence' => home_url(), 'fix_key' => 'https_not_enforced' ) );
		}
		// Debug settings.
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_DISPLAY' ) && WP_DEBUG_DISPLAY ) {
			$issues[] = $this->issue( 'high', __( 'Debug output is visible to visitors', 'site-doctor-wc' ), __( 'WP_DEBUG_DISPLAY is on: PHP warnings are shown to every visitor.', 'site-doctor-wc' ), array( 'evidence' => 'WP_DEBUG_DISPLAY=true', 'fix_key' => 'debug_visible' ) );
		}
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG && ( ! defined( 'WP_DEBUG_LOG' ) || ! WP_DEBUG_LOG ) ) {
			$issues[] = $this->issue( 'low', __( 'WP_DEBUG is on but nothing is logged', 'site-doctor-wc' ), __( 'Enable WP_DEBUG_LOG so errors are recorded instead of only displayed.', 'site-doctor-wc' ), array( 'evidence' => 'WP_DEBUG=true, WP_DEBUG_LOG=false' ) );
		}
		// Permalinks.
		if ( '' === (string) get_option( 'permalink_structure', '' ) ) {
			$issues[] = $this->issue( 'low', __( 'Plain permalinks in use', 'site-doctor-wc' ), __( 'Plain (?p=123) permalinks are worse for SEO and sharing. Use “Post name”.', 'site-doctor-wc' ), array( 'evidence' => 'permalink_structure=plain', 'fix_key' => 'permalink_404s' ) );
		}
		// Writable directories.
		$upload_dir = wp_upload_dir();
		if ( ! empty( $upload_dir['error'] ) ) {
			$issues[] = $this->issue( 'high', __( 'Uploads directory is not writable', 'site-doctor-wc' ), __( 'WordPress cannot save uploads. Check directory permissions.', 'site-doctor-wc' ), array( 'evidence' => $upload_dir['error'] ) );
		}
		// WP-Cron.
		if ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) {
			$issues[] = $this->issue( 'medium', __( 'WP-Cron is disabled', 'site-doctor-wc' ), __( 'DISABLE_WP_CRON is set. Scheduled tasks only run if a real server cron calls wp-cron.php.', 'site-doctor-wc' ), array( 'evidence' => 'DISABLE_WP_CRON=true', 'fix_key' => 'wp_cron_broken' ) );
		}
		// Loopback / cron health via Site Health data when available.
		if ( function_exists( 'get_transient' ) ) {
			$loopback = get_transient( 'health-check-site-status-result' );
			if ( is_array( $loopback ) && isset( $loopback['loopback_requests'] ) && 'good' !== $loopback['loopback_requests'] ) {
				$issues[] = $this->issue( 'medium', __( 'Loopback requests are failing', 'site-doctor-wc' ), __( 'WordPress cannot make requests to itself. Cron, the editor and REST features may break.', 'site-doctor-wc' ), array( 'evidence' => 'loopback_requests != good' ) );
			}
		}
		return $issues;
	}
}
