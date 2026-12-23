<?php
/**
 * Signing and checking, against every signed example in the shared contract.
 *
 * The examples in tests/fixtures/contract/ are copied from Hum-Node's
 * docs/integrations/woocommerce-examples/, so both sides test the same files.
 *
 * @package HumForWooCommerce
 */

use HumForWooCommerce\Signature;

/**
 * The one signing function and the one checking function.
 */
class Test_Signature extends WP_UnitTestCase {

	/**
	 * Every signed example.
	 *
	 * @return array[]
	 */
	private function signed_examples() {
		$found = array();
		foreach ( glob( __DIR__ . '/fixtures/contract/*.json' ) as $file ) {
			$example = hum_tests_example( basename( $file, '.json' ) );
			if ( ! empty( $example['signed'] ) ) {
				$found[] = $example;
			}
		}

		return $found;
	}

	public function test_the_examples_cover_both_directions() {
		$directions = wp_list_pluck( $this->signed_examples(), 'direction' );

		$this->assertGreaterThan( 20, count( $directions ) );
		$this->assertContains( 'plugin-to-hum', $directions );
		$this->assertContains( 'hum-to-plugin', $directions );
	}

	public function test_every_example_signature_is_made_the_same() {
		foreach ( $this->signed_examples() as $example ) {
			$this->assertSame(
				$example['headers']['X-Hum-Signature'],
				Signature::sign( $example['secret'], $example['headers']['X-Hum-Timestamp'], $example['method'], $example['path'], $example['body'] ),
				$example['name']
			);
		}
	}

	public function test_every_example_signature_passes_the_check() {
		foreach ( $this->signed_examples() as $example ) {
			$headers = $example['headers'];
			$now     = (int) $headers['X-Hum-Timestamp'];

			$this->assertTrue(
				Signature::verify( $example['secret'], $headers['X-Hum-Timestamp'], $headers['X-Hum-Signature'], $example['method'], $example['path'], $example['body'], $now ),
				$example['name']
			);
			// Up to 300 seconds either way.
			$this->assertTrue( Signature::verify( $example['secret'], $headers['X-Hum-Timestamp'], $headers['X-Hum-Signature'], $example['method'], $example['path'], $example['body'], $now + 300 ), $example['name'] );
			$this->assertTrue( Signature::verify( $example['secret'], $headers['X-Hum-Timestamp'], $headers['X-Hum-Signature'], $example['method'], $example['path'], $example['body'], $now - 300 ), $example['name'] );
		}
	}

	public function test_a_changed_call_fails_the_check() {
		foreach ( $this->signed_examples() as $example ) {
			$h   = $example['headers'];
			$now = (int) $h['X-Hum-Timestamp'];
			$s   = $example['secret'];

			$this->assertFalse( Signature::verify( $s, $h['X-Hum-Timestamp'], $h['X-Hum-Signature'], 'POST', $example['path'], $example['body'] . ' ', $now ), $example['name'] . ': body' );
			$this->assertFalse( Signature::verify( $s, $h['X-Hum-Timestamp'], $h['X-Hum-Signature'], 'POST', $example['path'] . 'x', $example['body'], $now ), $example['name'] . ': route' );
			$this->assertFalse( Signature::verify( 'made-up-other-secret', $h['X-Hum-Timestamp'], $h['X-Hum-Signature'], 'POST', $example['path'], $example['body'], $now ), $example['name'] . ': secret' );
			$this->assertFalse( Signature::verify( $s, $h['X-Hum-Timestamp'], $h['X-Hum-Signature'], 'POST', $example['path'], $example['body'], $now + 301 ), $example['name'] . ': too late' );
			$this->assertFalse( Signature::verify( $s, $h['X-Hum-Timestamp'], $h['X-Hum-Signature'], 'POST', $example['path'], $example['body'], $now - 301 ), $example['name'] . ': too early' );
			$this->assertFalse( Signature::verify( $s, (string) ( $now + 1 ), $h['X-Hum-Signature'], 'POST', $example['path'], $example['body'], $now ), $example['name'] . ': timestamp' );
			$this->assertFalse( Signature::verify( $s, $h['X-Hum-Timestamp'], strtoupper( $h['X-Hum-Signature'] ), 'POST', $example['path'], $example['body'], $now ), $example['name'] . ': upper case' );
			$this->assertFalse( Signature::verify( $s, null, $h['X-Hum-Signature'], 'POST', $example['path'], $example['body'], $now ), $example['name'] . ': no timestamp' );
			$this->assertFalse( Signature::verify( $s, $h['X-Hum-Timestamp'], null, 'POST', $example['path'], $example['body'], $now ), $example['name'] . ': no signature' );
		}
	}
}
