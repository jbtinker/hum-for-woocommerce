<?php
/**
 * The WooCommerce > Hum page.
 *
 * @package HumForWooCommerce
 */

namespace HumForWooCommerce;

defined( 'ABSPATH' ) || exit;

/**
 * Adds and draws the plugin's page under the WooCommerce menu.
 */
class Admin_Page {

	const SLUG = 'hum-for-woocommerce';

	/**
	 * Hooks the page into the admin menu.
	 *
	 * @return void
	 */
	public static function register() {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ), 60 );
	}

	/**
	 * Adds WooCommerce > Hum.
	 *
	 * @return void
	 */
	public static function add_menu() {
		add_submenu_page(
			'woocommerce',
			__( 'Hum', 'hum-for-woocommerce' ),
			__( 'Hum', 'hum-for-woocommerce' ),
			'manage_woocommerce',
			self::SLUG,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * Draws the page.
	 *
	 * @return void
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		echo '<div class="wrap">';
		echo '<h1>' . esc_html__( 'Hum', 'hum-for-woocommerce' ) . '</h1>';

		if ( Options::is_connected() ) {
			echo '<p>' . esc_html__( 'This shop is connected to Hum.', 'hum-for-woocommerce' ) . '</p>';
		} else {
			echo '<p>' . esc_html__( 'This shop isn\'t connected to Hum yet.', 'hum-for-woocommerce' ) . '</p>';
		}

		echo '</div>';
	}
}
