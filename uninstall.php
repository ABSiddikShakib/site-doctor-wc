<?php
/**
 * Uninstall: remove tables and options ONLY if the user enabled
 * "Delete all data on uninstall" in Settings.
 *
 * @package Site_Doctor_WC
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$settings = get_option( 'sdwc_settings', array() );
if ( ! empty( $settings['delete_on_uninstall'] ) ) {
	if ( ! defined( 'ABSPATH' ) ) {
		define( 'ABSPATH', dirname( __FILE__ ) . '/../../../' );
	}
	// Load just enough to run the uninstall routine.
	require_once dirname( __FILE__ ) . '/includes/functions.php';
	// SDWC_Install needs SDWC_DB_VERSION / table constants; define fallbacks.
	if ( ! defined( 'SDWC_DB_VERSION' ) ) {
		define( 'SDWC_DB_VERSION', '1.0.0' );
	}
	if ( ! defined( 'SDWC_TABLE_ISSUES' ) ) {
		define( 'SDWC_TABLE_ISSUES', 'sdwc_issues' );
	}
	if ( ! defined( 'SDWC_TABLE_SCANS' ) ) {
		define( 'SDWC_TABLE_SCANS', 'sdwc_scans' );
	}
	require_once dirname( __FILE__ ) . '/includes/class-sdwc-install.php';
	SDWC_Install::uninstall_data();
}
