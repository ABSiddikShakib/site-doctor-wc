<?php
/**
 * WooCommerce core scanner.
 *
 * @package Site_Doctor_WC
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SDWC_Scanner_WooCommerce_Core extends SDWC_Scanner_Base {

	public function get_id() {
		return 'woocommerce-core';
	}

	public function get_label() {
		return __( 'WooCommerce Core', 'site-doctor-wc' );
	}

	public function requires_woocommerce() {
		return true;
	}

	public function run() {
		$issues = array();
		// Missing pages.
		$pages = array(
			'shop'      => __( 'Shop', 'site-doctor-wc' ),
			'cart'      => __( 'Cart', 'site-doctor-wc' ),
			'checkout'  => __( 'Checkout', 'site-doctor-wc' ),
			'myaccount' => __( 'My Account', 'site-doctor-wc' ),
		);
		foreach ( $pages as $key => $label ) {
			$page_id = function_exists( 'wc_get_page_id' ) ? wc_get_page_id( $key ) : 0;
			if ( $page_id <= 0 || 'publish' !== get_post_status( $page_id ) ) {
				/* translators: %s: value. */
				$issues[] = $this->issue( 'high', sprintf( __( 'WooCommerce %s page is missing or unpublished', 'site-doctor-wc' ), $label ), __( 'WooCommerce needs this page assigned and published.', 'site-doctor-wc' ), array( 'evidence' => 'wc page: ' . $key . ' id=' . $page_id, 'fix_key' => 'missing_woo_pages', 'auto_fixable' => true, 'fix_callback' => 'create_woo_pages' ) );
			}
		}
		// Outdated template overrides (compare @version with core).
		if ( function_exists( 'WC' ) ) {
			$theme_dir = get_stylesheet_directory() . '/woocommerce/';
			if ( is_dir( $theme_dir ) ) {
				$core_templates = WC()->plugin_path() . '/templates/';
				$iterator       = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $theme_dir, FilesystemIterator::SKIP_DOTS ) );
				foreach ( $iterator as $file ) {
					if ( ! $file->isFile() || '.php' !== substr( $file->getFilename(), -4 ) ) {
						continue;
					}
					$relative = str_replace( $theme_dir, '', $file->getPathname() );
					$core_file = $core_templates . $relative;
					if ( ! file_exists( $core_file ) ) {
						continue;
					}
					$theme_version = $this->template_version( $file->getPathname() );
					$core_version  = $this->template_version( $core_file );
					if ( $theme_version && $core_version && version_compare( $theme_version, $core_version, '<' ) ) {
						/* translators: %s: value. */
						$issues[] = $this->issue( 'medium', sprintf( __( 'Outdated WooCommerce template: %s', 'site-doctor-wc' ), $relative ), sprintf( __( 'Theme override is version %1$s; WooCommerce ships %2$s.', 'site-doctor-wc' ), $theme_version, $core_version ), array( 'evidence' => $relative . ' theme=' . $theme_version . ' core=' . $core_version, 'fix_key' => 'outdated_wc_templates' ) );
					}
				}
			}
		}
		// HPOS compatibility.
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) && class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) ) {
			$hpos_enabled = \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
			if ( $hpos_enabled ) {
				$incompatible = \Automattic\WooCommerce\Utilities\FeaturesUtil::get_compatible_plugins_for_feature( 'custom_order_tables', true );
				// get_compatible_plugins_for_feature returns compatible ones when $active_only;
				// incompatible active plugins are those active but not in that list.
				$active = (array) get_option( 'active_plugins', array() );
				foreach ( $active as $plugin_file ) {
					if ( ! in_array( $plugin_file, (array) $incompatible, true ) && false === strpos( $plugin_file, 'woocommerce/woocommerce.php' ) ) {
						// Only flag plugins that declare no compatibility at all is
						// unreliable; instead rely on WooCommerce's own notice data.
						break;
					}
				}
				// Use WooCommerce's stored incompatibility list when present.
				$notice = get_option( 'woocommerce_hpos_incompatible_plugins', array() );
				if ( is_array( $notice ) && ! empty( $notice ) ) {
					$issues[] = $this->issue( 'high', __( 'Plugin(s) incompatible with HPOS', 'site-doctor-wc' ), __( 'The listed plugins are not compatible with High-Performance Order Storage.', 'site-doctor-wc' ), array( 'evidence' => implode( ', ', (array) $notice ), 'fix_key' => 'hpos_incompatibility' ) );
				}
			}
		}
		// Currency / tax sanity.
		$currency = get_option( 'woocommerce_currency', '' );
		if ( '' === $currency ) {
			$issues[] = $this->issue( 'medium', __( 'WooCommerce currency is not set', 'site-doctor-wc' ), __( 'Set the store currency in WooCommerce > Settings > General.', 'site-doctor-wc' ), array( 'evidence' => 'woocommerce_currency empty', 'fix_key' => 'wrong_currency_tax' ) );
		}
		$calc_taxes = get_option( 'woocommerce_calc_taxes', 'no' );
		if ( 'yes' !== $calc_taxes && 'no' !== $calc_taxes ) {
			$issues[] = $this->issue( 'low', __( 'Tax calculation setting is unexpected', 'site-doctor-wc' ), __( 'Review WooCommerce > Settings > Tax.', 'site-doctor-wc' ), array( 'evidence' => 'woocommerce_calc_taxes=' . $calc_taxes, 'fix_key' => 'wrong_currency_tax' ) );
		}
		// Payment gateways.
		if ( function_exists( 'WC' ) && WC()->payment_gateways() ) {
			$available = WC()->payment_gateways()->get_available_payment_gateways();
			if ( empty( $available ) ) {
				$issues[] = $this->issue( 'critical', __( 'No payment gateway enabled', 'site-doctor-wc' ), __( 'Customers cannot pay. Enable at least one gateway.', 'site-doctor-wc' ), array( 'evidence' => 'available_gateways=0', 'fix_key' => 'no_payment_gateway' ) );
			}
		}
		// Shipping zones with no methods.
		if ( function_exists( 'WC' ) ) {
			$zones = \WC_Shipping_Zones::get_zones();
			foreach ( (array) $zones as $zone ) {
				$methods = isset( $zone['shipping_methods'] ) ? $zone['shipping_methods'] : array();
				if ( empty( $methods ) ) {
					/* translators: %s: value. */
					$issues[] = $this->issue( 'medium', sprintf( __( 'Shipping zone “%s” has no methods', 'site-doctor-wc' ), $zone['zone_name'] ), __( 'Customers in this zone will see “No shipping options available”.', 'site-doctor-wc' ), array( 'evidence' => 'zone: ' . $zone['zone_name'], 'fix_key' => 'no_shipping_options' ) );
				}
			}
		}
		// System status: check for the "WooCommerce database version" mismatch.
		if ( function_exists( 'WC' ) ) {
			$db_version  = get_option( 'woocommerce_db_version', '' );
			$wc_version  = defined( 'WC_VERSION' ) ? WC_VERSION : '';
			if ( '' === $db_version && '' !== $wc_version ) {
				$issues[] = $this->issue( 'medium', __( 'WooCommerce database version is not recorded', 'site-doctor-wc' ), __( 'Run the WooCommerce database update from WooCommerce > Status > Tools.', 'site-doctor-wc' ), array( 'evidence' => 'woocommerce_db_version empty' ) );
			}
		}
		return $issues;
	}

	/**
	 * Read the @version header of a WooCommerce template.
	 *
	 * @param string $file File path.
	 * @return string Version or ''.
	 */
	private function template_version( $file ) {
		$contents = $this->read_tail( $file, 4096 );
		if ( preg_match( '/@version\s+([0-9.]+)/', $contents, $m ) ) {
			return $m[1];
		}
		// read_tail reads the end; the header is at the top, so read the head.
		$handle = fopen( $file, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( false === $handle ) {
			return '';
		}
		$head = fread( $handle, 4096 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Streaming read of a log/template header; WP_Filesystem would load the whole file.
		if ( preg_match( '/@version\s+([0-9.]+)/', $head, $m ) ) {
			return $m[1];
		}
		return '';
	}
}
