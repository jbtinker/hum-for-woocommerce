<?php
/**
 * The test payment plugin (tools/hum-test-payment) stays off unless the shop
 * opts in with HUM_TEST_PAYMENT_ALLOWED.
 *
 * The constant isn't defined in this test run, so this checks the "off" side.
 *
 * @package HumForWooCommerce
 */

/**
 * The HUM_TEST_PAYMENT_ALLOWED gate.
 */
class Test_Hum_Test_Payment extends WP_UnitTestCase {

	const MAIN_FILE = '/tools/hum-test-payment/hum-test-payment.php';

	public static function set_up_before_class() {
		parent::set_up_before_class();
		require_once dirname( __DIR__ ) . self::MAIN_FILE;
	}

	/**
	 * The callbacks hum-test-payment.php put on a hook.
	 *
	 * @param string $hook Hook name.
	 * @return callable[]
	 */
	private function callbacks_on( $hook ) {
		global $wp_filter;

		$file  = wp_normalize_path( dirname( __DIR__ ) . self::MAIN_FILE );
		$found = array();
		if ( isset( $wp_filter[ $hook ] ) ) {
			foreach ( $wp_filter[ $hook ]->callbacks as $callbacks ) {
				foreach ( $callbacks as $entry ) {
					if ( $entry['function'] instanceof Closure ) {
						$reflection = new ReflectionFunction( $entry['function'] );
						if ( wp_normalize_path( $reflection->getFileName() ) === $file ) {
							$found[] = $entry['function'];
						}
					}
				}
			}
		}
		return $found;
	}

	public function test_it_is_off_without_the_constant() {
		$this->assertFalse( defined( 'HUM_TEST_PAYMENT_ALLOWED' ), 'This test needs the constant unset.' );
		$this->assertFalse( hum_test_payment_allowed() );
	}

	public function test_without_the_constant_the_gateway_is_never_registered() {
		$loaders = $this->callbacks_on( 'plugins_loaded' );
		$this->assertNotEmpty( $loaders );

		foreach ( $loaders as $loader ) {
			$loader();
		}

		$this->assertFalse( class_exists( 'Hum_Test_Payment_Gateway', false ) );
		$this->assertSame( array(), $this->callbacks_on( 'woocommerce_payment_gateways' ) );
	}

	public function test_without_the_constant_the_block_checkout_gets_nothing() {
		$registry = new class() {
			/**
			 * What was registered.
			 *
			 * @var array
			 */
			public $registered = array();

			/**
			 * Records a registration.
			 *
			 * @param object $integration The payment method.
			 */
			public function register( $integration ) {
				$this->registered[] = $integration;
			}
		};

		$registrars = $this->callbacks_on( 'woocommerce_blocks_payment_method_type_registration' );
		$this->assertNotEmpty( $registrars );

		foreach ( $registrars as $registrar ) {
			$registrar( $registry );
		}

		$this->assertSame( array(), $registry->registered );
	}

	public function test_without_the_constant_admins_see_why_it_is_off() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		ob_start();
		foreach ( $this->callbacks_on( 'admin_notices' ) as $notice ) {
			$notice();
		}
		$output = ob_get_clean();

		$this->assertStringContainsString( 'HUM_TEST_PAYMENT_ALLOWED', $output );
	}
}
