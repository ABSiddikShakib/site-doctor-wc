<?php
/**
 * Error-log scanner: parses debug.log + server PHP error log, streaming.
 *
 * @package Site_Doctor_WC
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SDWC_Scanner_Error_Logs extends SDWC_Scanner_Base {

	public function get_id() {
		return 'error-logs';
	}

	public function get_label() {
		return __( 'Error Logs', 'site-doctor-wc' );
	}

	/**
	 * Candidate log paths.
	 *
	 * @return string[]
	 */
	public function log_paths() {
		$settings = sdwc_get_settings();
		$paths    = array();
		if ( defined( 'WP_DEBUG_LOG' ) && is_string( WP_DEBUG_LOG ) && '' !== WP_DEBUG_LOG ) {
			$paths[] = WP_DEBUG_LOG;
		}
		$paths[] = WP_CONTENT_DIR . '/debug.log';
		$paths[] = ini_get( 'error_log' );
		foreach ( (array) $settings['log_paths'] as $custom ) {
			if ( is_string( $custom ) && '' !== $custom ) {
				$paths[] = $custom;
			}
		}
		$paths = array_filter( array_unique( $paths ) );
		return $paths;
	}

	public function run() {
		$issues  = array();
		$grouped = array();
		$found   = false;
		foreach ( $this->log_paths() as $path ) {
			if ( ! is_string( $path ) || '' === $path || ! is_readable( $path ) ) {
				continue;
			}
			$found = true;
			$tail  = $this->read_tail( $path, 2 * 1024 * 1024 );
			if ( '' === $tail ) {
				continue;
			}
			$lines = explode( "\n", $tail );
			foreach ( $lines as $line ) {
				$line = trim( $line );
				if ( '' === $line ) {
					continue;
				}
				$severity = 'low';
				if ( false !== stripos( $line, 'fatal error' ) || false !== stripos( $line, 'uncaught' ) || false !== stripos( $line, 'allowed memory size' ) ) {
					$severity = 'critical';
				} elseif ( false !== stripos( $line, 'warning' ) || false !== stripos( $line, 'maximum execution time' ) || false !== stripos( $line, 'cannot modify header' ) ) {
					$severity = 'high';
				} elseif ( false !== stripos( $line, 'deprecated' ) || false !== stripos( $line, 'notice' ) ) {
					$severity = 'low';
				} else {
					continue;
				}
				// Group by message without the date prefix / numbers.
				$key = preg_replace( '/^\[[^\]]+\]\s*/', '', $line );
				$key = preg_replace( '/\d+/', '#', (string) $key );
				$key = substr( (string) $key, 0, 300 );
				if ( ! isset( $grouped[ $key ] ) ) {
					$grouped[ $key ] = array( 'count' => 0, 'severity' => $severity, 'sample' => $line );
				}
				$grouped[ $key ]['count']++;
				if ( 'critical' === $severity ) {
					$grouped[ $key ]['severity'] = 'critical';
				}
			}
		}
		if ( ! $found ) {
			$issues[] = $this->issue( 'info', __( 'No readable error log found', 'site-doctor-wc' ), __( 'No debug.log or PHP error log could be read. Enable WP_DEBUG_LOG in wp-config.php so future errors are recorded.', 'site-doctor-wc' ), array( 'evidence' => 'debug.log not found/readable' ) );
			return $issues;
		}
		// Keep the worst groups first, cap at 25 issues.
		uasort(
			$grouped,
			function ( $a, $b ) {
				$rank = array( 'critical' => 0, 'high' => 1, 'low' => 2 );
				$ra   = isset( $rank[ $a['severity'] ] ) ? $rank[ $a['severity'] ] : 3;
				$rb   = isset( $rank[ $b['severity'] ] ) ? $rank[ $b['severity'] ] : 3;
				if ( $ra !== $rb ) {
					return $ra - $rb;
				}
				return $b['count'] - $a['count'];
			}
		);
		$count = 0;
		foreach ( $grouped as $message => $group ) {
			if ( $count >= 25 ) {
				break;
			}
			$count++;
			$file = '';
			if ( preg_match( '/in (\S+\.php) on line (\d+)/', $group['sample'], $m ) ) {
				$file = $m[1] . ':' . $m[2];
			}
			$title = 'critical' === $group['severity']
				? __( 'Fatal error in log', 'site-doctor-wc' )
				: ( 'high' === $group['severity'] ? __( 'PHP warning in log', 'site-doctor-wc' ) : __( 'PHP notice / deprecation in log', 'site-doctor-wc' ) );
			$issues[] = $this->issue(
				$group['severity'],
				$title,
				sprintf(
					/* translators: %d: occurrence count. */
					__( 'This error appeared %d time(s) in the recent error log.', 'site-doctor-wc' ),
					(int) $group['count']
				),
				array(
					'evidence'           => $group['sample'],
					'affected_component' => '' !== $file ? $this->component_for_path( $file ) : '',
				)
			);
		}
		if ( empty( $issues ) ) {
			$issues[] = $this->issue( 'info', __( 'Error log is clean', 'site-doctor-wc' ), __( 'No fatal errors, warnings or deprecations were found in the recent error log.', 'site-doctor-wc' ), array( 'evidence' => 'log tail: 0 matching lines' ) );
		}
		return $issues;
	}
}
