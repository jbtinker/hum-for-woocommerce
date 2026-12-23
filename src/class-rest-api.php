<?php
/**
 * The calls Hum makes to the plugin, under /wp-json/hum/v1/.
 *
 * @package HumForWooCommerce
 */

namespace HumForWooCommerce;

use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

/**
 * Hum calls the rest_url the plugin gave when it connected (rest_url(), so
 * "Plain" permalinks work). Answers are in Hum's shape:
 * { success, message, data }, with data.code on a refusal.
 *
 * Every route's permission_callback is __return_true on purpose: a refusal
 * from permission_callback comes out in WordPress's own error shape, which
 * Hum treats as no answer. Each callback checks the call itself instead:
 * the signature for signed calls, the waiting connection for connect/verify.
 */
class Rest_Api {

	const NAMESPACE_V1 = 'hum/v1';

	/**
	 * This shop's clock for checking signatures, Unix seconds. Null for the real
	 * clock; tests set it to an example's timestamp.
	 *
	 * @var int|null
	 */
	public static $now = null;

	/**
	 * Hooks the routes in.
	 *
	 * @return void
	 */
	public static function register() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/**
	 * Adds the routes. Only while WordPress sets up its REST API.
	 *
	 * @return void
	 */
	public static function register_routes() {
		if ( ! did_action( 'rest_api_init' ) ) {
			return;
		}

		$routes = array(
			'/ping'           => 'ping',
			'/connect/verify' => 'connect_verify',
			'/disconnect'     => 'disconnect',
		);

		foreach ( $routes as $route => $method ) {
			register_rest_route(
				self::NAMESPACE_V1,
				$route,
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, $method ),
					// The call is checked in the callback: see the class comment.
					'permission_callback' => '__return_true',
				)
			);
		}
	}

	/**
	 * Ping: can Hum reach the shop? Signed.
	 *
	 * @param WP_REST_Request $request The call.
	 * @return WP_REST_Response
	 */
	public static function ping( WP_REST_Request $request ): WP_REST_Response {
		$refused = self::refuse_unless_signed( $request );
		if ( $refused ) {
			return $refused;
		}

		return self::answer(
			200,
			'',
			array(
				'plugin_version'      => HUM_FOR_WOOCOMMERCE_VERSION,
				'woocommerce_version' => defined( 'WC_VERSION' ) ? WC_VERSION : '',
				'wordpress_version'   => (string) get_bloginfo( 'version' ),
				'site_url'            => Connection::site_url(),
				'time'                => time(),
			)
		);
	}

	/**
	 * Hum disconnected the shop. Signed. The plugin forgets the secret and
	 * stops every background job.
	 *
	 * @param WP_REST_Request $request The call.
	 * @return WP_REST_Response
	 */
	public static function disconnect( WP_REST_Request $request ): WP_REST_Response {
		$refused = self::refuse_unless_signed( $request );
		if ( $refused ) {
			return $refused;
		}

		Connection::clear();

		return self::answer( 200, __( 'Disconnected.', 'hum-for-woocommerce' ), array( 'disconnected' => true ) );
	}

	/**
	 * Connect/verify: proves this shop started the connection Hum is about to
	 * finish. Unsigned, as there's no secret yet. Answers only while this shop
	 * is waiting for a connection with exactly this challenge.
	 *
	 * @param WP_REST_Request $request The call.
	 * @return WP_REST_Response
	 */
	public static function connect_verify( WP_REST_Request $request ): WP_REST_Response {
		$body = json_decode( $request->get_body(), true );

		$challenge = is_array( $body ) && isset( $body['code_challenge'] ) && is_string( $body['code_challenge'] ) ? $body['code_challenge'] : '';
		$nonce     = is_array( $body ) && isset( $body['nonce'] ) && is_string( $body['nonce'] ) ? $body['nonce'] : '';

		if ( '' === $challenge || strlen( $challenge ) > 128 || '' === $nonce || strlen( $nonce ) > 256 ) {
			return self::refusal( 400, 'invalid_body', __( 'The field code_challenge or nonce is missing or wrong.', 'hum-for-woocommerce' ) );
		}

		$verifier = Connection::verifier_for( $challenge );
		if ( null === $verifier ) {
			return self::refusal( 404, 'no_pending_connection', __( 'This shop isn\'t waiting for that connection.', 'hum-for-woocommerce' ) );
		}

		return self::answer( 200, '', array( 'proof' => hash_hmac( 'sha256', $nonce, $verifier ) ) );
	}

	/**
	 * The refusal for a signed call that can't be accepted, or null when it passes.
	 *
	 * - 409 not_connected: no usable secret (never connected, disconnected, or
	 *   the salts changed). Hum takes this as the shop having disconnected.
	 * - 401 not_authorised: the key, timestamp or signature didn't pass. The
	 *   answer doesn't say which.
	 *
	 * @param WP_REST_Request $request The call.
	 * @return WP_REST_Response|null
	 */
	private static function refuse_unless_signed( WP_REST_Request $request ) {
		$details = Connection::details();
		$secret  = Options::is_connected() ? Connection::secret() : null;

		if ( ! $details || null === $secret ) {
			return self::refusal( 409, 'not_connected', __( 'This shop isn\'t connected to Hum.', 'hum-for-woocommerce' ) );
		}

		$key = $request->get_header( 'x_hum_key' );
		$ok  = is_string( $key )
			&& hash_equals( (string) $details['key'], $key )
			&& Signature::verify(
				$secret,
				$request->get_header( 'x_hum_timestamp' ),
				$request->get_header( 'x_hum_signature' ),
				$request->get_method(),
				$request->get_route(),
				$request->get_body(),
				null === self::$now ? time() : self::$now
			);

		return $ok ? null : self::refusal( 401, 'not_authorised', __( 'The call couldn\'t be checked.', 'hum-for-woocommerce' ) );
	}

	/**
	 * A success in Hum's shape.
	 *
	 * @param int    $status  HTTP status.
	 * @param string $message A plain sentence.
	 * @param array  $data    The call's own answer.
	 * @return WP_REST_Response
	 */
	private static function answer( int $status, string $message, array $data ): WP_REST_Response {
		return new WP_REST_Response(
			array(
				'success' => true,
				'message' => $message,
				'data'    => $data,
			),
			$status
		);
	}

	/**
	 * A refusal in Hum's shape.
	 *
	 * @param int    $status  HTTP status.
	 * @param string $code    The error code.
	 * @param string $message A plain sentence.
	 * @return WP_REST_Response
	 */
	private static function refusal( int $status, string $code, string $message ): WP_REST_Response {
		return new WP_REST_Response(
			array(
				'success' => false,
				'message' => $message,
				'data'    => array( 'code' => $code ),
			),
			$status
		);
	}
}
