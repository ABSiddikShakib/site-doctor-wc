<?php
/**
 * Tests: fix library structure and matching.
 *
 * @package Site_Doctor_WC
 */

use PHPUnit\Framework\TestCase;

class SDWC_Test_Fix_Library extends TestCase {

	public function test_library_has_at_least_40_entries() {
		require_once SDWC_PLUGIN_DIR . 'includes/class-sdwc-fix-library.php';
		$library = SDWC_Fix_Library::instance();
		$this->assertGreaterThanOrEqual( 40, count( $library->all() ), 'Fix library must have at least 40 entries.' );
	}

	public function test_every_entry_has_required_fields() {
		$library = SDWC_Fix_Library::instance();
		$required = array( 'id', 'match', 'severity', 'title', 'explanation', 'causes', 'steps', 'developer_steps', 'admin_path', 'verify', 'risk', 'backup_warning', 'docs' );
		foreach ( $library->all() as $entry ) {
			foreach ( $required as $field ) {
				$this->assertArrayHasKey( $field, $entry, "Entry {$entry['id']} is missing {$field}." );
			}
			$this->assertContains( $entry['severity'], array( 'critical', 'high', 'medium', 'low', 'info' ) );
			$this->assertNotEmpty( $entry['steps'], "Entry {$entry['id']} has no fix steps." );
			$this->assertNotEmpty( $entry['docs'], "Entry {$entry['id']} has no docs links." );
			$this->assertContains( $entry['risk'], array( 'low', 'medium', 'high' ) );
		}
	}

	public function test_entry_ids_are_unique() {
		$library = SDWC_Fix_Library::instance();
		$ids     = array();
		foreach ( $library->all() as $entry ) {
			$ids[] = $entry['id'];
		}
		$this->assertSame( count( $ids ), count( array_unique( $ids ) ), 'Fix entry ids must be unique.' );
	}

	public function test_memory_exhausted_matches_log_line() {
		$library = SDWC_Fix_Library::instance();
		$issue   = array(
			'title'    => 'Fatal error in log',
			'evidence' => 'PHP Fatal error: Allowed memory size of 134217728 bytes exhausted in /var/www/wp-content/plugins/foo/foo.php on line 12',
		);
		$entry = $library->match( $issue );
		$this->assertNotNull( $entry );
		$this->assertSame( 'php_memory_exhausted', $entry['id'] );
	}

	public function test_callback_match() {
		$library = SDWC_Fix_Library::instance();
		$entry   = $library->match( array( 'title' => 'x', 'evidence' => '' ), 'no_shipping_options' );
		$this->assertNotNull( $entry );
		$this->assertSame( 'no_shipping_options', $entry['id'] );
	}

	public function test_enrich_attaches_steps() {
		$library = SDWC_Fix_Library::instance();
		$issue   = array(
			'title'      => 'Fatal error in log',
			'description' => 'desc',
			'evidence'   => 'Allowed memory size of 134217728 bytes exhausted',
			'severity'   => 'info',
			'fix_steps'  => array(),
			'docs_links' => array(),
		);
		$enriched = $library->enrich( $issue );
		$this->assertNotEmpty( $enriched['fix_steps'] );
		$this->assertSame( 'high', $enriched['severity'] );
		$this->assertNotEmpty( $enriched['verify'] );
	}

	public function test_required_known_issues_are_covered() {
		$library = SDWC_Fix_Library::instance();
		$ids     = array();
		foreach ( $library->all() as $entry ) {
			$ids[] = $entry['id'];
		}
		$required = array(
			'php_memory_exhausted', 'white_screen_of_death', 'critical_error_site',
			'max_execution_time', 'cannot_modify_headers', 'http_500_502',
			'db_connection_error', 'class_not_found', 'deprecated_function',
			'jquery_js_conflict', 'mixed_content', 'checkout_not_loading',
			'no_shipping_options', 'payment_gateway_not_showing', 'order_emails_not_sent',
			'cart_empty_after_refresh', 'add_to_cart_ajax_failing', 'cart_checkout_cached',
			'hpos_incompatibility', 'outdated_wc_templates', 'stuck_action_scheduler',
			'failed_webhooks', 'rest_api_401_403', 'permalink_404s', 'slow_admin_ajax',
		);
		foreach ( $required as $id ) {
			$this->assertContains( $id, $ids, "Fix library is missing required entry: {$id}." );
		}
	}
}
