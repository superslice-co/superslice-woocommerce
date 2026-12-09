<?php
// The built-in printers, materials and qualities a shop picks from, read from the release its slices run on and
// named the way a shop owner says them: "Bambu Lab P1S", "Bambu PLA Basic". Ported from the Shopify app's catalogue.
defined( 'ABSPATH' ) || exit;

const SUPERSLICE_INFILLS = array( '10', '15', '20', '30', '50', '100' );

// ponytail: verified on Bambu Studio; OrcaSlicer and its forks Creality Print and ElegooSlicer use the same key, unprobed.
const SUPERSLICE_INFILL_KEY = array(
	'bambu-studio'   => 'sparse_infill_density',
	'creality-print' => 'sparse_infill_density',
	'elegoo-slicer'  => 'sparse_infill_density',
	'orca-slicer'    => 'sparse_infill_density',
	'prusa-slicer'   => 'fill_density',
);

function superslice_slicers() {
	return array(
		'bambu-studio'   => array( 'label' => 'Bambu Studio', 'hint' => __( 'For Bambu Lab printers', 'superslice' ) ),
		'prusa-slicer'   => array( 'label' => 'PrusaSlicer', 'hint' => __( 'For Prusa and many other printers', 'superslice' ) ),
		'creality-print' => array( 'label' => 'Creality Print', 'hint' => __( 'For Creality printers', 'superslice' ) ),
		'elegoo-slicer'  => array( 'label' => 'ElegooSlicer', 'hint' => __( 'For Elegoo printers', 'superslice' ) ),
		'orca-slicer'    => array( 'label' => 'OrcaSlicer', 'hint' => __( 'For Voron, Qidi and many other printers', 'superslice' ) ),
	);
}

function superslice_slicer_label( $id ) {
	$s = superslice_slicers();
	return isset( $s[ $id ] ) ? $s[ $id ]['label'] : $id;
}

/** "Bambu Lab P1S 0.4 nozzle" → "0.4". */
function superslice_nozzle_of( $preset ) {
	return preg_match( '/(\d\.\d+) ?nozzle/', $preset, $m ) ? $m[1] : '0.4';
}

/** "Bambu Lab P1S 0.4 nozzle" → "Bambu Lab P1S". */
function superslice_printer_label( $preset ) {
	return trim( preg_replace( '/ ?\d\.\d+ ?nozzle/', '', $preset ) );
}

/** "0.20mm Standard @BBL P1S" → "0.20mm Standard". */
function superslice_quality_label( $process ) {
	return preg_replace( '/ @.*$/', '', $process );
}

/** A printer as copartners name it: "Bambu Lab P1S, 0.6 mm nozzle". */
function superslice_printer_name( $preset ) {
	/* translators: 1: printer model, 2: nozzle size in mm */
	return sprintf( __( '%1$s, %2$s mm nozzle', 'superslice' ), superslice_printer_label( $preset ), superslice_nozzle_of( $preset ) );
}

/** The slicer's name for a support style: PrusaSlicer calls tree supports organic, and snug is its closest to normal. */
function superslice_support_type( $slicer, $style ) {
	if ( 'preset' === $style ) {
		return null;
	}
	if ( 'prusa-slicer' === $slicer ) {
		return 'tree' === $style ? 'organic' : 'snug';
	}
	return $style;
}

/* ---------- Reads ---------- */

/**
 * The organisation's default release for the slicer: a slice sent without engine_release runs on it, so the choices
 * shown match what quotes slice with.
 */
function superslice_default_release( $slicer ) {
	$r = superslice_get( '/v1/slicers' );
	if ( is_wp_error( $r ) ) {
		return $r;
	}
	foreach ( $r['data'] as $s ) {
		if ( $s['slicer'] === $slicer && ! empty( $s['default_engine_release'] ) ) {
			return $s['default_engine_release'];
		}
	}
	return superslice_api_error( 400, 'slicer_off', superslice_slicer_label( $slicer ) . ' is turned off for this organisation' );
}

function superslice_engine_get( $slicer, $what, $printer = null ) {
	$release = superslice_default_release( $slicer );
	if ( is_wp_error( $release ) ) {
		return $release;
	}
	$path = '/v1/engines/' . rawurlencode( $release ) . '/' . $what . ( null === $printer ? '' : '?printer=' . rawurlencode( $printer ) );
	$r    = superslice_get( $path );
	return is_wp_error( $r ) ? $r : $r['data'];
}

