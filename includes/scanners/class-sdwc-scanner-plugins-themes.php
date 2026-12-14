<?php
/**
 * Plugins & themes scanner.
 *
 * @package Site_Doctor_WC
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SDWC_Scanner_Plugins_Themes extends SDWC_Scanner_Base {

	public function get_id() {
		return 'plugins-themes';
	}

	public function get_label() {
		return __( 'Plugins & Themes', 'site-doctor-wc' );
	}

	public function run() {
		$issues = array();
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$all_plugins = get_plugins();
		$active      = (array) get_option( 'active_plugins', array() );
		$inactive    = 0;
		foreach ( $all_plugins as $file => $data ) {
			$slug = explode( '/', $file );
			$slug = $slug[0];
			if ( ! in_array( $file, $active, true ) ) {
				$inactive++;
			}
			// Abandoned: no update info and very old version date is unreliable; use
			// the plugin's "last updated" from the update API when available.
			if ( ! empty( $data['Version'] ) && version_compare( $data['Version'], '1.0', '<' ) ) {
				/* translators: %1$s: value, %2$s: value. */
				$issues[] = $this->issue( 'low', sprintf( __( 'Plugin “%1$s” is on version %2$s', 'site-doctor-wc' ), $data['Name'], $data['Version'] ), __( 'Very early versions often lack fixes. Check for an update.', 'site-doctor-wc' ), array( 'affected_component' => 'plugin:' . $slug ) );
			}
		}
		if ( $inactive > 10 ) {
			/* translators: %d: value. */
			$issues[] = $this->issue( 'low', sprintf( __( '%d inactive plugins installed', 'site-doctor-wc' ), $inactive ), __( 'Inactive plugins do not run, but they are still code on the server that must be kept updated.', 'site-doctor-wc' ), array( 'evidence' => 'inactive=' . $inactive, 'fix_key' => 'inactive_plugin_bloat' ) );
		}
		// Updates available.
		if ( function_exists( 'get_site_transient' ) ) {
			$updates = get_site_transient( 'update_plugins' );
			if ( $updates && ! empty( $updates->response ) ) {
				$count = count( (array) $updates->response );
				$names = array();
				foreach ( (array) $updates->response as $file => $info ) {
					$names[] = isset( $all_plugins[ $file ]['Name'] ) ? $all_plugins[ $file ]['Name'] : $file;
				}
				/* translators: %d: value. */
				$issues[] = $this->issue( 'high', sprintf( __( '%d plugin update(s) available', 'site-doctor-wc' ), $count ), __( 'Outdated plugins miss security patches and can conflict with newer core/WooCommerce versions.', 'site-doctor-wc' ), array( 'evidence' => implode( ', ', array_slice( $names, 0, 10 ) ), 'fix_key' => 'outdated_plugins' ) );
			}
			$theme_updates = get_site_transient( 'update_themes' );
			if ( $theme_updates && ! empty( $theme_updates->response ) ) {
				$issues[] = $this->issue( 'medium', __( 'Theme update(s) available', 'site-doctor-wc' ), __( 'Update the theme from Dashboard > Updates.', 'site-doctor-wc' ), array( 'evidence' => implode( ', ', array_keys( (array) $theme_updates->response ) ) ) );
			}
			$core_updates = get_site_transient( 'update_core' );
			if ( $core_updates && ! empty( $core_updates->updates ) ) {
				foreach ( (array) $core_updates->updates as $update ) {
					if ( isset( $update->response ) && 'latest' !== $update->response ) {
						$issues[] = $this->issue( 'high', __( 'WordPress core update available', 'site-doctor-wc' ), __( 'An outdated core misses security fixes.', 'site-doctor-wc' ), array( 'evidence' => 'core update: ' . ( isset( $update->version ) ? $update->version : '' ), 'fix_key' => 'outdated_core' ) );
						break;
					}
				}
			}
		}
		// Abandoned check via update API "last updated" is not stored locally; use
		// file modification time as a weak signal and only flag very old files.
		foreach ( $all_plugins as $file => $data ) {
			$path = WP_PLUGIN_DIR . '/' . $file;
			if ( file_exists( $path ) && filemtime( $path ) < strtotime( '-3 years' ) ) {
				/* translators: %s: value. */
				$issues[] = $this->issue( 'medium', sprintf( __( 'Plugin “%s” has not been modified in 3+ years', 'site-doctor-wc' ), $data['Name'] ), __( 'It may be abandoned. Verify on wordpress.org that it is still maintained, and look for a maintained alternative.', 'site-doctor-wc' ), array( 'affected_component' => 'plugin:' . explode( '/', $file )[0], 'fix_key' => 'abandoned_plugin' ) );
				break;
			}
		}
		// Theme checks.
		$theme = wp_get_theme();
		if ( $theme && $theme->exists() ) {
			if ( $theme->parent() && ! $theme->parent()->exists() ) {
				$issues[] = $this->issue( 'high', __( 'Child theme parent is missing', 'site-doctor-wc' ), __( 'The active child theme points to a parent theme that is not installed.', 'site-doctor-wc' ), array( 'affected_component' => 'theme:' . $theme->get_stylesheet() ) );
			}
			// WooCommerce template support.
			if ( sdwc_woocommerce_active() && ! current_theme_supports( 'woocommerce' ) ) {
				$issues[] = $this->issue( 'medium', __( 'Theme does not declare WooCommerce support', 'site-doctor-wc' ), __( 'The theme has not declared WooCommerce support, so shop pages may look broken. Most modern themes declare it; otherwise add add_theme_support( "woocommerce" ).', 'site-doctor-wc' ), array( 'affected_component' => 'theme:' . $theme->get_stylesheet() ) );
			}
			// Outdated WooCommerce template overrides are handled by the Woo scanner,
			// but flag a missing woocommerce.php / archive-product.php sanity here.
			if ( sdwc_woocommerce_active() && $theme->parent() ) {
				$override_dir = $theme->get_stylesheet_directory() . '/woocommerce';
				if ( is_dir( $override_dir ) ) {
					$files = glob( $override_dir . '/*.php' );
					if ( $files && count( $files ) > 20 ) {
						$issues[] = $this->issue( 'low', __( 'Theme overrides many WooCommerce templates', 'site-doctor-wc' ), __( 'Many overrides make WooCommerce updates risky. Keep only the overrides you actually need.', 'site-doctor-wc' ), array( 'evidence' => count( $files ) . ' overrides', 'fix_key' => 'outdated_wc_templates' ) );
					}
				}
			}
		}
		return $issues;
	}
}
