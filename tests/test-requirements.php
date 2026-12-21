<?php
/**
 * Lowest versions, and the one notice below them.
 *
 * @package HumForWooCommerce
 */

use HumForWooCommerce\Admin_Page;
use HumForWooCommerce\Plugin;
use HumForWooCommerce\Requirements;

/**
 * Requirements and boot.
 */
class Test_Requirements extends WP_UnitTestCase {

	public function tear_down() {
		remove_all_actions( 'admin_notices' );
		Plugin::boot();
		parent::tear_down();
	}

	public function test_new_enough_versions_have_no_problems() {
		$this->assertSame( array(), Requirements::problems( '7.4.0', '7.0', '11.0.0' ) );
		$this->assertSame( array(), Requirements::problems( '8.5.1', '7.2', '11.4.1' ) );
	}

	public function test_a_release_candidate_of_a_new_enough_version_counts() {
		$this->assertSame( array(), Requirements::problems( '8.4.0', '7.3-RC1', '11.5.0-rc.1' ) );
	}

	public function test_missing_woocommerce_is_a_problem() {
		$problems = Requirements::problems( '8.4.0', '7.2', null );
		$this->assertCount( 1, $problems );
		$this->assertStringContainsString( 'WooCommerce', $problems[0] );
	}

	public function test_old_versions_are_each_a_problem() {
		$problems = Requirements::problems( '7.3.33', '6.9', '10.9.0' );
		$this->assertCount( 3, $problems );
		$this->assertStringContainsString( 'PHP 7.4', $problems[0] );
		$this->assertStringContainsString( 'WordPress 7.0', $problems[1] );
		$this->assertStringContainsString( 'WooCommerce 11.0', $problems[2] );
	}

	public function test_it_runs_on_this_site() {
		Plugin::boot();
		$this->assertTrue( Plugin::is_running() );
	}

	public function test_below_the_minimum_it_shows_one_notice_and_does_nothing_else() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		remove_all_actions( 'admin_menu' );
		remove_all_actions( 'admin_notices' );

		Plugin::start( Requirements::problems( PHP_VERSION, get_bloginfo( 'version' ), '10.9.0' ) );

		$this->assertFalse( Plugin::is_running() );
		$this->assertFalse( has_action( 'admin_menu', array( Admin_Page::class, 'add_menu' ) ) );

		ob_start();
		do_action( 'admin_notices' );
		$output = ob_get_clean();

		$this->assertSame( 1, substr_count( $output, 'class="notice' ) );
		$this->assertStringContainsString( 'WooCommerce 11.0 or later', $output );
	}

	public function test_without_woocommerce_the_notice_says_so() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		remove_all_actions( 'admin_notices' );

		Plugin::start( Requirements::problems( PHP_VERSION, get_bloginfo( 'version' ), null ) );

		ob_start();
		do_action( 'admin_notices' );
		$output = ob_get_clean();

		$this->assertStringContainsString( 'isn&#039;t active', $output );
	}
}
