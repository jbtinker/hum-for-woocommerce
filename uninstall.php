<?php
/**
 * Deleting the plugin removes everything it saved.
 *
 * @package HumForWooCommerce
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/src/class-options.php';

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

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids' ) ) as $hum_for_woocommerce_site_id ) {
		switch_to_blog( $hum_for_woocommerce_site_id );
		hum_for_woocommerce_delete_options();
		restore_current_blog();
	}
} else {
	hum_for_woocommerce_delete_options();
}
