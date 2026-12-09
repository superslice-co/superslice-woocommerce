<?php
// Shoppers' 3D files live in uploads/superslice. Orders keep theirs; every other file goes once its quote has expired.
defined( 'ABSPATH' ) || exit;

/** File names (not paths) that order items still point at. Order items sit in one table whether orders use HPOS or posts. */
function superslice_referenced_files() {
	global $wpdb;
	$paths = $wpdb->get_col( "SELECT meta_value FROM {$wpdb->prefix}woocommerce_order_itemmeta WHERE meta_key = '_superslice_file' AND meta_value <> ''" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	return array_flip( array_map( 'basename', $paths ) );
}

/** Deletes kept files last touched over $max_age seconds ago that no order uses. Returns how many files remain. */
function superslice_delete_files( $max_age ) {
	$dir = trailingslashit( wp_upload_dir( null, false )['basedir'] ) . 'superslice';
	if ( ! is_dir( $dir ) ) {
		return 0;
	}
	$used   = superslice_referenced_files();
	$cutoff = time() - $max_age;
	$left   = 0;
	foreach ( (array) glob( $dir . '/*' ) as $path ) {
		if ( 'index.php' === basename( $path ) || ! is_file( $path ) ) {
			continue;
		}
		if ( isset( $used[ basename( $path ) ] ) || filemtime( $path ) > $cutoff ) {
			++$left;
		} else {
			wp_delete_file( $path );
		}
	}
	return $left;
}

add_action( 'superslice_daily', function () {
	superslice_delete_files( SUPERSLICE_QUOTE_TTL );
} );
