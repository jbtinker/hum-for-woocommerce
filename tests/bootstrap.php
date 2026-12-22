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
 * copied it there, so WooCommerce sees its real basename.
 */
function hum_tests_plugin_file() {
	$installed = WP_PLUGIN_DIR . '/hum-for-woocommerce/hum-for-woocommerce.php';
	return file_exists( $installed ) ? $installed : dirname( __DIR__ ) . '/hum-for-woocommerce.php';
}

/*
 * Outside calls the plugin's own code made. The watcher runs from before the
 * plugin loads to the end of the run, and stops every call so no test reaches
 * the internet. Test_No_Outside_Calls checks it.
 */
$GLOBALS['hum_tests_plugin_calls'] = array();

/**
 * Whether a file is the plugin's own shipped code (the main file, uninstall.php
 * or src/), not its tests or the tools in vendor/.
 *
 * @param string $file A file path.
 * @return bool
 */
function hum_tests_is_plugin_code( $file ) {
	$plugin_dir = wp_normalize_path( dirname( hum_tests_plugin_file() ) ) . '/';
	$file       = wp_normalize_path( (string) $file );

	return 0 === strpos( $file, $plugin_dir . 'src/' )
		|| $plugin_dir . 'hum-for-woocommerce.php' === $file
		|| $plugin_dir . 'uninstall.php' === $file;
}

// The arguments of each call in hum_tests_plugin_calls, and the status code
// the fake answer gives (a test may change it).
$GLOBALS['hum_tests_plugin_call_args']   = array();
$GLOBALS['hum_tests_http_response_code'] = 200;

/**
 * Records a call if the plugin's code made it, and answers it.
 *
 * @param false|array $preempt Whether to stop the call.
 * @param array       $args    Request arguments.
 * @param string      $url     Address.
 * @return array A fake answer.
 */
function hum_tests_watch_http( $preempt, $args, $url ) {
	foreach ( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS ) as $frame ) { // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace
		if ( isset( $frame['file'] ) && hum_tests_is_plugin_code( $frame['file'] ) ) {
			$GLOBALS['hum_tests_plugin_calls'][]     = $url;
			$GLOBALS['hum_tests_plugin_call_args'][] = $args;
			break;
		}
	}

	return array(
		'headers'  => array(),
		'body'     => '',
		'response' => array(
			'code'    => $GLOBALS['hum_tests_http_response_code'],
			'message' => '',
		),
		'cookies'  => array(),
	);
}

tests_add_filter(
	'muplugins_loaded',
	function () {
		add_filter( 'pre_http_request', 'hum_tests_watch_http', 1, 3 );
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

// What loading WordPress, WooCommerce and the plugin (init included) sent.
$GLOBALS['hum_tests_calls_while_loading'] = $GLOBALS['hum_tests_plugin_calls'];
