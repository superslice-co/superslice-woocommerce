<?php
/**
 * Plugin Name:          Superslice
 * Plugin URI:           https://superslice.co
 * Description:          Instant 3D print quotes on your WooCommerce store. Shoppers upload a 3D model and see a price and print time.
 * Version:              0.1.0
 * Requires at least:    6.4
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
define( 'SUPERSLICE_VERSION', '0.1.0' );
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

add_action( 'init', function () {
	load_plugin_textdomain( 'superslice', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
} );

add_action( 'plugins_loaded', 'superslice_boot' );

function superslice_boot() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action( 'admin_notices', 'superslice_missing_woocommerce_notice' );
		return;
	}
	foreach ( array( 'api', 'catalogue', 'data', 'pricing', 'quote', 'connect', 'storefront', 'admin', 'actions', 'wizard', 'pages', 'pages-settings' ) as $file ) {
		require_once SUPERSLICE_DIR . 'includes/' . $file . '.php';
	}
}

function superslice_missing_woocommerce_notice() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	echo '<div class="notice notice-warning"><p>' . esc_html__( 'Superslice needs WooCommerce. Install and activate WooCommerce, then Superslice will start working.', 'superslice' ) . '</p></div>';
}
