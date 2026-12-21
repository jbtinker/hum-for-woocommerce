<?php
/**
 * Runs the tests inside real WordPress with real WooCommerce.
 *
 * The script bin/install-wp-tests.sh puts WordPress, its test library and WooCommerce in
 * place first. CI does this on every pull request.
 *
 * @package HumForWooCommerce
 */

$hum_tests_dir = getenv( 'WP_TESTS_DIR' );
if ( ! $hum_tests_dir ) {
	$hum_tests_dir = rtrim( sys_get_temp_dir(), '/\\' ) . '/wordpress-tests-lib';
}

if ( ! file_exists( $hum_tests_dir . '/includes/functions.php' ) ) {
	echo "WordPress's test library isn't at {$hum_tests_dir}. Run bin/install-wp-tests.sh first." . PHP_EOL; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	exit( 1 );
}

define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', dirname( __DIR__ ) . '/vendor/yoast/phpunit-polyfills' );

require_once $hum_tests_dir . '/includes/functions.php';

/**
 * The plugin as WordPress would load it: from wp-content/plugins when CI has
 * linked it there, so WooCommerce sees its real basename.
 */
function hum_tests_plugin_file() {
	$installed = WP_PLUGIN_DIR . '/hum-for-woocommerce/hum-for-woocommerce.php';
	return file_exists( $installed ) ? $installed : dirname( __DIR__ ) . '/hum-for-woocommerce.php';
}

tests_add_filter(
	'muplugins_loaded',
	function () {
		require_once WP_PLUGIN_DIR . '/woocommerce/woocommerce.php';
		require_once hum_tests_plugin_file();
	}
);

tests_add_filter(
	'setup_theme',
	function () {
		WC_Install::install();
		$GLOBALS['wp_roles'] = new WP_Roles(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- reload roles so WooCommerce's capabilities apply.
	}
);

require $hum_tests_dir . '/includes/bootstrap.php';
