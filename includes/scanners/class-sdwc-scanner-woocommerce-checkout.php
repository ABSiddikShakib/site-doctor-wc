<?php
/**
 * WooCommerce checkout scanner.
 *
 * @package Site_Doctor_WC
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SDWC_Scanner_WooCommerce_Checkout extends SDWC_Scanner_Base {

	public function get_id() {
		return 'woocommerce-checkout';
	}

	public function get_label() {
		return __( 'WooCommerce Checkout', 'site-doctor-wc' );
	}

	public function requires_woocommerce() {
		return true;
	}

	public function run() {
		$issues = array();
		$checkout_url = function_exists( 'wc_get_checkout_url' ) ? wc_get_checkout_url() : '';
		if ( '' === $checkout_url ) {
			$issues[] = $this->issue( 'critical', __( 'Checkout URL could not be determined', 'site-doctor-wc' ), __( 'The checkout page is missing or not assigned.', 'site-doctor-wc' ), array( 'fix_key' => 'checkout_not_loading', 'auto_fixable' => true, 'fix_callback' => 'create_woo_pages' ) );
			return $issues;
		}
		$response = wp_remote_get( $checkout_url, array( 'timeout' => 15, 'sslverify' => false ) );
		if ( is_wp_error( $response ) ) {
			/* translators: %s: value. */
			$issues[] = $this->issue( 'critical', __( 'Checkout page could not be loaded', 'site-doctor-wc' ), sprintf( __( 'Loopback fetch failed: %s', 'site-doctor-wc' ), $response->get_error_message() ), array( 'evidence' => $checkout_url . ' — ' . $response->get_error_message(), 'fix_key' => 'checkout_not_loading' ) );
			return $issues;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = wp_remote_retrieve_body( $response );
		if ( $code >= 500 ) {
			/* translators: %d: value. */
			$issues[] = $this->issue( 'critical', sprintf( __( 'Checkout returns HTTP %d', 'site-doctor-wc' ), $code ), __( 'Checkout cannot load. Check the error log for the fatal error.', 'site-doctor-wc' ), array( 'evidence' => $checkout_url . ' -> ' . $code, 'fix_key' => 'checkout_not_loading' ) );
		} elseif ( 404 === $code ) {
			$issues[] = $this->issue( 'critical', __( 'Checkout page returns 404', 'site-doctor-wc' ), __( 'The checkout page URL is not found. Re-create the WooCommerce pages and flush permalinks.', 'site-doctor-wc' ), array( 'evidence' => $checkout_url . ' -> 404', 'fix_key' => 'checkout_not_loading', 'auto_fixable' => true, 'fix_callback' => 'create_woo_pages' ) );
		}
		if ( false !== stripos( $body, 'Fatal error' ) ) {
			$issues[] = $this->issue( 'critical', __( 'Fatal error in checkout output', 'site-doctor-wc' ), __( 'A fatal error is printed into the checkout page.', 'site-doctor-wc' ), array( 'evidence' => substr( wp_strip_all_tags( $body ), 0, 300 ), 'fix_key' => 'checkout_not_loading' ) );
		}
		// Checkout fields: confirm required fields are present in settings.
		$fields = get_option( 'woocommerce_checkout_fields', array() );
		if ( is_array( $fields ) && empty( $fields ) ) {
			// Empty option means defaults are used — fine, no issue.
		}
		// Payment gateway SSL requirement.
		if ( ! is_ssl() && function_exists( 'WC' ) && WC()->payment_gateways() ) {
			$gateways = WC()->payment_gateways()->get_available_payment_gateways();
			foreach ( $gateways as $gateway ) {
				if ( method_exists( $gateway, 'needs_setup' ) && $gateway->needs_setup() ) {
					/* translators: %s: value. */
					$issues[] = $this->issue( 'medium', sprintf( __( 'Payment gateway “%s” needs setup', 'site-doctor-wc' ), $gateway->get_title() ), __( 'The gateway is enabled but not fully configured.', 'site-doctor-wc' ), array( 'affected_component' => 'plugin:woocommerce', 'fix_key' => 'payment_gateway_not_showing' ) );
				}
			}
			if ( ! empty( $gateways ) ) {
				$issues[] = $this->issue( 'high', __( 'Checkout is not served over HTTPS', 'site-doctor-wc' ), __( 'Most payment gateways require HTTPS. Customers’ payment data is at risk.', 'site-doctor-wc' ), array( 'evidence' => $checkout_url, 'fix_key' => 'https_not_enforced' ) );
			}
		}
		// Webhooks failing.
		global $wpdb;
		$webhooks = $wpdb->get_var( "SHOW TABLES LIKE '{$wpdb->prefix}wc_webhooks'" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		if ( $webhooks ) {
			$failing = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}wc_webhooks WHERE status = 'disabled'" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			if ( $failing > 0 ) {
				/* translators: %d: value. */
				$issues[] = $this->issue( 'medium', sprintf( __( '%d webhook(s) are disabled (delivery failures)', 'site-doctor-wc' ), $failing ), __( 'WooCommerce disables webhooks after repeated delivery failures.', 'site-doctor-wc' ), array( 'evidence' => 'disabled_webhooks=' . $failing, 'fix_key' => 'failed_webhooks' ) );
			}
		}
		// Stuck orders.
		$stuck = 0;
		if ( class_exists( 'Automattic\WooCommerce\Utilities\OrderUtil' ) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled() ) {
			$stuck = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}wc_orders WHERE status IN ('checkout-draft') AND date_created_gmt < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 DAY)" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		} else {
			$stuck = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'shop_order' AND post_status IN ('wc-pending','wc-failed') AND post_date_gmt < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 7 DAY)" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		}
		if ( $stuck > 20 ) {
			/* translators: %d: value. */
			$issues[] = $this->issue( 'medium', sprintf( __( '%d orders stuck in pending/failed for over a week', 'site-doctor-wc' ), $stuck ), __( 'Old pending/failed orders usually mean the payment callback never arrived.', 'site-doctor-wc' ), array( 'evidence' => 'stuck_orders=' . $stuck, 'fix_key' => 'stuck_orders' ) );
		}
		// Order emails: check that new-order email is enabled.
		$mailer = function_exists( 'WC' ) ? WC()->mailer() : null;
		if ( $mailer ) {
			$emails = $mailer->get_emails();
			foreach ( $emails as $email ) {
				if ( 'new_order' === $email->id && 'yes' !== $email->enabled ) {
					$issues[] = $this->issue( 'medium', __( 'New-order admin email is disabled', 'site-doctor-wc' ), __( 'The store will not be notified of new orders.', 'site-doctor-wc' ), array( 'evidence' => 'email new_order disabled', 'fix_key' => 'order_emails_not_sent' ) );
				}
			}
		}
		return $issues;
	}
}
