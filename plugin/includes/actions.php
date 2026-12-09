<?php
// Every form posts here. One nonce check, one capability check, then a handler from the table that returns where to go next.
defined( 'ABSPATH' ) || exit;

add_action( 'admin_post_superslice', 'superslice_dispatch' );
function superslice_dispatch() {
	check_admin_referer( 'superslice' );
	if ( ! current_user_can( SUPERSLICE_CAP ) ) {
		wp_die( esc_html( 'You are not allowed to do that.' ), 403 );
	}
	$handlers = array(
		'connect'       => 'superslice_do_connect',
		'disconnect'    => 'superslice_do_disconnect',
		'wizard'        => 'superslice_do_wizard',
		'printers'      => 'superslice_do_printers',
		'prices'        => 'superslice_do_prices',
		'quote_box'     => 'superslice_do_quote_box',
		'test_quote'    => 'superslice_do_test_quote',
		'create_page'   => 'superslice_do_create_page',
		'dismiss_guide' => 'superslice_do_dismiss_guide',
	);
	$do = sanitize_key( superslice_in( 'do' ) );
	if ( ! isset( $handlers[ $do ] ) ) {
		wp_die( esc_html( 'Unknown action.' ), 400 );
	}
	$result = call_user_func( $handlers[ $do ] );
	if ( ! empty( $result['flash'] ) ) {
		superslice_flash( $result['flash'][0], $result['flash'][1] );
	}
	wp_safe_redirect( $result['to'] );
	exit;
}

// Reads a field of the request that superslice_dispatch has already verified. Unslashed and sanitized, arrays too.
function superslice_in( $key, $default = '' ) {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce is checked in superslice_dispatch
	return isset( $_POST[ $key ] ) ? map_deep( wp_unslash( $_POST[ $key ] ), 'sanitize_text_field' ) : $default;
}

function superslice_is_number( $s ) {
	return (bool) preg_match( '/^\d+(\.\d+)?$/', (string) $s );
}

// Phase 1: no account is contacted. The real flow sends the owner to superslice.co to approve this shop and gets the key back.
function superslice_do_connect() {
	update_option( 'superslice_connection', array(
		'api_key'      => 'ss_live_' . wp_generate_password( 24, false ),
		'org_id'       => 'org_' . wp_generate_password( 10, false ),
		'org_name'     => wp_strip_all_tags( get_bloginfo( 'name' ) ),
		'connected_at' => time(),
	), false );
	return array( 'to' => superslice_url() );
}

function superslice_do_disconnect() {
	delete_option( 'superslice_connection' );
	return array( 'to' => superslice_url() );
}

function superslice_do_wizard() {
	$steps = superslice_wizard_steps();
	$step  = sanitize_key( superslice_in( 'step' ) );
	if ( empty( $steps[ $step ]['save'] ) ) {
		return array( 'to' => superslice_url( 'superslice-setup' ) );
	}
	$result = call_user_func( $steps[ $step ]['save'], superslice_setup() );
	if ( isset( $result['error'] ) ) {
		return array( 'to' => superslice_url( 'superslice-setup', array( 'step' => $step ) ), 'flash' => array( 'error', $result['error'] ) );
	}
	return array( 'to' => $result['to'] );
}

