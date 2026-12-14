<?php
/**
 * Code scanner (optional, OFF by default). Read-only static analysis with
 * the PHP tokenizer. NEVER executes scanned code.
 *
 * @package Site_Doctor_WC
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SDWC_Scanner_Code extends SDWC_Scanner_Base {

	public function get_id() {
		return 'code-scanner';
	}

	public function get_label() {
		return __( 'Code Scanner', 'site-doctor-wc' );
	}

	public function run() {
		$issues = array();
		if ( ! sdwc_module_enabled( 'code-scanner' ) ) {
			return $issues;
		}
		$theme = wp_get_theme();
		$dirs  = array();
		if ( $theme && $theme->exists() ) {
			$dirs[] = $theme->get_stylesheet_directory();
		}
		// Only scan the active theme by default (custom plugins are scanned
		// when the user adds their paths in Settings > log paths is not used;
		// keep the default scope small so large sites do not time out).
		$patterns = array(
			'eval'              => array( 'severity' => 'high', 'label' => 'eval() used' ),
			'base64_decode'     => array( 'severity' => 'high', 'label' => 'base64_decode() — possible obfuscated payload' ),
			'create_function'   => array( 'severity' => 'high', 'label' => 'create_function() (removed in PHP 8)' ),
			'$_GET'             => array( 'severity' => 'medium', 'label' => 'Direct $_GET use — check sanitization' ),
			'$_POST'            => array( 'severity' => 'medium', 'label' => 'Direct $_POST use — check sanitization' ),
			'$wpdb->query'      => array( 'severity' => 'medium', 'label' => 'Direct $wpdb->query() — check $wpdb->prepare()' ),
			'query_posts'       => array( 'severity' => 'low', 'label' => 'query_posts() is deprecated' ),
			'wp_get_http'       => array( 'severity' => 'low', 'label' => 'Deprecated function wp_get_http()' ),
		);
		$deprecated = array( 'get_bloginfo(\'url\')', 'wp_title', 'the_author', 'like_escape', 'wp_get_http', 'query_posts' );
		$found      = array();
		foreach ( $dirs as $dir ) {
			if ( ! is_dir( $dir ) ) {
				continue;
			}
			$iterator = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ) );
			$scanned  = 0;
			foreach ( $iterator as $file ) {
				if ( $scanned >= 300 ) {
					break;
				}
				if ( ! $file->isFile() || '.php' !== substr( $file->getFilename(), -4 ) ) {
					continue;
				}
				$scanned++;
				$code = file_get_contents( $file->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
				if ( false === $code ) {
					continue;
				}
				// Tokenizer pass: find function calls without executing anything.
				$tokens = token_get_all( $code );
				foreach ( $tokens as $i => $token ) {
					if ( ! is_array( $token ) || T_STRING !== $token[0] ) {
						continue;
					}
					$name = strtolower( $token[1] );
					if ( isset( $patterns[ $name ] ) ) {
						$key = $name . '|' . $file->getPathname();
						if ( ! isset( $found[ $key ] ) ) {
							$found[ $key ] = array(
								'severity' => $patterns[ $name ]['severity'],
								'label'    => $patterns[ $name ]['label'],
								'file'     => str_replace( ABSPATH, '', $file->getPathname() ),
								'line'     => $token[2],
							);
						}
					}
					if ( in_array( $name, array( 'mysql_query', 'mysql_connect' ), true ) ) {
						$found[ $name . '|' . $file->getPathname() ] = array(
							'severity' => 'high',
							'label'    => 'Removed mysql_* function used',
							'file'     => str_replace( ABSPATH, '', $file->getPathname() ),
							'line'     => $token[2],
						);
					}
				}
				// Simple text checks for superglobals / unprepared queries.
				foreach ( array( '$_GET', '$_POST', '$_REQUEST', '$_FILES', '$_COOKIE' ) as $super ) {
					if ( false !== strpos( $code, $super ) && false === strpos( $code, 'sanitize_' ) ) {
						$key = $super . '|' . $file->getPathname();
						if ( ! isset( $found[ $key ] ) ) {
							$found[ $key ] = array(
								'severity' => 'low',
								'label'    => $super . ' used — verify sanitization nearby',
								'file'     => str_replace( ABSPATH, '', $file->getPathname() ),
								'line'     => 0,
							);
						}
					}
				}
				unset( $deprecated );
			}
		}
		$count = 0;
		foreach ( $found as $item ) {
			if ( $count >= 25 ) {
				break;
			}
			$count++;
			$issues[] = $this->issue(
				$item['severity'],
				$item['label'],
				__( 'Static analysis found this pattern in the active theme. Review the file — it may be a real problem or a false positive.', 'site-doctor-wc' ),
				array(
					'evidence'           => $item['file'] . ( $item['line'] ? ':' . $item['line'] : '' ),
					'affected_component' => $this->component_for_path( $item['file'] ),
					'fix_key'            => 'code_scanner_finding',
				)
			);
		}
		if ( empty( $issues ) ) {
			$issues[] = $this->issue( 'info', __( 'Code scan found no risky patterns', 'site-doctor-wc' ), __( 'The active theme was scanned with the PHP tokenizer and no flagged patterns were found.', 'site-doctor-wc' ), array( 'evidence' => 'code scan: 0 findings' ) );
		}
		return $issues;
	}
}
