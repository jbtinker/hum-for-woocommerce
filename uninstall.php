<?php
/**
 * Deleting the plugin removes everything it saved.
 *
 * @package HumForWooCommerce
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/src/class-options.php';

if ( ! function_exists( 'hum_for_woocommerce_delete_options' ) ) {
	/**
	 * Deletes the plugin's options on the current site.
	 *
	 * @return void
	 */
	function hum_for_woocommerce_delete_options() {
		foreach ( HumForWooCommerce\Options::all() as $hum_for_woocommerce_option ) {
			delete_option( $hum_for_woocommerce_option );
		}
	}
}

if ( is_multisite() ) {
	// number 0 means every site (the default stops at 100).
	$hum_for_woocommerce_sites = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $hum_for_woocommerce_sites as $hum_for_woocommerce_site_id ) {
		switch_to_blog( $hum_for_woocommerce_site_id );
		hum_for_woocommerce_delete_options();
		restore_current_blog();
	}
} else {
	hum_for_woocommerce_delete_options();
}
