<?php
// Removes what Superslice stored in this shop. The "3D print" product stays, because past orders link to it.
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$superslice_connection = get_option( 'superslice_connection' );
if ( is_array( $superslice_connection ) && ! empty( $superslice_connection['api_key'] ) ) {
	// Release the key so the shop no longer shows as connected in the Superslice console.
	wp_remote_request( ( defined( 'SUPERSLICE_API_URL' ) ? SUPERSLICE_API_URL : 'https://api.superslice.co' ) . '/woocommerce/site', array(
		'method'  => 'DELETE',
		'timeout' => 5,
		'headers' => array( 'Authorization' => 'Bearer ' . $superslice_connection['api_key'] ),
	) );
}

foreach ( array( 'superslice_connection', 'superslice_setup', 'superslice_problem', 'superslice_print_product' ) as $superslice_option ) {
	delete_option( $superslice_option );
}
delete_post_meta_by_key( '_superslice_quote' );

wp_clear_scheduled_hook( 'superslice_daily' );
delete_option( 'superslice_version' );

global $wpdb;
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}superslice_limits" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- drops our own table
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- transients have no API to delete by prefix
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( '_transient_superslice_' ) . '%', $wpdb->esc_like( '_transient_timeout_superslice_' ) . '%' ) );

// Files that orders still reference stay, so shops can print them after the plugin is gone.
require_once __DIR__ . '/includes/cleanup.php';
$superslice_dir = superslice_files_dir();
if ( $superslice_dir && is_dir( $superslice_dir ) && ! superslice_delete_files( 0 ) ) {
	foreach ( array( 'index.html', 'index.php', '.htaccess' ) as $superslice_guard ) {
		wp_delete_file( $superslice_dir . '/' . $superslice_guard );
	}
	if ( 2 === count( (array) scandir( $superslice_dir ) ) ) {
		rmdir( $superslice_dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- removes our own folder once it's empty
	}
}
