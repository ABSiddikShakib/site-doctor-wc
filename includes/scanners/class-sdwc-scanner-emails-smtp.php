<?php
/**
 * Emails & SMTP scanner.
 *
 * @package Site_Doctor_WC
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SDWC_Scanner_Emails_Smtp extends SDWC_Scanner_Base {

	public function get_id() {
		return 'emails-smtp';
	}

	public function get_label() {
		return __( 'Emails & SMTP', 'site-doctor-wc' );
	}

	public function run() {
		$issues = array();
		// SMTP plugin present?
		$smtp_plugins = array(
			'wp-mail-smtp/wp_mail_smtp.php',
			'post-smtp/postman-smtp.php',
			'easy-wp-smtp/easy-wp-smtp.php',
			'fluent-smtp/fluent-smtp.php',
			'smtp-mailer/smtp-mailer.php',
		);
		$smtp_active = false;
		foreach ( $smtp_plugins as $plugin ) {
			if ( is_plugin_active( $plugin ) ) {
				$smtp_active = true;
				break;
			}
		}
		if ( ! $smtp_active ) {
			$issues[] = $this->issue( 'medium', __( 'No SMTP plugin configured', 'site-doctor-wc' ), __( 'Mail sent with PHP mail() is often rejected or spam-filtered, so order and password emails go missing.', 'site-doctor-wc' ), array( 'evidence' => 'no known SMTP plugin active', 'fix_key' => 'missing_smtp' ) );
		}
		// From address is the default wordpress@ domain?
		$from = get_option( 'woocommerce_email_from_address', '' );
		if ( '' === $from ) {
			$from = get_option( 'admin_email', '' );
		}
		if ( false !== strpos( $from, '@' ) ) {
			$domain = substr( strrchr( $from, '@' ), 1 );
			if ( $domain && $domain !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
				/* translators: %1$s: value, %2$s: value. */
				$issues[] = $this->issue( 'low', __( 'Email “from” address uses a different domain', 'site-doctor-wc' ), sprintf( __( 'WooCommerce emails are sent from %1$s, but the site is %2$s. Mismatched sender domains hurt deliverability and SPF checks.', 'site-doctor-wc' ), $from, wp_parse_url( home_url(), PHP_URL_HOST ) ), array( 'evidence' => 'from=' . $from ) );
			}
		}
		// SPF/DKIM/DMARC hints: check DNS TXT records when possible (non-fatal).
		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		if ( $host && function_exists( 'dns_get_record' ) ) {
			$records = @dns_get_record( $host, DNS_TXT ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			$txt     = '';
			if ( is_array( $records ) ) {
				foreach ( $records as $record ) {
					if ( isset( $record['txt'] ) ) {
						$txt .= ' ' . $record['txt'];
					}
				}
			}
			if ( '' !== $txt && false === stripos( $txt, 'v=spf1' ) ) {
				$issues[] = $this->issue( 'medium', __( 'No SPF record found for the site domain', 'site-doctor-wc' ), __( 'Without SPF, receiving servers are more likely to treat your order emails as spam.', 'site-doctor-wc' ), array( 'evidence' => 'TXT: no v=spf1 for ' . $host, 'fix_key' => 'order_emails_not_sent' ) );
			}
		}
		// Outdated overridden WooCommerce email templates.
		if ( sdwc_woocommerce_active() && function_exists( 'WC' ) ) {
			$theme_dir = get_stylesheet_directory() . '/woocommerce/emails/';
			if ( is_dir( $theme_dir ) ) {
				$core_dir = WC()->plugin_path() . '/templates/emails/';
				foreach ( glob( $theme_dir . '*.php' ) as $file ) {
					$core_file = $core_dir . basename( $file );
					if ( ! file_exists( $core_file ) ) {
						continue;
					}
					$theme_v = $this->template_version( $file );
					$core_v  = $this->template_version( $core_file );
					if ( $theme_v && $core_v && version_compare( $theme_v, $core_v, '<' ) ) {
						/* translators: %s: value. */
						$issues[] = $this->issue( 'low', sprintf( __( 'Outdated email template override: %s', 'site-doctor-wc' ), basename( $file ) ), sprintf( __( 'Theme override is version %1$s; WooCommerce ships %2$s.', 'site-doctor-wc' ), $theme_v, $core_v ), array( 'evidence' => basename( $file ) . ' theme=' . $theme_v . ' core=' . $core_v, 'fix_key' => 'outdated_wc_templates' ) );
					}
				}
			}
		}
		// wp_mail test is intentionally NOT run during a scan (it sends mail).
		// The admin UI offers a "Send test email" button instead.
		return $issues;
	}

	/**
	 * Read the @version header of a template.
	 *
	 * @param string $file File path.
	 * @return string
	 */
	private function template_version( $file ) {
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
