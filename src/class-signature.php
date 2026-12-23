<?php
/**
 * Signs and checks every call between the plugin and Hum.
 *
 * @package HumForWooCommerce
 */

namespace HumForWooCommerce;

defined( 'ABSPATH' ) || exit;

/**
 * The one signing function and the one checking function, as the shared
 * contract (Hum-Node's docs/integrations/woocommerce-api.md, "Signing") sets
 * out. Tested against every signed example in tests/fixtures/contract/.
 */
class Signature {

	/**
	 * How far, in seconds, a call's timestamp may be from this shop's clock.
	 */
	const WINDOW = 300;

	/**
	 * The signature for a call: HMAC-SHA256, lower-case hex, of four lines
	 * (timestamp, method, route, SHA-256 of the raw body) joined with "\n".
	 *
	 * @param string $secret    The secret exactly as Hum issued it.
	 * @param string $timestamp Unix seconds, exactly as in X-Hum-Timestamp.
	 * @param string $method    Always POST.
	 * @param string $route     The route, not the full address: "/api/channels/woocommerce/v1/orders"
	 *                          to Hum, "/hum/v1/ping" to the plugin.
	 * @param string $body      The body exactly as sent, before any JSON decoding.
	 * @return string
	 */
	public static function sign( string $secret, string $timestamp, string $method, string $route, string $body ): string {
		$signed = $timestamp . "\n" . strtoupper( $method ) . "\n" . $route . "\n" . hash( 'sha256', $body );

		return hash_hmac( 'sha256', $signed, $secret );
	}

	/**
	 * Whether a call's timestamp and signature pass. The key is checked by the caller.
	 *
	 * @param string $secret    The secret.
	 * @param mixed  $timestamp X-Hum-Timestamp as received.
	 * @param mixed  $signature X-Hum-Signature as received.
	 * @param string $method    The method.
	 * @param string $route     The route.
	 * @param string $body      The raw body as received.
	 * @param int    $now       This shop's clock, Unix seconds.
	 * @return bool
	 */
	public static function verify( string $secret, $timestamp, $signature, string $method, string $route, string $body, int $now ): bool {
		if ( ! is_string( $timestamp ) || ! preg_match( '/^[0-9]{1,12}$/', $timestamp ) ) {
			return false;
		}

		if ( abs( $now - (int) $timestamp ) > self::WINDOW ) {
			return false;
		}

		if ( ! is_string( $signature ) || ! preg_match( '/^[0-9a-f]{64}$/', $signature ) ) {
			return false;
		}

		return hash_equals( self::sign( $secret, $timestamp, $method, $route, $body ), $signature );
	}
}
