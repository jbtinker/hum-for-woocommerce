<?php
/**
 * Connect to Hum, Disconnect, a copied site, and the secret.
 *
 * @package HumForWooCommerce
 */

use HumForWooCommerce\Admin_Page;
use HumForWooCommerce\Connection;
use HumForWooCommerce\Hum_Client;
use HumForWooCommerce\Options;
use HumForWooCommerce\Signature;

/**
 * Connecting and disconnecting, from this shop's side.
 */
class Test_Connect extends WP_UnitTestCase {

	/**
	 * The admin who clicks the buttons.
	 *
	 * @var int
	 */
	private $user_id;

	public function set_up() {
		parent::set_up();
		foreach ( Options::all() as $option ) {
			delete_option( $option );
		}
		$GLOBALS['hum_tests_plugin_calls']       = array();
		$GLOBALS['hum_tests_plugin_call_args']   = array();
		$GLOBALS['hum_tests_http_response_code'] = 200;
		$GLOBALS['hum_tests_http_answers']       = array();
		Hum_Client::$exchange_retry_delay        = 0;

		$this->user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $this->user_id );
	}

	/**
	 * Clicks Connect to Hum and gives the query of the address the browser is sent to.
	 *
	 * @return array
	 */
	private function start() {
		$url = Connection::start( $this->user_id );
		$this->assertIsString( $url );
		wp_parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );

		return $query;
	}

	/**
	 * The successful exchange answer from the contract example.
	 *
	 * @return array
	 */
	private function exchange_answer() {
		$example = hum_tests_example( 'connect-exchange' );

		return array(
			'code' => 200,
			'body' => wp_json_encode( $example['response']['body'] ),
		);
	}

	/**
	 * Whether anything about a connection was saved.
	 */
	private function assert_nothing_saved() {
		$this->assertSame( Connection::NOT_CONNECTED, Connection::status() );
		$this->assertFalse( get_option( Options::CONNECTION ) );
		$this->assertFalse( get_option( Options::SECRET ) );
		$this->assertFalse( get_option( Options::PENDING ), 'The started connection is used up.' );
	}

	public function test_connect_opens_hum_with_a_state_and_challenge_and_sends_nothing() {
		$url   = Connection::start( $this->user_id );
		$query = $this->start();

		$this->assertStringStartsWith( 'https://app.simplyhum.com/integrations/woocommerce/connect/?', $url );
		$this->assertSame( Connection::site_url(), $query['site_url'] );
		$this->assertSame( Admin_Page::url(), $query['return_url'] );
		$this->assertMatchesRegularExpression( '/^[A-Za-z0-9_-]{43}$/', $query['state'] );
		$this->assertMatchesRegularExpression( '/^[A-Za-z0-9_-]{43}$/', $query['code_challenge'] );
		$this->assertSame( 'S256', $query['code_challenge_method'] );
		$this->assertSame( HUM_FOR_WOOCOMMERCE_VERSION, $query['plugin_version'] );

		$pending = get_option( Options::PENDING );
		$this->assertSame( $query['code_challenge'], Connection::challenge( $pending[ $this->user_id ]['verifier'] ) );
		$this->assertStringNotContainsString( $pending[ $this->user_id ]['verifier'], $url, 'The verifier never goes through the browser.' );
		$this->assertNotSame( $query['state'], $pending[ $this->user_id ]['state'], 'Only a hash of the state is kept.' );

		$this->assertSame( array(), $GLOBALS['hum_tests_plugin_calls'] );
	}

	public function test_a_wrong_state_shows_a_plain_message_and_saves_nothing() {
		$this->start();

		$result = Connection::finish(
			$this->user_id,
			array(
				'code'  => 'hcc_made_up',
				'state' => 'not-the-state',
			)
		);

		$this->assertSame( 'state_failed', $result );
		$this->assertNotEmpty( Admin_Page::notice( $result )['text'] );
		$this->assert_nothing_saved();
		$this->assertSame( array(), $GLOBALS['hum_tests_plugin_calls'], 'The code isn\'t swapped.' );
	}

	public function test_a_state_from_another_user_is_refused() {
		$query = $this->start();

		$other = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $other );

		$this->assertSame(
			'state_failed',
			Connection::finish(
				$other,
				array(
					'code'  => 'hcc_made_up',
					'state' => $query['state'],
				)
			)
		);
		$this->assertSame( array(), $GLOBALS['hum_tests_plugin_calls'] );
	}

	public function test_an_expired_state_is_refused() {
		$query                                = $this->start();
		$pending                              = get_option( Options::PENDING );
		$pending[ $this->user_id ]['expires'] = time() - 1;
		update_option( Options::PENDING, $pending );

		$this->assertSame(
			'state_failed',
			Connection::finish(
				$this->user_id,
				array(
					'code'  => 'hcc_made_up',
					'state' => $query['state'],
				)
			)
		);
		$this->assert_nothing_saved();
		$this->assertSame( array(), $GLOBALS['hum_tests_plugin_calls'] );
	}

	public function test_a_cancelled_connection_shows_a_plain_message_and_saves_nothing() {
		$query = $this->start();

		$result = Connection::finish(
			$this->user_id,
			array(
				'error' => 'cancelled',
				'state' => $query['state'],
			)
		);

		$this->assertSame( 'cancelled', $result );
		$this->assertStringContainsString( 'cancelled', Admin_Page::notice( $result )['text'] );
		$this->assert_nothing_saved();
		$this->assertSame( array(), $GLOBALS['hum_tests_plugin_calls'] );
	}

	public function test_an_expired_code_shows_a_plain_message_and_saves_nothing() {
		$query                             = $this->start();
		$GLOBALS['hum_tests_http_answers'] = array( hum_tests_hum_answer( 400, false, array( 'code' => 'invalid_code' ) ) );

		$result = Connection::finish(
			$this->user_id,
			array(
				'code'  => 'hcc_made_up_expired',
				'state' => $query['state'],
			)
		);

		$this->assertSame( 'invalid_code', $result );
		$this->assertStringContainsString( 'expired', Admin_Page::notice( $result )['text'] );
		$this->assert_nothing_saved();
		$this->assertSame( array( 'https://app.simplyhum.com/api/channels/woocommerce/v1/connect/exchange' ), $GLOBALS['hum_tests_plugin_calls'] );
	}

	public function test_the_same_return_cannot_be_used_twice() {
		$query                             = $this->start();
		$GLOBALS['hum_tests_http_answers'] = array( hum_tests_hum_answer( 400, false, array( 'code' => 'invalid_code' ) ) );
		$return                            = array(
			'code'  => 'hcc_made_up',
			'state' => $query['state'],
		);

		Connection::finish( $this->user_id, $return );

		$this->assertSame( 'state_failed', Connection::finish( $this->user_id, $return ) );
		$this->assertCount( 1, $GLOBALS['hum_tests_plugin_calls'] );
	}

	public function test_every_refusal_from_hum_saves_nothing() {
		foreach ( array( 'challenge_failed', 'bad_rest_url', 'not_your_shop', 'already_connected', 'currency_mismatch', 'rate_limited', 'something_new' ) as $code ) {
			$query                             = $this->start();
			$GLOBALS['hum_tests_http_answers'] = array( hum_tests_hum_answer( 400, false, array( 'code' => $code ) ) );

			$result = Connection::finish(
				$this->user_id,
				array(
					'code'  => 'hcc_made_up',
					'state' => $query['state'],
				)
			);

			$this->assertNotNull( Admin_Page::notice( $result ), $code );
			$this->assertSame( 'error', Admin_Page::notice( $result )['type'], $code );
			$this->assert_nothing_saved();
		}
	}

	public function test_connecting_swaps_the_code_saves_the_secret_encrypted_and_checks_in() {
		$query                             = $this->start();
		$verifier                          = get_option( Options::PENDING )[ $this->user_id ]['verifier'];
		$GLOBALS['hum_tests_http_answers'] = array( $this->exchange_answer(), hum_tests_hum_answer( 200, true, array( 'updates' => array() ) ) );

		$result = Connection::finish(
			$this->user_id,
			array(
				'code'  => 'hcc_made_up',
				'state' => $query['state'],
			)
		);

		$this->assertSame( 'connected', $result );
		$this->assertSame( Connection::CONNECTED, Connection::status() );
		$this->assertFalse( get_option( Options::PENDING ), 'The verifier is gone once Hum answered.' );

		// The exchange: unsigned, with the verifier and the shop's addresses.
		$exchange = json_decode( $GLOBALS['hum_tests_plugin_call_args'][0]['body'], true );
		$this->assertSame( 'https://app.simplyhum.com/api/channels/woocommerce/v1/connect/exchange', $GLOBALS['hum_tests_plugin_calls'][0] );
		$this->assertArrayNotHasKey( 'X-Hum-Signature', $GLOBALS['hum_tests_plugin_call_args'][0]['headers'] );
		$this->assertSame( 'hcc_made_up', $exchange['code'] );
		$this->assertSame( $verifier, $exchange['code_verifier'] );
		$this->assertSame( Connection::site_url(), $exchange['site_url'] );
		$this->assertSame( Connection::rest_url(), $exchange['rest_url'] );
		$this->assertSame( get_woocommerce_currency(), $exchange['shop']['currency'] );
		$this->assertSame( array_keys( json_decode( hum_tests_example( 'connect-exchange' )['body'], true ) ), array_keys( $exchange ), 'The same fields as the example.' );

		// What was saved.
		$details = Connection::details();
		$this->assertSame( 'hwk_example_0001', $details['key'] );
		$this->assertSame( 'Sample Wholesale Co', $details['organisation'] );
		$this->assertSame( '2026-12-22T04:26:40Z', $details['connected_at'] );
		$this->assertTrue( $details['verified'] );
		$this->assertSame( 'hws_example_secret_not_real_0123456789abcdef', Connection::secret() );

		// The secret is encrypted, kept apart, and not loaded on every page.
		$this->assertStringNotContainsString( 'hws_example_secret', (string) get_option( Options::SECRET ) );
		$this->assertStringNotContainsString( 'hws_example_secret', maybe_serialize( $details ) );
		$autoload = wp_load_alloptions();
		$this->assertArrayNotHasKey( Options::SECRET, $autoload );

		// The first check-in, signed with the new secret.
		$this->assertSame( 'https://app.simplyhum.com/api/channels/woocommerce/v1/updates', $GLOBALS['hum_tests_plugin_calls'][1] );
		$args = $GLOBALS['hum_tests_plugin_call_args'][1];
		$this->assertSame( 'hwk_example_0001', $args['headers']['X-Hum-Key'] );
		$this->assertTrue(
			Signature::verify( 'hws_example_secret_not_real_0123456789abcdef', $args['headers']['X-Hum-Timestamp'], $args['headers']['X-Hum-Signature'], 'POST', '/api/channels/woocommerce/v1/updates', $args['body'], time() )
		);
		$check_in = json_decode( $args['body'], true );
		$this->assertMatchesRegularExpression( '/^[0-9a-f-]{36}$/', $check_in['id'] );
		$this->assertSame( HUM_FOR_WOOCOMMERCE_VERSION, $check_in['plugin_version'] );
		$this->assertSame( array(), $check_in['confirm'] );
	}

	public function test_a_connection_hum_could_not_verify_says_so() {
		$query  = $this->start();
		$answer = hum_tests_example( 'connect-exchange' )['response']['body'];

		$answer['data']['verified']        = false;
		$GLOBALS['hum_tests_http_answers'] = array(
			array(
				'code' => 200,
				'body' => wp_json_encode( $answer ),
			),
		);

		$this->assertSame(
			'connected_unverified',
			Connection::finish(
				$this->user_id,
				array(
					'code'  => 'hcc_made_up',
					'state' => $query['state'],
				)
			)
		);
		$this->assertSame( Connection::CONNECTED, Connection::status() );
	}

	public function test_the_exchange_is_tried_again_after_no_answer_or_in_progress() {
		$query                             = $this->start();
		$GLOBALS['hum_tests_http_answers'] = array(
			array( 'error' => 'timed out' ),
			hum_tests_hum_answer( 409, false, array( 'code' => 'in_progress' ) ),
			$this->exchange_answer(),
		);

		$this->assertSame(
			'connected',
			Connection::finish(
				$this->user_id,
				array(
					'code'  => 'hcc_made_up',
					'state' => $query['state'],
				)
			)
		);

		$bodies = wp_list_pluck( array_slice( $GLOBALS['hum_tests_plugin_call_args'], 0, 3 ), 'body' );
		$this->assertCount( 1, array_unique( $bodies ), 'The same code and verifier each time.' );
	}

	public function test_no_answer_at_all_saves_nothing() {
		$query                             = $this->start();
		$GLOBALS['hum_tests_http_answers'] = array( array( 'error' => 'a' ), array( 'error' => 'b' ), array( 'error' => 'c' ) );

		$this->assertSame(
			'no_answer',
			Connection::finish(
				$this->user_id,
				array(
					'code'  => 'hcc_made_up',
					'state' => $query['state'],
				)
			)
		);
		$this->assert_nothing_saved();
		$this->assertCount( 3, $GLOBALS['hum_tests_plugin_calls'] );
	}

	public function test_the_exchange_is_refused_without_a_checked_state() {
		$result = Hum_Client::exchange( array( 'code' => 'hcc_made_up' ) );

		$this->assertWPError( $result );
		$this->assertSame( array(), $GLOBALS['hum_tests_plugin_calls'] );

		// Started, but the owner hasn't come back with the state yet.
		$this->start();
		$this->assertWPError( Hum_Client::exchange( array( 'code' => 'hcc_made_up' ) ) );
		$this->assertSame( array(), $GLOBALS['hum_tests_plugin_calls'] );
	}

	public function test_changed_salts_ask_to_connect_again_and_send_nothing() {
		hum_tests_connect();
		$this->assertSame( Connection::CONNECTED, Connection::status() );

		$other_salts = function ( $salt ) {
			return 'made-up-new-salt-' . $salt;
		};
		add_filter( 'salt', $other_salts );

		$this->assertSame( Connection::CONNECT_AGAIN, Connection::status() );
		$this->assertNull( Connection::secret() );

		$result = Hum_Client::post( 'orders', array() );
		$this->assertSame( 'hum_for_woocommerce_connect_again', $result->get_error_code() );
		$this->assertSame( array(), $GLOBALS['hum_tests_plugin_calls'] );

		ob_start();
		Admin_Page::render();
		$page = ob_get_clean();
		$this->assertStringContainsString( 'Please connect again.', $page );
		$this->assertStringContainsString( 'Connect to Hum', $page );

		remove_filter( 'salt', $other_salts );
	}

	public function test_a_changed_site_address_stops_sending() {
		hum_tests_connect();
		$this->assertSame( Connection::CONNECTED, Connection::status() );

		update_option( 'home', 'https://staging.example.com' );

		$this->assertSame( Connection::MOVED, Connection::status() );
		$result = Hum_Client::post( 'orders', array( 'order' => array( 'order_id' => 1001 ) ) );
		$this->assertWPError( $result );
		$this->assertSame( 'hum_for_woocommerce_site_moved', $result->get_error_code() );

		// Disconnect would use the real shop's key, so it doesn't call Hum either.
		Connection::disconnect();
		$this->assertSame( array(), $GLOBALS['hum_tests_plugin_calls'], 'A copy never sends anything to Hum.' );
	}

	public function test_a_copied_site_asks_whether_it_is_the_real_shop() {
		hum_tests_connect();
		update_option( 'home', 'https://staging.example.com' );

		ob_start();
		Admin_Page::render();
		$page = ob_get_clean();

		$this->assertStringContainsString( 'Is this the real shop?', $page );
		$this->assertStringContainsString( 'https://staging.example.com', $page );
		$this->assertStringContainsString( Admin_Page::CONNECT, $page );
		$this->assertStringContainsString( Admin_Page::FORGET, $page );
		$this->assertStringNotContainsString( 'hum_confirm=disconnect', $page, 'No Disconnect that would tell Hum.' );
	}

	public function test_a_permalink_change_keeps_sending_and_asks_to_connect_again() {
		$this->set_permalink_structure( '/%postname%/' );
		hum_tests_connect();
		$this->set_permalink_structure( '' );

		$this->assertSame( Connection::CONNECTED, Connection::status(), 'The same shop: not a copy.' );
		$this->assertTrue( Connection::rest_url_changed() );

		ob_start();
		Admin_Page::render();
		$page = ob_get_clean();

		$this->assertStringContainsString( 'The address Hum uses to reach this shop has changed', $page );
		$this->assertStringContainsString( 'value="' . Admin_Page::CONNECT . '"', $page );
		$this->assertStringNotContainsString( 'Is this the real shop?', $page );
		$this->assertStringNotContainsString( Admin_Page::FORGET, $page );
	}

	public function test_a_refresh_while_the_code_is_being_swapped_leaves_it_alone() {
		$query  = $this->start();
		$return = array(
			'code'  => 'hcc_made_up',
			'state' => $query['state'],
		);

		// While the first return is swapping the code, the browser comes back again.
		$seen   = array();
		$during = function ( $preempt ) use ( $return, &$seen ) {
			if ( empty( $seen ) ) {
				$pending          = get_option( Options::PENDING );
				$seen             = array(
					'second'    => Connection::finish( get_current_user_id(), $return ),
					'challenge' => $pending[ get_current_user_id() ]['challenge'],
					'expires'   => $pending[ get_current_user_id() ]['expires'],
				);
				$seen['verifier'] = Connection::verifier_for( $seen['challenge'] );
			}
			return $preempt;
		};
		add_filter( 'pre_http_request', $during, 0 );
		$GLOBALS['hum_tests_http_answers'] = array( $this->exchange_answer(), hum_tests_hum_answer( 200, true, array() ) );

		$first = Connection::finish( $this->user_id, $return );
		remove_filter( 'pre_http_request', $during, 0 );

		$this->assertSame( 'in_progress', $seen['second'] );
		$this->assertNotEmpty( Admin_Page::notice( 'in_progress' ) );
		$this->assertNotNull( $seen['verifier'], 'Hum\'s connect/verify still gets its answer.' );
		$this->assertGreaterThan( time() + 60, $seen['expires'], 'The swap gets its own time, however late the owner came back.' );
		$this->assertSame( 'connected', $first );
		$this->assertSame( 'https://app.simplyhum.com/api/channels/woocommerce/v1/connect/exchange', $GLOBALS['hum_tests_plugin_calls'][0] );
		$this->assertNotContains( 'https://app.simplyhum.com/api/channels/woocommerce/v1/connect/exchange', array_slice( $GLOBALS['hum_tests_plugin_calls'], 1 ), 'The code is swapped once.' );
	}

	public function test_connect_verify_is_not_answered_before_the_owner_comes_back() {
		$this->start();
		$challenge = get_option( Options::PENDING )[ $this->user_id ]['challenge'];

		$this->assertNull( Connection::verifier_for( $challenge ) );
	}

	public function test_a_disconnect_while_connecting_saves_nothing() {
		$query = $this->start();
		// Another request disconnects: the rows go, this request's cache doesn't know.
		$during = function ( $preempt ) {
			global $wpdb;
			$wpdb->delete( $wpdb->options, array( 'option_name' => Options::PENDING ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- behind this request's cache, as another request would.
			return $preempt;
		};
		add_filter( 'pre_http_request', $during, 0 );
		$GLOBALS['hum_tests_http_answers'] = array( $this->exchange_answer() );

		$result = Connection::finish(
			$this->user_id,
			array(
				'code'  => 'hcc_made_up',
				'state' => $query['state'],
			)
		);
		remove_filter( 'pre_http_request', $during, 0 );

		$this->assertSame( 'interrupted', $result );
		$this->assert_nothing_saved();
	}

	public function test_disconnect_tells_hum_then_forgets_everything() {
		hum_tests_connect( 'hwk_made_up', 'made-up-secret' );
		as_schedule_single_action( time() + HOUR_IN_SECONDS, 'hum_for_woocommerce_test_job', array(), 'hum-for-woocommerce' );
		$GLOBALS['hum_tests_http_answers'] = array( hum_tests_hum_answer( 200, true, array( 'disconnected' => true ) ) );

		$this->assertSame( 'disconnected', Connection::disconnect() );

		$this->assertSame( array( 'https://app.simplyhum.com/api/channels/woocommerce/v1/disconnect' ), $GLOBALS['hum_tests_plugin_calls'] );
		$args = $GLOBALS['hum_tests_plugin_call_args'][0];
		$body = json_decode( $args['body'], true );
		$this->assertSame( 'disconnected_in_shop', $body['reason'] );
		$this->assertTrue( Signature::verify( 'made-up-secret', $args['headers']['X-Hum-Timestamp'], $args['headers']['X-Hum-Signature'], 'POST', '/api/channels/woocommerce/v1/disconnect', $args['body'], time() ) );

		$this->assertSame( Connection::NOT_CONNECTED, Connection::status() );
		$this->assertFalse( get_option( Options::SECRET ) );
		$this->assertFalse( get_option( Options::CONNECTION ) );
		$this->assertFalse( as_has_scheduled_action( 'hum_for_woocommerce_test_job', null, 'hum-for-woocommerce' ) );
	}

	public function test_disconnect_still_disconnects_here_when_hum_cannot_be_reached() {
		hum_tests_connect();
		$GLOBALS['hum_tests_http_answers'] = array( array( 'error' => 'timed out' ) );

		$this->assertSame( 'disconnected_here', Connection::disconnect() );
		$this->assertSame( Connection::NOT_CONNECTED, Connection::status() );
		$this->assertCount( 1, $GLOBALS['hum_tests_plugin_calls'], 'Tried once, never again.' );

		$this->assertSame( 'warning', Admin_Page::notice( 'disconnected_here' )['type'] );
	}

	public function test_two_returns_at_once_say_connected_when_the_other_one_connected() {
		$query = $this->start();

		// Another request, for the same return, saves the connection meanwhile;
		// this request's swap of the same code is then refused.
		$during = function ( $preempt ) {
			global $wpdb;
			$details = array(
				'key'          => 'hwk_example_0001',
				'organisation' => 'Sample Wholesale Co',
				'connected_at' => '2026-12-22T04:26:40Z',
				'verified'     => true,
				'site_url'     => Connection::site_url(),
				'rest_url'     => Connection::rest_url(),
				'key_check'    => HumForWooCommerce\Secret_Box::key_check(),
			);
			$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- behind this request's cache, as another request would.
				$wpdb->options,
				array(
					'option_name'  => Options::SECRET,
					'option_value' => HumForWooCommerce\Secret_Box::seal( 'made-up-secret' ),
					'autoload'     => 'off',
				)
			);
			$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- behind this request's cache, as another request would.
				$wpdb->options,
				array(
					'option_name'  => Options::CONNECTION,
					'option_value' => maybe_serialize( $details ),
					'autoload'     => 'off',
				)
			);
			return $preempt;
		};
		add_filter( 'pre_http_request', $during, 0 );
		$GLOBALS['hum_tests_http_answers'] = array( hum_tests_hum_answer( 400, false, array( 'code' => 'invalid_code' ) ) );

		$result = Connection::finish(
			$this->user_id,
			array(
				'code'  => 'hcc_made_up',
				'state' => $query['state'],
			)
		);
		remove_filter( 'pre_http_request', $during, 0 );

		$this->assertSame( 'connected', $result );
	}

	public function test_a_refused_first_check_in_says_so() {
		$query                             = $this->start();
		$GLOBALS['hum_tests_http_answers'] = array( $this->exchange_answer(), hum_tests_hum_answer( 401, false, array( 'code' => 'not_authorised' ) ) );

		$result = Connection::finish(
			$this->user_id,
			array(
				'code'  => 'hcc_made_up',
				'state' => $query['state'],
			)
		);

		$this->assertSame( 'check_in_refused', $result );
		$this->assertSame( 'warning', Admin_Page::notice( $result )['type'] );
	}

	public function test_the_secret_is_never_in_the_plugins_settings_as_saved() {
		hum_tests_connect( 'hwk_made_up', 'made-up-secret-not-in-exports' );

		global $wpdb;
		$rows = $wpdb->get_col( "SELECT option_value FROM {$wpdb->options} WHERE option_name LIKE 'hum\\_for\\_woocommerce%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->assertNotEmpty( $rows );
		$this->assertStringNotContainsString( 'made-up-secret-not-in-exports', implode( "\n", $rows ) );

		foreach ( Options::all() as $option ) {
			$this->assertStringNotContainsString( 'made-up-secret-not-in-exports', (string) maybe_serialize( get_option( $option ) ), $option );
		}
	}

	public function test_other_admin_pages_say_when_nothing_is_going_to_hum() {
		hum_tests_connect();

		ob_start();
		Admin_Page::attention_notice();
		$this->assertSame( '', ob_get_clean(), 'Nothing to say while connected.' );

		update_option( 'home', 'https://staging.example.com' );
		ob_start();
		Admin_Page::attention_notice();
		$this->assertStringContainsString( 'real shop or a copy', ob_get_clean() );

		update_option( 'home', 'http://example.org' );
		$other_salts = function ( $salt ) {
			return 'made-up-new-salt-' . $salt;
		};
		add_filter( 'salt', $other_salts );
		ob_start();
		Admin_Page::attention_notice();
		$notice = ob_get_clean();
		remove_filter( 'salt', $other_salts );
		$this->assertStringContainsString( 'please connect again', $notice );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		add_filter( 'salt', $other_salts );
		ob_start();
		Admin_Page::attention_notice();
		$this->assertSame( '', ob_get_clean(), 'Only for people who manage WooCommerce.' );
		remove_filter( 'salt', $other_salts );
	}

	public function test_disconnect_says_so_when_hum_answers_without_confirming() {
		hum_tests_connect();
		$GLOBALS['hum_tests_http_answers'] = array( hum_tests_hum_answer( 401, false, array( 'code' => 'not_authorised' ) ) );

		$this->assertSame( 'disconnected_refused', Connection::disconnect() );
		$this->assertSame( Connection::NOT_CONNECTED, Connection::status() );
		$this->assertNotEmpty( Admin_Page::notice( 'disconnected_refused' ) );
	}

	public function test_a_second_disconnect_sends_nothing_and_says_it_is_disconnected() {
		hum_tests_connect();
		$GLOBALS['hum_tests_http_answers'] = array( hum_tests_hum_answer( 200, true, array( 'disconnected' => true ) ) );
		Connection::disconnect();

		$this->assertSame( 'already_disconnected', Connection::disconnect() );
		$this->assertCount( 1, $GLOBALS['hum_tests_plugin_calls'] );
		$this->assertSame( 'success', Admin_Page::notice( 'already_disconnected' )['type'] );
	}

	public function test_the_connected_page_names_the_organisation_and_never_prints_the_secret() {
		hum_tests_connect( 'hwk_made_up', 'made-up-secret-do-not-print' );

		ob_start();
		Admin_Page::render();
		$page = ob_get_clean();

		$this->assertStringContainsString( 'Sample Wholesale Co', $page );
		$this->assertStringContainsString( 'Connected ', $page );
		$this->assertStringContainsString( 'hum_confirm=disconnect', $page );
		$this->assertStringNotContainsString( 'made-up-secret-do-not-print', $page );
		$this->assertStringNotContainsString( (string) get_option( Options::SECRET ), $page );
	}

	public function test_disconnect_asks_first() {
		hum_tests_connect();
		$_GET['hum_confirm'] = 'disconnect';

		ob_start();
		Admin_Page::render();
		$page = ob_get_clean();
		unset( $_GET['hum_confirm'] );

		$this->assertStringContainsString( 'Disconnect this shop from Hum?', $page );
		$this->assertStringContainsString( 'value="' . Admin_Page::DISCONNECT . '"', $page );
		$this->assertStringContainsString( '_wpnonce', $page );
		$this->assertSame( array(), $GLOBALS['hum_tests_plugin_calls'], 'Showing the question sends nothing.' );
	}

	public function test_the_not_connected_page_says_what_is_shared() {
		ob_start();
		Admin_Page::render();
		$page = ob_get_clean();

		$this->assertStringContainsString( 'paid orders', $page );
		$this->assertStringContainsString( 'stock levels', $page );
		$this->assertStringContainsString( Admin_Page::TERMS_URL, $page );
		$this->assertStringContainsString( Admin_Page::PRIVACY_URL, $page );
		$this->assertStringContainsString( 'You need a paid Hum account.', $page );
		$this->assertStringContainsString( 'value="' . Admin_Page::CONNECT . '"', $page );
		$this->assertStringContainsString( '_wpnonce', $page );
	}

	public function test_only_people_who_manage_woocommerce_can_see_the_page_or_press_its_buttons() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );

		ob_start();
		Admin_Page::render();
		$this->assertSame( '', ob_get_clean() );

		foreach ( array( 'handle_connect', 'handle_disconnect', 'handle_forget_copy' ) as $handler ) {
			try {
				Admin_Page::$handler();
				$this->fail( $handler . ' should stop.' );
			} catch ( WPDieException $e ) {
				$this->assertStringContainsString( 'allowed', $e->getMessage() );
			}
		}

		$this->assertFalse( get_option( Options::PENDING ) );
	}

	public function test_every_button_needs_its_nonce() {
		foreach ( array( 'handle_connect', 'handle_disconnect', 'handle_forget_copy' ) as $handler ) {
			try {
				Admin_Page::$handler();
				$this->fail( $handler . ' should stop without its nonce.' );
			} catch ( WPDieException $e ) {
				$this->assertStringNotContainsString( 'allowed', $e->getMessage(), $handler );
			}
		}

		$this->assertFalse( get_option( Options::PENDING ) );
	}
}
