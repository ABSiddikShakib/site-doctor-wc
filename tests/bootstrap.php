<?php
/**
 * PHPUnit bootstrap.
 *
 * Requires the WordPress test suite (WP_TESTS_DIR) for integration tests.
 * Pure unit tests (fix library structure, masking, shorthand conversion)
 * run without WordPress by stubbing the handful of WP functions they use.
 *
 * Usage:
 *   WP_TESTS_DIR=/tmp/wordpress-tests-lib vendor/bin/phpunit
 *
 * @package Site_Doctor_WC
 */

if ( getenv( 'WP_TESTS_DIR' ) && file_exists( getenv( 'WP_TESTS_DIR' ) . '/includes/functions.php' ) ) {
	$GLOBALS['wp_tests_options'] = array(
		'active_plugins' => array( 'site-doctor-wc/site-doctor-wc.php' ),
	);
	require_once getenv( 'WP_TESTS_DIR' ) . '/includes/functions.php';
	tests_add_filter( 'muplugins_loaded', function () {
		require dirname( __DIR__ ) . '/site-doctor-wc.php';
	} );
	require getenv( 'WP_TESTS_DIR' ) . '/includes/bootstrap.php';
	return;
}

// Minimal stubs so pure unit tests run without WordPress.
if ( ! function_exists( 'wp_salt' ) ) {
	function wp_salt( $scheme = 'auth' ) {
		return 'test-salt-for-unit-tests-only-do-not-use-in-production';
	}
}
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', '/tmp/wordpress/' );
}
if ( ! defined( 'SDWC_PLUGIN_DIR' ) ) {
	define( 'SDWC_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
}
if ( ! defined( 'SDWC_VERSION' ) ) {
	define( 'SDWC_VERSION', '1.0.0' );
}
if ( ! defined( 'SDWC_DB_VERSION' ) ) {
	define( 'SDWC_DB_VERSION', '1.0.0' );
}
if ( ! defined( 'SDWC_TABLE_ISSUES' ) ) {
	define( 'SDWC_TABLE_ISSUES', 'sdwc_issues' );
}
if ( ! defined( 'SDWC_TABLE_SCANS' ) ) {
	define( 'SDWC_TABLE_SCANS', 'sdwc_scans' );
}
if ( ! function_exists( 'apply_filters' ) ) {
	function apply_filters( $tag, $value ) {
		return $value;
	}
}
if ( ! function_exists( 'do_action' ) ) {
	function do_action( $tag ) {
	}
}
if ( ! function_exists( '__' ) ) {
	function __( $text, $domain = 'default' ) {
		return $text;
	}
}