function superslice_do_printers() {
	$setup = superslice_setup();
	$cat   = superslice_catalogue();
	$can   = superslice_possible_choices( $setup );
	$pick  = (array) superslice_in( 'choice' );
	$sup   = superslice_in( 'supports' );

	$info = array();
	$in   = (array) superslice_in( 'info' );
	foreach ( superslice_material_labels( $setup ) as $i => $label ) {
		$row     = isset( $in[ $i ] ) ? (array) $in[ $i ] : array();
		$colours = array();
		foreach ( (array) ( isset( $row['colours'] ) ? $row['colours'] : array() ) as $name ) {
			if ( isset( $cat['colours'][ $name ] ) ) {
				$colours[] = array( 'name' => $name, 'hex' => $cat['colours'][ $name ] );
			}
		}
		$name          = isset( $row['name'] ) ? mb_substr( trim( $row['name'] ), 0, 60 ) : '';
		$info[ $label ] = array( 'name' => $name, 'colours' => $colours );
	}

	// Picking just one quality or infill would be a choice with nothing to choose, so it means all.
	$some = function ( $key, $allowed ) {
		$v = array_values( array_intersect( $allowed, (array) superslice_in( $key ) ) );
		return count( $v ) > 1 ? $v : array();
	};
	$style = superslice_in( 'support_style' );
	superslice_update_setup( array(
		'choices'        => array(
			'printer'  => ! empty( $pick['printer'] ) && $can['printer'],
			'nozzle'   => ! empty( $pick['nozzle'] ) && $can['nozzle'],
			'quality'  => ! empty( $pick['quality'] ),
			'infill'   => ! empty( $pick['infill'] ),
			'supports' => in_array( $sup, array( 'auto', 'shopper', 'never' ), true ) ? $sup : 'auto',
		),
		'material_info'  => $info,
		'print_settings' => array(
			'quality'          => in_array( superslice_in( 'quality' ), $cat['qualities'], true ) ? superslice_in( 'quality' ) : '',
			'qualities'        => $some( 'qualities', $cat['qualities'] ),
			'infill'           => in_array( superslice_in( 'infill' ), $cat['infills'], true ) ? superslice_in( 'infill' ) : '',
			'infills'          => $some( 'infills', $cat['infills'] ),
			'support_style'    => in_array( $style, array( 'preset', 'tree', 'normal' ), true ) ? $style : 'preset',
			'build_plate_only' => (bool) superslice_in( 'build_plate_only' ),
		),
	) );
	return array( 'to' => superslice_url( 'superslice-printers' ), 'flash' => array( 'success', 'Saved.' ) );
}

function superslice_do_prices() {
	$lines = array();
	foreach ( (array) superslice_in( 'lines' ) as $l ) {
		$l       = (array) $l;
		$basis   = isset( $l['basis'] ) && isset( SUPERSLICE_BASIS[ $l['basis'] ] ) ? $l['basis'] : 'order';
		$lines[] = array( 'name' => trim( isset( $l['name'] ) ? $l['name'] : '' ), 'basis' => $basis, 'amount' => trim( isset( $l['amount'] ) ? $l['amount'] : '' ) );
	}
	$minimum = trim( superslice_in( 'minimum' ) );
	$op      = (string) superslice_in( 'op' );
	$back    = array( 'to' => superslice_url( 'superslice-prices' ) );

	if ( '' !== $op ) {
		// Adding or removing a charge keeps what was typed, with amounts that aren't numbers set to 0 until the next Save checks them.
		foreach ( $lines as &$l ) {
			$l['amount'] = superslice_is_number( $l['amount'] ) ? $l['amount'] : '0';
		}
		unset( $l );
		if ( 0 === strpos( $op, 'remove:' ) ) {
			unset( $lines[ (int) substr( $op, 7 ) ] );
		} elseif ( 'add:other' === $op ) {
			$lines[] = array( 'name' => '', 'basis' => 'order', 'amount' => '0' );
		} elseif ( 0 === strpos( $op, 'add:' ) && isset( superslice_extras()[ substr( $op, 4 ) ] ) ) {
			$x       = superslice_extras()[ substr( $op, 4 ) ];
			$lines[] = array( 'name' => $x['name'], 'basis' => $x['basis'], 'amount' => $x['amount'] );
		}
		update_option( 'superslice_pricing', array( 'minimum' => superslice_is_number( $minimum ) ? $minimum : '0', 'lines' => array_values( $lines ) ), false );
		return $back;
	}

	$names = array_map( 'strtolower', wp_list_pluck( $lines, 'name' ) );
	$ok    = superslice_is_number( $minimum );
	foreach ( $lines as $l ) {
		$ok = $ok && '' !== $l['name'] && superslice_is_number( $l['amount'] );
	}
	if ( ! $ok ) {
		return $back + array( 'flash' => array( 'error', "Every charge needs a name and a number. Use 0 for anything you don't charge." ) );
	}
	if ( count( $names ) !== count( array_unique( $names ) ) ) {
		return $back + array( 'flash' => array( 'error', 'Two charges have the same name. Give each charge its own name.' ) );
	}
	update_option( 'superslice_pricing', array( 'minimum' => $minimum, 'lines' => $lines ), false );
	return $back + array( 'flash' => array( 'success', 'Prices saved.' ) );
}

