<?php
/**
 * Admin UI: menu, dashboard, issues, WooCommerce, logs, history, settings, export.
 *
 * @package Site_Doctor_WC
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SDWC_Admin {

	/** @var SDWC_Admin|null */
	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'network_admin_menu', array( $this, 'register_network_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'admin_bar_menu', array( $this, 'admin_bar' ), 100 );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
	}

	public function register_menu() {
		add_menu_page(
			__( 'Site Doctor', 'site-doctor-wc' ),
			__( 'Site Doctor', 'site-doctor-wc' ),
			'manage_options',
			'site-doctor-wc',
			array( $this, 'render_dashboard' ),
			'dashicons-heart',
			58
		);
		add_submenu_page( 'site-doctor-wc', __( 'Dashboard', 'site-doctor-wc' ), __( 'Dashboard', 'site-doctor-wc' ), 'manage_options', 'site-doctor-wc', array( $this, 'render_dashboard' ) );
		add_submenu_page( 'site-doctor-wc', __( 'Issues', 'site-doctor-wc' ), __( 'Issues', 'site-doctor-wc' ), 'manage_options', 'site-doctor-wc-issues', array( $this, 'render_issues' ) );
		add_submenu_page( 'site-doctor-wc', __( 'WooCommerce', 'site-doctor-wc' ), __( 'WooCommerce', 'site-doctor-wc' ), 'manage_woocommerce', 'site-doctor-wc-woo', array( $this, 'render_woo' ) );
		add_submenu_page( 'site-doctor-wc', __( 'Logs', 'site-doctor-wc' ), __( 'Logs', 'site-doctor-wc' ), 'manage_options', 'site-doctor-wc-logs', array( $this, 'render_logs' ) );
		add_submenu_page( 'site-doctor-wc', __( 'Scan History', 'site-doctor-wc' ), __( 'Scan History', 'site-doctor-wc' ), 'manage_options', 'site-doctor-wc-history', array( $this, 'render_history' ) );
		add_submenu_page( 'site-doctor-wc', __( 'Export', 'site-doctor-wc' ), __( 'Export', 'site-doctor-wc' ), 'manage_options', 'site-doctor-wc-export', array( $this, 'render_export' ) );
		add_submenu_page( 'site-doctor-wc', __( 'Settings', 'site-doctor-wc' ), __( 'Settings', 'site-doctor-wc' ), 'manage_options', 'site-doctor-wc-settings', array( $this, 'render_settings' ) );
	}

	public function register_network_menu() {
		if ( ! is_multisite() || ! current_user_can( 'manage_network' ) ) {
			return;
		}
		add_menu_page( __( 'Site Doctor', 'site-doctor-wc' ), __( 'Site Doctor', 'site-doctor-wc' ), 'manage_network', 'site-doctor-wc', array( $this, 'render_dashboard' ), 'dashicons-heart', 58 );
	}

	public function enqueue( $hook ) {
		if ( false === strpos( (string) $hook, 'site-doctor' ) && 'toplevel_page_site-doctor-wc' !== $hook ) {
			return;
		}
		wp_enqueue_style( 'sdwc-admin', SDWC_PLUGIN_URL . 'assets/css/admin.css', array(), SDWC_VERSION );
		wp_enqueue_script( 'sdwc-admin', SDWC_PLUGIN_URL . 'assets/js/admin.js', array( 'jquery' ), SDWC_VERSION, true );
		wp_localize_script(
			'sdwc-admin',
			'sdwcData',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'sdwc_nonce' ),
				'i18n'    => array(
					'scanRunning' => __( 'Scan running…', 'site-doctor-wc' ),
					'scanDone'    => __( 'Scan complete.', 'site-doctor-wc' ),
					'confirmFix'  => __( 'Apply this fix? A restore point is created first. This action is logged.', 'site-doctor-wc' ),
					'confirmClearLog' => __( 'Clear debug.log? This cannot be undone.', 'site-doctor-wc' ),
				),
			)
		);
	}

	/**
	 * Admin-bar indicator with the critical issue count.
	 *
	 * @param WP_Admin_Bar $bar Admin bar.
	 */
	public function admin_bar( $bar ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$scan = SDWC_Scan_Engine::instance()->latest_scan();
		$count = $scan ? (int) $scan['critical_count'] : 0;
		$bar->add_node(
			array(
				'id'    => 'sdwc-admin-bar',
				'title' => $count > 0
					/* translators: %d: value. */
					? sprintf( /* translators: %d: critical count. */ __( 'Site Doctor: %d critical', 'site-doctor-wc' ), $count )
					: __( 'Site Doctor: OK', 'site-doctor-wc' ),
				'href'  => admin_url( 'admin.php?page=site-doctor-wc' ),
				'meta'  => array( 'class' => $count > 0 ? 'sdwc-critical' : 'sdwc-ok' ),
			)
		);
	}

	public function register_settings() {
		register_setting(
			'sdwc_settings_group',
			'sdwc_settings',
			array( 'sanitize_callback' => array( $this, 'sanitize_settings' ) )
		);
	}

	/**
	 * Sanitize settings input; encrypt the AI key.
	 *
	 * @param array $input Raw input.
	 * @return array
	 */
	public function sanitize_settings( $input ) {
		$old    = sdwc_get_settings();
		$output = $old;
		if ( isset( $input['enabled_modules'] ) && is_array( $input['enabled_modules'] ) ) {
			$output['enabled_modules'] = array_map( 'sanitize_key', $input['enabled_modules'] );
		}
		$schedule                         = isset( $input['schedule'] ) ? sanitize_key( $input['schedule'] ) : 'off';
		$output['schedule']               = in_array( $schedule, array( 'off', 'daily', 'weekly' ), true ) ? $schedule : 'off';
		$output['email_alerts']           = ! empty( $input['email_alerts'] );
		$digest_mode                      = isset( $input['digest_mode'] ) ? sanitize_key( $input['digest_mode'] ) : 'critical';
		$output['digest_mode']            = in_array( $digest_mode, SDWC_Email_Digest::modes(), true ) ? $digest_mode : 'critical';
		$output['alert_email']            = isset( $input['alert_email'] ) ? sanitize_email( $input['alert_email'] ) : '';
		$output['ai_enabled']             = ! empty( $input['ai_enabled'] );
		$output['ai_provider']            = isset( $input['ai_provider'] ) ? sanitize_key( $input['ai_provider'] ) : 'openai';
		$output['data_retention']         = isset( $input['data_retention'] ) ? max( 7, (int) $input['data_retention'] ) : 90;
		$output['delete_on_uninstall']    = ! empty( $input['delete_on_uninstall'] );
		$output['code_scanner_enabled']   = ! empty( $input['code_scanner_enabled'] );
		$output['conflict_detection_enabled'] = ! empty( $input['conflict_detection_enabled'] );
		if ( isset( $input['log_paths'] ) ) {
			$paths = array_filter( array_map( 'trim', explode( "\n", sanitize_textarea_field( $input['log_paths'] ) ) ) );
			$output['log_paths'] = $paths;
		}
		if ( isset( $input['ai_api_key'] ) ) {
			$key = trim( sanitize_text_field( $input['ai_api_key'] ) );
			// Keep the stored key if the field shows the placeholder.
			if ( '' === $key || '********' === $key ) {
				$output['ai_api_key'] = $old['ai_api_key'];
			} else {
				$output['ai_api_key'] = sdwc_encrypt( $key );
			}
		}
		return $output;
	}

	/**
	 * Latest scan's issues.
	 *
	 * @param array $filters Optional filters.
	 * @return array
	 */
	public function get_latest_issues( $filters = array() ) {
		global $wpdb;
		$scan = SDWC_Scan_Engine::instance()->latest_scan();
		if ( ! $scan ) {
			return array();
		}
		$where  = array( 'scan_id = %d' );
		$params = array( (int) $scan['id'] );
		foreach ( array( 'severity', 'module', 'status' ) as $field ) {
			if ( ! empty( $filters[ $field ] ) ) {
				$where[]  = "{$field} = %s";
				$params[] = sanitize_key( $filters[ $field ] );
			}
		}
		$sql = "SELECT * FROM {$wpdb->prefix}" . SDWC_TABLE_ISSUES . ' WHERE ' . implode( ' AND ', $where ) . ' ORDER BY FIELD(severity, "critical","high","medium","low","info"), id DESC LIMIT 500';
		return $wpdb->get_results( $wpdb->prepare( $sql, $params ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	// -- Renderers ---------------------------------------------------------

	public function render_dashboard() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'site-doctor-wc' ) );
		}
		$scan     = SDWC_Scan_Engine::instance()->latest_scan();
		$score    = $scan ? (int) $scan['health_score'] : null;
		$settings = sdwc_get_settings();
		include SDWC_PLUGIN_DIR . 'admin/views/dashboard.php';
	}

	public function render_issues() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'site-doctor-wc' ) );
		}
		$filters = array(
			'severity' => isset( $_GET['severity'] ) ? sanitize_key( wp_unslash( $_GET['severity'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			'module'   => isset( $_GET['module'] ) ? sanitize_key( wp_unslash( $_GET['module'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			'status'   => isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		);
		$issues  = $this->get_latest_issues( array_filter( $filters ) );
		$modules = SDWC_Scan_Engine::instance()->get_scanners();
		include SDWC_PLUGIN_DIR . 'admin/views/issues.php';
	}

	public function render_woo() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'site-doctor-wc' ) );
		}
		$issues = $this->get_latest_issues();
		$woo_issues = array_filter(
			$issues,
			function ( $issue ) {
				return 0 === strpos( $issue['module'], 'woocommerce' );
			}
		);
		include SDWC_PLUGIN_DIR . 'admin/views/woo.php';
	}

	public function render_logs() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'site-doctor-wc' ) );
		}
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$scanner = new SDWC_Scanner_Error_Logs();
		$lines  = array();
		foreach ( $scanner->log_paths() as $path ) {
			if ( is_readable( $path ) ) {
				$tail = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
				if ( false !== $tail ) {
					$lines = array_merge( $lines, explode( "\n", substr( $tail, -1048576 ) ) );
				}
			}
		}
		if ( '' !== $search ) {
			$lines = array_filter( $lines, function ( $line ) use ( $search ) {
				return false !== stripos( $line, $search );
			} );
		}
		$lines = array_slice( array_reverse( $lines ), 0, 500 );
		include SDWC_PLUGIN_DIR . 'admin/views/logs.php';
	}

	public function render_history() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'site-doctor-wc' ) );
		}
		global $wpdb;
		$scans = $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}" . SDWC_TABLE_SCANS . ' ORDER BY id DESC LIMIT 20', ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$compare = SDWC_Scan_Engine::instance()->compare_latest_scans();
		include SDWC_PLUGIN_DIR . 'admin/views/history.php';
	}

	public function render_export() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'site-doctor-wc' ) );
		}
		$format = isset( $_GET['format'] ) ? sanitize_key( wp_unslash( $_GET['format'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( in_array( $format, array( 'json', 'html' ), true ) && isset( $_GET['_wpnonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'sdwc_export' ) ) {
			$this->do_export( $format );
			return;
		}
		$scan = SDWC_Scan_Engine::instance()->latest_scan();
		include SDWC_PLUGIN_DIR . 'admin/views/export.php';
	}

	/**
	 * Output a JSON or printable-HTML report and exit.
	 *
	 * @param string $format json|html.
	 */
	private function do_export( $format ) {
		$scan   = SDWC_Scan_Engine::instance()->latest_scan();
		$issues = $this->get_latest_issues();
		$data   = array(
			'plugin'       => 'WPSite Doctor',
			'site'         => home_url(),
			'generated_at' => current_time( 'mysql' ),
			'scan'         => $scan,
			'issues'       => $issues,
		);
		if ( 'json' === $format ) {
			nocache_headers();
			header( 'Content-Type: application/json; charset=utf-8' );
			header( 'Content-Disposition: attachment; filename="site-doctor-report.json"' );
			echo wp_json_encode( $data, JSON_PRETTY_PRINT );
			exit;
		}
		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="site-doctor-report.html"' );
		echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Site Doctor Report</title><style>body{font-family:sans-serif;max-width:900px;margin:2em auto}h1{font-size:1.6em}table{border-collapse:collapse;width:100%}td,th{border:1px solid #ccc;padding:6px;text-align:left}@media print{.noprint{display:none}}</style></head><body>';
		echo '<h1>' . esc_html__( 'WPSite Doctor — Site Report', 'site-doctor-wc' ) . '</h1>';
		echo '<p>' . esc_html( home_url() ) . ' — ' . esc_html( current_time( 'mysql' ) ) . '</p>';
		if ( $scan ) {
			echo '<p><strong>' . esc_html__( 'Health score:', 'site-doctor-wc' ) . '</strong> ' . (int) $scan['health_score'] . '/100 — ' . (int) $scan['total_issues'] . ' ' . esc_html__( 'issues', 'site-doctor-wc' ) . '</p>';
		}
		echo '<table><tr><th>' . esc_html__( 'Severity', 'site-doctor-wc' ) . '</th><th>' . esc_html__( 'Module', 'site-doctor-wc' ) . '</th><th>' . esc_html__( 'Issue', 'site-doctor-wc' ) . '</th><th>' . esc_html__( 'Fix', 'site-doctor-wc' ) . '</th></tr>';
		foreach ( $issues as $issue ) {
			$steps = json_decode( $issue['fix_steps'], true );
			echo '<tr><td>' . esc_html( $issue['severity'] ) . '</td><td>' . esc_html( $issue['module'] ) . '</td><td><strong>' . esc_html( $issue['title'] ) . '</strong><br>' . esc_html( $issue['description'] ) . '</td><td>' . esc_html( is_array( $steps ) ? implode( ' ', $steps ) : '' ) . '</td></tr>';
		}
		echo '</table><p class="noprint"><button onclick="window.print()">' . esc_html__( 'Print / save as PDF', 'site-doctor-wc' ) . '</button> ' . esc_html__( 'Use your browser’s “Save as PDF” option for a PDF report.', 'site-doctor-wc' ) . '</p></body></html>';
		exit;
	}

	public function render_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'site-doctor-wc' ) );
		}
		$settings = sdwc_get_settings();
		$modules  = SDWC_Scan_Engine::instance()->get_scanners();
		$fix_log  = get_option( 'sdwc_fix_log', array() );
		$last_digest = get_option( 'sdwc_last_digest', array() );
		include SDWC_PLUGIN_DIR . 'admin/views/settings.php';
	}
}
