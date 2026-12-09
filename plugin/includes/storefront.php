<?php
// The shopper side: the quote box, its quoting endpoint, the quoted price in the cart and the order's 3D file for the shop.
defined( 'ABSPATH' ) || exit;

const SUPERSLICE_EXTENSIONS = array( 'stl', '3mf', 'obj', 'step', 'stp' );
const SUPERSLICE_MAX_BYTES  = 50 * MB_IN_BYTES;
const SUPERSLICE_QUOTE_TTL  = WEEK_IN_SECONDS;

/* ---------- What the box offers ---------- */

// Null while the shop can't price yet. Mirrors the choices the copartner switched on in setup.
function superslice_offer() {
	$setup   = superslice_setup();
	$pricing = superslice_pricing();
	if ( ! superslice_connection() || ! $pricing['lines'] || ! $setup['materials'] ) {
		return null;
	}
	$cat    = superslice_catalogue();
	$choice = $setup['choices'];
	$print  = $setup['print_settings'];
	$models = superslice_printer_models( $setup['printers'] );
	$sizes  = array_values( array_unique( array_merge( array(), ...wp_list_pluck( $models, 'nozzles' ) ) ) );
	$offer  = array( 'materials' => array(), 'fileSettings' => $setup['file_settings'], 'supports' => 'shopper' === $choice['supports'] );
	foreach ( superslice_material_labels( $setup ) as $label ) {
		$info                = isset( $setup['material_info'][ $label ] ) ? $setup['material_info'][ $label ] : array();
		$offer['materials'][] = array(
			'label'   => $label,
			'name'    => ! empty( $info['name'] ) ? $info['name'] : $label,
			'colours' => array_values( isset( $info['colours'] ) ? (array) $info['colours'] : array() ),
		);
	}
	$offer['printers']  = $choice['printer'] && count( $models ) > 1 ? wp_list_pluck( $models, 'label' ) : array();
	$offer['nozzles']   = $choice['nozzle'] && count( $sizes ) > 1 ? $sizes : array();
	$offer['qualities'] = $choice['quality'] ? array_values( $print['qualities'] ? $print['qualities'] : $cat['qualities'] ) : array();
	$offer['infills']   = $choice['infill'] ? array_values( $print['infills'] ? $print['infills'] : $cat['infills'] ) : array();
	// Shoppers start on the copartner's own quality and infill, else the everyday ones, never on the first in the list.
	$offer['quality'] = superslice_first_in( $offer['qualities'], array( $print['quality'], '0.20mm Standard' ) );
	$offer['infill']  = superslice_first_in( $offer['infills'], array( $print['infill'], '15' ) );
	return $offer;
}

function superslice_first_in( array $list, array $wanted ) {
	foreach ( $wanted as $w ) {
		if ( '' !== $w && in_array( $w, $list, true ) ) {
			return $w;
		}
	}
	return $list ? $list[0] : '';
}

/* ---------- Rendering: one function for the shortcode, the block and the product page ---------- */

function superslice_render_quote_box( $heading = true, $product_id = 0 ) {
	wp_enqueue_style( 'superslice-quote-box', SUPERSLICE_URL . 'assets/quote-box.css', array(), SUPERSLICE_VERSION );
	wp_enqueue_script( 'superslice-quote-box', SUPERSLICE_URL . 'assets/quote-box.js', array(), SUPERSLICE_VERSION, true );
	$offer = superslice_offer();
	$head  = $heading ? '<h2 class="superslice-qb-heading">Get an instant 3D printing quote</h2><p class="superslice-qb-text">Upload your 3D file to see the price and print time.</p>' : '';
	if ( ! $offer ) {
		$msg = current_user_can( SUPERSLICE_CAP )
			? 'Only you can see this. Finish setup in Superslice and this box starts giving prices.'
			: "Instant quotes aren't available right now. Please contact us for a price.";
		return '<div class="superslice-qb">' . $head . '<p class="superslice-qb-notice">' . esc_html( $msg ) . '</p></div>';
	}
	$config = array(
		'rest'   => esc_url_raw( rest_url( 'superslice/v1/quote' ) ),
		'nonce'  => wp_create_nonce( 'wp_rest' ),
		'offer'  => $offer,
		'max_mb' => SUPERSLICE_MAX_BYTES / MB_IN_BYTES,
		'types'  => SUPERSLICE_EXTENSIONS,
		'product' => (int) $product_id,
	);
	return '<div class="superslice-qb" data-superslice-quote-box data-config="' . esc_attr( wp_json_encode( $config ) ) . '">' . $head
		. '<div data-qb-body><p class="superslice-qb-muted">Loading…</p></div><noscript><p class="superslice-qb-notice">Turn on JavaScript to get a price.</p></noscript></div>';
}