function superslice_do_quote_box() {
	$back = array( 'to' => superslice_url( 'superslice-quote-box' ) );
	if ( 'hourly' === superslice_in( 'part' ) ) {
		$n = (int) round( (float) superslice_in( 'quotes_per_hour' ) );
		if ( $n < 1 || $n > 1000 ) {
			return $back + array( 'flash' => array( 'error', 'Choose a number from 1 to 1000.' ) );
		}
		superslice_update_setup( array( 'quotes_per_hour' => $n ) );
	} else {
		superslice_update_setup( array( 'file_settings' => 'file' === superslice_in( 'file_settings' ) ? 'file' : 'shop' ) );
	}
	return $back + array( 'flash' => array( 'success', 'Saved.' ) );
}

// The uploaded file is not read: a test quote is priced as the sample part with the shop's prices.
function superslice_do_test_quote() {
	$setup = superslice_setup();
	$cat   = superslice_catalogue();
	$infill = (int) ( in_array( superslice_in( 'infill' ), $cat['infills'], true ) ? superslice_in( 'infill' ) : 15 );
	$factor = 1 + ( $infill - 15 ) / 100 + ( superslice_in( 'supports' ) ? 0.06 : 0 );
	$grams  = round( 50 * $factor );
	$hours  = round( 3.2 * $factor, 1 );
	set_transient( 'superslice_result_' . get_current_user_id(), array(
		'price'    => superslice_sample_price( superslice_pricing(), $grams, $hours ),
		'time'     => (int) ( $hours * 3600 ),
		'grams'    => $grams,
		'material' => superslice_in( 'material' ),
		'colour'   => superslice_in( 'colour' ),
	), 300 );
	superslice_update_setup( array( 'test_quoted_at' => $setup['test_quoted_at'] ? $setup['test_quoted_at'] : time() ) );
	return array( 'to' => superslice_url( 'superslice-quote-box' ) . '#superslice-test' );
}

function superslice_do_create_page() {
	$setup = superslice_setup();
	if ( ! superslice_quote_page_live( $setup ) ) {
		$id = wp_insert_post( array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => 'Get a 3D print quote',
			'post_content' => '[superslice_quote_box]',
		) );
		if ( is_wp_error( $id ) || ! $id ) {
			return array( 'to' => superslice_url( 'superslice-quote-box' ), 'flash' => array( 'error', "We couldn't create the page. Try again." ) );
		}
		superslice_update_setup( array( 'quote_page_id' => $id ) );
	}
	return array( 'to' => superslice_url( 'superslice-quote-box' ), 'flash' => array( 'success', 'Your quote page is ready. Shoppers can open it now.' ) );
}

function superslice_do_dismiss_guide() {
	superslice_update_setup( array( 'guide_dismissed' => true ) );
	return array( 'to' => superslice_url() );
}

// Charges a shop can add in one click, named the way most print shops name them.
function superslice_extras() {
	return array(
		'packing' => array( 'name' => 'Packing', 'basis' => 'order', 'amount' => '0', 'label' => 'Packing or handling fee' ),
		'margin'  => array( 'name' => 'Profit margin', 'basis' => 'percent', 'amount' => '20', 'label' => 'Profit margin' ),
		'setup'   => array( 'name' => 'Setup fee', 'basis' => 'order', 'amount' => '0', 'label' => 'Setup fee per order' ),
	);
}
