<?php
// Shoppers' 3D files live in uploads/superslice. Orders keep theirs; every other file goes once its quote has expired.
defined( 'ABSPATH' ) || exit;

/** Where shoppers' files are kept, or false when WordPress can't say. Uninstall loads this file without the plugin. */
function superslice_files_dir() {
	$uploads = wp_upload_dir( null, false );
	return $uploads['error'] ? false : trailingslashit( $uploads['basedir'] ) . 'superslice';
}

/** File names that order items still point at (before 1.0.8, full paths). Order items sit in one table whether orders use HPOS or posts. */
function superslice_referenced_files() {
	global $wpdb;
	$paths = $wpdb->get_col( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->prefix}woocommerce_order_itemmeta WHERE meta_key = %s AND meta_value <> ''", '_superslice_file' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- order item meta of every order, which WooCommerce has no query for
	return array_flip( array_map( 'basename', $paths ) );
}

/** Deletes kept files last touched over $max_age seconds ago that no order uses. Returns how many files remain. */
function superslice_delete_files( $max_age ) {
	$dir = superslice_files_dir();
	if ( ! $dir || ! is_dir( $dir ) ) {
		return 0;
	}
	$used   = superslice_referenced_files();
	$cutoff = time() - $max_age;
	$left   = 0;
	foreach ( (array) glob( $dir . '/*' ) as $path ) {
		if ( 'index.html' === basename( $path ) || ! is_file( $path ) ) {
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

// A day past the quote's life, since a file is kept a little before its quote is priced.
add_action( 'superslice_daily', function () {
	superslice_delete_files( SUPERSLICE_QUOTE_TTL + DAY_IN_SECONDS );
} );