/** The shop's own uploaded profiles. */
function superslice_own_presets() {
	$r = superslice_get( '/v1/presets' );
	return is_wp_error( $r ) ? $r : $r['data'];
}

function superslice_usable( array $p, $slicer, $kind ) {
	return $p['slicer'] === $slicer && $p['kind'] === $kind && 'failed' !== $p['status'];
}

/** The built-in preset a shop's own preset was made from, or $name for a built-in one: catalogue lookups only know built-in names. */
function superslice_base_name( array $own, $id, $name ) {
	if ( $id ) {
		foreach ( $own as $o ) {
			if ( $o['id'] === $id ) {
				return $o['base'];
			}
		}
	}
	return $name;
}

/**
 * One entry per printer model, with its nozzle sizes: { model, label, nozzles: [ { size, preset } ], default_preset, own_id }.
 * The shop's own printers come first.
 */
function superslice_catalogue_printers( $slicer, array $own ) {
	$rows = superslice_engine_get( $slicer, 'printers' );
	if ( is_wp_error( $rows ) ) {
		return $rows;
	}
	$mine = array();
	foreach ( $own as $p ) {
		if ( superslice_usable( $p, $slicer, 'machine' ) ) {
			$mine[] = array( 'model' => 'own:' . $p['id'], 'label' => $p['name'], 'nozzles' => array( array( 'size' => superslice_nozzle_of( $p['name'] ), 'preset' => $p['name'] ) ), 'default_preset' => $p['name'], 'own_id' => $p['id'] );
		}
	}
	$by = array();
	foreach ( $rows as $r ) {
		if ( empty( $r['unsupported'] ) ) {
			$by[ $r['printer_model'] ? $r['printer_model'] : $r['name'] ][] = $r;
		}
	}
	$built = array();
	foreach ( $by as $model => $list ) {
		$nozzles = array_map( function ( $r ) {
			return array( 'size' => superslice_nozzle_of( $r['name'] ), 'preset' => $r['name'] );
		}, $list );
		usort( $nozzles, function ( $a, $b ) {
			return (float) $a['size'] <=> (float) $b['size'];
		} );
		$labels = array_map( function ( $r ) {
			return superslice_printer_label( $r['name'] );
		}, $list );
		usort( $labels, function ( $a, $b ) {
			return strlen( $a ) - strlen( $b );
		} );
		$default = $nozzles[0]['preset'];
		foreach ( $nozzles as $n ) {
			if ( '0.4' === $n['size'] ) {
				$default = $n['preset'];
			}
		}
		$built[] = array( 'model' => $model, 'label' => $labels[0], 'nozzles' => $nozzles, 'default_preset' => $default, 'own_id' => null );
	}
	usort( $built, function ( $a, $b ) {
		return strcasecmp( $a['label'], $b['label'] );
	} );
	return array_merge( $mine, $built );
}

/** Each printer preset's bed plates on the slicer's release: "Bambu Lab P1S 0.4 nozzle" → [ "Cool Plate", … ]. */
function superslice_printer_plates( $slicer ) {
	$rows = superslice_engine_get( $slicer, 'printers' );
	if ( is_wp_error( $rows ) ) {
		return array();
	}
	$out = array();
	foreach ( $rows as $r ) {
		$out[ $r['name'] ] = $r['plate_types'] ? $r['plate_types'] : array();
	}
	return $out;
}

/**
 * What a quote on this printer starts from: the print settings its slicer opens with and the bed plates it can print
 * $filament on, Textured PEI first choice. Built-in names only: a shop's own preset goes by its base.
 */
