<?php
/**
 * Scheduled scan email digest.
 *
 * Builds a plain-text summary of a scheduled scan (health score, per-severity
 * counts, new/resolved/recurring issues and the top issues) and emails it to
 * the configured recipient. Issue evidence is never included in the email.
 *
 * @package Site_Doctor_WC
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SDWC_Email_Digest {

	/** Maximum number of issues listed in a digest. */
	const TOP_ISSUES = 10;

	/** Severity order, most severe first. */
	private static $severities = array( 'critical', 'high', 'medium', 'low', 'info' );

	/**
	 * Valid digest modes.
	 *
	 * @return string[]
	 */
	public static function modes() {
		return array( 'critical', 'always', 'changes' );
	}

	/**
	 * Should a digest be sent for this scan?
	 *
	 * @param string $mode    Digest mode: critical|always|changes.
	 * @param array  $scan    Scan summary (critical_count etc.).
	 * @param array  $compare New/resolved/recurring issue ids vs previous scan.
	 * @param bool   $has_previous Whether a previous completed scan exists.
	 * @return bool
	 */
	public static function should_send( $mode, $scan, $compare, $has_previous = true ) {
		if ( ! in_array( $mode, self::modes(), true ) ) {
			$mode = 'critical';
		}
		if ( 'always' === $mode ) {
			return true;
		}
		if ( 'changes' === $mode ) {
			if ( ! $has_previous ) {
				return true;
			}
			$new      = isset( $compare['new'] ) ? count( (array) $compare['new'] ) : 0;
			$resolved = isset( $compare['resolved'] ) ? count( (array) $compare['resolved'] ) : 0;
			return ( $new + $resolved ) > 0;
		}
		// Critical-only (the pre-1.1 behaviour, kept as the default).
		return isset( $scan['critical_count'] ) && (int) $scan['critical_count'] > 0;
	}

	/**
	 * Sort issues by severity (most severe first), keeping scan order within
	 * a severity, and return the top ones for the digest.
	 *
	 * @param array $issues Normalised issues.
	 * @param int   $limit  Maximum issues to return.
	 * @return array
	 */
	public static function top_issues( $issues, $limit = self::TOP_ISSUES ) {
		$rank = array_flip( self::$severities );
		$open = array();
		foreach ( (array) $issues as $issue ) {
			if ( isset( $issue['status'] ) && in_array( $issue['status'], array( 'fixed', 'ignored' ), true ) ) {
				continue;
			}
			$open[] = $issue;
		}
		// Stable sort by severity rank (PHP 8 sorts are stable; keep an index
		// tie-breaker so PHP 7.4 behaves the same).
		$indexed = array();
		foreach ( $open as $i => $issue ) {
			$indexed[] = array( $i, $issue );
		}
		usort(
			$indexed,
			function ( $a, $b ) use ( $rank ) {
				$ra = isset( $rank[ $a[1]['severity'] ] ) ? $rank[ $a[1]['severity'] ] : 99;
				$rb = isset( $rank[ $b[1]['severity'] ] ) ? $rank[ $b[1]['severity'] ] : 99;
				if ( $ra === $rb ) {
					return $a[0] - $b[0];
				}
				return $ra - $rb;
			}
		);
		$sorted = array();
		foreach ( $indexed as $pair ) {
			$sorted[] = $pair[1];
		}
		return array_slice( $sorted, 0, max( 0, (int) $limit ) );
	}

	/**
	 * Build the digest subject and plain-text body. Pure: no WordPress calls
	 * beyond translation, so it is unit-testable.
	 *
	 * @param array $scan           Scan summary from SDWC_Scan_Engine::run_scan().
	 * @param array $compare        New/resolved/recurring issue ids.
	 * @param array $context        site_name, site_url, issues_url, settings_url,
	 *                              scanned_at (display string), previous_score (int|null),
	 *                              schedule (daily|weekly|off), is_test (bool).
	 * @return array{subject:string,body:string}
	 */
	public static function build( $scan, $compare, $context ) {
		$site_name = isset( $context['site_name'] ) ? (string) $context['site_name'] : '';
		$score     = isset( $scan['health_score'] ) ? (int) $scan['health_score'] : 0;
		$total     = isset( $scan['total_issues'] ) ? (int) $scan['total_issues'] : 0;
		$critical  = isset( $scan['critical_count'] ) ? (int) $scan['critical_count'] : 0;
		$is_test   = ! empty( $context['is_test'] );

		if ( $critical > 0 ) {
			/* translators: 1: site name, 2: critical count, 3: health score. */
			$subject = sprintf( __( '[%1$s] WPSite Doctor: %2$d critical issue(s) — health score %3$d/100', 'site-doctor-wc' ), $site_name, $critical, $score );
		} elseif ( 0 === $total ) {
			/* translators: 1: site name, 2: health score. */
			$subject = sprintf( __( '[%1$s] WPSite Doctor: no issues found — health score %2$d/100', 'site-doctor-wc' ), $site_name, $score );
		} else {
			/* translators: 1: site name, 2: total issues, 3: health score. */
			$subject = sprintf( __( '[%1$s] WPSite Doctor digest: %2$d issue(s) — health score %3$d/100', 'site-doctor-wc' ), $site_name, $total, $score );
		}
		if ( $is_test ) {
			$subject = __( '[Test]', 'site-doctor-wc' ) . ' ' . $subject;
		}

		$lines   = array();
		$lines[] = sprintf(
			/* translators: 1: site name, 2: site URL. */
			__( 'WPSite Doctor scan digest for %1$s (%2$s)', 'site-doctor-wc' ),
			$site_name,
			isset( $context['site_url'] ) ? (string) $context['site_url'] : ''
		);
		if ( ! empty( $context['scanned_at'] ) ) {
			/* translators: %s: scan date/time. */
			$lines[] = sprintf( __( 'Scanned: %s', 'site-doctor-wc' ), (string) $context['scanned_at'] );
		}
		$lines[] = '';

		$score_line = sprintf(
			/* translators: %d: health score. */
			__( 'Health score: %d/100', 'site-doctor-wc' ),
			$score
		);
		if ( isset( $context['previous_score'] ) && null !== $context['previous_score'] ) {
			$delta = $score - (int) $context['previous_score'];
			if ( 0 !== $delta ) {
				$score_line .= sprintf(
					/* translators: 1: signed change, 2: previous score. */
					__( ' (%1$s vs previous scan, was %2$d/100)', 'site-doctor-wc' ),
					( $delta > 0 ? '+' : '' ) . $delta,
					(int) $context['previous_score']
				);
			} else {
				$score_line .= __( ' (unchanged vs previous scan)', 'site-doctor-wc' );
			}
		}
		$lines[] = $score_line;
		$lines[] = '';

		$lines[] = __( 'Issues by severity:', 'site-doctor-wc' );
		foreach ( self::$severities as $severity ) {
			$key     = $severity . '_count';
			$lines[] = sprintf( '  %-9s %d', ucfirst( $severity ) . ':', isset( $scan[ $key ] ) ? (int) $scan[ $key ] : 0 );
		}
		/* translators: %d: total issues. */
		$lines[] = sprintf( __( '  Total:    %d', 'site-doctor-wc' ), $total );
		$lines[] = '';

		$new       = isset( $compare['new'] ) ? count( (array) $compare['new'] ) : 0;
		$resolved  = isset( $compare['resolved'] ) ? count( (array) $compare['resolved'] ) : 0;
		$recurring = isset( $compare['recurring'] ) ? count( (array) $compare['recurring'] ) : 0;
		if ( isset( $context['previous_score'] ) && null !== $context['previous_score'] ) {
			$lines[] = sprintf(
				/* translators: 1: new issues, 2: resolved issues, 3: recurring issues. */
				__( 'Since the previous scan: %1$d new, %2$d resolved, %3$d recurring.', 'site-doctor-wc' ),
				$new,
				$resolved,
				$recurring
			);
			$lines[] = '';
		}

		$issues = isset( $scan['issues'] ) && is_array( $scan['issues'] ) ? $scan['issues'] : array();
		$top    = self::top_issues( $issues );
		if ( ! empty( $top ) ) {
			/* translators: %d: number of issues listed. */
			$lines[] = sprintf( __( 'Top issues (showing %d):', 'site-doctor-wc' ), count( $top ) );
			foreach ( $top as $issue ) {
				$lines[] = sprintf(
					'  [%s] %s (%s)',
					strtoupper( isset( $issue['severity'] ) ? (string) $issue['severity'] : 'low' ),
					isset( $issue['title'] ) ? (string) $issue['title'] : '',
					isset( $issue['module'] ) ? (string) $issue['module'] : ''
				);
			}
			if ( $total > count( $top ) ) {
				/* translators: %d: remaining issues. */
				$lines[] = sprintf( __( '  …and %d more in wp-admin.', 'site-doctor-wc' ), $total - count( $top ) );
			}
			$lines[] = '';
		} elseif ( 0 === $total ) {
			$lines[] = __( 'No issues were found in this scan. Nice work.', 'site-doctor-wc' );
			$lines[] = '';
		}

		if ( ! empty( $context['issues_url'] ) ) {
			/* translators: %s: issues screen URL. */
			$lines[] = sprintf( __( 'Review issues and step-by-step fixes: %s', 'site-doctor-wc' ), (string) $context['issues_url'] );
		}
		if ( ! empty( $context['settings_url'] ) ) {
			/* translators: %s: settings screen URL. */
			$lines[] = sprintf( __( 'Change or turn off these digests: %s', 'site-doctor-wc' ), (string) $context['settings_url'] );
		}
		$lines[] = '';
		$lines[] = __( '— WPSite Doctor (scans are read-only; nothing was changed on your site)', 'site-doctor-wc' );

		return array(
			'subject' => $subject,
			'body'    => implode( "\n", $lines ),
		);
	}

	/**
	 * Previous completed scan's health score, or null if there is none.
	 * Call after the current scan has been stored.
	 *
	 * @return int|null
	 */
	public static function previous_score() {
		global $wpdb;
		$rows = $wpdb->get_col( "SELECT health_score FROM {$wpdb->prefix}" . SDWC_TABLE_SCANS . " WHERE status = 'complete' ORDER BY id DESC LIMIT 2" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Table name is a plugin constant, no user input.
		if ( ! is_array( $rows ) || count( $rows ) < 2 ) {
			return null;
		}
		return (int) $rows[1];
	}

	/**
	 * Recipient for digests: configured alert email, else the site admin email.
	 *
	 * @param array $settings Plugin settings.
	 * @return string Valid email address, or '' if none is usable.
	 */
	public static function recipient( $settings ) {
		$to = isset( $settings['alert_email'] ) ? sanitize_email( (string) $settings['alert_email'] ) : '';
		if ( '' === $to || ! is_email( $to ) ) {
			$to = sanitize_email( (string) get_option( 'admin_email', '' ) );
		}
		return is_email( $to ) ? $to : '';
	}

	/**
	 * Send the digest for a finished scheduled scan, if settings allow it.
	 * Records the outcome in the sdwc_last_digest option. Never retries.
	 *
	 * @param array $scan Scan summary from SDWC_Scan_Engine::run_scan().
	 * @return bool True if an email was sent.
	 */
	public static function maybe_send( $scan ) {
		$settings = sdwc_get_settings();
		if ( empty( $settings['email_alerts'] ) ) {
			return false;
		}
		$mode     = isset( $settings['digest_mode'] ) ? (string) $settings['digest_mode'] : 'critical';
		$engine   = SDWC_Scan_Engine::instance();
		$compare  = $engine->compare_latest_scans();
		$previous = self::previous_score();
		if ( ! self::should_send( $mode, $scan, $compare, null !== $previous ) ) {
			self::record( 'skipped', $mode );
			return false;
		}
		return self::send( $scan, $compare, $previous, false );
	}

	/**
	 * Send a test digest built from the latest stored scan.
	 *
	 * @return array{success:bool,message:string}
	 */
	public static function send_test() {
		global $wpdb;
		$engine = SDWC_Scan_Engine::instance();
		$row    = $engine->latest_scan();
		if ( ! $row || 'complete' !== $row['status'] ) {
			return array(
				'success' => false,
				'message' => __( 'No completed scan yet. Run a scan first, then send a test digest.', 'site-doctor-wc' ),
			);
		}
		$issues = $wpdb->get_results( $wpdb->prepare( "SELECT severity, title, module, status FROM {$wpdb->prefix}" . SDWC_TABLE_ISSUES . ' WHERE scan_id = %d', (int) $row['id'] ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Table name is a plugin constant, no user input.
		$scan   = array(
			'health_score'   => (int) $row['health_score'],
			'total_issues'   => (int) $row['total_issues'],
			'critical_count' => (int) $row['critical_count'],
			'high_count'     => (int) $row['high_count'],
			'medium_count'   => (int) $row['medium_count'],
			'low_count'      => (int) $row['low_count'],
			'info_count'     => (int) $row['info_count'],
			'issues'         => is_array( $issues ) ? $issues : array(),
		);
		$sent = self::send( $scan, $engine->compare_latest_scans(), self::previous_score(), true );
		if ( $sent ) {
			return array(
				'success' => true,
				/* translators: %s: recipient email. */
				'message' => sprintf( __( 'Test digest sent to %s.', 'site-doctor-wc' ), self::recipient( sdwc_get_settings() ) ),
			);
		}
		return array(
			'success' => false,
			'message' => __( 'wp_mail() failed. Configure an SMTP plugin, then try again.', 'site-doctor-wc' ),
		);
	}

	/**
	 * Build and send one digest email.
	 *
	 * @param array    $scan     Scan summary.
	 * @param array    $compare  New/resolved/recurring issue ids.
	 * @param int|null $previous Previous health score.
	 * @param bool     $is_test  Whether this is a test digest.
	 * @return bool
	 */
	private static function send( $scan, $compare, $previous, $is_test ) {
		$settings = sdwc_get_settings();
		$to       = self::recipient( $settings );
		if ( '' === $to ) {
			self::record( 'failed', isset( $settings['digest_mode'] ) ? (string) $settings['digest_mode'] : 'critical' );
			return false;
		}
		$digest = self::build(
			$scan,
			$compare,
			array(
				'site_name'      => get_bloginfo( 'name' ),
				'site_url'       => home_url( '/' ),
				'issues_url'     => admin_url( 'admin.php?page=site-doctor-wc-issues' ),
				'settings_url'   => admin_url( 'admin.php?page=site-doctor-wc-settings' ),
				'scanned_at'     => current_time( 'mysql' ) . ' (' . wp_timezone_string() . ')',
				'previous_score' => $previous,
				'schedule'       => isset( $settings['schedule'] ) ? (string) $settings['schedule'] : 'off',
				'is_test'        => $is_test,
			)
		);
		/**
		 * Filter the digest email before sending.
		 *
		 * @param array  $digest  Subject and body.
		 * @param string $to      Recipient.
		 * @param array  $scan    Scan summary.
		 * @param bool   $is_test Whether this is a test digest.
		 */
		$digest = apply_filters( 'sdwc_digest_email', $digest, $to, $scan, $is_test );
		$sent   = wp_mail( $to, $digest['subject'], $digest['body'] );
		self::record( $sent ? 'sent' : 'failed', isset( $settings['digest_mode'] ) ? (string) $settings['digest_mode'] : 'critical', $is_test );
		if ( $sent ) {
			/**
			 * Fires after a digest email is sent.
			 *
			 * @param string $to      Recipient.
			 * @param array  $scan    Scan summary.
			 * @param bool   $is_test Whether this was a test digest.
			 */
			do_action( 'sdwc_digest_sent', $to, $scan, $is_test );
		}
		return (bool) $sent;
	}

	/**
	 * Record the last digest outcome for the Settings screen.
	 *
	 * @param string $status  sent|failed|skipped.
	 * @param string $mode    Digest mode in effect.
	 * @param bool   $is_test Whether it was a test digest.
	 */
	private static function record( $status, $mode, $is_test = false ) {
		update_option(
			'sdwc_last_digest',
			array(
				'at'      => current_time( 'mysql' ),
				'status'  => $status,
				'mode'    => $mode,
				'is_test' => (bool) $is_test,
			),
			'no'
		);
	}
}
