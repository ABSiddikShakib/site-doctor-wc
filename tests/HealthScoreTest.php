<?php
/**
 * Tests: health-score maths (pure logic, mirrors SDWC_Scan_Engine::health_score).
 *
 * @package Site_Doctor_WC
 */

use PHPUnit\Framework\TestCase;

class SDWC_Test_Health_Score extends TestCase {

	private function score( $counts ) {
		$score = 100;
		$score -= (int) $counts['critical'] * 20;
		$score -= (int) $counts['high'] * 8;
		$score -= (int) $counts['medium'] * 3;
		$score -= (int) $counts['low'] * 1;
		return max( 0, min( 100, $score ) );
	}

	public function test_clean_site_scores_100() {
		$this->assertSame( 100, $this->score( array( 'critical' => 0, 'high' => 0, 'medium' => 0, 'low' => 0, 'info' => 0 ) ) );
	}

	public function test_one_critical_costs_20() {
		$this->assertSame( 80, $this->score( array( 'critical' => 1, 'high' => 0, 'medium' => 0, 'low' => 0, 'info' => 0 ) ) );
	}

	public function test_score_never_goes_below_zero() {
		$this->assertSame( 0, $this->score( array( 'critical' => 10, 'high' => 10, 'medium' => 10, 'low' => 10, 'info' => 0 ) ) );
	}

	public function test_info_issues_do_not_change_score() {
		$this->assertSame( 100, $this->score( array( 'critical' => 0, 'high' => 0, 'medium' => 0, 'low' => 0, 'info' => 50 ) ) );
	}
}
