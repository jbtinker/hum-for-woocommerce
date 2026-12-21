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
		if ( ! Options::is_connected() ) {
			return new WP_Error(
				'hum_for_woocommerce_not_connected',
				__( 'This shop isn\'t connected to Hum yet.', 'hum-for-woocommerce' )
			);
		}

		if ( '' === Options::hum_url() ) {
			return new WP_Error(
				'hum_for_woocommerce_bad_hum_url',
				__( 'HUM_FOR_WOOCOMMERCE_URL in wp-config.php must be an https address.', 'hum-for-woocommerce' )
			);
		}

		return wp_safe_remote_post(
			self::url( $path ),
			array(
				'timeout' => 15,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode( $body ),
			)
		);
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
