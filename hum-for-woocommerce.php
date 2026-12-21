<?php
/**
 * Plugin Name:          Hum for WooCommerce
 * Plugin URI:           https://simplyhum.com
 * Description:          Connects a WooCommerce shop to Hum, so paid orders go through Hum's pick, pack and dispatch and the shop shows Hum's stock.
 * Version:              0.1.0
 * Requires at least:    7.0
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * Author:               Simply Hum
 * Author URI:           https://simplyhum.com
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          hum-for-woocommerce
 * WC requires at least: 11.0
 * WC tested up to:      11.4
 *
 * @package HumForWooCommerce
 */

/*
 * This file is kept to syntax that any PHP version can read, so an old PHP
 * shows the version notice instead of a parse error. Newer syntax lives in src/.
 */

defined( 'ABSPATH' ) || exit;

define( 'HUM_FOR_WOOCOMMERCE_VERSION', '0.1.0' );
define( 'HUM_FOR_WOOCOMMERCE_FILE', __FILE__ );

require_once __DIR__ . '/src/class-requirements.php';
require_once __DIR__ . '/src/class-options.php';
require_once __DIR__ . '/src/class-plugin.php';

register_activation_hook( __FILE__, array( 'HumForWooCommerce\Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'HumForWooCommerce\Plugin', 'deactivate' ) );

add_action( 'before_woocommerce_init', array( 'HumForWooCommerce\Plugin', 'declare_compatibility' ) );
add_action( 'plugins_loaded', array( 'HumForWooCommerce\Plugin', 'boot' ) );
