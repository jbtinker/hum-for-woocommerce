<?php
/**
 * Nothing is sent to Hum, or anywhere else, before the shop connects.
 *
 * The watcher is in tests/bootstrap.php: it records every outside call the
 * plugin's own code makes, from before the plugin loads to the end of the run.
 *
 * @package HumForWooCommerce
 */

use HumForWooCommerce\Admin_Page;
use HumForWooCommerce\Hum_Client;
use HumForWooCommerce\Options;
use HumForWooCommerce\Plugin;

/**
 * Fails on any outside call the plugin makes while not connected.
 */
class Test_No_Outside_Calls extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		delete_option( Options::CONNECTION );
		$GLOBALS['hum_tests_plugin_calls'] = array();
	}

	public function test_loading_wordpress_with_the_plugin_sent_nothing() {
		$this->assertSame( array(), $GLOBALS['hum_tests_calls_while_loading'] );
	}

	public function test_the_client_refuses_to_send_while_not_connected() {
		$result = Hum_Client::post( 'orders', array( 'id' => 1 ) );

		$this->assertWPError( $result );
		$this->assertSame( 'hum_for_woocommerce_not_connected', $result->get_error_code() );
		$this->assertSame( array(), $GLOBALS['hum_tests_plugin_calls'] );
	}

	public function test_nothing_is_sent_through_install_admin_and_a_paid_order() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		Plugin::activate();
		Plugin::boot();
		// Core's hooks (init, admin_init, admin_menu, admin_notices) already ran
		// while loading, or need a real admin screen, so call the plugin's own
		// callbacks directly.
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

		$this->assertSame( array(), $GLOBALS['hum_tests_plugin_calls'], 'The plugin made an outside call while not connected.' );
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

		// Proves the watcher sees the plugin's calls, so the empty lists above mean something.
		$this->assertSame( array( 'https://app.simplyhum.com/api/channels/woocommerce/v1/orders' ), $GLOBALS['hum_tests_plugin_calls'] );
	}
}
