<?php
// Removes what Superslice stored in this shop, on every site of a network. The "3D print" product stays, private,
// because past orders link to it; its _superslice_print tag lets a later install find it again.
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/includes/cleanup.php';

superslice_on_sites( function () {
	global $wpdb;
	$connection = get_option( 'superslice_connection' );
	if ( is_array( $connection ) && ! empty( $connection['api_key'] ) ) {
		// Release the key so the shop no longer shows as connected in the Superslice console.
		wp_remote_request( untrailingslashit( defined( 'SUPERSLICE_API_URL' ) ? SUPERSLICE_API_URL : 'https://api.superslice.co' ) . '/woocommerce/site', array(
			'method'  => 'DELETE',
			'timeout' => 3,
			'headers' => array(
				'Authorization' => 'Bearer ' . $connection['api_key'],
				'User-Agent'    => 'Superslice-WooCommerce/' . get_option( 'superslice_version' ),
			),
		) );
	}

	superslice_hide_print_product();
	foreach ( array( 'superslice_connection', 'superslice_setup', 'superslice_problem', 'superslice_print_product' ) as $option ) {
		delete_option( $option );
	}
	delete_post_meta_by_key( '_superslice_quote' );

	wp_clear_scheduled_hook( 'superslice_daily' );
	delete_option( 'superslice_version' );

	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}superslice_limits" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- drops our own table
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- transients have no API to delete by prefix
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( '_transient_superslice_' ) . '%', $wpdb->esc_like( '_transient_timeout_superslice_' ) . '%' ) );

	// Files that orders still reference stay, so shops can print them after the plugin is gone.
	$dir = superslice_files_dir();
	if ( $dir && is_dir( $dir ) && ! superslice_delete_files( 0 ) ) {
		foreach ( array( 'index.html', '.htaccess' ) as $guard ) {
			wp_delete_file( $dir . '/' . $guard );
		}
		if ( 2 === count( (array) scandir( $dir ) ) ) {
			rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- removes our own folder once it's empty
		}
	}
}, true );
