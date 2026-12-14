<?php
/**
 * Performance scanner.
 *
 * @package Site_Doctor_WC
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SDWC_Scanner_Performance extends SDWC_Scanner_Base {

	public function get_id() {
		return 'performance';
	}

	public function get_label() {
		return __( 'Performance', 'site-doctor-wc' );
	}

	public function run() {
		$issues = array();
		// Object cache.
		if ( ! wp_using_ext_object_cache() ) {
			$issues[] = $this->issue( 'low', __( 'No persistent object cache', 'site-doctor-wc' ), __( 'Without Redis/Memcached, WordPress re-runs the same database queries on every request.', 'site-doctor-wc' ), array( 'evidence' => 'wp_using_ext_object_cache()=false', 'fix_key' => 'missing_object_cache' ) );
		}
		// Page cache: look for a known cache drop-in / plugin.
		$has_cache = file_exists( WP_CONTENT_DIR . '/advanced-cache.php' ) || file_exists( WP_CONTENT_DIR . '/object-cache.php' );
		if ( ! $has_cache ) {
			$cache_plugins = array( 'wp-super-cache/wp-cache.php', 'w3-total-cache/w3-total-cache.php', 'wp-rocket/wp-rocket.php', 'litespeed-cache/litespeed-cache.php', 'wp-fastest-cache/wpFastestCache.php', 'autoptimize/autoptimize.php' );
			foreach ( $cache_plugins as $plugin ) {
				if ( is_plugin_active( $plugin ) ) {
					$has_cache = true;
					break;
				}
			}
		}
		if ( ! $has_cache ) {
			$issues[] = $this->issue( 'medium', __( 'No page cache detected', 'site-doctor-wc' ), __( 'Every visit rebuilds the page from scratch, which is slow under traffic.', 'site-doctor-wc' ), array( 'evidence' => 'no advanced-cache.php / caching plugin found', 'fix_key' => 'no_page_cache' ) );
		}
		// TTFB via loopback (short timeout, non-blocking failure is info only).
		$start    = microtime( true );
		$response = wp_remote_get(
			home_url( '/' ),
			array( 'timeout' => 10, 'sslverify' => false )
		);
		$elapsed  = microtime( true ) - $start;
		if ( is_wp_error( $response ) ) {
			/* translators: %s: value. */
			$issues[] = $this->issue( 'medium', __( 'Loopback request failed (TTFB could not be measured)', 'site-doctor-wc' ), sprintf( __( 'WordPress could not fetch its own home page: %s. Loopback failures also break cron and the editor.', 'site-doctor-wc' ), $response->get_error_message() ), array( 'evidence' => 'loopback error: ' . $response->get_error_message() ) );
		} elseif ( $elapsed > 2 ) {
			/* translators: %.2f: seconds. */
			$issues[] = $this->issue( 'medium', sprintf( __( 'Slow home page: TTFB %.2f s', 'site-doctor-wc' ), $elapsed ), __( 'Time to first byte over 2 seconds means visitors wait too long. Check caching, slow plugins and hosting.', 'site-doctor-wc' ), array( 'evidence' => sprintf( 'TTFB=%.2fs', $elapsed ) ) );
		}
		// Large unoptimized images: sample recent attachments.
		global $wpdb;
		$big = $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} pm JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = '_wp_attachment_metadata' AND p.post_type = 'attachment'" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		if ( $big ) {
			$uploads = wp_upload_dir();
			$basedir = isset( $uploads['basedir'] ) ? $uploads['basedir'] : '';
			$oversize = 0;
			if ( '' !== $basedir && is_dir( $basedir ) ) {
				$files = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $basedir, FilesystemIterator::SKIP_DOTS ) );
				$checked = 0;
				foreach ( $files as $file ) {
					if ( $checked >= 200 ) {
						break;
					}
					if ( $file->isFile() && preg_match( '/\.(jpe?g|png)$/i', $file->getFilename() ) ) {
						$checked++;
						if ( $file->getSize() > 500 * 1024 ) {
							$oversize++;
						}
					}
				}
				if ( $oversize > 10 ) {
					/* translators: %d: value. */
					$issues[] = $this->issue( 'medium', sprintf( __( '%d sampled images are over 500 KB', 'site-doctor-wc' ), $oversize ), __( 'Oversized product images slow page loads and cost mobile shoppers sales.', 'site-doctor-wc' ), array( 'evidence' => 'oversize_images=' . $oversize . ' (sample of 200)', 'fix_key' => 'large_unoptimized_images' ) );
				}
			}
		}
		// Heartbeat / admin-ajax: flag when many active plugins hook ajax heavily is
		// not directly measurable here; use the presence of Query Monitor guidance.
		// Slow hooks: count active plugins as a rough complexity signal.
		if ( function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$active_count = count( (array) get_option( 'active_plugins', array() ) );
		if ( $active_count > 40 ) {
			/* translators: %d: value. */
			$issues[] = $this->issue( 'low', sprintf( __( '%d active plugins', 'site-doctor-wc' ), $active_count ), __( 'Many active plugins increase the chance of slow hooks and conflicts. Review whether all are still needed.', 'site-doctor-wc' ), array( 'evidence' => 'active_plugins=' . $active_count ) );
		}
		return $issues;
	}
}
