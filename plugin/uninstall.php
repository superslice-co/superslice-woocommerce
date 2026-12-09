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

wp_clear_scheduled_hook( 'superslice_daily' );
delete_option( 'superslice_version' );

global $wpdb;
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}superslice_limits" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseSchema.DirectQuery -- our own table
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- transients have no API to delete by prefix
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( '_transient_superslice_' ) . '%', $wpdb->esc_like( '_transient_timeout_superslice_' ) . '%' ) );

$superslice_uploads = wp_upload_dir( null, false );
$superslice_dir     = trailingslashit( $superslice_uploads['basedir'] ) . 'superslice';
if ( is_dir( $superslice_dir ) ) {
	require_once ABSPATH . 'wp-admin/includes/file.php';
	if ( WP_Filesystem() ) {
		global $wp_filesystem;
		$wp_filesystem->delete( $superslice_dir, true );
	}
}
