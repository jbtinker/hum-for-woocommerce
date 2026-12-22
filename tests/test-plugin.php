<?php
/**
 * Activation, the Hum page, compatibility and uninstall.
 *
 * @package HumForWooCommerce
 */

use Automattic\WooCommerce\Utilities\FeaturesUtil;
use HumForWooCommerce\Admin_Page;
use HumForWooCommerce\Options;
use HumForWooCommerce\Plugin;

/**
 * The plugin's life cycle.
 */
class Test_Plugin extends WP_UnitTestCase {

	public function test_activation_saves_the_version() {
		delete_option( Options::VERSION );
		Plugin::activate();
		$this->assertSame( HUM_FOR_WOOCOMMERCE_VERSION, get_option( Options::VERSION ) );
	}

	public function test_deactivation_clears_the_plugins_background_work() {
		as_schedule_single_action( time() + HOUR_IN_SECONDS, 'hum_for_woocommerce_test_job', array(), 'hum-for-woocommerce' );
		as_schedule_single_action( time() + HOUR_IN_SECONDS, 'someone_elses_job', array(), 'other-plugin' );
		$this->assertTrue( as_has_scheduled_action( 'hum_for_woocommerce_test_job', null, 'hum-for-woocommerce' ) );

		Plugin::deactivate();

		$this->assertFalse( as_has_scheduled_action( 'hum_for_woocommerce_test_job', null, 'hum-for-woocommerce' ) );
		$this->assertTrue( as_has_scheduled_action( 'someone_elses_job', null, 'other-plugin' ), 'Other plugins\' work is left alone.' );
	}

	public function test_the_hum_page_is_under_woocommerce() {
		global $submenu;

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		Admin_Page::add_menu();

		$slugs = wp_list_pluck( $submenu['woocommerce'] ?? array(), 2 );
		$this->assertContains( Admin_Page::SLUG, $slugs );
	}

	public function test_the_hum_page_says_it_is_not_connected() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		ob_start();
		Admin_Page::render();
		$output = ob_get_clean();

		$this->assertStringContainsString( 'connected to Hum yet', $output );
	}

	public function test_compatible_with_new_order_storage_and_block_checkout() {
		$basename = plugin_basename( HUM_FOR_WOOCOMMERCE_FILE );

		foreach ( array( 'custom_order_tables', 'cart_checkout_blocks' ) as $feature ) {
			$plugins = FeaturesUtil::get_compatible_plugins_for_feature( $feature );
			$this->assertContains( $basename, $plugins['compatible'], $feature );
		}
	}

	public function test_hum_url_defaults_to_the_live_app() {
		$this->assertSame( 'https://app.simplyhum.com', Options::hum_url() );
		$this->assertSame( 'https://app.simplyhum.com', Options::resolve_hum_url( null, 'production' ) );
	}

	public function test_hum_url_from_wp_config_must_be_https() {
		$this->assertSame( 'https://stage.example.test', Options::resolve_hum_url( 'https://stage.example.test/', 'production' ) );
		$this->assertSame( '', Options::resolve_hum_url( 'http://stage.example.test', 'production' ) );
		$this->assertSame( '', Options::resolve_hum_url( 'http://stage.example.test', 'staging' ) );
		$this->assertSame( '', Options::resolve_hum_url( 'not a url', 'production' ) );
	}

	public function test_hum_url_may_be_http_on_a_local_shop() {
		$this->assertSame( 'http://localhost:3000', Options::resolve_hum_url( 'http://localhost:3000', 'local' ) );
	}

	public function test_uninstall_removes_every_setting() {
		foreach ( Options::all() as $option ) {
			update_option( $option, array( 'key' => 'k' ) );
		}

		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', 'hum-for-woocommerce/hum-for-woocommerce.php' );
		}
		include dirname( HUM_FOR_WOOCOMMERCE_FILE ) . '/uninstall.php';

		foreach ( Options::all() as $option ) {
			$this->assertFalse( get_option( $option ), $option );
		}
	}
}
