<?php
/**
 * Plugin Name:          Hum test payment
 * Description:          FOR TEST SHOPS ONLY. A WooCommerce payment method that marks every order paid without taking any money. It stays off unless wp-config.php has define( 'HUM_TEST_PAYMENT_ALLOWED', true ). Never install it on a real shop.
 * Version:              0.1.0
 * Requires at least:    7.0
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * Author:               Simply Hum
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          hum-test-payment
 *
 * Lets a test shop place paid orders so they reach Hum, with no payment
 * provider connected. It is a separate plugin and never part of the
 * hum-for-woocommerce zip.
 *
 * @package HumTestPayment
 */

defined( 'ABSPATH' ) || exit;

define( 'HUM_TEST_PAYMENT_FILE', __FILE__ );

add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', HUM_TEST_PAYMENT_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', HUM_TEST_PAYMENT_FILE, true );
		}
	}
);

/**
 * Whether this shop has said, in wp-config.php, that it is a test shop:
 * define( 'HUM_TEST_PAYMENT_ALLOWED', true );
 * Without it the payment method never appears, so installing this plugin on a
 * real shop by mistake can't let anyone check out for free.
 *
 * @return bool
 */
function hum_test_payment_allowed() {
	return defined( 'HUM_TEST_PAYMENT_ALLOWED' ) && true === constant( 'HUM_TEST_PAYMENT_ALLOWED' );
}

add_action(
	'admin_notices',
	function () {
		if ( hum_test_payment_allowed() || ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		echo '<div class="notice notice-warning"><p>';
		echo esc_html__( 'Hum test payment is off. It is for test shops only: add define( \'HUM_TEST_PAYMENT_ALLOWED\', true ); to wp-config.php to switch it on, or delete this plugin.', 'hum-test-payment' );
		echo '</p></div>';
	}
);

add_action(
	'plugins_loaded',
	function () {
		if ( ! hum_test_payment_allowed() || ! class_exists( 'WC_Payment_Gateway' ) ) {
			return;
		}

		require_once __DIR__ . '/class-hum-test-payment-gateway.php';

		add_filter(
			'woocommerce_payment_gateways',
			function ( $gateways ) {
				$gateways[] = 'Hum_Test_Payment_Gateway';
				return $gateways;
			}
		);
	}
);

// The block checkout (WooCommerce's default) lists payment methods registered here.
add_action(
	'woocommerce_blocks_payment_method_type_registration',
	function ( $registry ) {
		if ( ! hum_test_payment_allowed() ) {
			return;
		}
		require_once __DIR__ . '/class-hum-test-payment-blocks.php';
		$registry->register( new Hum_Test_Payment_Blocks() );
	}
);
