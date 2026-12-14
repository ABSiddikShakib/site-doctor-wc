<?php
/**
 * One-click fixes: safe, reversible actions with restore points + logging.
 *
 * @package Site_Doctor_WC
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SDWC_Fixes {

	/** @var SDWC_Fixes|null */
	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Supported fix callbacks.
	 *
	 * @return array Key => label.
	 */
	public static function supported() {
		return array(
			'delete_expired_transients' => __( 'Delete expired transients', 'site-doctor-wc' ),
			'flush_permalinks'          => __( 'Flush permalinks', 'site-doctor-wc' ),
			'clear_woo_sessions'        => __( 'Clear WooCommerce sessions', 'site-doctor-wc' ),
			'create_woo_pages'          => __( 'Re-create missing WooCommerce pages', 'site-doctor-wc' ),
			'raise_memory_limit'        => __( 'Raise WP_MEMORY_LIMIT to 512M (wp-config.php)', 'site-doctor-wc' ),
		);
	}

	/**
	 * Apply a fix. Creates a restore point first, logs the change.
	 *
	 * @param string $callback Fix key.
	 * @param string $issue_id Issue id (for logging).
	 * @return array Result array with success/message/undo.
	 */
	public function apply( $callback, $issue_id = '' ) {
		$callback = sanitize_key( $callback );
		if ( ! isset( self::supported()[ $callback ] ) ) {
			return array( 'success' => false, 'message' => __( 'Unknown fix.', 'site-doctor-wc' ) );
		}
		$restore = $this->restore_point( $callback );
		$result  = $this->run( $callback );
		$log     = get_option( 'sdwc_fix_log', array() );
		if ( ! is_array( $log ) ) {
			$log = array();
		}
		$log[] = array(
			'at'       => current_time( 'mysql' ),
			'user'     => get_current_user_id(),
			'fix'      => $callback,
			'issue_id' => $issue_id,
			'result'   => $result,
			'restore'  => $restore,
		);
		update_option( 'sdwc_fix_log', array_slice( $log, -50 ), 'no' );
		return $result;
	}

	/**
	 * Capture a restore point (export of affected options/rows).
	 *
	 * @param string $callback Fix key.
	 * @return array Restore data.
	 */
	private function restore_point( $callback ) {
		switch ( $callback ) {
			case 'create_woo_pages':
				return array(
					'woocommerce_shop_page_id'      => get_option( 'woocommerce_shop_page_id' ),
					'woocommerce_cart_page_id'      => get_option( 'woocommerce_cart_page_id' ),
					'woocommerce_checkout_page_id'  => get_option( 'woocommerce_checkout_page_id' ),
					'woocommerce_myaccount_page_id' => get_option( 'woocommerce_myaccount_page_id' ),
				);
			case 'raise_memory_limit':
				$config = ABSPATH . 'wp-config.php';
				return array( 'wp_config_backup' => file_exists( $config ) ? $config . '.sdwc-bak-' . time() : '' );
			default:
				return array();
		}
	}

	/**
	 * Execute the fix.
	 *
	 * @param string $callback Fix key.
	 * @return array
	 */
	private function run( $callback ) {
		global $wpdb;
		switch ( $callback ) {
			case 'delete_expired_transients':
				$deleted = $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_timeout_%' AND option_value < UNIX_TIMESTAMP()" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
				/* translators: %d: value. */
				return array( 'success' => true, 'message' => sprintf( __( 'Deleted %d expired transient(s).', 'site-doctor-wc' ), (int) $deleted ), 'undo' => __( 'Transients regenerate automatically; no undo needed.', 'site-doctor-wc' ) );
			case 'flush_permalinks':
				flush_rewrite_rules();
				return array( 'success' => true, 'message' => __( 'Permalink rules flushed.', 'site-doctor-wc' ), 'undo' => __( 'Re-flushing restores the previous rules.', 'site-doctor-wc' ) );
			case 'clear_woo_sessions':
				if ( function_exists( 'WC' ) ) {
					$wpdb->query( "DELETE FROM {$wpdb->prefix}woocommerce_sessions" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
					return array( 'success' => true, 'message' => __( 'WooCommerce sessions cleared. Customers will need to sign in / re-add items to the cart.', 'site-doctor-wc' ), 'undo' => __( 'Sessions cannot be restored; customers simply start a new session.', 'site-doctor-wc' ) );
				}
				return array( 'success' => false, 'message' => __( 'WooCommerce is not active.', 'site-doctor-wc' ) );
			case 'create_woo_pages':
				if ( ! function_exists( 'wc_create_page' ) ) {
					return array( 'success' => false, 'message' => __( 'WooCommerce is not active.', 'site-doctor-wc' ) );
				}
				$created = array();
				foreach ( array( 'shop', 'cart', 'checkout', 'myaccount' ) as $page ) {
					$page_id = wc_get_page_id( $page );
					if ( $page_id <= 0 || 'publish' !== get_post_status( $page_id ) ) {
						$new_id = wc_create_page( $page, 'shop' === $page ? 'shop' : $page, '', '', 0 );
						if ( $new_id ) {
							$created[] = $page;
						}
					}
				}
				/* translators: %s: value. */
				return array( 'success' => true, 'message' => empty( $created ) ? __( 'All WooCommerce pages already exist.', 'site-doctor-wc' ) : sprintf( __( 'Created page(s): %s.', 'site-doctor-wc' ), implode( ', ', $created ) ), 'undo' => __( 'Restore the previous page IDs from the restore point (Site Doctor > Settings > Fix log).', 'site-doctor-wc' ) );
			case 'raise_memory_limit':
				// Explicit, confirmed flow only: back up wp-config.php, then insert
				// the constant before "That's all, stop editing!".
				$config = ABSPATH . 'wp-config.php';
				if ( ! wp_is_writable( $config ) ) {
					return array( 'success' => false, 'message' => __( 'wp-config.php is not writable. Add the constant manually: define( \'WP_MEMORY_LIMIT\', \'512M\' );', 'site-doctor-wc' ) );
				}
				$contents = file_get_contents( $config ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
				if ( false === $contents ) {
					return array( 'success' => false, 'message' => __( 'Could not read wp-config.php.', 'site-doctor-wc' ) );
				}
				if ( false !== strpos( $contents, 'WP_MEMORY_LIMIT' ) ) {
					return array( 'success' => false, 'message' => __( 'WP_MEMORY_LIMIT is already defined in wp-config.php. Edit its value manually if you need more.', 'site-doctor-wc' ) );
				}
				$backup = $config . '.sdwc-bak-' . time();
				copy( $config, $backup ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_read_copy
				$line    = "define( 'WP_MEMORY_LIMIT', '512M' );\n";
				$marker  = "/* That's all, stop editing!";
				if ( false !== strpos( $contents, $marker ) ) {
					$contents = str_replace( $marker, $line . $marker, $contents );
				} else {
					$contents .= "\n" . $line;
				}
				$written = file_put_contents( $config, $contents ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_write_file_put_contents
				if ( false === $written ) {
					return array( 'success' => false, 'message' => __( 'Could not write wp-config.php. A backup was made; restore it if needed.', 'site-doctor-wc' ) );
				}
				/* translators: %s: value. */
				return array( 'success' => true, 'message' => sprintf( __( 'WP_MEMORY_LIMIT set to 512M. Backup saved as %s.', 'site-doctor-wc' ), basename( $backup ) ), 'undo' => sprintf( __( 'Restore the backup file %s over wp-config.php.', 'site-doctor-wc' ), basename( $backup ) ) );
		}
		return array( 'success' => false, 'message' => __( 'Unknown fix.', 'site-doctor-wc' ) );
	}

	/**
	 * Undo a fix using its restore point (best effort; transients/sessions
	 * cannot be restored and say so).
	 *
	 * @param int $log_index Index in the fix log.
	 * @return array
	 */
	public function undo( $log_index ) {
		$log = get_option( 'sdwc_fix_log', array() );
		if ( ! is_array( $log ) || ! isset( $log[ (int) $log_index ] ) ) {
			return array( 'success' => false, 'message' => __( 'Fix log entry not found.', 'site-doctor-wc' ) );
		}
		$entry = $log[ (int) $log_index ];
		if ( 'create_woo_pages' === $entry['fix'] && ! empty( $entry['restore'] ) ) {
			foreach ( $entry['restore'] as $option => $value ) {
				if ( $value ) {
					update_option( $option, $value, 'no' );
				}
			}
			return array( 'success' => true, 'message' => __( 'WooCommerce page IDs restored.', 'site-doctor-wc' ) );
		}
		if ( 'raise_memory_limit' === $entry['fix'] && ! empty( $entry['restore']['wp_config_backup'] ) ) {
			$backup = $entry['restore']['wp_config_backup'];
			if ( file_exists( $backup ) ) {
				copy( $backup, ABSPATH . 'wp-config.php' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_read_copy
				return array( 'success' => true, 'message' => __( 'wp-config.php restored from backup.', 'site-doctor-wc' ) );
			}
		}
		return array( 'success' => false, 'message' => __( 'This fix cannot be undone automatically. See the fix log for manual steps.', 'site-doctor-wc' ) );
	}
}
