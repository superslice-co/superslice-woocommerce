<?php
// The shopper side: the quote box, its quoting endpoint, the quoted price in the cart and the order's 3D file for the shop.
defined( 'ABSPATH' ) || exit;

/* ---------- Rendering: one function for the shortcode, the block and the product page ---------- */

/** Prints the quote box. The shortcode and the blocks take the same markup as a string from superslice_render_quote_box. */
function superslice_print_quote_box( $heading = true, $product_id = 0 ) {
	// The block and quote product pages load these in the head; a shortcode is only found while the page is printed.
	wp_enqueue_style( 'superslice-quote-box' );
	wp_enqueue_script( 'superslice-quote-box' );
	$offer = superslice_offer();
	echo '<div class="superslice-qb"';
	if ( $offer ) {
		$config = array(
			'rest'    => rest_url( 'superslice/v1/quote' ),
			'ajax'    => admin_url( 'admin-ajax.php' ),
			'offer'   => $offer,
			'max_mb'  => floor( superslice_max_bytes() / MB_IN_BYTES ),
			'types'   => superslice_extensions(),
			'product' => (int) $product_id,
			't'       => superslice_box_strings(),
		);
		echo ' data-superslice-quote-box data-config="' . esc_attr( wp_json_encode( $config ) ) . '"';
	}
	echo '>';
	// A page that isn't the cart or a product page shows no shop notices, so an Add to cart refusal would go unseen.
	if ( ! is_admin() && ! wp_is_serving_rest_request() && function_exists( 'WC' ) && WC()->session ) {
		wc_print_notices();
	}
	if ( $heading ) {
		echo '<h2 class="superslice-qb-heading">' . esc_html__( 'Get an instant 3D printing quote', 'superslice' ) . '</h2>';
	}
	if ( ! $offer ) {
		$msg = current_user_can( SUPERSLICE_CAP )
			? __( 'Only you can see this. Finish setup in Superslice and this box starts giving prices.', 'superslice' )
			: __( "Instant quotes aren't available right now. Please contact us for a price.", 'superslice' );
		echo '<p class="superslice-qb-notice">' . esc_html( $msg ) . '</p></div>';
		return;
	}
	echo '<div data-qb-body><p class="superslice-qb-muted">' . esc_html__( 'Loading…', 'superslice' ) . '</p></div><noscript><p class="superslice-qb-notice">' . esc_html__( 'Turn on JavaScript to get a price.', 'superslice' ) . '</p></noscript></div>';
}

function superslice_render_quote_box( $heading = true, $product_id = 0 ) {
	ob_start();
	superslice_print_quote_box( $heading, $product_id );
	return ob_get_clean();
}

// The box's words, translated here so the script needs no translation files of its own.
function superslice_box_strings() {
	return array(
		'drop'       => __( 'Drop your 3D file here, or click to choose one', 'superslice' ),
		'file'       => __( '3D file', 'superslice' ),
		'get'        => __( 'Get price', 'superslice' ),
		'refresh'    => superslice_shopper_error( 'refresh' ),
		'wrongType'  => superslice_shopper_error( 'wrong_type' ),
		'tooBig'     => superslice_shopper_error( 'too_big' ),
		'material'   => __( 'Material', 'superslice' ),
		'printer'    => __( 'Printer', 'superslice' ),
		'nozzle'     => __( 'Nozzle', 'superslice' ),
		'quality'    => __( 'Quality', 'superslice' ),
		'infill'     => __( 'Infill', 'superslice' ),
		'plate'      => __( 'Build plate', 'superslice' ),
		'size'       => __( 'Size', 'superslice' ),
		'units'      => __( 'Your file is in', 'superslice' ),
		'mm'         => __( 'Millimetres', 'superslice' ),
		'cm'         => __( 'Centimetres', 'superslice' ),
		'in'         => __( 'Inches', 'superslice' ),
		'supports'   => __( 'Add supports', 'superslice' ),
		'fromFile'   => __( "We'll price it with the settings saved in your 3MF file.", 'superslice' ),
		'working'    => __( 'Working out the price…', 'superslice' ),
		'failed'     => __( 'Something went wrong. Check your connection and try again.', 'superslice' ),
		/* translators: %s: print time */
		'prints'     => __( 'Prints in about %s', 'superslice' ),
		/* translators: %s: grams */
		'grams'      => __( '%s g of material', 'superslice' ),
		'note'       => __( 'Note for the shop (optional)', 'superslice' ),
		'notePlace'  => __( 'A deadline, or which side should look best', 'superslice' ),
		'quantity'   => __( 'Quantity', 'superslice' ),
		'addToCart'  => __( 'Add to cart', 'superslice' ),
		/* translators: %s: colour name */
		'colourIs'   => __( 'Colour: %s', 'superslice' ),
	);
}

