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
	 * What stops the plugin running here. Plain data, no translated text, because
	 * this runs on plugins_loaded, before translations may load (they're built by
	 * message() when the notice is shown).
	 *
	 * @param string      $php         PHP version.
	 * @param string      $wordpress   WordPress version.
	 * @param string|null $woocommerce WooCommerce version, or null when WooCommerce isn't active.
	 * @return array[] Each with 'what' (php, wp_core, woocommerce or woocommerce_missing),
	 *                 'need' and 'have'. Empty when everything is new enough.
	 */
	public static function problems( $php, $wordpress, $woocommerce ) {
		$problems = array();

		if ( version_compare( $php, self::MIN_PHP, '<' ) ) {
			$problems[] = array(
				'what' => 'php',
				'need' => self::MIN_PHP,
				'have' => (string) $php,
			);
		}

		if ( version_compare( self::base_version( $wordpress ), self::MIN_WORDPRESS, '<' ) ) {
			$problems[] = array(
				'what' => 'wp_core',
				'need' => self::MIN_WORDPRESS,
				'have' => (string) $wordpress,
			);
		}

		if ( null === $woocommerce || '' === $woocommerce ) {
			$problems[] = array(
				'what' => 'woocommerce_missing',
				'need' => self::MIN_WOOCOMMERCE,
				'have' => '',
			);
		} elseif ( version_compare( self::base_version( $woocommerce ), self::MIN_WOOCOMMERCE, '<' ) ) {
			$problems[] = array(
				'what' => 'woocommerce',
				'need' => self::MIN_WOOCOMMERCE,
				'have' => (string) $woocommerce,
			);
		}

		return $problems;
	}

	/**
	 * One problem as a sentence for the admin notice.
	 *
	 * @param array $problem One entry from problems().
	 * @return string
	 */
	public static function message( $problem ) {
		switch ( $problem['what'] ) {
			case 'php':
				/* translators: 1: lowest PHP version, 2: this site's PHP version. */
				return sprintf( __( 'It needs PHP %1$s or later. This site runs PHP %2$s.', 'hum-for-woocommerce' ), $problem['need'], $problem['have'] );
			case 'wp_core':
				/* translators: 1: lowest WordPress version, 2: this site's WordPress version. */
				return sprintf( __( 'It needs WordPress %1$s or later. This site runs WordPress %2$s.', 'hum-for-woocommerce' ), $problem['need'], $problem['have'] );
			case 'woocommerce':
				/* translators: 1: lowest WooCommerce version, 2: this site's WooCommerce version. */
				return sprintf( __( 'It needs WooCommerce %1$s or later. This site runs WooCommerce %2$s.', 'hum-for-woocommerce' ), $problem['need'], $problem['have'] );
			default:
				return __( 'It needs WooCommerce, which isn\'t active.', 'hum-for-woocommerce' );
		}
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
