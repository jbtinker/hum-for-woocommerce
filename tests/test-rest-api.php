<?php
/**
 * Hum's calls to the plugin: ping, connect/verify and disconnect.
 *
 * @package HumForWooCommerce
 */

use HumForWooCommerce\Connection;
use HumForWooCommerce\Options;
use HumForWooCommerce\Rest_Api;

/**
 * The routes under /wp-json/hum/v1/.
 */
class Test_Rest_Api extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		foreach ( Options::all() as $option ) {
			delete_option( $option );
		}
		$GLOBALS['hum_tests_plugin_calls'] = array();
		$GLOBALS['hum_tests_http_answers'] = array();

		global $wp_rest_server;
		$wp_rest_server = new WP_REST_Server(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- a fresh server for each test.
		do_action( 'rest_api_init', $wp_rest_server );
	}

	public function tear_down() {
		Rest_Api::$now = null;
		global $wp_rest_server;
		$wp_rest_server = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		parent::tear_down();
	}

	/**
	 * Sends a call from Hum as an example has it.
	 *
	 * @param array $example From hum_tests_example().
	 * @param array $change  Headers to change.
	 * @return WP_REST_Response
	 */
	private function call( array $example, array $change = array() ) {
		$request = new WP_REST_Request( 'POST', $example['path'] );
		foreach ( array_merge( $example['headers'], $change ) as $name => $value ) {
			$request->set_header( $name, $value );
		}
		$request->set_body( $example['body'] );

		return rest_get_server()->dispatch( $request );
	}

	/**
	 * Connects with the example's key and secret, and sets the clock to its timestamp.
	 *
	 * @param array $example From hum_tests_example().
	 */
	private function connect_as( array $example ) {
		hum_tests_connect( $example['headers']['X-Hum-Key'], $example['secret'] );
		Rest_Api::$now = (int) $example['headers']['X-Hum-Timestamp'];
	}

	public function test_ping_answers_a_signed_call() {
		$example = hum_tests_example( 'ping' );
		$this->connect_as( $example );

		$response = $this->call( $example );
		$body     = $response->get_data();

		$this->assertSame( 200, $response->get_status() );
		$this->assertTrue( $body['success'] );
		$this->assertSame( HUM_FOR_WOOCOMMERCE_VERSION, $body['data']['plugin_version'] );
		$this->assertSame( WC_VERSION, $body['data']['woocommerce_version'] );
		$this->assertSame( Connection::site_url(), $body['data']['site_url'] );
		$this->assertIsInt( $body['data']['time'] );
		$this->assertSame( array_keys( $example['response']['body']['data'] ), array_keys( $body['data'] ), 'The same fields as the example.' );
	}

	public function test_a_wrong_signature_is_refused_in_hums_shape() {
		$example = hum_tests_example( 'ping' );
		$this->connect_as( $example );

		$response = $this->call( $example, array( 'X-Hum-Signature' => str_repeat( '0', 64 ) ) );

		$this->assertSame( 401, $response->get_status() );
		$this->assertSame(
			array(
				'success' => false,
				'message' => 'The call couldn\'t be checked.',
				'data'    => array( 'code' => 'not_authorised' ),
			),
			$response->get_data()
		);
	}

	public function test_a_wrong_key_or_an_old_call_is_refused() {
		$example = hum_tests_example( 'ping' );
		$this->connect_as( $example );

		$this->assertSame( 401, $this->call( $example, array( 'X-Hum-Key' => 'hwk_made_up_other' ) )->get_status() );

		Rest_Api::$now += 301;
		$this->assertSame( 401, $this->call( $example )->get_status() );
	}

	public function test_a_shop_that_is_not_connected_answers_not_connected() {
		$response = $this->call( hum_tests_example( 'ping' ) );

		$this->assertSame( 409, $response->get_status() );
		$this->assertSame( 'not_connected', $response->get_data()['data']['code'] );
	}

	public function test_disconnect_from_hum_forgets_the_secret_and_stops_background_work() {
		$example = hum_tests_example( 'disconnect-from-hum' );
		$this->connect_as( $example );
		as_schedule_single_action( time() + HOUR_IN_SECONDS, 'hum_for_woocommerce_test_job', array(), 'hum-for-woocommerce' );

		$response = $this->call( $example );

		$this->assertSame( 200, $response->get_status() );
		$this->assertTrue( $response->get_data()['data']['disconnected'] );
		$this->assertSame( Connection::NOT_CONNECTED, Connection::status() );
		$this->assertFalse( get_option( Options::SECRET ) );
		$this->assertFalse( as_has_scheduled_action( 'hum_for_woocommerce_test_job', null, 'hum-for-woocommerce' ) );
		$this->assertSame( array(), $GLOBALS['hum_tests_plugin_calls'], 'Hum isn\'t called back.' );
	}

	public function test_connect_verify_proves_the_shop_started_the_connection() {
		$exchange = json_decode( hum_tests_example( 'connect-exchange' )['body'], true );
		$example  = hum_tests_example( 'connect-verify' );
		$verify   = json_decode( $example['body'], true );

		// The verifier in the exchange example belongs to the challenge in the verify example.
		$this->assertSame( $verify['code_challenge'], Connection::challenge( $exchange['code_verifier'] ) );

		update_option(
			Options::PENDING,
			array(
				7 => array(
					'state'     => '',
					'verifier'  => $exchange['code_verifier'],
					'challenge' => $verify['code_challenge'],
					'expires'   => time() + 600,
				),
			)
		);

		$response = $this->call( $example );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( $example['response']['body']['data']['proof'], $response->get_data()['data']['proof'] );
	}

	public function test_connect_verify_refuses_a_connection_this_shop_did_not_start() {
		$response = $this->call( hum_tests_example( 'connect-verify' ) );

		$this->assertSame( 404, $response->get_status() );
		$this->assertSame( 'no_pending_connection', $response->get_data()['data']['code'] );
	}

	public function test_connect_verify_refuses_an_expired_connection() {
		$exchange = json_decode( hum_tests_example( 'connect-exchange' )['body'], true );
		$example  = hum_tests_example( 'connect-verify' );
		update_option(
			Options::PENDING,
			array(
				7 => array(
					'state'     => '',
					'verifier'  => $exchange['code_verifier'],
					'challenge' => json_decode( $example['body'], true )['code_challenge'],
					'expires'   => time() - 1,
				),
			)
		);

		$this->assertSame( 404, $this->call( $example )->get_status() );
	}

	public function test_connect_verify_refuses_a_bad_body() {
		$request = new WP_REST_Request( 'POST', '/hum/v1/connect/verify' );
		$request->set_body( 'not json' );

		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'invalid_body', $response->get_data()['data']['code'] );
	}

	public function test_the_ping_address_works_with_plain_permalinks() {
		$this->set_permalink_structure( '' );
		$this->assertStringContainsString( 'rest_route=/hum/v1/', Connection::rest_url() );

		$this->set_permalink_structure( '/%postname%/' );
		$this->assertStringEndsWith( '/wp-json/hum/v1/', Connection::rest_url() );
	}
}
