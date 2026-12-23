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
		foreach ( Options::all() as $option ) {
			delete_option( $option );
		}
		$GLOBALS['hum_tests_plugin_calls']       = array();
		$GLOBALS['hum_tests_plugin_call_args']   = array();
		$GLOBALS['hum_tests_http_response_code'] = 200;
		$GLOBALS['hum_tests_http_answers']       = array();
	}

	/**
	 * Saves a made-up connection.
	 */
	private function connect() {
		hum_tests_connect();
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

	/**
	 * Hooks that only run while WordPress loads. Loading is covered by
	 * test_loading_wordpress_with_the_plugin_sent_nothing.
	 */
	const LOAD_ONLY_HOOKS = array( 'plugins_loaded', 'before_woocommerce_init' );

	/**
	 * Every callback the plugin's own code has put on a hook, so a hook a later
	 * story adds is covered without changing this test.
	 *
	 * @return array[] Each with 'hook', 'callback' and 'reflection'.
	 */
	private function plugin_callbacks() {
		global $wp_filter;

		$found = array();
		foreach ( $wp_filter as $hook => $wp_hook ) {
			foreach ( $wp_hook->callbacks as $callbacks ) {
				foreach ( $callbacks as $entry ) {
					$reflection = $this->reflect( $entry['function'] );
					if ( $reflection && hum_tests_is_plugin_code( $reflection->getFileName() ) ) {
						$found[] = array(
							'hook'       => $hook,
							'callback'   => $entry['function'],
							'reflection' => $reflection,
						);
					}
				}
			}
		}

		return $found;
	}

	/**
	 * Reflection for a hook callback.
	 *
	 * @param mixed $callback A callable.
	 * @return ReflectionFunctionAbstract|null
	 */
	private function reflect( $callback ) {
		try {
			if ( is_array( $callback ) ) {
				return new ReflectionMethod( $callback[0], $callback[1] );
			}
			if ( is_string( $callback ) && false !== strpos( $callback, '::' ) ) {
				list( $class, $method ) = explode( '::', $callback, 2 );
				return new ReflectionMethod( $class, $method );
			}
			if ( is_object( $callback ) && ! $callback instanceof Closure ) {
				return new ReflectionMethod( $callback, '__invoke' );
			}
			return new ReflectionFunction( $callback );
		} catch ( ReflectionException | TypeError $e ) {
			return null;
		}
	}

	public function test_every_hook_the_plugin_adds_sends_nothing() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$callbacks = $this->plugin_callbacks();
		$hooks     = wp_list_pluck( $callbacks, 'hook' );
		$this->assertContains( 'admin_menu', $hooks, 'The watcher should see the plugin\'s own hooks.' );

		foreach ( $callbacks as $found ) {
			if ( in_array( $found['hook'], self::LOAD_ONLY_HOOKS, true ) ) {
				continue;
			}

			$this->assertSame(
				0,
				$found['reflection']->getNumberOfRequiredParameters(),
				"The plugin's callback on {$found['hook']} needs arguments. Call it here with sample ones."
			);

			ob_start();
			try {
				call_user_func( $found['callback'] );
			} catch ( WPDieException $e ) {
				// A button's handler stops without its nonce. Still checked for calls below.
				unset( $e );
			}
			ob_end_clean();
		}

		$this->assertSame( array(), $GLOBALS['hum_tests_plugin_calls'], 'A plugin hook made an outside call while not connected.' );
	}

	public function test_nothing_is_sent_through_install_admin_and_a_paid_order() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		Plugin::activate();
		Plugin::boot();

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
		$this->connect();

		Hum_Client::post( 'orders', array( 'id' => 1 ) );

		// Proves the watcher sees the plugin's calls, so the empty lists above mean something.
		$this->assertSame( array( 'https://app.simplyhum.com/api/channels/woocommerce/v1/orders' ), $GLOBALS['hum_tests_plugin_calls'] );
		$this->assertTrue( $GLOBALS['hum_tests_plugin_call_args'][0]['reject_unsafe_urls'], 'A real shop only makes safe requests.' );
		$this->assertSame( 0, $GLOBALS['hum_tests_plugin_call_args'][0]['redirection'], 'Redirects are never followed.' );
	}

	public function test_a_connected_shop_with_a_bad_hum_url_sends_nothing() {
		$this->connect();

		// What Options::hum_url() gives when HUM_FOR_WOOCOMMERCE_URL isn't allowed.
		$result = Hum_Client::send_to( Options::resolve_hum_url( 'http://stage.example.test', 'production' ), 'production', 'orders', array( 'id' => 1 ) );

		$this->assertWPError( $result );
		$this->assertSame( 'hum_for_woocommerce_bad_hum_url', $result->get_error_code() );
		$this->assertSame( array(), $GLOBALS['hum_tests_plugin_calls'] );
	}

	public function test_send_to_still_refuses_while_not_connected() {
		$result = Hum_Client::send_to( 'https://app.simplyhum.com', 'production', 'orders', array( 'id' => 1 ) );

		$this->assertSame( 'hum_for_woocommerce_not_connected', $result->get_error_code() );
		$this->assertSame( array(), $GLOBALS['hum_tests_plugin_calls'] );
	}

	public function test_a_local_shop_can_reach_a_hum_on_this_computer() {
		$this->connect();

		Hum_Client::send_to( Options::resolve_hum_url( 'http://localhost:3000', 'local' ), 'local', 'orders', array( 'id' => 1 ) );

		$this->assertSame( array( 'http://localhost:3000/api/channels/woocommerce/v1/orders' ), $GLOBALS['hum_tests_plugin_calls'] );
		$this->assertFalse( $GLOBALS['hum_tests_plugin_call_args'][0]['reject_unsafe_urls'], 'localhost would be refused by a safe request.' );
	}

	public function test_a_redirect_from_hum_is_an_error() {
		$this->connect();
		$GLOBALS['hum_tests_http_response_code'] = 307;

		$result = Hum_Client::post( 'orders', array( 'id' => 1 ) );

		$this->assertWPError( $result );
		$this->assertSame( 'hum_for_woocommerce_redirect', $result->get_error_code() );
	}
}
