<?php
/**
 * The payment method itself.
 *
 * @package HumTestPayment
 */

defined( 'ABSPATH' ) || exit;

/**
 * Marks an order paid, taking no money. For test shops only.
 */
class Hum_Test_Payment_Gateway extends WC_Payment_Gateway {

	/**
	 * Sets the method up.
	 */
	public function __construct() {
		$this->id                 = 'hum_test_payment';
		$this->method_title       = __( 'Hum test payment', 'hum-test-payment' );
		$this->method_description = __( 'For test shops only. Marks every order paid without taking any money.', 'hum-test-payment' );
		$this->has_fields         = false;
		$this->supports           = array( 'products' );

		$this->init_form_fields();
		$this->init_settings();

		$this->title       = $this->get_option( 'title' );
		$this->description = $this->get_option( 'description' );

		add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
	}

	/**
	 * The settings on WooCommerce > Settings > Payments.
	 *
	 * @return void
	 */
	public function init_form_fields() {
		$this->form_fields = array(
			'enabled'     => array(
				'title'   => __( 'Enable', 'hum-test-payment' ),
				'type'    => 'checkbox',
				'label'   => __( 'Let shoppers pay with the Hum test payment', 'hum-test-payment' ),
				'default' => 'yes',
			),
			'title'       => array(
				'title'   => __( 'Title', 'hum-test-payment' ),
				'type'    => 'text',
				'default' => __( 'Hum test payment (no money is taken)', 'hum-test-payment' ),
			),
			'description' => array(
				'title'   => __( 'Description', 'hum-test-payment' ),
				'type'    => 'textarea',
				'default' => __( 'This is a test shop. The order is marked paid and no money is taken.', 'hum-test-payment' ),
			),
		);
	}

	/**
	 * Marks the order paid, so WooCommerce moves it to Processing.
	 *
	 * @param int $order_id The order.
	 * @return array
	 */
	public function process_payment( $order_id ) {
		$order = wc_get_order( $order_id );

		if ( ! $order ) {
			wc_add_notice( __( 'That order couldn\'t be found.', 'hum-test-payment' ), 'error' );
			return array( 'result' => 'failure' );
		}

		$order->payment_complete( 'hum-test-' . $order->get_id() );
		$order->add_order_note( __( 'Paid with the Hum test payment. No money was taken.', 'hum-test-payment' ) );

		if ( WC()->cart ) {
			WC()->cart->empty_cart();
		}

		return array(
			'result'   => 'success',
			'redirect' => $this->get_return_url( $order ),
		);
	}
}
