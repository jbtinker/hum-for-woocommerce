<?php
/**
 * Starts the plugin, or shows one notice when this site can't run it.
 *
 * Kept to old PHP syntax, because it runs before we know the PHP is new enough.
 *
 * @package HumForWooCommerce
 */

namespace HumForWooCommerce;

defined( 'ABSPATH' ) || exit;

/**
 * The plugin's entry points: boot, activation, deactivation.
 */
class Plugin {

	/**
	 * What stopped the plugin starting, if anything (from Requirements::problems()).
	 *
	 * @var array[]
	 */
	private static $problems = array();

	/**
	 * Whether the plugin is running (its requirements are met).
	 *
	 * @var bool
	 */
	private static $running = false;

	/**
	 * Runs on plugins_loaded, once every plugin (WooCommerce too) is loaded.
	 *
	 * @return void
	 */
	public static function boot() {
		$wordpress   = get_bloginfo( 'version' );
		$woocommerce = defined( 'WC_VERSION' ) ? WC_VERSION : null;

		self::start( Requirements::problems( PHP_VERSION, $wordpress, $woocommerce ) );
	}

	/**
	 * Starts the plugin, or only adds the notice when something is missing.
	 *
	 * @param array[] $problems From Requirements::problems().
	 * @return void
	 */
	public static function start( $problems ) {
		self::$problems = $problems;
		self::$running  = false;

		if ( ! empty( $problems ) ) {
			add_action( 'admin_notices', array( __CLASS__, 'requirements_notice' ) );
			return;
		}

		require_once __DIR__ . '/class-secret-box.php';
		require_once __DIR__ . '/class-signature.php';
		require_once __DIR__ . '/class-connection.php';
		require_once __DIR__ . '/class-hum-client.php';
		require_once __DIR__ . '/class-rest-api.php';
		require_once __DIR__ . '/class-admin-page.php';

		Admin_Page::register();
		Rest_Api::register();
		self::$running = true;
	}

	/**
	 * Whether the plugin started.
	 *
	 * @return bool
	 */
	public static function is_running() {
		return self::$running;
	}

	/**
	 * One notice saying why the plugin isn't running.
	 *
	 * @return void
	 */
	public static function requirements_notice() {
		if ( empty( self::$problems ) || ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		echo '<div class="notice notice-error"><p><strong>';
		echo esc_html__( 'Hum for WooCommerce isn\'t running.', 'hum-for-woocommerce' );
		echo '</strong> ';
		echo esc_html( implode( ' ', array_map( array( Requirements::class, 'message' ), self::$problems ) ) );
		echo '</p></div>';
	}

	/**
	 * Tells WooCommerce the plugin works with new order storage (HPOS) and the
	 * block checkout. The plugin only reads and writes orders through
	 * WooCommerce's order functions, never the posts tables.
	 *
	 * @return void
	 */
	public static function declare_compatibility() {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', HUM_FOR_WOOCOMMERCE_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', HUM_FOR_WOOCOMMERCE_FILE, true );
		}
	}

	/**
	 * Activation. Sends nothing anywhere: the shop isn't connected yet.
	 *
	 * @return void
	 */
	public static function activate() {
		update_option( Options::VERSION, HUM_FOR_WOOCOMMERCE_VERSION, false );
	}

	/**
	 * Deactivation. Stops any background work the plugin queued.
	 * Settings stay until the plugin is deleted (uninstall.php).
	 *
	 * @return void
	 */
	public static function deactivate() {
		self::stop_background_work();
	}

	/**
	 * Stops every background job the plugin queued (Action Scheduler, group
	 * hum-for-woocommerce). Used by deactivation and by disconnecting.
	 *
	 * @return void
	 */
	public static function stop_background_work() {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( '', array(), 'hum-for-woocommerce' );
		}
	}
}
