<?php
// The shop's setup (option superslice_setup, mirroring the Shopify app's ShopSetup) and its prices (the API's /v1/pricing).
defined( 'ABSPATH' ) || exit;

function superslice_basis() {
	return array(
		'gram'    => __( 'Per gram of material', 'superslice' ),
		'hour'    => __( 'Per hour of printing', 'superslice' ),
		'order'   => __( 'Once per order', 'superslice' ),
		'percent' => __( 'Percent on top', 'superslice' ),
	);
}

function superslice_setup_defaults() {
	return array(
		'slicers'         => array(),
		'printers'        => array(), // [ { slicer, preset, id? } ]; id for a printer profile the shop uploaded
		'materials'       => array(), // [ { label, slicer, printer, printer_id, filament, filament_id } ], one per printer that prints it
		'material_info'   => array(), // label => { name, colours: [ { name, hex } ] }
		'choices'         => array( 'printer' => false, 'nozzle' => false, 'quality' => false, 'infill' => false, 'supports' => 'auto', 'plate' => false, 'size' => false ),
		'file_settings'   => 'shop',
		'print_settings'  => array( 'quality' => '', 'qualities' => array(), 'infill' => '', 'infills' => array(), 'support_style' => 'preset', 'build_plate_only' => false ),
		'quotes_per_hour' => 30,
		'completed_at'    => null,
		'test_quoted_at'  => null,
		'guide_dismissed' => false,
		'quote_page_id'   => 0,
		'review'          => false, // set when the shop moved to another organisation; cleared when printers are saved again
	);
}

function superslice_setup() {
	$d = superslice_setup_defaults();
	$s = get_option( 'superslice_setup' );
	$s = array_merge( $d, is_array( $s ) ? $s : array() );
	foreach ( array( 'choices', 'print_settings' ) as $k ) {
		$s[ $k ] = array_merge( $d[ $k ], (array) $s[ $k ] );
	}
	return $s;
}

function superslice_update_setup( array $patch ) {
	if ( isset( $patch['printers'] ) && ! isset( $patch['review'] ) ) {
		$patch['review'] = false;
	}
	$patch['saved_at'] = microtime( true );
	update_option( 'superslice_setup', array_merge( superslice_setup(), $patch ), false );
}

function superslice_currency() {
	return get_woocommerce_currency();
}

function superslice_is_set_up() {
	return (bool) superslice_setup()['completed_at'];
}

function superslice_url( $slug = 'superslice', $args = array() ) {
	return add_query_arg( array_merge( array( 'page' => $slug ), $args ), admin_url( 'admin.php' ) );
}

/* ---------- Prices ---------- */

/** The shop's prices as the API holds them, null before any are saved, or a WP_Error. */
function superslice_pricing() {
	$r = superslice_get( '/v1/pricing' );
	return is_wp_error( $r ) ? $r : $r['data'];
}

/**
 * Saves prices in the shop's currency. Pricing an org switched off in the console stays off: that is the owner's
 * call. A shop that never set prices starts with it on, since the quote box needs it.
 */
function superslice_save_pricing_lines( $minimum, array $lines ) {
	$saved = superslice_pricing();
	$r     = superslice_api( 'PUT', '/v1/pricing', array(
		'enabled'  => is_array( $saved ) ? (bool) $saved['enabled'] : true,
		'currency' => superslice_currency(),
		'minimum'  => $minimum,
		'lines'    => array_map( 'superslice_request_line', $lines ),
	) );
	if ( ! is_wp_error( $r ) ) {
		delete_transient( 'superslice_offer' );
	}
	return $r;
}

/** The same sum the API runs on a finished slice, without per-printer amounts. */
function superslice_sample_price( array $pricing, $grams = 50, $hours = 3 ) {
	$qty  = array( 'gram' => $grams, 'hour' => $hours, 'order' => 1 );
	$base = 0.0;
	foreach ( $pricing['lines'] as $l ) {
		if ( 'percent' !== $l['basis'] ) {
			$base += $qty[ $l['basis'] ] * (float) $l['amount'];
		}
	}
	$total = $base;
	foreach ( $pricing['lines'] as $l ) {
		if ( 'percent' === $l['basis'] ) {
			$total += $base * (float) $l['amount'] / 100;
		}
	}
	return max( $total, (float) $pricing['minimum'] );
}

