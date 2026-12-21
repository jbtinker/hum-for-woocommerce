<?php
/**
 * The lowest WordPress, WooCommerce and PHP versions the plugin runs on.
 *
 * Kept to old PHP syntax, because it runs before we know the PHP is new enough.
 *
 * @package HumForWooCommerce
 */

namespace HumForWooCommerce;

defined( 'ABSPATH' ) || exit;

/**
 * Checks the versions the plugin needs.
 */
class Requirements {

	const MIN_PHP         = '7.4';
	const MIN_WORDPRESS   = '7.0';
	const MIN_WOOCOMMERCE = '11.0';

	/**
	 * What stops the plugin running here, as sentences for the admin notice.
	 *
	 * @param string      $php         PHP version.
	 * @param string      $wordpress   WordPress version.
	 * @param string|null $woocommerce WooCommerce version, or null when WooCommerce isn't active.
	 * @return string[] Empty when everything is new enough.
	 */
	public static function problems( $php, $wordpress, $woocommerce ) {
		$problems = array();

		if ( version_compare( $php, self::MIN_PHP, '<' ) ) {
			$problems[] = sprintf(
				/* translators: 1: lowest PHP version, 2: this site's PHP version. */
				__( 'It needs PHP %1$s or later. This site runs PHP %2$s.', 'hum-for-woocommerce' ),
				self::MIN_PHP,
				$php
			);
		}

		if ( version_compare( self::base_version( $wordpress ), self::MIN_WORDPRESS, '<' ) ) {
			$problems[] = sprintf(
				/* translators: 1: lowest WordPress version, 2: this site's WordPress version. */
				__( 'It needs WordPress %1$s or later. This site runs WordPress %2$s.', 'hum-for-woocommerce' ),
				self::MIN_WORDPRESS,
				$wordpress
			);
		}

		if ( null === $woocommerce || '' === $woocommerce ) {
			$problems[] = __( 'It needs WooCommerce, which isn\'t active.', 'hum-for-woocommerce' );
		} elseif ( version_compare( self::base_version( $woocommerce ), self::MIN_WOOCOMMERCE, '<' ) ) {
			$problems[] = sprintf(
				/* translators: 1: lowest WooCommerce version, 2: this site's WooCommerce version. */
				__( 'It needs WooCommerce %1$s or later. This site runs WooCommerce %2$s.', 'hum-for-woocommerce' ),
				self::MIN_WOOCOMMERCE,
				$woocommerce
			);
		}

		return $problems;
	}

	/**
	 * The version without a pre-release suffix, so 11.5.0-rc.1 counts as 11.5.0.
	 *
	 * @param string $version A version string.
	 * @return string
	 */
	private static function base_version( $version ) {
		return preg_replace( '/[-+].*$/', '', (string) $version );
	}
}
