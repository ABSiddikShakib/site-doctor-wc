<?php
/**
 * AJAX handlers.
 *
 * @package Site_Doctor_WC
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SDWC_Ajax {

	/** @var SDWC_Ajax|null */
	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'wp_ajax_sdwc_run_scan', array( $this, 'run_scan' ) );
		add_action( 'wp_ajax_sdwc_scan_progress', array( $this, 'scan_progress' ) );
		add_action( 'wp_ajax_sdwc_issue_action', array( $this, 'issue_action' ) );
		add_action( 'wp_ajax_sdwc_apply_fix', array( $this, 'apply_fix' ) );
		add_action( 'wp_ajax_sdwc_undo_fix', array( $this, 'undo_fix' ) );
		add_action( 'wp_ajax_sdwc_test_email', array( $this, 'test_email' ) );
		add_action( 'wp_ajax_sdwc_send_test_digest', array( $this, 'send_test_digest' ) );
		add_action( 'wp_ajax_sdwc_clear_log', array( $this, 'clear_log' ) );
		add_action( 'wp_ajax_sdwc_ai_suggest', array( $this, 'ai_suggest' ) );
		add_action( 'wp_ajax_sdwc_js_error', array( $this, 'js_error' ) );
		add_action( 'wp_ajax_nopriv_sdwc_js_error', array( $this, 'js_error' ) );
	}

	/**
	 * Capability + nonce check helper.
	 *
	 * @return bool
	 */
	private function can() {
		return current_user_can( 'manage_options' ) && check_ajax_referer( 'sdwc_nonce', 'nonce', false );
	}

	public function run_scan() {
		if ( ! $this->can() ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'site-doctor-wc' ) ), 403 );
		}
		$modules = isset( $_POST['modules'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['modules'] ) ) : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$engine  = SDWC_Scan_Engine::instance();
		$result  = $engine->run_scan( $modules );
		if ( false === $result ) {
			wp_send_json_error( array( 'message' => __( 'Scan could not start.', 'site-doctor-wc' ) ), 500 );
		}
		unset( $result['issues'] );
		wp_send_json_success( $result );
	}

	public function scan_progress() {
		if ( ! current_user_can( 'manage_options' ) || ! check_ajax_referer( 'sdwc_nonce', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'site-doctor-wc' ) ), 403 );
		}
		wp_send_json_success( get_transient( 'sdwc_scan_progress' ) ? get_transient( 'sdwc_scan_progress' ) : array( 'done' => 0, 'total' => 0 ) );
	}

	public function issue_action() {
		if ( ! $this->can() ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'site-doctor-wc' ) ), 403 );
		}
		global $wpdb;
		$issue_id = isset( $_POST['issue_id'] ) ? sanitize_text_field( wp_unslash( $_POST['issue_id'] ) ) : '';
		$action   = isset( $_POST['action_type'] ) ? sanitize_key( wp_unslash( $_POST['action_type'] ) ) : '';
		if ( ! in_array( $action, array( 'fixed', 'ignored', 'open' ), true ) || '' === $issue_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid request.', 'site-doctor-wc' ) ), 400 );
		}
		$wpdb->update(
			$wpdb->prefix . SDWC_TABLE_ISSUES,
			array( 'status' => $action, 'updated_at' => current_time( 'mysql' ) ),
			array( 'issue_id' => $issue_id ),
			array( '%s', '%s' ),
			array( '%s' )
		);
		wp_send_json_success( array( 'status' => $action ) );
	}

	public function apply_fix() {
		if ( ! $this->can() ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'site-doctor-wc' ) ), 403 );
		}
		$callback = isset( $_POST['fix_callback'] ) ? sanitize_key( wp_unslash( $_POST['fix_callback'] ) ) : '';
		$issue_id = isset( $_POST['issue_id'] ) ? sanitize_text_field( wp_unslash( $_POST['issue_id'] ) ) : '';
		$confirmed = isset( $_POST['confirmed'] ) && '1' === $_POST['confirmed'];
		if ( ! $confirmed ) {
			wp_send_json_error( array( 'message' => __( 'Please confirm the fix first.', 'site-doctor-wc' ) ), 400 );
		}
		$result = SDWC_Fixes::instance()->apply( $callback, $issue_id );
		if ( $result['success'] ) {
			wp_send_json_success( $result );
		}
		wp_send_json_error( $result, 400 );
	}

	public function undo_fix() {
		if ( ! $this->can() ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'site-doctor-wc' ) ), 403 );
		}
		$index  = isset( $_POST['log_index'] ) ? (int) $_POST['log_index'] : -1;
		$result = SDWC_Fixes::instance()->undo( $index );
		if ( $result['success'] ) {
			wp_send_json_success( $result );
		}
		wp_send_json_error( $result, 400 );
	}

	public function test_email() {
		if ( ! $this->can() ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'site-doctor-wc' ) ), 403 );
		}
		$to   = get_option( 'admin_email' );
		$sent = wp_mail( $to, __( 'WPSite Doctor test email', 'site-doctor-wc' ), __( 'If you received this, wp_mail() works on your site.', 'site-doctor-wc' ) );
		if ( $sent ) {
			/* translators: %s: value. */
			wp_send_json_success( array( 'message' => sprintf( __( 'Test email sent to %s.', 'site-doctor-wc' ), $to ) ) );
		}
		wp_send_json_error( array( 'message' => __( 'wp_mail() failed. Configure an SMTP plugin.', 'site-doctor-wc' ) ), 500 );
	}

	public function send_test_digest() {
		if ( ! $this->can() ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'site-doctor-wc' ) ), 403 );
		}
		$result = SDWC_Email_Digest::send_test();
		if ( $result['success'] ) {
			wp_send_json_success( array( 'message' => $result['message'] ) );
		}
		wp_send_json_error( array( 'message' => $result['message'] ), 500 );
	}

	public function clear_log() {
		if ( ! $this->can() ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'site-doctor-wc' ) ), 403 );
		}
		$path = WP_CONTENT_DIR . '/debug.log';
		if ( file_exists( $path ) && wp_is_writable( $path ) ) {
			file_put_contents( $path, '' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_write_file_put_contents, PluginCheck.CodeAnalysis.WriteFile.PluginDirectoryWrite -- Truncates wp-content/debug.log at the admin's explicit click; not plugin-folder data.
			wp_send_json_success( array( 'message' => __( 'debug.log cleared.', 'site-doctor-wc' ) ) );
		}
		wp_send_json_error( array( 'message' => __( 'debug.log could not be cleared (missing or not writable).', 'site-doctor-wc' ) ), 400 );
	}

	public function ai_suggest() {
		if ( ! $this->can() ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'site-doctor-wc' ) ), 403 );
		}
		$settings = sdwc_get_settings();
		if ( empty( $settings['ai_enabled'] ) ) {
			wp_send_json_error( array( 'message' => __( 'The AI assistant is disabled in Settings.', 'site-doctor-wc' ) ), 400 );
		}
		$issue_id = isset( $_POST['issue_id'] ) ? sanitize_text_field( wp_unslash( $_POST['issue_id'] ) ) : '';
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}" . SDWC_TABLE_ISSUES . ' WHERE issue_id = %s ORDER BY id DESC LIMIT 1', $issue_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		if ( ! $row ) {
			wp_send_json_error( array( 'message' => __( 'Issue not found.', 'site-doctor-wc' ) ), 404 );
		}
		$text = SDWC_Fix_Library::instance()->ai_suggest( $row );
		if ( null === $text ) {
			wp_send_json_error( array( 'message' => __( 'The AI service did not return a suggestion. Check your API key in Settings.', 'site-doctor-wc' ) ), 500 );
		}
		wp_send_json_success( array( 'suggestion' => $text, 'label' => __( 'AI-generated, review before applying', 'site-doctor-wc' ) ) );
	}

	/**
	 * Optional admin-only JS error collector (stores last 20 errors).
	 */
	public function js_error() {
		if ( ! current_user_can( 'manage_options' ) || ! check_ajax_referer( 'sdwc_nonce', 'nonce', false ) ) {
			wp_send_json_error( array(), 403 );
		}
		$message = isset( $_POST['message'] ) ? sanitize_text_field( wp_unslash( $_POST['message'] ) ) : '';
		if ( '' !== $message ) {
			$errors   = get_option( 'sdwc_js_errors', array() );
			$errors[] = array( 'message' => $message, 'at' => current_time( 'mysql' ) );
			update_option( 'sdwc_js_errors', array_slice( $errors, -20 ), 'no' );
		}
		wp_send_json_success();
	}
}
