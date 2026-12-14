<?php
/**
 * Tests: shared helpers (masking, shorthand conversion, encryption round-trip).
 *
 * @package Site_Doctor_WC
 */

use PHPUnit\Framework\TestCase;

class SDWC_Test_Functions extends TestCase {

	public function setUp(): void {
		parent::setUp();
		require_once SDWC_PLUGIN_DIR . 'includes/functions.php';
	}

	public function test_shorthand_to_bytes() {
		$this->assertSame( 134217728, sdwc_shorthand_to_bytes( '128M' ) );
		$this->assertSame( 268435456, sdwc_shorthand_to_bytes( '256M' ) );
		$this->assertSame( 1073741824, sdwc_shorthand_to_bytes( '1G' ) );
		$this->assertSame( 1024, sdwc_shorthand_to_bytes( '1K' ) );
		$this->assertSame( 0, sdwc_shorthand_to_bytes( '' ) );
	}

	public function test_mask_secrets_hides_passwords_and_emails() {
		$masked = sdwc_mask_secrets( "define('DB_PASSWORD', 'hunter2'); admin@example.com logged in" );
		$this->assertStringNotContainsString( 'hunter2', $masked );
		$this->assertStringNotContainsString( 'admin@example.com', $masked );
		$this->assertStringContainsString( '***', $masked );
	}

	public function test_mask_secrets_hides_card_numbers() {
		$masked = sdwc_mask_secrets( 'card 4111111111111111 charged' );
		$this->assertStringNotContainsString( '4111111111111111', $masked );
	}

	public function test_issue_id_is_stable() {
		$a = sdwc_issue_id( 'environment', 'Low memory', 'memory_limit=64M' );
		$b = sdwc_issue_id( 'environment', 'Low memory', 'memory_limit=64M' );
		$c = sdwc_issue_id( 'environment', 'Other issue', 'memory_limit=64M' );
		$this->assertSame( $a, $b );
		$this->assertNotSame( $a, $c );
		$this->assertSame( 32, strlen( $a ) );
	}

	public function test_encrypt_decrypt_round_trip() {
		if ( ! function_exists( 'openssl_encrypt' ) ) {
			$this->markTestSkipped( 'openssl not available.' );
		}
		$secret = 'sk-test-key-12345';
		$this->assertSame( $secret, sdwc_decrypt( sdwc_encrypt( $secret ) ) );
		$this->assertNotSame( $secret, sdwc_encrypt( $secret ) );
		$this->assertSame( '', sdwc_encrypt( '' ) );
		$this->assertSame( '', sdwc_decrypt( '' ) );
	}
}
