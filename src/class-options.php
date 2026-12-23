<?php
/**
 * The plugin's saved settings, and which Hum it talks to.
 *
 * @package HumForWooCommerce
 */

namespace HumForWooCommerce;

defined( 'ABSPATH' ) || exit;

/**
 * Names and readers for everything the plugin saves.
 */
class Options {

	const VERSION    = 'hum_for_woocommerce_version';
	const CONNECTION = 'hum_for_woocommerce_connection';
	const SECRET     = 'hum_for_woocommerce_secret';
	const PENDING    = 'hum_for_woocommerce_pending';

	const DEFAULT_HUM_URL = 'https://app.simplyhum.com';

	/**
	 * Every option the plugin saves. Uninstalling deletes all of them,
	 * so a new option must be added here.
	 *
	 * @return string[]
	 */
	public static function all() {
		return array( self::VERSION, self::CONNECTION, self::SECRET, self::PENDING );
	}

	/**
	 * Whether the shop owner has connected this shop to Hum: a key and a saved
	 * (encrypted) secret. Nothing is sent to Hum until this is true.
	 * Connection::status() says whether that connection can be used.
	 *
	 * @return bool
	 */
	public static function is_connected() {
		$connection = get_option( self::CONNECTION );

		return is_array( $connection )
			&& ! empty( $connection['key'] )
			&& '' !== (string) get_option( self::SECRET, '' );
	}

	/**
	 * The Hum this shop talks to: app.simplyhum.com, or HUM_FOR_WOOCOMMERCE_URL
	 * from wp-config.php for a test shop. The address must be https, so order
	 * data never travels in plain text; http is allowed only on a shop whose
	 * environment type is "local".
	 *
	 * A constant that is set but not allowed gives an empty string, never the
	 * live app, so a mistyped test shop can't send to real Hum.
	 *
	 * @return string Without a trailing slash, or '' when HUM_FOR_WOOCOMMERCE_URL isn't allowed.
	 */
	public static function hum_url() {
		return self::resolve_hum_url(
			defined( 'HUM_FOR_WOOCOMMERCE_URL' ) ? (string) constant( 'HUM_FOR_WOOCOMMERCE_URL' ) : null,
			wp_get_environment_type()
		);
	}

	/**
	 * The rule behind hum_url(), on its own so it can be tested.
	 *
	 * @param string|null $configured  HUM_FOR_WOOCOMMERCE_URL, or null when it isn't set.
	 * @param string      $environment wp_get_environment_type().
	 * @return string
	 */
	public static function resolve_hum_url( $configured, $environment ) {
		if ( null === $configured ) {
			return self::DEFAULT_HUM_URL;
		}

		$protocols = 'local' === $environment ? array( 'https', 'http' ) : array( 'https' );
		$parts     = wp_parse_url( trim( $configured ) );

		// The scheme must be written out: esc_url_raw() would add one to a bare value.
		if ( empty( $parts['scheme'] ) || empty( $parts['host'] ) || ! in_array( strtolower( $parts['scheme'] ), $protocols, true ) ) {
			return '';
		}

		return untrailingslashit( esc_url_raw( trim( $configured ), $protocols ) );
	}
}
