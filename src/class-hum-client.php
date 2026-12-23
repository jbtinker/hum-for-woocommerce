<?php
/**
 * The one way the plugin calls Hum.
 *
 * @package HumForWooCommerce
 */

namespace HumForWooCommerce;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Every call from the plugin to Hum goes through here, so the rule
 * "nothing is sent to Hum before Connect" is kept in one place.
 *
 * - post() signs and sends a call. It refuses unless the shop is connected,
 *   at the address it connected with, and the secret can be read.
 * - exchange() sends connect/exchange, the one unsigned call. It refuses
 *   unless the owner has just come back from Hum with a checked state.
 */
class Hum_Client {

	const API_PATH = '/api/channels/woocommerce/v1/';

	/**
	 * Seconds between tries of connect/exchange. Tests set it to 0.
	 *
	 * @var int
	 */
	public static $exchange_retry_delay = 3;

	/**
	 * Seconds each try of connect/exchange waits. Hum waits at most 5 for the
	 * shop's connect/verify, so 10 is plenty, and three tries fit well inside
	 * one admin page load.
	 */
	const EXCHANGE_TIMEOUT = 10;

	/**
	 * Signs and sends a call to Hum. Adds the envelope (id, plugin_version)
	 * when the body doesn't have it. The body is encoded once, and those
	 * exact bytes are signed and sent.
	 *
	 * @param string $path Path under /api/channels/woocommerce/v1/, such as "orders".
	 * @param array  $body The body, encoded as JSON.
	 * @return array|WP_Error The response, or an error. While the shop isn't
	 *                        connected this is always an error and nothing is sent.
	 */
	public static function post( string $path, array $body ) {
		return self::send_to( Options::hum_url(), wp_get_environment_type(), $path, $body );
	}

	/**
	 * What post() does, with the Hum address and the shop's environment type
	 * passed in, so tests can try each case. Everything else must call post().
	 *
	 * @param string $hum_url     From Options::hum_url(); '' when the configured one isn't allowed.
	 * @param string $environment From wp_get_environment_type().
	 * @param string $path        Path under /api/channels/woocommerce/v1/.
	 * @param array  $body        The body, encoded as JSON.
	 * @return array|WP_Error
	 */
	public static function send_to( string $hum_url, string $environment, string $path, array $body ) {
		$status = Connection::status();

		if ( Connection::NOT_CONNECTED === $status ) {
			return new WP_Error(
				'hum_for_woocommerce_not_connected',
				__( 'This shop isn\'t connected to Hum yet.', 'hum-for-woocommerce' )
			);
		}

		if ( Connection::MOVED === $status ) {
			return new WP_Error(
				'hum_for_woocommerce_site_moved',
				__( 'This shop\'s address has changed since it connected to Hum, so nothing is sent until you say whether this is the real shop.', 'hum-for-woocommerce' )
			);
		}

		$secret = Connection::secret();
		if ( Connection::CONNECT_AGAIN === $status || null === $secret ) {
			return new WP_Error(
				'hum_for_woocommerce_connect_again',
				__( 'Please connect again: this shop\'s saved connection to Hum can\'t be read any more.', 'hum-for-woocommerce' )
			);
		}

		if ( '' === $hum_url ) {
			return self::bad_hum_url();
		}

		$path  = ltrim( $path, '/' );
		$route = self::API_PATH . $path;
		$json  = (string) wp_json_encode(
			array_merge(
				array(
					'id'             => wp_generate_uuid4(),
					'plugin_version' => HUM_FOR_WOOCOMMERCE_VERSION,
				),
				$body
			)
		);

		$timestamp = (string) time();
		$details   = Connection::details();
		$headers   = array(
			'Content-Type'    => 'application/json',
			'X-Hum-Key'       => $details['key'],
			'X-Hum-Timestamp' => $timestamp,
			'X-Hum-Signature' => Signature::sign( $secret, $timestamp, 'POST', $route, $json ),
		);

		return self::request( $hum_url . $route, $environment, $headers, $json );
	}

