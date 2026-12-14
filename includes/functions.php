<?php
/**
 * Shared helpers: settings, masking, issue factory, Woo detection.
 *
 * @package Site_Doctor_WC
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Default plugin settings.
 *
 * @return array
 */
function sdwc_default_settings() {
	return array(
		'enabled_modules'   => array(
			'environment', 'error-logs', 'plugins-themes', 'database', 'performance',
			'security', 'rest-cron', 'frontend-js', 'woocommerce-core',
			'woocommerce-checkout', 'woocommerce-data', 'emails-smtp',
		),
		'schedule'          => 'off',
		'email_alerts'      => false,
		// critical = only when critical issues are found (pre-1.1 behaviour);
		// always = after every scheduled scan; changes = when issues change.
		'digest_mode'       => 'critical',
		'alert_email'       => get_option( 'admin_email', '' ),
		'log_paths'         => array(),
		'ignore_rules'      => array(),
		'ai_enabled'        => false,
		'ai_provider'       => 'openai',
		'ai_api_key'        => '',
		'data_retention'    => 90,
		'delete_on_uninstall' => false,
		'code_scanner_enabled' => false,
		'conflict_detection_enabled' => false,
	);
}

/**
 * Get merged settings.
 *
 * @return array
 */
function sdwc_get_settings() {
	$saved = get_option( 'sdwc_settings', array() );
	if ( ! is_array( $saved ) ) {
		$saved = array();
	}
	return array_merge( sdwc_default_settings(), $saved );
}

/**
 * Is WooCommerce active?
 *
 * @return bool
 */
function sdwc_woocommerce_active() {
	return class_exists( 'WooCommerce' ) || function_exists( 'WC' );
}

/**
 * Is a module enabled?
 *
 * @param string $module_id Module id.
 * @return bool
 */
function sdwc_module_enabled( $module_id ) {
	$settings = sdwc_get_settings();
	if ( 'code-scanner' === $module_id ) {
		return ! empty( $settings['code_scanner_enabled'] );
	}
	if ( 'conflict-detection' === $module_id ) {
		return ! empty( $settings['conflict_detection_enabled'] );
	}
	return in_array( $module_id, (array) $settings['enabled_modules'], true );
}

/**
 * Mask secrets in evidence text: passwords, salts, keys, emails, card numbers.
 *
 * @param string $text Raw text.
 * @return string
 */
function sdwc_mask_secrets( $text ) {
	if ( ! is_string( $text ) || '' === $text ) {
		return $text;
	}
	$patterns = array(
		'/(DB_PASSWORD|AUTH_KEY|SECURE_AUTH_KEY|LOGGED_IN_KEY|NONCE_KEY|AUTH_SALT|SECURE_AUTH_SALT|LOGGED_IN_SALT|NONCE_SALT|WP_CACHE_KEY_SALT)[\'"]?\s*[,=:]\s*[\'"][^\'"]+[\'"]/i' => '$1: ***',
		'/(api[_-]?key|secret|password|passwd|token)[\'"]?\s*[:=]\s*[\'"][^\'"]+[\'"]/i' => '$1: ***',
		'/\b\d{13,19}\b/' => '****-****-****-****',
		'/\b[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}\b/' => '***@***',
		'/(sk-[A-Za-z0-9]{8,})/' => 'sk-***',
	);
	foreach ( $patterns as $pattern => $replacement ) {
		$text = preg_replace( $pattern, $replacement, $text );
	}
	return $text;
}

/**
 * Build a stable issue id from module + title + evidence fingerprint.
 *
 * @param string $module Module id.
 * @param string $title  Title.
 * @param string $evidence Evidence fingerprint.
 * @return string
 */
function sdwc_issue_id( $module, $title, $evidence = '' ) {
	return substr( md5( $module . '|' . $title . '|' . substr( (string) $evidence, 0, 200 ) ), 0, 32 );
}

/**
 * Byte size to human string.
 *
 * @param int $bytes Bytes.
 * @return string
 */
function sdwc_size_format( $bytes ) {
	return size_format( (int) $bytes, 1 );
}

/**
 * Convert a php.ini shorthand (128M) to bytes.
 *
 * @param string $value Shorthand.
 * @return int
 */
function sdwc_shorthand_to_bytes( $value ) {
	$value = trim( (string) $value );
	if ( '' === $value ) {
		return 0;
	}
	$last = strtolower( substr( $value, -1 ) );
	$num  = (int) $value;
	switch ( $last ) {
		case 'g':
			$num *= 1024;
			// Fall through.
		case 'm':
			$num *= 1024;
			// Fall through.
		case 'k':
			$num *= 1024;
			break;
	}
	return $num;
}

/**
 * Encrypt a value with a site-specific key (wp_salt). Not a substitute for
 * a vault; the AI key is only ever stored when the user opts in.
 *
 * @param string $value Plaintext.
 * @return string Base64 ciphertext (or obfuscated fallback).
 */
function sdwc_encrypt( $value ) {
	if ( '' === (string) $value ) {
		return '';
	}
	$key = wp_salt( 'secure_auth' );
	if ( function_exists( 'openssl_encrypt' ) ) {
		$iv     = openssl_random_pseudo_bytes( 16 );
		$cipher = openssl_encrypt( $value, 'AES-256-CBC', hash( 'sha256', $key, true ), 0, $iv );
		if ( false !== $cipher ) {
			return base64_encode( $iv . $cipher ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		}
	}
	// Fallback: XOR obfuscation with the site salt (documented in readme).
	$out = '';
	$len = strlen( $value );
	for ( $i = 0; $i < $len; $i++ ) {
		$out .= $value[ $i ] ^ $key[ $i % strlen( $key ) ];
	}
	return 'xor:' . base64_encode( $out ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
}

/**
 * Decrypt a value produced by sdwc_encrypt().
 *
 * @param string $value Ciphertext.
 * @return string
 */
function sdwc_decrypt( $value ) {
	if ( '' === (string) $value ) {
		return '';
	}
	$key = wp_salt( 'secure_auth' );
	if ( 0 === strpos( $value, 'xor:' ) ) {
		$raw = base64_decode( substr( $value, 4 ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		$out = '';
		$len = strlen( $raw );
		for ( $i = 0; $i < $len; $i++ ) {
			$out .= $raw[ $i ] ^ $key[ $i % strlen( $key ) ];
		}
		return $out;
	}
	if ( function_exists( 'openssl_decrypt' ) ) {
		$raw = base64_decode( $value ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		if ( false !== $raw && strlen( $raw ) > 16 ) {
			$iv     = substr( $raw, 0, 16 );
			$cipher = substr( $raw, 16 );
			$plain  = openssl_decrypt( $cipher, 'AES-256-CBC', hash( 'sha256', $key, true ), 0, $iv );
			if ( false !== $plain ) {
				return $plain;
			}
		}
	}
	return '';
}
