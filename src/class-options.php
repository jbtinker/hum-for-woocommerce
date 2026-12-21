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

	const DEFAULT_HUM_URL = 'https://app.simplyhum.com';

	/**
	 * Every option the plugin saves. Uninstalling deletes all of them,
	 * so a new option must be added here.
	 *
	 * @return string[]
	 */
	public static function all() {
		return array( self::VERSION, self::CONNECTION );
	}

	/**
	 * Whether the shop owner has connected this shop to Hum.
	 * Nothing is sent to Hum until this is true.
	 *
	 * @return bool
	 */
	public static function is_connected() {
		$connection = get_option( self::CONNECTION );

		return is_array( $connection )
			&& ! empty( $connection['key'] )
			&& ! empty( $connection['secret'] );
	}

	/**
	 * The Hum this shop talks to: app.simplyhum.com, or HUM_FOR_WOOCOMMERCE_URL
	 * from wp-config.php for a test shop.
	 *
	 * @return string Without a trailing slash.
	 */
	public static function hum_url() {
		if ( defined( 'HUM_FOR_WOOCOMMERCE_URL' ) ) {
			$url = esc_url_raw( (string) constant( 'HUM_FOR_WOOCOMMERCE_URL' ), array( 'https', 'http' ) );
			if ( '' !== $url ) {
				return untrailingslashit( $url );
			}
		}

		return self::DEFAULT_HUM_URL;
	}
}
