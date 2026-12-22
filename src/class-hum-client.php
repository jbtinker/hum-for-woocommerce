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
 * Signing (X-Hum-Key, X-Hum-Timestamp, X-Hum-Signature) is added by the
 * connection stories, following the shared contract.
 */
class Hum_Client {

	/**
	 * Sends a JSON body to a path under Hum's WooCommerce API.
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
		if ( ! Options::is_connected() ) {
			return new WP_Error(
				'hum_for_woocommerce_not_connected',
				__( 'This shop isn\'t connected to Hum yet.', 'hum-for-woocommerce' )
			);
		}

		if ( '' === $hum_url ) {
			return new WP_Error(
				'hum_for_woocommerce_bad_hum_url',
				__( 'HUM_FOR_WOOCOMMERCE_URL in wp-config.php must be an https address.', 'hum-for-woocommerce' )
			);
		}

		$args = array(
			'timeout'     => 15,
			// Never follow a redirect: it could resend order data to an address
			// that hasn't passed the https check.
			'redirection' => 0,
			'headers'     => array( 'Content-Type' => 'application/json' ),
			'body'        => wp_json_encode( $body ),
		);

		$url = $hum_url . '/api/channels/woocommerce/v1/' . ltrim( $path, '/' );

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
	 * The full address of a path under Hum's WooCommerce API.
	 *
	 * @param string $path Such as "orders".
	 * @return string
	 */
	public static function url( string $path ): string {
		return Options::hum_url() . '/api/channels/woocommerce/v1/' . ltrim( $path, '/' );
	}
}
