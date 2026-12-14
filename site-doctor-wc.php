<?php
/**
 * Plugin Name:       WPSite Doctor
 * Plugin URI:        https://github.com/ABSiddikShakib/site-doctor-wc
 * Description:       Scans a WordPress + WooCommerce site for bugs, errors, conflicts, security risks and performance problems — and gives clear, step-by-step fixes for each one.
 * Version:           1.1.1
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            ABSiddikShakib
 * Author URI:        https://github.com/ABSiddikShakib
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       site-doctor-wc
 * Domain Path:       /languages
 * WC requires at least: 8.0
 * WC tested up to:   11.3
 *
 * @package Site_Doctor_WC
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SDWC_VERSION', '1.1.1' );
define( 'SDWC_PLUGIN_FILE', __FILE__ );
define( 'SDWC_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'SDWC_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'SDWC_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
define( 'SDWC_DB_VERSION', '1.0.0' );
define( 'SDWC_TABLE_ISSUES', 'sdwc_issues' );
define( 'SDWC_TABLE_SCANS', 'sdwc_scans' );

/**
 * PSR-4-style autoloader for SDWC_ classes under includes/.
 *
 * @param string $class Class name.
 */
function sdwc_autoload( $class ) {
	if ( 0 !== strpos( $class, 'SDWC_' ) ) {
		return;
	}
	$slug = strtolower( str_replace( 'SDWC_', '', $class ) );
	$slug = str_replace( '_', '-', $slug );
	$candidates = array(
		SDWC_PLUGIN_DIR . 'includes/class-' . $slug . '.php',
		SDWC_PLUGIN_DIR . 'includes/scanners/class-' . $slug . '.php',
		SDWC_PLUGIN_DIR . 'admin/class-' . $slug . '.php',
		SDWC_PLUGIN_DIR . 'includes/class-sdwc-' . $slug . '.php',
	);
	foreach ( $candidates as $file ) {
		if ( file_exists( $file ) ) {
			require_once $file;
			return;
		}
	}
	// Scanner classes live as class-sdwc-scanner-<id>.php.
	if ( 0 === strpos( $slug, 'scanner-' ) ) {
		$file = SDWC_PLUGIN_DIR . 'includes/scanners/class-sdwc-' . $slug . '.php';
		if ( file_exists( $file ) ) {
			require_once $file;
		}
	}
}
spl_autoload_register( 'sdwc_autoload' );

require_once SDWC_PLUGIN_DIR . 'includes/interface-scanner.php';
require_once SDWC_PLUGIN_DIR . 'includes/functions.php';

/**
 * Load text domain.
 */
function sdwc_load_textdomain() {
	load_plugin_textdomain( 'site-doctor-wc', false, dirname( SDWC_PLUGIN_BASENAME ) . '/languages' );
}
add_action( 'plugins_loaded', 'sdwc_load_textdomain' );

/**
 * Declare WooCommerce HPOS and Blocks compatibility.
 */
function sdwc_declare_wc_compatibility() {
	if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', SDWC_PLUGIN_FILE, true );
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', SDWC_PLUGIN_FILE, true );
	}
}
add_action( 'before_woocommerce_init', 'sdwc_declare_wc_compatibility' );

/**
 * Activation: create tables, seed defaults.
 */
function sdwc_activate() {
	require_once SDWC_PLUGIN_DIR . 'includes/class-sdwc-install.php';
	SDWC_Install::activate();
}
register_activation_hook( __FILE__, 'sdwc_activate' );

/**
 * Deactivation: clear scheduled hooks (data is kept).
 */
function sdwc_deactivate() {
	wp_clear_scheduled_hook( 'sdwc_scheduled_scan' );
}
register_deactivation_hook( __FILE__, 'sdwc_deactivate' );

/**
 * Bootstrap admin / CLI / cron after plugins are loaded.
 */
function sdwc_init() {
	SDWC_Fix_Library::instance();
	if ( is_admin() ) {
		SDWC_Admin::instance();
		SDWC_Ajax::instance();
	}
	SDWC_Rest::instance();
	SDWC_Scan_Engine::instance();
	if ( defined( 'WP_CLI' ) && WP_CLI ) {
		SDWC_CLI::register();
	}
}
add_action( 'plugins_loaded', 'sdwc_init', 20 );

/**
 * Scheduled scan hook. Keeps the cron event in sync with the schedule
 * setting, including when the setting changes or is turned off.
 */
function sdwc_maybe_schedule() {
	$settings   = sdwc_get_settings();
	$schedule   = isset( $settings['schedule'] ) ? (string) $settings['schedule'] : 'off';
	$recurrence = in_array( $schedule, array( 'daily', 'weekly' ), true ) ? $schedule : '';
	$event      = wp_get_scheduled_event( 'sdwc_scheduled_scan' );
	if ( '' === $recurrence ) {
		if ( $event ) {
			wp_clear_scheduled_hook( 'sdwc_scheduled_scan' );
		}
		return;
	}
	if ( ! $event || $event->schedule !== $recurrence ) {
		wp_clear_scheduled_hook( 'sdwc_scheduled_scan' );
		wp_schedule_event( time() + HOUR_IN_SECONDS, $recurrence, 'sdwc_scheduled_scan' );
	}
}
add_action( 'init', 'sdwc_maybe_schedule' );
add_action( 'update_option_sdwc_settings', 'sdwc_maybe_schedule' );
add_action( 'add_option_sdwc_settings', 'sdwc_maybe_schedule' );
add_action( 'sdwc_scheduled_scan', 'sdwc_run_scheduled_scan' );

/**
 * Run a scheduled scan and email the digest if settings allow it.
 */
function sdwc_run_scheduled_scan() {
	$engine = SDWC_Scan_Engine::instance();
	$scan   = $engine->run_scan();
	if ( ! $scan ) {
		return;
	}
	SDWC_Email_Digest::maybe_send( $scan );
}
