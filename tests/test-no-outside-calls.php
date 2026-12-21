<?php
/**
 * Nothing is sent to Hum, or anywhere else, before the shop connects.
 *
 * @package HumForWooCommerce
 */

use HumForWooCommerce\Admin_Page;
use HumForWooCommerce\Hum_Client;
use HumForWooCommerce\Options;
use HumForWooCommerce\Plugin;

/**
 * Watches every outside call and fails on any the plugin makes while not connected.
 */
class Test_No_Outside_Calls extends WP_UnitTestCase {

	/**
	 * Calls made from the plugin's own code.
	 *
	 * @var string[]
	 */
	private $plugin_calls = array();

	public function set_up() {
		parent::set_up();
		delete_option( Options::CONNECTION );
		$this->plugin_calls = array();
		add_filter( 'pre_http_request', array( $this, 'watch' ), 1, 3 );
	}

	public function tear_down() {
		remove_filter( 'pre_http_request', array( $this, 'watch' ), 1 );
		parent::tear_down();
	}

	/**
	 * Records a call if the plugin's code made it, and stops every call
	 * so the tests never reach the internet.
	 *
	 * @param false|array $preempt Whether to stop the call.
	 * @param array       $args    Request arguments.
	 * @param string      $url     Address.
	 * @return array A fake answer.
	 */
	public function watch( $preempt, $args, $url ) {
		$plugin_dir = wp_normalize_path( dirname( HUM_FOR_WOOCOMMERCE_FILE ) ) . '/';

		foreach ( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS ) as $frame ) { // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace
			$file = isset( $frame['file'] ) ? wp_normalize_path( $frame['file'] ) : '';
			if ( 0 === strpos( $file, $plugin_dir ) && false === strpos( $file, $plugin_dir . 'tests/' ) ) {
				$this->plugin_calls[] = $url;
				break;
			}
		}

		return array(
			'headers'  => array(),
			'body'     => '',
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
			'cookies'  => array(),
		);
	}

	public function test_the_client_refuses_to_send_while_not_connected() {
		$result = Hum_Client::post( 'orders', array( 'id' => 1 ) );

		$this->assertWPError( $result );
		$this->assertSame( 'hum_for_woocommerce_not_connected', $result->get_error_code() );
		$this->assertSame( array(), $this->plugin_calls );
	}

	public function test_nothing_is_sent_through_install_admin_and_a_paid_order() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		Plugin::activate();
		Plugin::boot();
		do_action( 'init' );
		// Core's admin hooks (admin_init, admin_menu, admin_notices) need a real
		// admin screen around them, so call the plugin's own admin callbacks directly.
		Admin_Page::add_menu();

		ob_start();
		Admin_Page::render();
		Plugin::requirements_notice();
		ob_end_clean();

		$product = new WC_Product_Simple();
		$product->set_name( 'Test product' );
		$product->set_sku( 'HN-864-TEST' );
		$product->set_regular_price( '11.00' );
		$product->save();

		$order = wc_create_order();
		$order->add_product( $product, 2 );
		$order->calculate_totals();
		$order->payment_complete( 'test' );
		$order->update_status( 'completed' );

		Plugin::deactivate();

		$this->assertSame( array(), $this->plugin_calls, 'The plugin made an outside call while not connected.' );
	}

	public function test_a_connected_shop_does_send_through_the_client() {
		update_option(
			Options::CONNECTION,
			array(
				'key'    => 'made-up-key',
				'secret' => 'made-up-secret',
			)
		);

		Hum_Client::post( 'orders', array( 'id' => 1 ) );

		$this->assertSame( array( 'https://app.simplyhum.com/api/channels/woocommerce/v1/orders' ), $this->plugin_calls );
	}
}
