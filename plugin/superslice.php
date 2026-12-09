<?php
/**
 * Plugin Name:       Superslice
 * Description:       Instant 3D print quotes on your WooCommerce store. Shoppers upload a 3D model and see a price and print time.
 * Version:           0.1.0
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            Superslice
 * Author URI:        https://superslice.co
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       superslice
 */

defined( 'ABSPATH' ) || exit;

define( 'SUPERSLICE_DIR', plugin_dir_path( __FILE__ ) );
define( 'SUPERSLICE_URL', plugin_dir_url( __FILE__ ) );
define( 'SUPERSLICE_VERSION', '0.1.0' );
define( 'SUPERSLICE_CONSOLE_URL', 'https://app.superslice.co' );
define( 'SUPERSLICE_DOCS_URL', 'https://docs.superslice.co/woocommerce' );

add_action( 'plugins_loaded', 'superslice_boot' );

function superslice_boot() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action( 'admin_notices', 'superslice_missing_woocommerce_notice' );
		return;
	}
	require_once SUPERSLICE_DIR . 'includes/mock-catalogue.php';
	require_once SUPERSLICE_DIR . 'includes/data.php';
	require_once SUPERSLICE_DIR . 'includes/storefront.php';
	require_once SUPERSLICE_DIR . 'includes/admin.php';
	require_once SUPERSLICE_DIR . 'includes/actions.php';
	require_once SUPERSLICE_DIR . 'includes/wizard.php';
	require_once SUPERSLICE_DIR . 'includes/pages.php';
	require_once SUPERSLICE_DIR . 'includes/pages-settings.php';
}

function superslice_missing_woocommerce_notice() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	echo '<div class="notice notice-warning"><p>' . esc_html( 'Superslice needs WooCommerce. Install and activate WooCommerce, then Superslice will start working.' ) . '</p></div>';
}
