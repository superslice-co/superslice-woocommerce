<?php
// Options: superslice_connection, superslice_setup (mirrors the Shopify app's ShopSetup), superslice_pricing.
defined( 'ABSPATH' ) || exit;

const SUPERSLICE_BASIS = array(
	'gram'    => array( 'label' => 'Per gram of material', 'help' => 'Charged on the filament the print uses, supports included.' ),
	'hour'    => array( 'label' => 'Per hour of printing', 'help' => "Charged on how long your printer takes. Covers power, wear and your machine's time." ),
	'order'   => array( 'label' => 'Once per order', 'help' => 'A fixed fee on every order, such as handling or packing.' ),
	'percent' => array( 'label' => 'Percent on top', 'help' => 'Added on top of the other charges, such as a profit margin.' ),
);

function superslice_connection() {
	$c = get_option( 'superslice_connection' );
	return is_array( $c ) && ! empty( $c['api_key'] ) ? $c : null;
}

function superslice_setup_defaults() {
	return array(
		'slicers'         => array(),
		'printers'        => array(), // [ { slicer, preset, nozzle } ]
		'materials'       => array(), // [ { label, slicer, printer, filament } ], one per printer that prints it
		'material_info'   => array(), // label => { name, colours: [ { name, hex } ] }
		'choices'         => array( 'printer' => false, 'nozzle' => false, 'quality' => false, 'infill' => false, 'supports' => 'auto' ),
		'file_settings'   => 'shop',
		'print_settings'  => array( 'quality' => '', 'qualities' => array(), 'infill' => '', 'infills' => array(), 'support_style' => 'preset', 'build_plate_only' => false ),
		'quotes_per_hour' => 30,
		'completed_at'    => null,
		'test_quoted_at'  => null,
		'guide_dismissed' => false,
		'quote_page_id'   => 0,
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
	update_option( 'superslice_setup', array_merge( superslice_setup(), $patch ), false );
}

function superslice_pricing() {
	$p = get_option( 'superslice_pricing' );
	return array_merge( array( 'minimum' => '0', 'lines' => array() ), is_array( $p ) ? $p : array() );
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

// The same sum the API runs on a finished slice, without per-printer amounts.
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
	return $m >= 60 ? sprintf( '%d h %02d min', intdiv( $m, 60 ), $m % 60 ) : $m . ' min';
}

// One entry per printer and nozzle that prints the material, as the Shopify app stores them.
function superslice_materials_for( array $printers, array $labels ) {
	$out = array();
	foreach ( $labels as $label ) {
		foreach ( $printers as $p ) {
			$out[] = array(
				'label'    => $label,
				'slicer'   => $p['slicer'],
				'printer'  => $p['preset'] . ' ' . $p['nozzle'] . ' nozzle',
				'filament' => $label . ' @' . $p['preset'],
			);
		}
	}
	return $out;
}

function superslice_material_labels( array $setup ) {
	return array_values( array_unique( wp_list_pluck( $setup['materials'], 'label' ) ) );
}

// Printers by model, each with its nozzle sizes, smallest first.
function superslice_printer_models( array $printers ) {
	$by = array();
	foreach ( $printers as $p ) {
		$k = $p['slicer'] . '|' . $p['preset'];
		if ( ! isset( $by[ $k ] ) ) {
			$by[ $k ] = array( 'slicer' => $p['slicer'], 'label' => $p['preset'], 'nozzles' => array() );
		}
		$by[ $k ]['nozzles'][] = $p['nozzle'];
		sort( $by[ $k ]['nozzles'], SORT_NUMERIC );
	}
	return array_values( $by );
}

// A printer choice needs two printers, a nozzle choice two sizes on one printer.
function superslice_possible_choices( array $setup ) {
	$models = superslice_printer_models( $setup['printers'] );
	$sizes  = array_filter( $models, function ( $m ) {
		return count( $m['nozzles'] ) > 1;
	} );
	return array( 'printer' => count( $models ) > 1, 'nozzle' => (bool) $sizes );
}

function superslice_quote_page_live( array $setup ) {
	return $setup['quote_page_id'] && 'publish' === get_post_status( $setup['quote_page_id'] );
}
