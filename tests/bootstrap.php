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
// the fake answer gives (a test may change it). A test can also queue answers
// in hum_tests_http_answers: each { code, body } answers one call, in order;
// 'error' instead gives a failed request (no answer).
$GLOBALS['hum_tests_plugin_call_args']   = array();
$GLOBALS['hum_tests_http_response_code'] = 200;
$GLOBALS['hum_tests_http_answers']       = array();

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

	$answer = array_shift( $GLOBALS['hum_tests_http_answers'] );
	if ( isset( $answer['error'] ) ) {
		return new WP_Error( 'http_request_failed', $answer['error'] );
	}

	return array(
		'headers'  => array(),
		'body'     => isset( $answer['body'] ) ? $answer['body'] : '',
		'response' => array(
			'code'    => isset( $answer['code'] ) ? $answer['code'] : $GLOBALS['hum_tests_http_response_code'],
			'message' => '',
		),
		'cookies'  => array(),
	);
}

/**
 * Hum's answer in its usual shape, for hum_tests_http_answers.
 *
 * @param int   $code    HTTP status.
 * @param bool  $success Whether it worked.
 * @param array $data    The data.
 * @return array
 */
function hum_tests_hum_answer( $code, $success, $data ) {
	return array(
		'code' => $code,
		'body' => wp_json_encode(
			array(
				'success' => $success,
				'message' => $success ? 'Done.' : 'Refused.',
				'data'    => $data,
			)
		),
	);
}

/**
 * A shared contract example from tests/fixtures/contract/ (copied from Hum-Node).
 *
 * @param string $name Such as "ping".
 * @return array
 */
function hum_tests_example( $name ) {
	return json_decode( file_get_contents( __DIR__ . '/fixtures/contract/' . $name . '.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
}

/**
 * Saves a made-up connection for this shop, as connecting would.
 *
 * @param string $key    The key.
 * @param string $secret The secret (made up).
 * @return void
 */
function hum_tests_connect( $key = 'made-up-key', $secret = 'made-up-secret' ) {
	HumForWooCommerce\Connection::save(
		array(
			'key'          => $key,
			'organisation' => 'Sample Wholesale Co',
			'connected_at' => '2026-12-22T04:26:40Z',
			'verified'     => true,
			'site_url'     => HumForWooCommerce\Connection::site_url(),
			'rest_url'     => HumForWooCommerce\Connection::rest_url(),
		),
		$secret
	);
}

tests_add_filter(
	'muplugins_loaded',
	function () {
		add_filter( 'pre_http_request', 'hum_tests_watch_http', 1, 3 );
		require_once WP_PLUGIN_DIR . '/woocommerce/woocommerce.php';
		require_once hum_tests_plugin_file();
		// Loaded with the others, as on a test shop, so its hooks are in place
		// before WordPress's tests save the hooks (once, at the first test).
		require_once dirname( __DIR__ ) . '/tools/hum-test-payment/hum-test-payment.php';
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