function superslice_printer_defaults( $slicer, $printer, $filament = null ) {
	$rows = superslice_engine_get( $slicer, 'printers' );
	$row  = null;
	foreach ( is_wp_error( $rows ) ? array() : $rows as $r ) {
		if ( $r['name'] === $printer ) {
			$row = $r;
		}
	}
	$plates = $row && $row['plate_types'] ? $row['plate_types'] : array();
	if ( $filament && $plates ) {
		$filaments = superslice_engine_get( $slicer, 'filaments', $printer );
		foreach ( is_wp_error( $filaments ) ? array() : $filaments as $f ) {
			if ( $f['name'] === $filament && is_array( $f['plate_types'] ) ) {
				$plates = array_values( array_intersect( $plates, $f['plate_types'] ) );
			}
		}
	}
	return array(
		'process' => $row ? $row['default_process'] : null,
		'plate'   => in_array( 'Textured PEI Plate', $plates, true ) ? 'Textured PEI Plate' : ( $plates ? $plates[0] : null ),
		'plates'  => $plates,
	);
}

/**
 * Every material the shop's printers can print, once per printer that prints it, in the shop's printer order: the
 * first entry of a material is the printer it's quoted on unless a shopper picks another.
 */
function superslice_materials_for( array $picked, array $own ) {
	$all = array();
	foreach ( $picked as $order => $p ) {
		$base = superslice_base_name( $own, isset( $p['id'] ) ? $p['id'] : null, $p['preset'] );
		$list = superslice_engine_get( $p['slicer'], 'filaments', $base );
		if ( is_wp_error( $list ) ) {
			return $list;
		}
		$names   = wp_list_pluck( $list, 'name' );
		$entries = array();
		foreach ( $list as $f ) {
			$entries[ preg_replace( '/ @.*$/', '', $f['name'] ) ] = array( 'preset' => $f['name'], 'id' => null );
		}
		// A material of the shop's own fits the printers its base fits, and wins over a built-in one of the same name.
		foreach ( $own as $o ) {
			if ( superslice_usable( $o, $p['slicer'], 'filament' ) && in_array( $o['base'], $names, true ) ) {
				$entries[ $o['name'] ] = array( 'preset' => $o['name'], 'id' => $o['id'] );
			}
		}
		foreach ( $entries as $label => $e ) {
			$all[] = array(
				'label'       => (string) $label,
				'slicer'      => $p['slicer'],
				'printer'     => $p['preset'],
				'printer_id'  => isset( $p['id'] ) ? $p['id'] : null,
				'filament'    => $e['preset'],
				'filament_id' => $e['id'],
				'order'       => $order,
			);
		}
	}
	$rank = function ( $m ) {
		return $m['filament_id'] ? 0 : ( 0 === strpos( $m['label'], 'Generic ' ) ? 1 : 2 );
	};
	usort( $all, function ( $a, $b ) use ( $rank ) {
		return array( $rank( $a ), strcasecmp( $a['label'], $b['label'] ), $a['order'] ) <=> array( $rank( $b ), 0, $b['order'] );
	} );
	return array_map( function ( $m ) {
		unset( $m['order'] );
		return $m;
	}, $all );
}

/**
 * The qualities a printer can print with, as { value, label }: value is what a slice sends (a built-in name, or the id
 * of the shop's own print-settings profile), label what people see. The shop's own profiles first.
 */
function superslice_qualities( $slicer, $printer, array $own ) {
	$list = superslice_engine_get( $slicer, 'processes', $printer );
	if ( is_wp_error( $list ) ) {
		return array();
	}
	$names = wp_list_pluck( $list, 'name' );
	$out   = array();
	foreach ( $own as $o ) {
		if ( superslice_usable( $o, $slicer, 'process' ) && in_array( $o['base'], $names, true ) ) {
			$out[] = array( 'value' => $o['id'], 'label' => $o['name'] );
		}
	}
	foreach ( $names as $n ) {
		$out[] = array( 'value' => $n, 'label' => superslice_quality_label( $n ) );
	}
	return $out;
}

/** Every quality any of the shop's printers has, by label: its own profiles, then finest first. */
function superslice_quality_labels( array $setup, array $own ) {
	$labels = array();
	foreach ( $setup['printers'] as $p ) {
		foreach ( superslice_qualities( $p['slicer'], superslice_base_name( $own, isset( $p['id'] ) ? $p['id'] : null, $p['preset'] ), $own ) as $q ) {
			$labels[ $q['label'] ] = true;
		}
	}
	$mine   = wp_list_pluck( $own, 'name' );
	$labels = array_keys( $labels );
	usort( $labels, function ( $a, $b ) use ( $mine ) {
		return array( (int) ! in_array( $a, $mine, true ), (float) $a, $a ) <=> array( (int) ! in_array( $b, $mine, true ), (float) $b, $b );
	} );
	return $labels;
}

