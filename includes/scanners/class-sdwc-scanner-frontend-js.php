<?php
/**
 * Frontend & JS scanner: loopback fetch of key pages.
 *
 * @package Site_Doctor_WC
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SDWC_Scanner_Frontend_Js extends SDWC_Scanner_Base {

	public function get_id() {
		return 'frontend-js';
	}

	public function get_label() {
		return __( 'Frontend & JS', 'site-doctor-wc' );
	}

	/**
	 * Pages to fetch.
	 *
	 * @return array Label => URL.
	 */
	private function pages() {
		$pages = array(
			__( 'Home', 'site-doctor-wc' ) => home_url( '/' ),
		);
		if ( sdwc_woocommerce_active() && function_exists( 'wc_get_page_id' ) ) {
			$shop = get_permalink( wc_get_page_id( 'shop' ) );
			if ( $shop ) {
				$pages[ __( 'Shop', 'site-doctor-wc' ) ] = $shop;
			}
			$cart = get_permalink( wc_get_page_id( 'cart' ) );
			if ( $cart ) {
				$pages[ __( 'Cart', 'site-doctor-wc' ) ] = $cart;
			}
			$checkout = get_permalink( wc_get_page_id( 'checkout' ) );
			if ( $checkout ) {
				$pages[ __( 'Checkout', 'site-doctor-wc' ) ] = $checkout;
			}
		}
		return $pages;
	}

	public function run() {
		$issues = array();
		foreach ( $this->pages() as $label => $url ) {
			$response = wp_remote_get(
				$url,
				array( 'timeout' => 15, 'sslverify' => false, 'redirection' => 3 )
			);
			if ( is_wp_error( $response ) ) {
				/* translators: %s: value. */
				$issues[] = $this->issue( 'high', sprintf( __( '%s page could not be fetched', 'site-doctor-wc' ), $label ), sprintf( __( 'Loopback fetch failed: %s', 'site-doctor-wc' ), $response->get_error_message() ), array( 'evidence' => $url . ' — ' . $response->get_error_message() ) );
				continue;
			}
			$code = (int) wp_remote_retrieve_response_code( $response );
			$body = wp_remote_retrieve_body( $response );
			if ( $code >= 500 ) {
				/* translators: %1$s: value, %2$d: value. */
				$issues[] = $this->issue( 'critical', sprintf( __( '%1$s page returns HTTP %2$d', 'site-doctor-wc' ), $label, $code ), __( 'The page fails with a server error.', 'site-doctor-wc' ), array( 'evidence' => $url . ' -> ' . $code, 'fix_key' => 'http_500_502' ) );
			} elseif ( 404 === $code ) {
				/* translators: %s: page name. */
				$issues[] = $this->issue( 'high', sprintf( __( '%s page returns 404', 'site-doctor-wc' ), $label ), __( 'The page URL returns “not found”. Check permalinks and that the page exists.', 'site-doctor-wc' ), array( 'evidence' => $url . ' -> 404', 'fix_key' => 'permalink_404s' ) );
			}
			// PHP errors leaked into output.
			if ( false !== stripos( $body, 'Fatal error' ) || false !== stripos( $body, 'Warning:' ) && false !== stripos( $body, 'on line' ) ) {
				$snippet = substr( wp_strip_all_tags( $body ), 0, 300 );
				/* translators: %s: value. */
				$issues[] = $this->issue( 'critical', sprintf( __( 'PHP error visible in %s page output', 'site-doctor-wc' ), $label ), __( 'A PHP error is printed into the page HTML. Visitors can see it.', 'site-doctor-wc' ), array( 'evidence' => $snippet, 'fix_key' => 'debug_visible' ) );
			}
			// Mixed content.
			if ( is_ssl() || 0 === strpos( $url, 'https://' ) ) {
				if ( preg_match( '/src=["\']http:\/\//i', $body ) || preg_match( '/href=["\']http:\/\//i', $body ) ) {
					/* translators: %s: value. */
					$issues[] = $this->issue( 'medium', sprintf( __( 'Mixed content on %s page', 'site-doctor-wc' ), $label ), __( 'The HTTPS page loads some assets over http://.', 'site-doctor-wc' ), array( 'evidence' => $url, 'fix_key' => 'mixed_content' ) );
					break;
				}
			}
			// 404 assets referenced in the HTML.
			if ( preg_match_all( '/(?:src|href)=["\']([^"\']+\.(?:js|css|png|jpe?g|webp|svg))["\']/i', $body, $matches ) ) {
				$checked = 0;
				foreach ( array_unique( $matches[1] ) as $asset ) {
					if ( $checked >= 5 ) {
						break;
					}
					if ( 0 === strpos( $asset, 'http' ) && 0 !== strpos( $asset, home_url() ) ) {
						continue;
					}
					$checked++;
					$asset_url = 0 === strpos( $asset, 'http' ) ? $asset : home_url( $asset );
					$head      = wp_remote_head( $asset_url, array( 'timeout' => 5, 'sslverify' => false ) );
					if ( ! is_wp_error( $head ) && 404 === (int) wp_remote_retrieve_response_code( $head ) ) {
						/* translators: %s: value. */
						$issues[] = $this->issue( 'low', sprintf( __( 'Missing asset (404): %s', 'site-doctor-wc' ), basename( $asset ) ), __( 'A page references an asset that returns 404.', 'site-doctor-wc' ), array( 'evidence' => $asset_url . ' -> 404' ) );
					}
				}
			}
		}
		// JS console errors cannot be seen server-side; the admin JS collector
		// (assets/js/admin.js) records them on admin pages and stores them in
		// the sdwc_js_errors option for the next scan.
		$js_errors = get_option( 'sdwc_js_errors', array() );
		if ( is_array( $js_errors ) && ! empty( $js_errors ) ) {
			$latest = array_slice( $js_errors, -5 );
			foreach ( $latest as $err ) {
				$issues[] = $this->issue( 'medium', __( 'JavaScript console error recorded', 'site-doctor-wc' ), __( 'A console error was recorded in the admin by the optional JS collector.', 'site-doctor-wc' ), array( 'evidence' => isset( $err['message'] ) ? $err['message'] : '' ) );
			}
		}
		return $issues;
	}
}
