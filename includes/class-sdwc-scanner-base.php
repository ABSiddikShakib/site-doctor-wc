<?php
/**
 * Shared scanner base: issue factory helpers.
 *
 * @package Site_Doctor_WC
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

abstract class SDWC_Scanner_Base implements SDWC_Scanner_Interface {

	/**
	 * Whether this scanner needs WooCommerce.
	 *
	 * @return bool
	 */
	public function requires_woocommerce() {
		return false;
	}

	/**
	 * Build an issue array.
	 *
	 * @param string $severity Severity.
	 * @param string $title Title.
	 * @param string $description Description.
	 * @param array  $args Extra keys.
	 * @return array
	 */
	protected function issue( $severity, $title, $description, $args = array() ) {
		$defaults = array(
			'severity'           => $severity,
			'title'              => $title,
			'description'        => $description,
			'evidence'           => '',
			'affected_component' => '',
			'fix_steps'          => array(),
			'docs_links'         => array(),
			'auto_fixable'       => false,
			'fix_callback'       => '',
			'fix_key'            => '',
		);
		return array_merge( $defaults, $args );
	}

	/**
	 * Streaming read of the last $max_bytes of a file (never loads it whole).
	 *
	 * @param string $path File path.
	 * @param int    $max_bytes Max bytes from the end.
	 * @return string
	 */
	protected function read_tail( $path, $max_bytes = 2097152 ) {
		if ( ! is_readable( $path ) ) {
			return '';
		}
		$size = filesize( $path );
		if ( false === $size || 0 === $size ) {
			return '';
		}
		$handle = fopen( $path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( false === $handle ) {
			return '';
		}
		$start = $size > $max_bytes ? $size - $max_bytes : 0;
		fseek( $handle, $start );
		$contents = stream_get_contents( $handle );
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Streaming read of a log/template header; WP_Filesystem would load the whole file.
		return false === $contents ? '' : $contents;
	}

	/**
	 * Map a file path to the plugin/theme/core component that owns it.
	 *
	 * @param string $path File path.
	 * @return string Component slug or 'core'.
	 */
	protected function component_for_path( $path ) {
		$path = str_replace( '\\', '/', (string) $path );
		if ( false !== strpos( $path, '/wp-content/plugins/' ) ) {
			$parts = explode( '/wp-content/plugins/', $path, 2 );
			$rest  = explode( '/', $parts[1] );
			return 'plugin:' . $rest[0];
		}
		if ( false !== strpos( $path, '/wp-content/themes/' ) ) {
			$parts = explode( '/wp-content/themes/', $path, 2 );
			$rest  = explode( '/', $parts[1] );
			return 'theme:' . $rest[0];
		}
		if ( false !== strpos( $path, '/wp-content/mu-plugins/' ) ) {
			return 'mu-plugin';
		}
		return 'core';
	}
}
