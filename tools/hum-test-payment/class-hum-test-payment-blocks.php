<?php
/**
 * Shows the test payment in the block checkout.
 *
 * @package HumTestPayment
 */

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the payment method with the block checkout.
 */
final class Hum_Test_Payment_Blocks extends AbstractPaymentMethodType {

	/**
	 * Must match the gateway's id.
	 *
	 * @var string
	 */
	protected $name = 'hum_test_payment';

	/**
	 * Reads the gateway's settings.
	 *
	 * @return void
	 */
	public function initialize() {
		$this->settings = get_option( 'woocommerce_hum_test_payment_settings', array() );
	}

	/**
	 * Whether the method is switched on.
	 *
	 * @return bool
	 */
	public function is_active() {
		return 'no' !== ( $this->settings['enabled'] ?? 'yes' );
	}

	/**
	 * The script that adds the method to the checkout.
	 *
	 * @return string[]
	 */
	public function get_payment_method_script_handles() {
		wp_register_script(
			'hum-test-payment-blocks',
			plugins_url( 'blocks.js', HUM_TEST_PAYMENT_FILE ),
			array( 'wc-blocks-registry', 'wc-settings', 'wp-element', 'wp-html-entities' ),
			'0.1.0',
			true
		);

		return array( 'hum-test-payment-blocks' );
	}

	/**
	 * What the script is told.
	 *
	 * @return array
	 */
	public function get_payment_method_data() {
		return array(
			'title'       => $this->settings['title'] ?? __( 'Hum test payment (no money is taken)', 'hum-test-payment' ),
			'description' => $this->settings['description'] ?? __( 'This is a test shop. The order is marked paid and no money is taken.', 'hum-test-payment' ),
			'supports'    => array( 'products' ),
		);
	}
}
