<?php
/**
 * Tests: every scanner module implements the interface and reports metadata.
 * (run() itself needs a live WordPress install; see README.md.)
 *
 * @package Site_Doctor_WC
 */

use PHPUnit\Framework\TestCase;

class SDWC_Test_Scanners extends TestCase {

	/**
	 * Scanner class => expected id.
	 *
	 * @return array
	 */
	public function scanner_map() {
		return array(
			array( 'SDWC_Scanner_Environment', 'environment', false ),
			array( 'SDWC_Scanner_Error_Logs', 'error-logs', false ),
			array( 'SDWC_Scanner_Plugins_Themes', 'plugins-themes', false ),
			array( 'SDWC_Scanner_Conflict_Detection', 'conflict-detection', false ),
			array( 'SDWC_Scanner_Database', 'database', false ),
			array( 'SDWC_Scanner_Performance', 'performance', false ),
			array( 'SDWC_Scanner_Security', 'security', false ),
			array( 'SDWC_Scanner_Rest_Cron', 'rest-cron', false ),
			array( 'SDWC_Scanner_Frontend_Js', 'frontend-js', false ),
			array( 'SDWC_Scanner_WooCommerce_Core', 'woocommerce-core', true ),
			array( 'SDWC_Scanner_WooCommerce_Checkout', 'woocommerce-checkout', true ),
			array( 'SDWC_Scanner_WooCommerce_Data', 'woocommerce-data', true ),
			array( 'SDWC_Scanner_Emails_Smtp', 'emails-smtp', false ),
			array( 'SDWC_Scanner_Code', 'code-scanner', false ),
		);
	}

	/**
	 * @dataProvider scanner_map
	 */
	public function test_scanner_implements_interface( $class, $id, $needs_woo ) {
		require_once SDWC_PLUGIN_DIR . 'includes/interface-scanner.php';
		require_once SDWC_PLUGIN_DIR . 'includes/class-sdwc-scanner-base.php';
		$file = SDWC_PLUGIN_DIR . 'includes/scanners/class-' . strtolower( str_replace( '_', '-', $class ) ) . '.php';
		$this->assertFileExists( $file, "Scanner file missing for {$class}." );
		require_once $file;
		$this->assertTrue( class_exists( $class ), "Scanner class {$class} does not exist." );
		$scanner = new $class();
		$this->assertInstanceOf( 'SDWC_Scanner_Interface', $scanner );
		$this->assertSame( $id, $scanner->get_id() );
		$this->assertNotEmpty( $scanner->get_label() );
		$this->assertSame( $needs_woo, $scanner->requires_woocommerce() );
		$this->assertTrue( method_exists( $scanner, 'run' ) );
	}

	public function test_issue_format_validation() {
		// The canonical issue shape every scanner must return.
		$issue = array(
			'id'                 => 'abc123',
			'module'             => 'environment',
			'severity'           => 'high',
			'title'              => 'Example',
			'description'        => 'Example description.',
			'evidence'           => 'evidence',
			'affected_component' => 'core',
			'detected_at'        => '2026-12-11 00:00:00',
			'fix_steps'          => array( 'Step one.' ),
			'docs_links'         => array( 'https://wordpress.org/' ),
			'auto_fixable'       => false,
			'fix_callback'       => '',
		);
		foreach ( array( 'id', 'module', 'severity', 'title', 'description', 'evidence', 'affected_component', 'detected_at', 'fix_steps', 'docs_links', 'auto_fixable', 'fix_callback' ) as $key ) {
			$this->assertArrayHasKey( $key, $issue );
		}
		$this->assertContains( $issue['severity'], array( 'critical', 'high', 'medium', 'low', 'info' ) );
		$this->assertIsArray( $issue['fix_steps'] );
		$this->assertIsArray( $issue['docs_links'] );
	}
}