add_shortcode( 'superslice_quote_box', function () {
	return superslice_render_quote_box();
} );

add_action( 'init', function () {
	// Registered before the block, whose block.json names them.
	wp_register_style( 'superslice-quote-box', SUPERSLICE_URL . 'assets/quote-box.css', array(), SUPERSLICE_VERSION );
	wp_register_script( 'superslice-quote-box', SUPERSLICE_URL . 'assets/quote-box.js', array(), SUPERSLICE_VERSION, true );
	register_block_type( SUPERSLICE_DIR . 'blocks/quote-box', array(
		'render_callback' => function () {
			return superslice_render_quote_box();
		},
	) );
} );

/* ---------- Product pages ---------- */

add_action( 'woocommerce_product_options_general_product_data', function () {
	woocommerce_wp_checkbox( array(
		'id'            => '_superslice_quote',
		'wrapper_class' => 'show_if_simple',
		'label'         => __( 'Quote with Superslice', 'superslice' ),
		'description'   => __( 'Shoppers upload a 3D file and get a price, instead of a fixed price and Add to cart button.', 'superslice' ),
	) );
} );

add_action( 'woocommerce_process_product_meta', function ( $post_id ) {
	if ( ! current_user_can( 'edit_product', $post_id ) || ! isset( $_POST['woocommerce_meta_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['woocommerce_meta_nonce'] ) ), 'woocommerce_save_data' ) ) {
		return;
	}
	update_post_meta( $post_id, '_superslice_quote', isset( $_POST['_superslice_quote'] ) ? 'yes' : 'no' );
} );

/**
 * A simple product ticked "Quote with Superslice", or the plugin's own "3D print" product, which 1.0.8 made without its
 * tag. Takes a product or its id.
 */
function superslice_is_quote_product( $id ) {
	$product = $id instanceof WC_Product ? $id : wc_get_product( $id );
	return $product && ( 'yes' === $product->get_meta( '_superslice_print' ) || (int) get_option( 'superslice_print_product' ) === $product->get_id() || ( $product->is_type( 'simple' ) && 'yes' === $product->get_meta( '_superslice_quote' ) ) );
}

// A quote product may have no price of its own, which WooCommerce would refuse to sell; the cart prices it from its
// quote. Only a published one: a draft or private product stays off sale.
add_filter( 'woocommerce_is_purchasable', function ( $purchasable, $product ) {
	return $purchasable || ( $product->exists() && 'publish' === $product->get_status() && superslice_is_quote_product( $product ) );
}, 10, 2 );

add_action( 'wp', function () {
	if ( ! is_singular( 'product' ) || ! superslice_is_quote_product( get_the_ID() ) ) {
		return;
	}
	wp_enqueue_style( 'superslice-quote-box' );
	// Block themes get the box from the render_block filter below; WooCommerce would also run this hook there and show it twice.
	if ( wp_is_block_theme() ) {
		return;
	}
	remove_action( 'woocommerce_single_product_summary', 'woocommerce_template_single_price', 10 );
	remove_action( 'woocommerce_single_product_summary', 'woocommerce_template_single_add_to_cart', 30 );
	// Storefront's sticky bar would offer the product at its placeholder price without a quote.
	remove_action( 'storefront_after_footer', 'storefront_sticky_single_add_to_cart', 999 );
	add_action( 'woocommerce_single_product_summary', function () {
		superslice_print_quote_box( false, get_the_ID() );
	}, 25 );
} );

// In shop listings a quote product has no price of its own, so it says how it's priced and links to its quote box.
add_filter( 'woocommerce_get_price_html', function ( $html, $product ) {
	return superslice_is_quote_product( $product ) ? esc_html__( 'Priced from your 3D file', 'superslice' ) : $html;
}, 10, 2 );
add_filter( 'woocommerce_loop_add_to_cart_link', function ( $html, $product ) {
	if ( ! superslice_is_quote_product( $product ) ) {
		return $html;
	}
	return sprintf( '<a href="%s" class="button wp-element-button">%s</a>', esc_url( $product->get_permalink() ), esc_html__( 'Get a quote', 'superslice' ) );
}, 10, 2 );

// Block themes: the product's own blocks, matched by the product they render, not by the page they sit on.
add_filter( 'render_block', function ( $html, $block, $instance = null ) {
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
		return sprintf( '<div class="wp-block-button wc-block-components-product-button"><a href="%s" class="wp-block-button__link wp-element-button">%s</a></div>', esc_url( get_permalink( $id ) ), esc_html__( 'Get a quote', 'superslice' ) );
	}
	return superslice_render_quote_box( false, $id );
}, 10, 3 );

/* ---------- Where the box is placed, for the admin ---------- */

/** Products ticked "Quote with Superslice": the simple ones, which get the box, or with $simple false the others, which can't. */
function superslice_quote_products( $simple = true ) {
	$ids = get_posts( array( 'post_type' => 'product', 'post_status' => array( 'publish', 'draft', 'private' ), 'numberposts' => 50, 'fields' => 'ids', 'meta_key' => '_superslice_quote', 'meta_value' => 'yes' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery -- runs on admin pages, capped at 50
	return array_values( array_filter( $ids, function ( $id ) use ( $simple ) {
		return ( 'simple' === WC_Product_Factory::get_product_type( $id ) ) === $simple;
	} ) );
}

// Other published pages and posts with the block or the shortcode on them.
function superslice_block_pages( array $setup ) {
	global $wpdb;
	$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ('page','post') AND (post_content LIKE %s OR post_content LIKE %s) LIMIT 20", '%' . $wpdb->esc_like( 'wp:superslice/quote-box' ) . '%', '%' . $wpdb->esc_like( '[superslice_quote_box' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a content search WP_Query can't do, on one admin page
	return array_values( array_diff( array_map( 'intval', $ids ), array( (int) $setup['quote_page_id'] ) ) );
}

function superslice_has_placement( array $setup ) {
	return superslice_quote_page_live( $setup ) || superslice_quote_products() || superslice_block_pages( $setup );
}

/* ---------- Quoting: the box uploads here, then polls until the file is priced ---------- */

add_action( 'rest_api_init', function () {
	// Open to anyone: shoppers have no login, and a nonce baked into a cached page goes stale. The hourly limits and file
	// checks protect the upload; the poll is public because its 96-bit random token is the access check.
	register_rest_route( 'superslice/v1', '/quote', array(
		'methods'             => 'POST',
		'callback'            => function ( WP_REST_Request $request ) {
			return superslice_rest_private( superslice_rest_quote( $request ) );
		},
		'permission_callback' => '__return_true',
	) );
	register_rest_route( 'superslice/v1', '/quote/(?P<id>[a-z0-9]+)', array(
		'methods'             => 'GET',
		'callback'            => function ( WP_REST_Request $request ) {
			return superslice_rest_private( superslice_rest_poll( $request ) );
		},
		'permission_callback' => '__return_true',
	) );
} );

// A quote and its token are one visitor's own, so no cache in between may keep them.
function superslice_rest_private( $result ) {
	$response = rest_ensure_response( is_wp_error( $result ) ? rest_convert_error_to_response( $result ) : $result );
	$response->header( 'Cache-Control', 'no-store, private' );
	return $response;
}

function superslice_quote_error( $code, $status = 400 ) {
	return new WP_Error( 'superslice_' . $code, superslice_shopper_error( $code ), array( 'status' => $status ) );
}

function superslice_rest_quote( WP_REST_Request $request ) {
	wp_raise_memory_limit( 'superslice' );
	$offer = superslice_offer();
	if ( ! $offer ) {
		return superslice_quote_error( 'unavailable', 503 );
	}
	$setup = superslice_setup();
	$file  = isset( $request->get_file_params()['file'] ) ? $request->get_file_params()['file'] : null;
	if ( ! $file || UPLOAD_ERR_NO_FILE === $file['error'] ) {
		return superslice_quote_error( 'no_file' );
	}
	if ( UPLOAD_ERR_INI_SIZE === $file['error'] || UPLOAD_ERR_FORM_SIZE === $file['error'] || $file['size'] > superslice_max_bytes() ) {
		return superslice_quote_error( 'too_big', 413 );
	}
	$name = sanitize_file_name( $file['name'] );
	if ( UPLOAD_ERR_OK !== $file['error'] || ! in_array( strtolower( pathinfo( $name, PATHINFO_EXTENSION ) ), superslice_extensions(), true ) || ! is_uploaded_file( $file['tmp_name'] ) ) {
		return superslice_quote_error( 'wrong_type' );
	}
	// The product the box sits on, which the cart sells the quote as; 0, or one that isn't a published quote product,
	// means the "3D print" product.
	$product = absint( $request->get_param( 'product' ) );
	$product = $product && 'publish' === get_post_status( $product ) && superslice_is_quote_product( $product ) ? $product : 0;
	if ( ! superslice_allow_quote( (int) $setup['quotes_per_hour'] ) ) {
		return superslice_quote_error( 'busy_store', 429 );
	}
	$field = function ( $k ) use ( $request ) {
		$v = $request->get_param( $k );
		return is_scalar( $v ) ? sanitize_text_field( (string) $v ) : '';
	};
	$q = superslice_quote_from_fields( $setup, $offer, $field, $name, 'woocommerce-storefront' );
	if ( null === $q['scale'] ) {
		return superslice_quote_error( 'size_range' );
	}
	$is_stl = 'stl' === strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
	// The shop keeps a file rebuilt from the shapes alone, at the size it was priced, so nothing else the shopper sent is
	// saved, and Superslice prices that same file. Only a 3MF priced with the settings inside goes to Superslice as sent;
	// those bytes are never saved here. An STL upload is read only for its rebuild, so its bytes are freed once it returns.
	$clean = $is_stl ? superslice_clean_stl( file_get_contents( $file['tmp_name'] ), $q['scale'] ) : superslice_clean_3mf( $file['tmp_name'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- reads the shopper's upload from PHP's temp folder
	if ( ! is_string( $clean ) ) {
		// The extension is right by now, so a file that can't be rebuilt is one we couldn't read.
		$code = is_wp_error( $clean ) && 'wrong_type' !== $clean->get_error_code() ? $clean->get_error_code() : 'unreadable';
		return superslice_quote_error( $code, 'too_big' === $code ? 413 : ( 'busy' === $code ? 503 : 400 ) );
	}
	$kept = superslice_keep_file( $name, $clean );
	if ( ! $kept ) {
		return superslice_quote_error( 'busy', 503 );
	}
	$token = superslice_start_quote( $setup, $q['material'], $name, $is_stl || ! $q['picks']['from_file'] ? $clean : file_get_contents( $file['tmp_name'] ), $kept, $q['metadata'], $q['picks'], $product ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- reads the shopper's upload from PHP's temp folder
	if ( is_wp_error( $token ) ) {
		wp_delete_file( superslice_kept_path( $kept ) );
		list( $code, $status ) = superslice_refusal( $token );
		return superslice_quote_error( $code, $status );
	}
	return superslice_quote_view( $token['token'], $token );
}

function superslice_rest_poll( WP_REST_Request $request ) {
	$token = sanitize_key( $request['id'] );
	$quote = superslice_refresh_quote( $token );
	if ( ! $quote ) {
		return superslice_quote_error( 'not_found', 404 );
	}
	return superslice_quote_view( $token, $quote );
}

// The nonce the Add to cart form posts back, asked for by the box: a page with the box may be cached, so it can't be
// printed into it. A guest gets the shop's session cookie first, so their nonce is theirs alone, not every guest's.
function superslice_cart_nonce() {
	if ( null === WC()->session ) {
		wc_load_cart();
	}
	if ( ! is_user_logged_in() && ! WC()->session->has_session() ) {
		WC()->session->set_customer_session_cookie( true );
	}
	wp_send_json_success( wp_create_nonce( 'superslice_add_quote' ) );
}
add_action( 'wp_ajax_superslice_cart_nonce', 'superslice_cart_nonce' );
add_action( 'wp_ajax_nopriv_superslice_cart_nonce', 'superslice_cart_nonce' );

// WordPress makes one nonce for all logged-out visitors; this one is made for the guest's shop session instead.
add_filter( 'nonce_user_logged_out', function ( $uid, $action ) {
	return 'superslice_add_quote' === $action && function_exists( 'WC' ) && WC()->session && WC()->session->has_session() ? WC()->session->get_customer_id() : $uid;
}, 10, 2 );

/* ---------- The cart: the quoted price, from the stored quote only ---------- */

// One hidden product, tagged _superslice_print, carries every quoted print, so shops don't manage a product per file. It
// goes private when the plugin is deactivated or removed, and is published again here rather than made twice.
function superslice_print_product_id() {
	$id = (int) get_option( 'superslice_print_product' );
	if ( ! $id || 'product' !== get_post_type( $id ) || 'trash' === get_post_status( $id ) ) {
		$tagged = get_posts( array( 'post_type' => 'product', 'post_status' => array( 'publish', 'private', 'draft', 'pending' ), 'numberposts' => 1, 'fields' => 'ids', 'meta_key' => '_superslice_print', 'meta_value' => 'yes' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery -- finds one product, only when the saved id is gone
		$id     = $tagged ? (int) $tagged[0] : 0;
	}
	$product = $id ? wc_get_product( $id ) : null;
	if ( $product && 'publish' === $product->get_status() && 'yes' === $product->get_meta( '_superslice_print' ) ) {
		return $id;
	}
	if ( ! $product ) {
		$product = new WC_Product_Simple();
		$product->set_name( __( '3D print', 'superslice' ) );
		$product->set_catalog_visibility( 'hidden' );
		$product->set_regular_price( '0' );
		$product->set_virtual( false );
	}
	$product->update_meta_data( '_superslice_print', 'yes' );
	$product->set_status( 'publish' );
	$id = $product->save();
	update_option( 'superslice_print_product', $id, false );
	return $id;
}

/**
 * A quote the cart can sell: priced, in the shop's currency, and priced less than SUPERSLICE_QUOTE_TTL ago. Quotes from
 * 1.0.8 have no pricing time; the stored quote they come from lasts no longer than that anyway.
 */
function superslice_sellable( $quote ) {
	return is_array( $quote ) && isset( $quote['status'], $quote['currency'], $quote['price'] ) && 'priced' === $quote['status']
		&& superslice_currency() === $quote['currency'] && ( ! isset( $quote['priced_at'] ) || $quote['priced_at'] + SUPERSLICE_QUOTE_TTL > time() ) ? $quote : null;
}

/** The quote a cart line carries, copied in when it was added (a 1.0.8 line has only the stored one), while it can still be sold. */
function superslice_cart_quote( array $item ) {
	if ( isset( $item['superslice']['quote'] ) ) {
		return superslice_sellable( $item['superslice']['quote'] );
	}
	return empty( $item['superslice']['id'] ) ? null : superslice_sellable( superslice_get_quote( $item['superslice']['id'] ) );
}

add_action( 'wp_loaded', function () {
	if ( empty( $_POST['superslice_add_quote'] ) || is_admin() ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- only asks whether this is our form; the nonce is checked next
		return;
	}
	if ( null === WC()->cart ) {
		wc_load_cart();
	}
	// A guest without a session would lose the notices below.
	if ( ! WC()->session->has_session() ) {
		WC()->session->set_customer_session_cookie( true );
	}
	$back = wp_get_referer() ? wp_get_referer() : home_url( '/' );
	if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['_wpnonce'] ) ), 'superslice_add_quote' ) ) {
		wc_add_notice( superslice_shopper_error( 'refresh' ), 'error' );
		wp_safe_redirect( $back );
		exit;
	}
	$id    = sanitize_key( wp_unslash( $_POST['superslice_add_quote'] ) );
	$quote = superslice_sellable( superslice_get_quote( $id ) );
	if ( ! $quote ) {
		wc_add_notice( superslice_shopper_error( 'expired' ), 'error' );
		wp_safe_redirect( $back );
		exit;
	}
	$qty  = isset( $_POST['quantity'] ) ? max( 1, min( 100, (int) $_POST['quantity'] ) ) : 1;
	$note = isset( $_POST['note'] ) ? mb_substr( sanitize_textarea_field( wp_unslash( $_POST['note'] ) ), 0, 500 ) : '';
	// A product-page quote is sold as that product, so its name, image and tax class reach the order. The quote names it
	// since 1.0.9; a quote from 1.0.8 takes the one the form names, trusted only if the shop ticked that product.
	if ( isset( $quote['product'] ) ) {
		$pid = (int) $quote['product'];
	} else {
		$pid = isset( $_POST['superslice_product'] ) ? absint( $_POST['superslice_product'] ) : 0;
	}
	$pid = $pid && 'publish' === get_post_status( $pid ) && superslice_is_quote_product( $pid ) ? $pid : superslice_print_product_id();
	// The line keeps its own copy of the quote, so the price holds even if the stored quote is gone before checkout. A
	// quote from 1.0.8 has no pricing time; it starts now, so the copy still expires.
	$quote['priced_at'] = isset( $quote['priced_at'] ) ? $quote['priced_at'] : time();
	$added = WC()->cart->add_to_cart( $pid, $qty, 0, array(), array( 'superslice' => array( 'id' => $id, 'note' => $note, 'quote' => $quote ), 'unique_key' => $id ) );
	wp_safe_redirect( $added ? wc_get_cart_url() : $back );
	exit;
}, 30 );

/** Sets a quoted line's price from its quote. Runs as the line is added and loaded, so the mini-cart shows it too. */
function superslice_price_cart_item( $item ) {
	$quote = empty( $item['superslice']['id'] ) ? null : superslice_cart_quote( $item );
	if ( $quote ) {
		$lines = superslice_order_lines( $quote['price'], $item['quantity'] );
		$item['data']->set_price( superslice_from_minor( $lines['unit'], $quote['currency'] ) );
	}
	return $item;
}
add_filter( 'woocommerce_add_cart_item', 'superslice_price_cart_item' );
add_filter( 'woocommerce_get_cart_item_from_session', 'superslice_price_cart_item' );

add_action( 'woocommerce_before_calculate_totals', function ( $cart ) {
	foreach ( $cart->get_cart() as $key => $item ) {
		// Without a quote these would sell at their catalogue price, which is a placeholder, so they only enter the cart through a quote.
		$gone = empty( $item['superslice']['id'] ) ? superslice_is_quote_product( $item['product_id'] ) : ! superslice_cart_quote( $item );
		if ( $gone ) {
			$cart->remove_cart_item( $key );
			if ( ! WC()->is_rest_api_request() ) {
				wc_add_notice( empty( $item['superslice']['id'] ) ? __( 'Upload your 3D file in the quote box to get a price before adding it to the cart.', 'superslice' ) : superslice_shopper_error( 'expired' ), 'error' );
			}
			continue;
		}
		superslice_price_cart_item( $item );
	}
} );

// Several copies of one quote pay its once-per-order charges once, and the smallest order covers them all together.
// They are taxed as the print is. WooCommerce adds tax on top of a fee, so where prices include tax a fee is given
// without it, netted the way the print's own price is, and the shopper pays what the quote said.
add_action( 'woocommerce_cart_calculate_fees', function ( $cart ) {
	foreach ( $cart->get_cart() as $item ) {
		$quote = empty( $item['superslice']['id'] ) ? null : superslice_cart_quote( $item );
		if ( ! $quote ) {
			continue;
		}
		$product = $item['data'];
		$taxable = $product->is_taxable();
		$class   = $product->get_tax_class();
		$rates   = array();
		if ( $taxable && wc_prices_include_tax() ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- WooCommerce's own filter, read as its cart does
			$rates = apply_filters( 'woocommerce_adjust_non_base_location_prices', true ) ? WC_Tax::get_base_tax_rates( $product->get_tax_class( 'unfiltered' ) ) : WC_Tax::get_rates( $class, $cart->get_customer() );
		}
		$lines = superslice_order_lines( $quote['price'], $item['quantity'] );
		$fees  = array(
			/* translators: %s: file name */
			'setup'  => __( 'Setup fee for %s', 'superslice' ),
			/* translators: %s: file name */
			'top_up' => __( 'Smallest order top-up for %s', 'superslice' ),
		);
		foreach ( $fees as $k => $label ) {
			if ( $lines[ $k ] > 0 ) {
				$amount = superslice_from_minor( $lines[ $k ], $quote['currency'] );
				$cart->fees_api()->add_fee( array(
					'id'        => 'superslice-' . $k . '-' . $item['superslice']['id'],
					'name'      => sprintf( $label, $quote['file'] ),
					'amount'    => $rates ? $amount - array_sum( WC_Tax::calc_tax( $amount, $rates, true ) ) : $amount,
					'taxable'   => $taxable,
					'tax_class' => $class,
				) );
			}
		}
	}
} );

// Fee lines carry their slice too, so the Quotes page counts what was paid for a quote, fees included.
add_action( 'woocommerce_checkout_create_order_fee_item', function ( $item, $fee_key, $fee ) {
	if ( 0 !== strpos( (string) $fee->id, 'superslice-' ) ) {
		return;
	}
	$parts = explode( '-', $fee->id );
	foreach ( WC()->cart->get_cart() as $line ) {
		$quote = isset( $line['superslice']['id'] ) && end( $parts ) === $line['superslice']['id'] ? superslice_cart_quote( $line ) : null;
		if ( $quote ) {
			$item->add_meta_data( '_superslice_slice_id', $quote['slice_id'], true );
		}
	}
}, 10, 3 );

// The quote's details as label/value pairs, for the cart, checkout and order. The shopper's note is kept apart.
function superslice_quote_details( array $item ) {
	$quote = superslice_cart_quote( $item );
	if ( ! $quote ) {
		return array();
	}
	return array_merge( array( array( __( 'File', 'superslice' ), $quote['file'] ) ), superslice_quote_specs( $quote ), array(
		array( __( 'Print time', 'superslice' ), superslice_duration( $quote['time'] ) ),
		array( __( 'Material used', 'superslice' ), sprintf( /* translators: %s: grams */ __( '%s g', 'superslice' ), number_format_i18n( $quote['grams'], 1 ) ) ),
	) );
}

add_filter( 'woocommerce_get_item_data', function ( $data, $item ) {
	if ( empty( $item['superslice']['id'] ) ) {
		return $data;
	}
	foreach ( superslice_quote_details( $item ) as $row ) {
		$data[] = array( 'key' => $row[0], 'value' => $row[1] );
	}
	if ( ! empty( $item['superslice']['note'] ) ) {
		$data[] = array( 'key' => __( 'Note', 'superslice' ), 'value' => $item['superslice']['note'] );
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
	$quote = superslice_cart_quote( $values );
	$order_item->add_meta_data( '_superslice_quote_id', $values['superslice']['id'] );
	$order_item->add_meta_data( '_superslice_slice_id', $quote ? $quote['slice_id'] : '' );
	$order_item->add_meta_data( '_superslice_file', $quote ? basename( (string) $quote['path'] ) : '' );
	if ( ! empty( $values['superslice']['note'] ) ) {
		$order_item->add_meta_data( '_superslice_note', $values['superslice']['note'] );
	}
}, 10, 3 );

// The note sits under a fixed key, so the privacy tools can find it in any language; it shows under its translated label.
add_filter( 'woocommerce_order_item_get_formatted_meta_data', function ( $meta, $item ) {
	foreach ( $meta as $m ) {
		if ( '_superslice_note' === $m->key ) {
			$m->display_key = __( 'Note', 'superslice' );
			return $meta;
		}
	}
	$note = $item->get_meta( '_superslice_note' );
	if ( is_string( $note ) && '' !== $note ) {
		$meta['superslice_note'] = (object) array(
			'key'           => '_superslice_note',
			'value'         => $note,
			'display_key'   => __( 'Note', 'superslice' ),
			'display_value' => wpautop( make_clickable( esc_html( $note ) ) ),
		);
	}
	return $meta;
}, 10, 2 );

/* ---------- The order: the shopper's file, for the shop ---------- */

function superslice_file_url( $item_id ) {
	return wp_nonce_url( add_query_arg( array( 'action' => 'superslice_file', 'item' => (int) $item_id ), admin_url( 'admin-post.php' ) ), 'superslice_file_' . (int) $item_id );
}

add_filter( 'woocommerce_hidden_order_itemmeta', function ( $keys ) {
	return array_merge( $keys, array( '_superslice_quote_id', '_superslice_slice_id', '_superslice_file' ) );
} );

add_action( 'woocommerce_after_order_itemmeta', function ( $item_id, $item ) {
	if ( is_a( $item, 'WC_Order_Item_Product' ) && $item->get_meta( '_superslice_file' ) ) {
		wp_enqueue_style( 'superslice-admin', SUPERSLICE_URL . 'assets/admin.css', array(), SUPERSLICE_VERSION );
		printf( '<p><a class="button button-small superslice-download" href="%s"><span class="dashicons dashicons-download"></span> %s</a></p>', esc_url( superslice_file_url( $item_id ) ), esc_html__( 'Download 3D file', 'superslice' ) );
	}
}, 10, 2 );

// Logged-out requests never reach this: admin-post.php refuses them, since there is no nopriv handler.
add_action( 'admin_post_superslice_file', function () {
	$item_id = isset( $_GET['item'] ) ? absint( $_GET['item'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the nonce, made for this item, is checked on the next line
	check_admin_referer( 'superslice_file_' . $item_id );
	if ( ! current_user_can( SUPERSLICE_CAP ) && ! current_user_can( 'edit_shop_orders' ) ) {
		wp_die( esc_html__( 'You are not allowed to download this file.', 'superslice' ), 403 );
	}
	$item = $item_id ? WC_Order_Factory::get_order_item( $item_id ) : null;
	$kept = $item ? superslice_kept_path( $item->get_meta( '_superslice_file' ) ) : false;
	$path = $kept ? realpath( $kept ) : false;
	$root = superslice_files_dir() ? realpath( superslice_files_dir() ) : false;
	if ( ! $path || ! $root || 0 !== strpos( $path, $root . DIRECTORY_SEPARATOR ) || ! is_file( $path ) ) {
		wp_die( esc_html__( 'This file is no longer on the server.', 'superslice' ), 404 );
	}
	$name = superslice_kept_name( $path );
	// Anything another plugin printed would end up inside the file.
	while ( ob_get_level() && ob_end_clean() ) {
	}
	nocache_headers();
	header( 'Content-Type: application/octet-stream' );
	header( 'X-Content-Type-Options: nosniff' );
	header( 'Content-Disposition: attachment; filename="' . str_replace( '"', '', $name ) . '"; filename*=UTF-8\'\'' . rawurlencode( $name ) );
	header( 'Content-Length: ' . filesize( $path ) );
	readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- streams the file to the browser without loading it into memory
	exit;
} );

// The admin's new-order email links to the order, where the files download: a nonce can't travel in an email.
add_action( 'woocommerce_email_after_order_table', function ( $order, $sent_to_admin, $plain_text ) {
	$files = array();
	foreach ( $order->get_items() as $item ) {
		if ( $item->get_meta( '_superslice_file' ) ) {
			$files[] = superslice_kept_name( $item->get_meta( '_superslice_file' ) );
		}
	}
	if ( ! $sent_to_admin || ! $files ) {
		return;
	}
	$url = $order->get_edit_order_url();
	if ( $plain_text ) {
		// esc_url writes & as &#038;, which WooCommerce turns back into & in plain-text emails.
		echo esc_html( __( '3D files:', 'superslice' ) . ' ' . implode( ', ', $files ) . "\n" . __( 'Download them from the order:', 'superslice' ) . ' ' ) . esc_url( $url ) . "\n\n";
		return;
	}
	printf( '<p><strong>%s</strong> %s<br><a href="%s">%s</a></p>', esc_html__( '3D files:', 'superslice' ), esc_html( implode( ', ', $files ) ), esc_url( $url ), esc_html__( 'Download them from the order', 'superslice' ) );
}, 10, 3 );

/* ---------- Privacy ---------- */

/** The shopper's note on an order line: under its own key since 1.0.9, before that under its label in the checkout's language. */
function superslice_item_note( $item ) {
	foreach ( array_unique( array( '_superslice_note', 'Note', __( 'Note', 'superslice' ) ) ) as $key ) {
		$note = $item->get_meta( $key );
		if ( is_string( $note ) && '' !== $note ) {
			return $note;
		}
	}
	return '';
}

// A personal data export lists each order's 3D file names and notes for the shop.
add_filter( 'woocommerce_privacy_export_order_personal_data_props', function ( $props ) {
	$props['superslice_files'] = __( '3D files', 'superslice' );
	$props['superslice_notes'] = __( 'Notes for the shop', 'superslice' );
	return $props;
} );

add_filter( 'woocommerce_privacy_export_order_personal_data_prop', function ( $value, $prop, $order ) {
	if ( 'superslice_files' !== $prop && 'superslice_notes' !== $prop ) {
		return $value;
	}
	$out = array();
	foreach ( $order->get_items() as $item ) {
		if ( $item->get_meta( '_superslice_quote_id' ) ) {
			$out[] = 'superslice_files' === $prop ? superslice_kept_name( $item->get_meta( '_superslice_file' ) ) : superslice_item_note( $item );
		}
	}
	return implode( ', ', array_filter( $out ) );
}, 10, 3 );

// Erasing an order's personal data takes its 3D files, their names and the shopper's notes with it. A file another
// order still uses stays, and so does every file when the orders can't be read.
add_action( 'woocommerce_privacy_remove_order_personal_data', function ( $order ) {
	$kept  = array();
	$names = array();
	foreach ( $order->get_items() as $item ) {
		if ( ! $item->get_meta( '_superslice_quote_id' ) ) {
			continue;
		}
		$path = superslice_kept_path( $item->get_meta( '_superslice_file' ) );
		if ( $path ) {
			$kept[]  = $path;
			$names[] = superslice_kept_name( $item->get_meta( '_superslice_file' ) );
		}
		// The file name is shown under its label in the checkout's language.
		foreach ( array_unique( array( 'File', __( 'File', 'superslice' ) ) ) as $key ) {
			$names[] = (string) $item->get_meta( $key );
			$item->delete_meta_data( $key );
		}
		$item->delete_meta_data( '_superslice_file' );
		foreach ( array_unique( array( '_superslice_note', 'Note', __( 'Note', 'superslice' ) ) ) as $key ) {
			$item->delete_meta_data( $key );
		}
		$item->save();
	}
	// Setup fee and top-up lines are named after the file.
	foreach ( $order->get_fees() as $fee ) {
		$name = $fee->get_name();
		foreach ( array_filter( array_unique( $names ) ) as $file ) {
			$name = str_replace( $file, wp_privacy_anonymize_data( 'text' ), $name );
		}
		if ( $name !== $fee->get_name() ) {
			$fee->set_name( $name );
			$fee->save();
		}
	}
	$used = $kept ? superslice_referenced_files() : array();
	foreach ( $kept as $path ) {
		if ( is_array( $used ) && ! isset( $used[ basename( $path ) ] ) ) {
			wp_delete_file( $path );
		}
	}
} );

add_action( 'admin_init', function () {
	$text = array(
		__( 'When a visitor asks for a 3D print quote, this site sends the 3D file, its file name, the print options they chose and the site address to Superslice (api.superslice.co), which prices it. Superslice keeps its copy as its privacy policy says: https://superslice.co/privacy', 'superslice' ),
		__( "This site keeps a copy of each 3D file a visitor sends for a quote, rebuilt from the model's shapes alone, in the superslice folder of its uploads directory. A file that couldn't be priced is deleted at once, and one that no order uses about 8 days after it was priced. Files in orders stay with the order, also after the plugin is removed. While the plugin is active, they are deleted when the order's personal data is erased. The file name and any note the visitor writes for the shop are saved in the order.", 'superslice' ),
		__( "To limit how many quotes one visitor can ask for in an hour, this site keeps a hash of the visitor's IP address for about a day.", 'superslice' ),
	);
	wp_add_privacy_policy_content( 'Superslice', '<p>' . implode( '</p><p>', array_map( 'esc_html', $text ) ) . '</p>' );
} );

/* ---------- Search engines ---------- */

// The "3D print" product only carries quotes into the cart, so it stays out of sitemaps and search results.
add_filter( 'wp_sitemaps_posts_query_args', function ( $args, $post_type ) {
	$id = (int) get_option( 'superslice_print_product' );
	if ( 'product' === $post_type && $id ) {
		$args['post__not_in'] = array_merge( isset( $args['post__not_in'] ) ? (array) $args['post__not_in'] : array(), array( $id ) ); // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- one id, on sitemap pages only
	}
	return $args;
}, 10, 2 );

add_filter( 'wp_robots', function ( $robots ) {
	$id = (int) get_option( 'superslice_print_product' );
	if ( $id && is_singular( 'product' ) && get_queried_object_id() === $id ) {
		$robots['noindex'] = true;
	}
	return $robots;
} );