/** A process value naming the shop's own profile, which the API takes by id. */
function superslice_process_ref( $value ) {
	return 0 === strpos( $value, 'pst_' ) ? array( 'preset_id' => $value ) : $value;
}

/* ---------- Fixed lists ---------- */

/** Material families, in the order shops look for them, name => rule. The first rule that matches a label wins. */
function superslice_families() {
	return array(
		__( 'Carbon and glass fibre', 'superslice' ) => '/[- ](CF|GF)\b|\b(CF|GF)$/i',
		__( 'Support', 'superslice' )                => '/\b(PVA|BVOH|HIPS)\b|support/i',
		__( 'Flexible', 'superslice' )               => '/\b(TPU|TPE|EVA)\b|flex/i',
		'PLA'                                        => '/\bPLA\b/i',
		'PETG'                                       => '/\b(PETG|PCTG|PET)\b/i',
		__( 'ABS and ASA', 'superslice' )            => '/\b(ABS|ASA)\b/i',
		__( 'Nylon', 'superslice' )                  => '/\b(PA|PA6|PA12|PPA|nylon)\b/i',
		__( 'Polycarbonate', 'superslice' )          => '/\bPC\b/i',
	);
}

function superslice_family_of( $label ) {
	foreach ( superslice_families() as $name => $re ) {
		if ( preg_match( $re, $label ) ) {
			return $name;
		}
	}
	return __( 'Other', 'superslice' );
}

/** Colours most filament comes in, for one-click adding. */
function superslice_common_colours() {
	return array(
		__( 'Black', 'superslice' )  => '#1a1a1a',
		__( 'White', 'superslice' )  => '#f7f7f7',
		__( 'Grey', 'superslice' )   => '#8a8a8a',
		__( 'Silver', 'superslice' ) => '#c0c4c8',
		__( 'Red', 'superslice' )    => '#d0312d',
		__( 'Orange', 'superslice' ) => '#f28c28',
		__( 'Yellow', 'superslice' ) => '#f5d132',
		__( 'Green', 'superslice' )  => '#3a9d4a',
		__( 'Blue', 'superslice' )   => '#2a5db0',
		__( 'Purple', 'superslice' ) => '#7b4bb7',
		__( 'Pink', 'superslice' )   => '#f4a7b9',
		__( 'Brown', 'superslice' )  => '#7a5230',
	);
}

// Same starting prices as the Shopify app. Other currencies start empty.
function superslice_price_defaults( $currency ) {
	$d   = array(
		'USD' => array( '0.10', '1.50', '5.00' ),
		'EUR' => array( '0.10', '1.50', '5.00' ),
		'GBP' => array( '0.08', '1.20', '4.00' ),
		'AUD' => array( '0.15', '2.20', '8.00' ),
		'CAD' => array( '0.14', '2.00', '7.00' ),
		'IDR' => array( '1000', '15000', '50000' ),
	);
	$row = isset( $d[ $currency ] ) ? $d[ $currency ] : array( '', '', '' );
	return array( 'gram' => $row[0], 'hour' => $row[1], 'minimum' => $row[2] );
}

/** Digits after the point in a currency's minor unit, as the API counts them (ICU, through Intl). */
function superslice_minor_digits( $currency ) {
	$zero  = array( 'AFN', 'ALL', 'BIF', 'CLP', 'COP', 'DJF', 'GNF', 'HUF', 'IDR', 'IQD', 'IRR', 'ISK', 'JPY', 'KMF', 'KPW', 'KRW', 'LAK', 'LBP', 'MGA', 'MMK', 'PYG', 'RWF', 'SLL', 'SOS', 'SYP', 'UGX', 'VND', 'VUV', 'XAF', 'XOF', 'XPF', 'YER' );
	$three = array( 'BHD', 'JOD', 'KWD', 'LYD', 'OMR', 'TND' );
	return in_array( $currency, $zero, true ) ? 0 : ( in_array( $currency, $three, true ) ? 3 : 2 );
}

function superslice_from_minor( $minor, $currency ) {
	return $minor / pow( 10, superslice_minor_digits( $currency ) );
}