	/**
	 * Swaps the one-time code for the key and secret (connect/exchange):
	 * unsigned, as there's no secret yet. Only while the current user has a
	 * connection under way whose state was checked. Tried again, with the same
	 * code and verifier, after no answer or 409 in_progress, at most twice.
	 *
	 * @param array $body The connect/exchange body.
	 * @return array|WP_Error Hum's answer, from read_answer(), or an error when it never answered.
	 */
	public static function exchange( array $body ) {
		if ( ! Connection::is_exchanging( get_current_user_id() ) ) {
			return new WP_Error(
				'hum_for_woocommerce_not_connected',
				__( 'This shop isn\'t connected to Hum yet.', 'hum-for-woocommerce' )
			);
		}

		$hum_url = Options::hum_url();
		if ( '' === $hum_url ) {
			return self::bad_hum_url();
		}

		$json   = (string) wp_json_encode( $body );
		$answer = null;

		for ( $try = 0; $try < 3; $try++ ) {
			if ( $try > 0 && self::$exchange_retry_delay > 0 ) {
				sleep( self::$exchange_retry_delay );
			}

			$answer = self::read_answer(
				self::request( $hum_url . self::API_PATH . 'connect/exchange', wp_get_environment_type(), array( 'Content-Type' => 'application/json' ), $json, self::EXCHANGE_TIMEOUT )
			);

			$again = null === $answer || ( 409 === $answer['status'] && 'in_progress' === ( $answer['data']['code'] ?? '' ) );
			if ( ! $again ) {
				return $answer;
			}
		}

		return $answer ? $answer : new WP_Error( 'hum_for_woocommerce_no_answer', __( 'Hum didn\'t answer.', 'hum-for-woocommerce' ) );
	}

	/**
	 * Hum's answer in its usual shape, or null when it isn't one (no answer,
	 * an error page, WordPress's or a host's own error). Decisions are made on
	 * data.code, never on the status alone.
	 *
	 * @param array|WP_Error $response From post() or the HTTP API.
	 * @return array|null With status, success, message and data.
	 */
	public static function read_answer( $response ) {
		if ( is_wp_error( $response ) ) {
			return null;
		}

		$decoded = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $decoded ) || ! isset( $decoded['success'] ) || ! is_bool( $decoded['success'] ) ) {
			return null;
		}

		$data = isset( $decoded['data'] ) && is_array( $decoded['data'] ) ? $decoded['data'] : array();
		if ( ! $decoded['success'] && ! isset( $data['code'] ) ) {
			return null;
		}

		return array(
			'status'  => (int) wp_remote_retrieve_response_code( $response ),
			'success' => $decoded['success'],
			'message' => isset( $decoded['message'] ) && is_string( $decoded['message'] ) ? $decoded['message'] : '',
			'data'    => $data,
		);
	}

	/**
	 * Sends the bytes. Https only (unless a local shop), and never follows a redirect.
	 *
	 * @param string $url         The full address.
	 * @param string $environment From wp_get_environment_type().
	 * @param array  $headers     The headers.
	 * @param string $json        The body.
	 * @param int    $timeout     Seconds to wait: 15 for Hum, as the contract says.
	 * @return array|WP_Error
	 */
	private static function request( string $url, string $environment, array $headers, string $json, int $timeout = 15 ) {
		$args = array(
			'timeout'     => $timeout,
			// Never follow a redirect: it could resend order data to an address
			// that hasn't passed the https check.
			'redirection' => 0,
			'headers'     => $headers,
			'body'        => $json,
		);

		// A local shop may talk to a Hum on this computer (localhost, any port),
		// which the "safe" request refuses. Everywhere else, only safe requests.
		$response = 'local' === $environment
			? wp_remote_post( $url, $args )
			: wp_safe_remote_post( $url, $args );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( $code >= 300 && $code < 400 ) {
			return new WP_Error(
				'hum_for_woocommerce_redirect',
				/* translators: %d: HTTP status code. */
				sprintf( __( 'Hum answered with a redirect (%d), which the plugin doesn\'t follow. Check the Hum address.', 'hum-for-woocommerce' ), $code )
			);
		}

		return $response;
	}

	/**
	 * The error for a HUM_FOR_WOOCOMMERCE_URL that isn't allowed.
	 *
	 * @return WP_Error
	 */
	private static function bad_hum_url(): WP_Error {
		return new WP_Error(
			'hum_for_woocommerce_bad_hum_url',
			__( 'HUM_FOR_WOOCOMMERCE_URL in wp-config.php must be an https address.', 'hum-for-woocommerce' )
		);
	}

	/**
	 * The full address of a path under Hum's WooCommerce API.
	 *
	 * @param string $path Such as "orders".
	 * @return string
	 */
	public static function url( string $path ): string {
		return Options::hum_url() . self::API_PATH . ltrim( $path, '/' );
	}
}