function superslice_money( $amount ) {
	return wp_kses_post( wc_price( $amount ) );
}

function superslice_duration( $seconds ) {
	$m = (int) round( $seconds / 60 );
	/* translators: 1: hours, 2: minutes */
	return $m >= 60 ? sprintf( __( '%1$d h %2$02d min', 'superslice' ), intdiv( $m, 60 ), $m % 60 ) : sprintf( /* translators: %d: minutes */ __( '%d min', 'superslice' ), $m );
}

/* ---------- What the setup offers ---------- */

function superslice_material_labels( array $setup ) {
	return array_values( array_unique( wp_list_pluck( $setup['materials'], 'label' ) ) );
}

function superslice_shopper_name( array $setup, $label ) {
	return ! empty( $setup['material_info'][ $label ]['name'] ) ? $setup['material_info'][ $label ]['name'] : $label;
}

/** Materials by label, in the order the copartner picked them, each with its ways: { printer (label), nozzle, material }. */
function superslice_group( array $materials ) {
	$by = array();
	foreach ( $materials as $m ) {
		$by[ $m['label'] ][] = array( 'printer' => superslice_printer_label( $m['printer'] ), 'nozzle' => superslice_nozzle_of( $m['printer'] ), 'material' => $m );
	}
	return $by;
}

/** Printers by model, each with its nozzle sizes, smallest first. */
function superslice_printer_models( array $printers ) {
	$by = array();
	foreach ( $printers as $p ) {
		$label = superslice_printer_label( $p['preset'] );
		$k     = $p['slicer'] . '|' . $label;
		if ( ! isset( $by[ $k ] ) ) {
			$by[ $k ] = array( 'slicer' => $p['slicer'], 'label' => $label, 'own' => ! empty( $p['id'] ), 'nozzles' => array() );
		}
		$by[ $k ]['nozzles'][] = superslice_nozzle_of( $p['preset'] );
		sort( $by[ $k ]['nozzles'], SORT_NUMERIC );
	}
	return array_values( $by );
}

/** A printer choice needs two printers for a material, a nozzle choice two sizes, a plate choice a printer with two plates. */
function superslice_possible_choices( array $setup ) {
	$can = array( 'printer' => false, 'nozzle' => false, 'plate' => false );
	foreach ( superslice_group( $setup['materials'] ) as $ways ) {
		$can['printer'] = $can['printer'] || count( array_unique( wp_list_pluck( $ways, 'printer' ) ) ) > 1;
		$can['nozzle']  = $can['nozzle'] || count( array_unique( wp_list_pluck( $ways, 'nozzle' ) ) ) > 1;
	}
	$plates = array();
	foreach ( $setup['printers'] as $p ) {
		if ( ! isset( $plates[ $p['slicer'] ] ) ) {
			$plates[ $p['slicer'] ] = superslice_printer_plates( $p['slicer'] );
		}
		$preset       = empty( $p['id'] ) ? $p['preset'] : null;
		$can['plate'] = $can['plate'] || ( $preset && isset( $plates[ $p['slicer'] ][ $preset ] ) && count( $plates[ $p['slicer'] ][ $preset ] ) > 1 );
	}
	return $can;
}

/** The infill values shoppers may pick, and the one their list starts on. */
function superslice_infill_offer( array $print ) {
	$infills = $print['infills'] ? array_values( array_intersect( SUPERSLICE_INFILLS, $print['infills'] ) ) : SUPERSLICE_INFILLS;
	$start   = $print['infill'] && in_array( $print['infill'], $infills, true ) ? $print['infill'] : ( in_array( '15', $infills, true ) ? '15' : $infills[0] );
	return array( 'infills' => $infills, 'infill' => $start );
}

function superslice_quote_page_live( array $setup ) {
	return $setup['quote_page_id'] && 'publish' === get_post_status( $setup['quote_page_id'] );
}

/* ---------- Problems a shopper hit that the shop can fix, for Home ---------- */

function superslice_note_problem( $message ) {
	update_option( 'superslice_problem', array( 'message' => mb_substr( sanitize_text_field( (string) $message ), 0, 300 ), 'at' => time() ), false );
}

function superslice_clear_problem() {
	if ( get_option( 'superslice_problem' ) ) {
		delete_option( 'superslice_problem' );
	}
}
