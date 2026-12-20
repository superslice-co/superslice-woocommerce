<?php
// Shoppers' 3D files live in uploads/superslice. Orders keep theirs; every other file goes once its quote has expired.
// Also what deactivation and uninstall share, since they run without the rest of the plugin.
defined( 'ABSPATH' ) || exit;

/** Runs $run on this site, or on every site of the network when $network is true. */
function superslice_on_sites( callable $run, $network ) {
	if ( ! is_multisite() || ! $network ) {
		$run();
		return;
	}
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $site ) {
		switch_to_blog( $site );
		$run();
		restore_current_blog();
	}
}

/** Takes the "3D print" product off the shop while the plugin is off; superslice_print_product_id publishes it again. */
function superslice_hide_print_product() {
	$id = (int) get_option( 'superslice_print_product' );
	if ( $id && 'product' === get_post_type( $id ) && 'publish' === get_post_status( $id ) ) {
		wp_update_post( array( 'ID' => $id, 'post_status' => 'private' ) );
	}
}

/** Where shoppers' files are kept, or false when WordPress can't say. Uninstall loads this file without the plugin. */
function superslice_files_dir() {
	$uploads = wp_upload_dir( null, false );
	return $uploads['error'] ? false : trailingslashit( $uploads['basedir'] ) . 'superslice';
}

/**
 * File names that order items still point at (before 1.0.8, full paths), as keys. Null when the query failed, such as
 * when WooCommerce's tables are gone, since an empty list would let every order's file be deleted. Order items sit in
 * one table whether orders use HPOS or posts.
 */
function superslice_referenced_files() {
	global $wpdb;
	$paths = $wpdb->get_col( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->prefix}woocommerce_order_itemmeta WHERE meta_key = %s AND meta_value <> ''", '_superslice_file' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- order item meta of every order, which WooCommerce has no query for
	return '' === $wpdb->last_error ? array_flip( array_map( 'basename', $paths ) ) : null;
}

/** Deletes kept files last touched over $max_age seconds ago that no order uses, or none when that can't be told. Returns how many files remain. */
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
		// A 3MF rebuild killed outright, by PHP's hard timeout or the server ending the request, leaves its temp files, named
		// superslice* and never like a kept file. They go after an hour, since no rebuild runs that long.
		$temp = 0 === strpos( basename( $path ), 'superslice' ) && ! preg_match( '/^[a-z0-9]{20}-/', basename( $path ) );
		if ( null === $used || isset( $used[ basename( $path ) ] ) || filemtime( $path ) > ( $temp ? max( $cutoff, time() - HOUR_IN_SECONDS ) : $cutoff ) ) {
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
