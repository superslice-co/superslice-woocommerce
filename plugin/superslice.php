<?php
/**
 * Plugin Name:          Superslice
 * Plugin URI:           https://docs.superslice.co/woocommerce
 * Description:          Instant 3D print quotes on your WooCommerce store. Shoppers upload a 3D model and see a price and print time.
 * Version:              1.0.8
 * Requires at least:    6.5
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * WC requires at least: 8.0
 * WC tested up to:      11.3
 * Author:               Superslice
 * Author URI:           https://superslice.co
 * License:              GPLv2 or later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          superslice
 * Domain Path:          /languages
 */

defined( 'ABSPATH' ) || exit;

define( 'SUPERSLICE_DIR', plugin_dir_path( __FILE__ ) );
define( 'SUPERSLICE_URL', plugin_dir_url( __FILE__ ) );
define( 'SUPERSLICE_VERSION', '1.0.8' );
define( 'SUPERSLICE_DOCS_URL', 'https://docs.superslice.co/woocommerce' );
// wp-config.php can point the plugin at another Superslice, as the development shop does.
if ( ! defined( 'SUPERSLICE_API_URL' ) ) {
	define( 'SUPERSLICE_API_URL', 'https://api.superslice.co' );
}
if ( ! defined( 'SUPERSLICE_CONSOLE_URL' ) ) {
	define( 'SUPERSLICE_CONSOLE_URL', 'https://app.superslice.co' );
}

add_action( 'before_woocommerce_init', function () {
	if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
	}
} );

register_activation_hook( __FILE__, 'superslice_install' );
register_deactivation_hook( __FILE__, function ( $network_wide ) {
	require_once SUPERSLICE_DIR . 'includes/cleanup.php';
	superslice_on_sites( function () {
		wp_clear_scheduled_hook( 'superslice_daily' );
		superslice_hide_print_product();
	}, $network_wide );
} );

add_action( 'plugins_loaded', 'superslice_boot' );

/** Creates the rate-limit table and the daily job; runs on activation, whenever the plugin's version changes, and when the job is missing. */
function superslice_install() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta( "CREATE TABLE {$wpdb->prefix}superslice_limits (
  bucket varchar(40) NOT NULL,
  hour int(10) unsigned NOT NULL,
  n int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (bucket,hour)
) {$wpdb->get_charset_collate()};" );
	if ( ! wp_next_scheduled( 'superslice_daily' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'superslice_daily' );
	}
	// 1.0.8 made the "3D print" product without the tag that tells the cart it sells only quoted prices.
	$print = (int) get_option( 'superslice_print_product' );
	if ( $print && 'product' === get_post_type( $print ) && 'yes' !== get_post_meta( $print, '_superslice_print', true ) ) {
		update_post_meta( $print, '_superslice_print', 'yes' );
	}
	update_option( 'superslice_version', SUPERSLICE_VERSION, true );
}

function superslice_boot() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action( 'admin_notices', 'superslice_missing_woocommerce_notice' );
		return;
	}
	// A network deactivation clears the daily job on every site, but activating again runs the install on one site only.
	add_action( 'init', function () {
		if ( get_option( 'superslice_version' ) !== SUPERSLICE_VERSION || ! wp_next_scheduled( 'superslice_daily' ) ) {
			superslice_install();
		}
	} );
	foreach ( array( 'api', 'catalogue', 'data', 'pricing', 'quote', 'connect', 'cleanup', 'storefront', 'admin', 'actions', 'wizard', 'pages', 'pages-settings' ) as $file ) {
		require_once SUPERSLICE_DIR . 'includes/' . $file . '.php';
	}
}

function superslice_missing_woocommerce_notice() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	echo '<div class="notice notice-warning"><p>' . esc_html__( 'Superslice needs WooCommerce. Install and activate WooCommerce, then Superslice will start working.', 'superslice' ) . '</p></div>';
}
