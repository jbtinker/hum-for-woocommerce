<?php
/**
 * The page's buttons and the return from Hum, as the browser reaches them.
 *
 * @package HumForWooCommerce
 */

use HumForWooCommerce\Admin_Page;
use HumForWooCommerce\Connection;
use HumForWooCommerce\Hum_Client;
use HumForWooCommerce\Options;

/**
 * Admin_Page's handlers, with real nonces.
 */
class Test_Admin_Buttons extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		foreach ( Options::all() as $option ) {
			delete_option( $option );
		}
		$GLOBALS['hum_tests_plugin_calls']     = array();
		$GLOBALS['hum_tests_plugin_call_args'] = array();
		$GLOBALS['hum_tests_http_answers']     = array();
		Hum_Client::$exchange_retry_delay      = 0;

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		add_filter(
			'wp_redirect',
			function ( $location ) {
				throw new RuntimeException( $location, 302 ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- test only.
			}
		);
	}

	public function tear_down() {
		$_GET     = array();
		$_REQUEST = array();
		parent::tear_down();
	}

	/**
	 * Runs a handler and gives where it sent the browser.
	 *
	 * @param string $handler A static method of Admin_Page.
	 * @param string $action  The button's nonce action, or '' for none.
	 * @return string
	 */
	private function press( $handler, $action = '' ) {
		if ( $action ) {
			$_REQUEST['_wpnonce'] = wp_create_nonce( $action );
		}

		try {
			Admin_Page::$handler();
		} catch ( RuntimeException $redirect ) {
			// Thrown by the wp_redirect filter in set_up(), in place of the redirect.
			return $redirect->getMessage();
		}

		$this->fail( $handler . ' didn\'t send the browser anywhere.' );
	}

	public function test_connect_sends_the_browser_to_hum_and_sends_nothing() {
		$location = $this->press( 'handle_connect', Admin_Page::CONNECT );

		$this->assertStringStartsWith( 'https://app.simplyhum.com/integrations/woocommerce/connect/?', $location );
		$this->assertStringContainsString( 'code_challenge_method=S256', $location );
		$this->assertSame( array(), $GLOBALS['hum_tests_plugin_calls'] );
	}

	public function test_the_return_from_hum_connects_and_lands_on_the_plain_page() {
		$location = $this->press( 'handle_connect', Admin_Page::CONNECT );
		wp_parse_str( (string) wp_parse_url( $location, PHP_URL_QUERY ), $query );

		$GLOBALS['hum_tests_http_answers'] = array(
			array(
				'code' => 200,
				'body' => wp_json_encode( hum_tests_example( 'connect-exchange' )['response']['body'] ),
			),
			hum_tests_hum_answer( 200, true, array() ),
		);
		$_GET                              = array(
			'page'  => Admin_Page::SLUG,
			'code'  => 'hcc_made_up',
			'state' => $query['state'],
		);

		$landed = $this->press( 'handle_return' );

		$this->assertSame( Admin_Page::url( array( 'hum_notice' => 'connected' ) ), $landed );
		$this->assertStringNotContainsString( 'hcc_made_up', $landed, 'The code doesn\'t stay in the address bar.' );
		$this->assertSame( Connection::CONNECTED, Connection::status() );
	}

	public function test_a_cancel_from_hum_lands_on_the_page_with_a_plain_message() {
		$location = $this->press( 'handle_connect', Admin_Page::CONNECT );
		wp_parse_str( (string) wp_parse_url( $location, PHP_URL_QUERY ), $query );
		$_GET = array(
			'page'  => Admin_Page::SLUG,
			'error' => 'cancelled',
			'state' => $query['state'],
		);

		$this->assertSame( Admin_Page::url( array( 'hum_notice' => 'cancelled' ) ), $this->press( 'handle_return' ) );
		$this->assertSame( Connection::NOT_CONNECTED, Connection::status() );
	}

	public function test_the_return_is_ignored_for_other_pages_without_a_state_or_for_others() {
		$ignored = array(
			array(
				'page'  => 'wc-settings',
				'code'  => 'x',
				'state' => 'y',
			),
			array(
				'page' => Admin_Page::SLUG,
				'code' => 'x',
			),
			array(
				'page'  => Admin_Page::SLUG,
				'state' => 'y',
			),
		);
		foreach ( $ignored as $get ) {
			$_GET = $get;
			Admin_Page::handle_return();
		}

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$_GET = array(
			'page'  => Admin_Page::SLUG,
			'code'  => 'x',
			'state' => 'y',
		);
		Admin_Page::handle_return();

		$this->assertSame( array(), $GLOBALS['hum_tests_plugin_calls'] );
	}

	public function test_disconnect_button() {
		hum_tests_connect();
		$GLOBALS['hum_tests_http_answers'] = array( hum_tests_hum_answer( 200, true, array( 'disconnected' => true ) ) );

		$this->assertSame( Admin_Page::url( array( 'hum_notice' => 'disconnected' ) ), $this->press( 'handle_disconnect', Admin_Page::DISCONNECT ) );
		$this->assertSame( Connection::NOT_CONNECTED, Connection::status() );
	}

	public function test_this_is_a_copy_button_forgets_without_telling_hum() {
		hum_tests_connect();
		// A copy moves both addresses.
		update_option( 'home', 'https://staging.example.com' );
		update_option( 'siteurl', 'https://staging.example.com' );

		$this->assertSame( Admin_Page::url( array( 'hum_notice' => 'copy_forgotten' ) ), $this->press( 'handle_forget_copy', Admin_Page::FORGET ) );
		$this->assertSame( Connection::NOT_CONNECTED, Connection::status() );
		$this->assertSame( array(), $GLOBALS['hum_tests_plugin_calls'] );
	}
}
