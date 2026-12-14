<?php
/**
 * Tests: scheduled email digest logic (pure: should_send, top_issues, build).
 *
 * @package Site_Doctor_WC
 */

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/includes/class-sdwc-email-digest.php';

class SDWC_Test_Email_Digest extends TestCase {

	private function scan( $overrides = array() ) {
		return array_merge(
			array(
				'health_score'   => 72,
				'total_issues'   => 3,
				'critical_count' => 1,
				'high_count'     => 1,
				'medium_count'   => 1,
				'low_count'      => 0,
				'info_count'     => 0,
				'issues'         => array(
					array( 'severity' => 'medium', 'title' => 'Medium thing', 'module' => 'performance', 'evidence' => 'secret-evidence-medium' ),
					array( 'severity' => 'critical', 'title' => 'Critical thing', 'module' => 'security', 'evidence' => 'secret-evidence-critical' ),
					array( 'severity' => 'high', 'title' => 'High thing', 'module' => 'database', 'evidence' => 'secret-evidence-high' ),
				),
			),
			$overrides
		);
	}

	private function context( $overrides = array() ) {
		return array_merge(
			array(
				'site_name'      => 'Example Shop',
				'site_url'       => 'https://example.com/',
				'issues_url'     => 'https://example.com/wp-admin/admin.php?page=site-doctor-wc-issues',
				'settings_url'   => 'https://example.com/wp-admin/admin.php?page=site-doctor-wc-settings',
				'scanned_at'     => '2026-12-14 16:35:00 (Asia/Dhaka)',
				'previous_score' => 80,
				'schedule'       => 'weekly',
				'is_test'        => false,
			),
			$overrides
		);
	}

	public function test_critical_mode_only_sends_with_critical_issues() {
		$compare = array( 'new' => array(), 'resolved' => array(), 'recurring' => array() );
		$this->assertTrue( SDWC_Email_Digest::should_send( 'critical', $this->scan(), $compare ) );
		$this->assertFalse( SDWC_Email_Digest::should_send( 'critical', $this->scan( array( 'critical_count' => 0 ) ), $compare ) );
	}

	public function test_always_mode_always_sends() {
		$compare = array( 'new' => array(), 'resolved' => array(), 'recurring' => array() );
		$this->assertTrue( SDWC_Email_Digest::should_send( 'always', $this->scan( array( 'critical_count' => 0, 'total_issues' => 0 ) ), $compare ) );
	}

	public function test_changes_mode_needs_new_or_resolved() {
		$scan = $this->scan( array( 'critical_count' => 0 ) );
		$this->assertFalse( SDWC_Email_Digest::should_send( 'changes', $scan, array( 'new' => array(), 'resolved' => array(), 'recurring' => array( 'a' ) ), true ) );
		$this->assertTrue( SDWC_Email_Digest::should_send( 'changes', $scan, array( 'new' => array( 'a' ), 'resolved' => array(), 'recurring' => array() ), true ) );
		$this->assertTrue( SDWC_Email_Digest::should_send( 'changes', $scan, array( 'new' => array(), 'resolved' => array( 'b' ), 'recurring' => array() ), true ) );
		// First ever scan: no previous to compare with, so send.
		$this->assertTrue( SDWC_Email_Digest::should_send( 'changes', $scan, array( 'new' => array(), 'resolved' => array(), 'recurring' => array() ), false ) );
	}

	public function test_unknown_mode_falls_back_to_critical() {
		$compare = array( 'new' => array(), 'resolved' => array(), 'recurring' => array() );
		$this->assertFalse( SDWC_Email_Digest::should_send( 'bogus', $this->scan( array( 'critical_count' => 0 ) ), $compare ) );
		$this->assertTrue( SDWC_Email_Digest::should_send( 'bogus', $this->scan(), $compare ) );
	}

	public function test_top_issues_sorted_by_severity_and_excludes_fixed_ignored() {
		$issues   = $this->scan()['issues'];
		$issues[] = array( 'severity' => 'critical', 'title' => 'Already fixed', 'module' => 'security', 'status' => 'fixed' );
		$issues[] = array( 'severity' => 'critical', 'title' => 'Ignored one', 'module' => 'security', 'status' => 'ignored' );
		$top      = SDWC_Email_Digest::top_issues( $issues );
		$this->assertSame( array( 'Critical thing', 'High thing', 'Medium thing' ), array_column( $top, 'title' ) );
	}

	public function test_top_issues_respects_limit() {
		$issues = array();
		for ( $i = 0; $i < 15; $i++ ) {
			$issues[] = array( 'severity' => 'low', 'title' => 'Issue ' . $i, 'module' => 'database' );
		}
		$this->assertCount( 10, SDWC_Email_Digest::top_issues( $issues ) );
		$this->assertCount( 3, SDWC_Email_Digest::top_issues( $issues, 3 ) );
	}

	public function test_build_digest_content() {
		$compare = array( 'new' => array( 'a' ), 'resolved' => array( 'b', 'c' ), 'recurring' => array( 'd', 'e' ) );
		$digest  = SDWC_Email_Digest::build( $this->scan(), $compare, $this->context() );
		$this->assertStringContainsString( 'Example Shop', $digest['subject'] );
		$this->assertStringContainsString( '1 critical', $digest['subject'] );
		$this->assertStringContainsString( '72/100', $digest['subject'] );
		$this->assertStringContainsString( 'Health score: 72/100 (-8 vs previous scan, was 80/100)', $digest['body'] );
		$this->assertStringContainsString( 'Critical:', $digest['body'] );
		$this->assertStringContainsString( 'Since the previous scan: 1 new, 2 resolved, 2 recurring.', $digest['body'] );
		$this->assertStringContainsString( '[CRITICAL] Critical thing (security)', $digest['body'] );
		$this->assertStringContainsString( 'page=site-doctor-wc-issues', $digest['body'] );
		// Evidence must never be emailed.
		$this->assertStringNotContainsString( 'secret-evidence', $digest['body'] );
	}

	public function test_build_clean_scan_digest() {
		$scan   = $this->scan(
			array(
				'health_score'   => 100,
				'total_issues'   => 0,
				'critical_count' => 0,
				'high_count'     => 0,
				'medium_count'   => 0,
				'issues'         => array(),
			)
		);
		$digest = SDWC_Email_Digest::build( $scan, array( 'new' => array(), 'resolved' => array(), 'recurring' => array() ), $this->context( array( 'previous_score' => null, 'is_test' => true ) ) );
		$this->assertStringStartsWith( '[Test]', $digest['subject'] );
		$this->assertStringContainsString( 'no issues found', $digest['subject'] );
		$this->assertStringContainsString( 'No issues were found', $digest['body'] );
		$this->assertStringNotContainsString( 'Since the previous scan', $digest['body'] );
	}
}
