<?php
/**
 * Shared scanner interface.
 *
 * @package Site_Doctor_WC
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

interface SDWC_Scanner_Interface {

	/**
	 * Stable machine id, e.g. "environment".
	 *
	 * @return string
	 */
	public function get_id();

	/**
	 * Human label.
	 *
	 * @return string
	 */
	public function get_label();

	/**
	 * Run the scanner. Must never throw; return issue arrays.
	 *
	 * @return array[] Issue arrays (see SDWC_Scan_Engine::normalize_issue()).
	 */
	public function run();

	/**
	 * Whether this scanner needs WooCommerce.
	 *
	 * @return bool
	 */
	public function requires_woocommerce();
}