add_shortcode( 'superslice_quote_box', function () {
	return superslice_render_quote_box();
} );

add_action( 'init', function () {
	register_block_type( SUPERSLICE_DIR . 'blocks/quote-box', array(
		'render_callback' => function () {
			return superslice_render_quote_box();
		},
	) );
} );

/* ---------- Product pages ---------- */

add_action( 'woocommerce_product_options_general_product_data', function () {
	woocommerce_wp_checkbox( array(
		'id'          => '_superslice_quote',
		'label'       => 'Quote with Superslice',
		'description' => 'Shoppers upload a 3D file and get a price, instead of a fixed price and Add to cart button.',
	) );
} );

add_action( 'woocommerce_process_product_meta', function ( $post_id ) {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verifies its product nonce before this hook
	update_post_meta( $post_id, '_superslice_quote', isset( $_POST['_superslice_quote'] ) ? 'yes' : 'no' );
} );

function superslice_is_quote_product( $id ) {
	return 'yes' === get_post_meta( $id, '_superslice_quote', true );
}

add_action( 'wp', function () {
	// Block themes get the box from the render_block filter below; WooCommerce would also run this hook there and show it twice.
	if ( wp_is_block_theme() || ! is_singular( 'product' ) || ! superslice_is_quote_product( get_the_ID() ) ) {
		return;
	}
	remove_action( 'woocommerce_single_product_summary', 'woocommerce_template_single_price', 10 );
	remove_action( 'woocommerce_single_product_summary', 'woocommerce_template_single_add_to_cart', 30 );
	// Storefront's sticky bar would offer the product at its placeholder price without a quote.
	remove_action( 'storefront_after_footer', 'storefront_sticky_single_add_to_cart', 999 );
	add_action( 'woocommerce_single_product_summary', function () {
		echo superslice_render_quote_box( false, get_the_ID() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts
	}, 25 );
} );

// In shop listings a quote product has no price of its own, so it says how it's priced and links to its quote box.
add_filter( 'woocommerce_get_price_html', function ( $html, $product ) {
	return superslice_is_quote_product( $product->get_id() ) ? esc_html( 'Priced from your 3D file' ) : $html;
}, 10, 2 );
add_filter( 'woocommerce_loop_add_to_cart_link', function ( $html, $product ) {
	if ( ! superslice_is_quote_product( $product->get_id() ) ) {
		return $html;
	}
	return sprintf( '<a href="%s" class="button wp-element-button">%s</a>', esc_url( $product->get_permalink() ), esc_html( 'Get a quote' ) );
}, 10, 2 );

// Block themes: the product's own blocks, matched by the product they render, not by the page they sit on.
add_filter( 'render_block', function ( $html, $block, $instance ) {
	$name = $block['blockName'];
	if ( ! in_array( $name, array( 'woocommerce/add-to-cart-form', 'woocommerce/add-to-cart-with-options', 'woocommerce/product-price', 'woocommerce/product-button' ), true ) ) {
		return $html;
	}
	$id = isset( $instance->context['postId'] ) ? (int) $instance->context['postId'] : (int) get_the_ID();
	if ( ! $id || ! superslice_is_quote_product( $id ) ) {
		return $html;
	}
	$own_page = is_singular( 'product' ) && get_queried_object_id() === $id;
	if ( 'woocommerce/product-price' === $name ) {
		return $own_page ? '' : $html;
	}
	if ( 'woocommerce/product-button' === $name ) {
		return sprintf( '<div class="wp-block-button wc-block-components-product-button"><a href="%s" class="wp-block-button__link wp-element-button">%s</a></div>', esc_url( get_permalink( $id ) ), esc_html( 'Get a quote' ) );
	}
	return superslice_render_quote_box( false, $id );
}, 10, 3 );

/* ---------- Where the box is placed, for the admin ---------- */

function superslice_quote_products() {
	return get_posts( array( 'post_type' => 'product', 'post_status' => array( 'publish', 'draft', 'private' ), 'numberposts' => 50, 'fields' => 'ids', 'meta_key' => '_superslice_quote', 'meta_value' => 'yes' ) );
}

// Other published pages and posts with the block or the shortcode on them.
function superslice_block_pages( array $setup ) {
	global $wpdb;
	$ids = $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ('page','post') AND (post_content LIKE '%wp:superslice/quote-box%' OR post_content LIKE '%[superslice_quote_box%') LIMIT 20" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	return array_values( array_diff( array_map( 'intval', $ids ), array( (int) $setup['quote_page_id'] ) ) );
}

function superslice_has_placement( array $setup ) {
	return superslice_quote_page_live( $setup ) || superslice_quote_products() || superslice_block_pages( $setup );
}

/* ---------- Quoting: this endpoint is replaced by the Superslice API ---------- */

function superslice_get_quote( $id ) {
	return $id ? get_transient( 'superslice_quote_' . sanitize_key( $id ) ) : false;
}

add_action( 'rest_api_init', function () {
	register_rest_route( 'superslice/v1', '/quote', array(
		'methods'             => 'POST',
		'callback'            => 'superslice_rest_quote',
		// Anonymous shoppers have no login, so the REST nonce plus the hourly limits stand in for one.
		'permission_callback' => function ( $request ) {
			return (bool) wp_verify_nonce( $request->get_header( 'x_wp_nonce' ), 'wp_rest' );
		},
	) );
} );

function superslice_quote_error( $message, $status = 400 ) {
	return new WP_Error( 'superslice', $message, array( 'status' => $status ) );
}

function superslice_allow_quote( $per_shop ) {
	$ip   = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	$keys = array( 'superslice_rl_' . md5( $ip ) => 10, 'superslice_rl_shop' => $per_shop );
	foreach ( $keys as $k => $max ) {
		if ( (int) get_transient( $k ) >= $max ) {
			return false;
		}
	}
	foreach ( $keys as $k => $max ) {
		set_transient( $k, (int) get_transient( $k ) + 1, HOUR_IN_SECONDS );
	}
	return true;
}

function superslice_upload_dir() {
	$dir = trailingslashit( wp_upload_dir()['basedir'] ) . 'superslice';
	if ( ! is_dir( $dir ) ) {
		wp_mkdir_p( $dir );
		file_put_contents( $dir . '/index.php', "<?php\n// Silence.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		file_put_contents( $dir . '/.htaccess', "Require all denied\nDeny from all\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}
	return $dir;
}

// A believable stand-in: grams and time grow with the file's size, then move with the picks.
function superslice_mock_estimate( $bytes, array $pick ) {
	$offer  = superslice_offer();
	$grams  = 14 + sqrt( $bytes / 1024 ) * 2.6;
	$qi     = array_search( $pick['quality'], $offer['qualities'], true );
	$time_q = false === $qi || count( $offer['qualities'] ) < 2 ? 1 : 1.5 - 0.7 * $qi / ( count( $offer['qualities'] ) - 1 );
	$infill = $pick['infill'] ? (float) $pick['infill'] : 20;
	$grams *= 0.8 + $infill / 100 * 0.9;
	if ( $pick['supports'] ) {
		$grams *= 1.08;
	}
	$density = preg_match( '/ABS/i', $pick['material'] ) ? 0.85 : ( preg_match( '/PETG|TPU/i', $pick['material'] ) ? 1.05 : 1 );
	$grams   = round( $grams * $density, 1 );
	$nozzle  = $pick['nozzle'] ? (float) $pick['nozzle'] : 0.4;
	$hours   = max( 0.3, $grams * 0.07 * $time_q * ( 0.4 / $nozzle ) * ( $pick['supports'] ? 1.1 : 1 ) );
	return array( 'grams' => $grams, 'time' => (int) ( $hours * 3600 ) );
}

function superslice_rest_quote( WP_REST_Request $request ) {
	$offer = superslice_offer();
	if ( ! $offer ) {
		return superslice_quote_error( "Instant quotes aren't available right now. Please contact the shop for a price.", 503 );
	}
	if ( ! superslice_allow_quote( (int) superslice_setup()['quotes_per_hour'] ) ) {
		return superslice_quote_error( 'Lots of files are being priced right now. Try again in a little while, or contact the shop.', 429 );
	}
	$file = $request->get_file_params()['file'] ?? null;
	if ( ! $file || UPLOAD_ERR_NO_FILE === $file['error'] ) {
		return superslice_quote_error( 'Choose a 3D file first.' );
	}
	if ( UPLOAD_ERR_INI_SIZE === $file['error'] || UPLOAD_ERR_FORM_SIZE === $file['error'] || $file['size'] > SUPERSLICE_MAX_BYTES ) {
		return superslice_quote_error( 'That file is over 50 MB. Try exporting it with fewer triangles.' );
	}
	$name = sanitize_file_name( $file['name'] );
	if ( UPLOAD_ERR_OK !== $file['error'] || ! in_array( strtolower( pathinfo( $name, PATHINFO_EXTENSION ) ), SUPERSLICE_EXTENSIONS, true ) || ! is_uploaded_file( $file['tmp_name'] ) ) {
		return superslice_quote_error( 'Upload an .stl, .3mf, .obj or .step file. Most 3D programs can export one.' );
	}

	$p        = function ( $k ) use ( $request ) {
		return sanitize_text_field( (string) $request->get_param( $k ) );
	};
	$material = $offer['materials'][0];
	foreach ( $offer['materials'] as $m ) {
		if ( $m['label'] === $p( 'material' ) ) {
			$material = $m;
		}
	}
	$pick = function ( array $list, $k ) use ( $p ) {
		return in_array( $p( $k ), $list, true ) ? $p( $k ) : '';
	};
	$from_file = 'file' === $offer['fileSettings'] && '3mf' === strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
	$colour    = in_array( $p( 'colour' ), wp_list_pluck( $material['colours'], 'name' ), true ) ? $p( 'colour' ) : '';
	$pick_all  = array(
		'material' => $material['label'],
		'printer'  => $pick( $offer['printers'], 'printer' ),
		'nozzle'   => $pick( $offer['nozzles'], 'nozzle' ),
		'quality'  => $from_file ? '' : $pick( $offer['qualities'], 'quality' ),
		'infill'   => $from_file ? '' : $pick( $offer['infills'], 'infill' ),
		'supports' => ! $from_file && $offer['supports'] && $request->get_param( 'supports' ),
	);

	$id = strtolower( wp_generate_password( 20, false ) ); // lowercase: ids pass through sanitize_key on the way back
	$to = superslice_upload_dir() . '/' . $id . '-' . $name;
	if ( ! move_uploaded_file( $file['tmp_name'], $to ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
		return superslice_quote_error( "We couldn't price this file. Try another file.", 500 );
	}
	$est   = superslice_mock_estimate( (int) $file['size'], $pick_all );
	$price = round( superslice_sample_price( superslice_pricing(), $est['grams'], $est['time'] / 3600 ), wc_get_price_decimals() );

	$specs = array( array( 'Material', $material['name'] ) );
	if ( $colour ) {
		$specs[] = array( 'Colour', $colour );
	}
	$specs = array_merge( $specs, array_filter( array(
		$pick_all['printer'] ? array( 'Printer', $pick_all['printer'] ) : null,
		$pick_all['nozzle'] ? array( 'Nozzle', $pick_all['nozzle'] . ' mm' ) : null,
		$pick_all['quality'] ? array( 'Quality', $pick_all['quality'] ) : null,
		$pick_all['infill'] ? array( 'Infill', $pick_all['infill'] . '%' ) : null,
		$offer['supports'] && ! $from_file ? array( 'Supports', $pick_all['supports'] ? 'Yes' : 'No' ) : null,
		$from_file ? array( 'Settings', 'From the file' ) : null,
	) ) );
	$quote = array( 'file' => $name, 'path' => $to, 'specs' => $specs, 'grams' => $est['grams'], 'time' => $est['time'], 'price' => $price );
	set_transient( 'superslice_quote_' . $id, $quote, SUPERSLICE_QUOTE_TTL );

	return array(
		'id'        => $id,
		'price'     => html_entity_decode( wp_strip_all_tags( wc_price( $price ) ) ),
		'grams'     => $est['grams'],
		'time'      => superslice_duration( $est['time'] ),
		'specs'     => $specs,
		'file'      => $name,
	);
}

/* ---------- The cart: the quoted price, from the stored quote only ---------- */

// One hidden product carries every quoted print, so shops don't manage a product per file.
function superslice_print_product_id() {
	$id = (int) get_option( 'superslice_print_product' );
	if ( $id && 'publish' === get_post_status( $id ) ) {
		return $id;
	}
	$product = new WC_Product_Simple();
	$product->set_name( '3D print' );
	$product->set_status( 'publish' );
	$product->set_catalog_visibility( 'hidden' );
	$product->set_regular_price( '0' );
	$product->set_virtual( false );
	$id = $product->save();
	update_option( 'superslice_print_product', $id, false );
	return $id;
}

add_action( 'wp_loaded', function () {
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- the quote id is an unguessable token, and the price never comes from the request
	if ( empty( $_POST['superslice_add_quote'] ) || is_admin() ) {
		return;
	}
	if ( null === WC()->cart ) {
		wc_load_cart();
	}
	$id    = sanitize_key( wp_unslash( $_POST['superslice_add_quote'] ) );
	$quote = superslice_get_quote( $id );
	if ( ! $quote ) {
		wc_add_notice( 'This price has expired. Upload your file again for a fresh price.', 'error' );
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : home_url( '/' ) );
		exit;
	}
	$qty  = isset( $_POST['quantity'] ) ? max( 1, min( 100, (int) $_POST['quantity'] ) ) : 1;
	$note = isset( $_POST['note'] ) ? mb_substr( sanitize_textarea_field( wp_unslash( $_POST['note'] ) ), 0, 500 ) : '';
	$pid  = isset( $_POST['superslice_product'] ) ? absint( $_POST['superslice_product'] ) : 0;
	// phpcs:enable
	// A product-page quote is sold as that product, so its name, image and tax class reach the order. The price still
	// comes from the stored quote, so any product the shopper names here is only trusted if the copartner ticked it.
	$pid = $pid && superslice_is_quote_product( $pid ) ? $pid : superslice_print_product_id();
	WC()->cart->add_to_cart( $pid, $qty, 0, array(), array( 'superslice' => array( 'id' => $id, 'note' => $note ), 'unique_key' => $id ) );
	wp_safe_redirect( wc_get_cart_url() );
	exit;
}, 30 );

add_action( 'woocommerce_before_calculate_totals', function ( $cart ) {
	foreach ( $cart->get_cart() as $key => $item ) {
		if ( empty( $item['superslice']['id'] ) ) {
			// Without a quote these would sell at their catalogue price, which is a placeholder, so they only enter the cart through a quote.
			if ( superslice_is_quote_product( $item['product_id'] ) || (int) $item['product_id'] === (int) get_option( 'superslice_print_product' ) ) {
				$cart->remove_cart_item( $key );
			}
			continue;
		}
		$quote = superslice_get_quote( $item['superslice']['id'] );
		if ( ! $quote ) {
			$cart->remove_cart_item( $key );
			continue;
		}
		$item['data']->set_price( $quote['price'] );
	}
} );

// The quote's details as label/value pairs, for the cart, checkout and order.
function superslice_quote_details( array $item ) {
	$quote = superslice_get_quote( $item['superslice']['id'] );
	if ( ! $quote ) {
		return array();
	}
	$rows   = array_merge( array( array( 'File', $quote['file'] ) ), $quote['specs'], array(
		array( 'Print time', superslice_duration( $quote['time'] ) ),
		array( 'Material used', $quote['grams'] . ' g' ),
	) );
	if ( $item['superslice']['note'] ) {
		$rows[] = array( 'Note', $item['superslice']['note'] );
	}
	return $rows;
}

add_filter( 'woocommerce_get_item_data', function ( $data, $item ) {
	if ( empty( $item['superslice']['id'] ) ) {
		return $data;
	}
	foreach ( superslice_quote_details( $item ) as $row ) {
		$data[] = array( 'key' => $row[0], 'value' => $row[1] );
	}
	return $data;
}, 10, 2 );

add_action( 'woocommerce_checkout_create_order_line_item', function ( $order_item, $key, $values ) {
	if ( empty( $values['superslice']['id'] ) ) {
		return;
	}
	foreach ( superslice_quote_details( $values ) as $row ) {
		$order_item->add_meta_data( $row[0], $row[1] );
	}
	$quote = superslice_get_quote( $values['superslice']['id'] );
	$order_item->add_meta_data( '_superslice_quote_id', $values['superslice']['id'] );
	$order_item->add_meta_data( '_superslice_file', $quote ? $quote['path'] : '' );
}, 10, 3 );

/* ---------- The order: the shopper's file, for the shop ---------- */

function superslice_file_url( $item_id ) {
	return wp_nonce_url( add_query_arg( array( 'action' => 'superslice_file', 'item' => (int) $item_id ), admin_url( 'admin-post.php' ) ), 'superslice_file_' . (int) $item_id );
}

add_filter( 'woocommerce_hidden_order_itemmeta', function ( $keys ) {
	return array_merge( $keys, array( '_superslice_quote_id', '_superslice_file' ) );
} );

add_action( 'woocommerce_after_order_itemmeta', function ( $item_id, $item ) {
	if ( is_a( $item, 'WC_Order_Item_Product' ) && $item->get_meta( '_superslice_file' ) ) {
		printf( '<p><a class="button button-small" href="%s"><span class="dashicons dashicons-download" style="vertical-align:text-bottom"></span> %s</a></p>', esc_url( superslice_file_url( $item_id ) ), esc_html( 'Download 3D file' ) );
	}
}, 10, 2 );

// Logged-out requests never reach this: admin-post.php refuses them, since there is no nopriv handler.
add_action( 'admin_post_superslice_file', function () {
	$item_id = isset( $_GET['item'] ) ? absint( $_GET['item'] ) : 0;
	check_admin_referer( 'superslice_file_' . $item_id );
	if ( ! current_user_can( SUPERSLICE_CAP ) && ! current_user_can( 'edit_shop_orders' ) ) {
		wp_die( esc_html( 'You are not allowed to download this file.' ), 403 );
	}
	$item = $item_id ? WC_Order_Factory::get_order_item( $item_id ) : null;
	$path = $item ? realpath( (string) $item->get_meta( '_superslice_file' ) ) : false;
	$root = realpath( superslice_upload_dir() );
	if ( ! $path || ! $root || 0 !== strpos( $path, $root . DIRECTORY_SEPARATOR ) || ! is_file( $path ) ) {
		wp_die( esc_html( 'This file is no longer on the server.' ), 404 );
	}
	$name = preg_replace( '/^[a-z0-9]{20}-/', '', basename( $path ) );
	nocache_headers();
	header( 'Content-Type: application/octet-stream' );
	header( 'Content-Disposition: attachment; filename="' . str_replace( '"', '', $name ) . '"' );
	header( 'Content-Length: ' . filesize( $path ) );
	readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	exit;
} );

// The admin's new-order email links to the order, where the files download: a nonce can't travel in an email.
add_action( 'woocommerce_email_after_order_table', function ( $order, $sent_to_admin, $plain_text ) {
	$files = array();
	foreach ( $order->get_items() as $item ) {
		if ( $item->get_meta( '_superslice_file' ) ) {
			$files[] = $item->get_meta( 'File' );
		}
	}
	if ( ! $sent_to_admin || ! $files ) {
		return;
	}
	$url = $order->get_edit_order_url();
	if ( $plain_text ) {
		echo esc_html( '3D files: ' . implode( ', ', $files ) . "\nDownload them from the order: " ) . esc_url_raw( $url ) . "\n\n";
		return;
	}
	printf( '<p><strong>%s</strong> %s<br><a href="%s">%s</a></p>', esc_html( '3D files:' ), esc_html( implode( ', ', $files ) ), esc_url( $url ), esc_html( 'Download them from the order' ) );
}, 10, 3 );
