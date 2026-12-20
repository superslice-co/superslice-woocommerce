<?php
// A charge's different amounts as a copartner sees them, ported from the Shopify app's pricing.ts. A nozzle size
// covers every printer with that nozzle and a material every printer it's quoted on, so each is one row here and
// several variations in the API. A "kept" row is a variation the plugin can't show as one of these, such as one set
// in the console or for a printer no longer offered: it's saved back unchanged.
//
// A case: { on: nozzle, size } | { on: printer, printer } | { on: material, label } | { on: colour, name } | { on: kept, variation },
// each with an amount.
defined( 'ABSPATH' ) || exit;

// The quote box sends the shopper's colour as this metadata key, so a metadata variation on it prices a colour.
const SUPERSLICE_COLOUR_KEY = 'colour';

/** What the shop offers, as far as pricing needs it. */
function superslice_price_offer( array $setup ) {
	$colours = array();
	foreach ( $setup['material_info'] as $info ) {
		foreach ( isset( $info['colours'] ) ? (array) $info['colours'] : array() as $c ) {
			$colours[ $c['name'] ] = true;
		}
	}
	return array( 'printers' => $setup['printers'], 'materials' => $setup['materials'], 'colours' => array_keys( $colours ) );
}

function superslice_printer_key( array $p ) {
	return ! empty( $p['id'] ) ? $p['id'] : $p['slicer'] . '|' . $p['preset'];
}

function superslice_filament_key( array $m ) {
	return ! empty( $m['filament_id'] ) ? $m['filament_id'] : $m['slicer'] . '|' . $m['filament'];
}

function superslice_variation_key( array $v ) {
	return ! empty( $v['preset_id'] ) ? $v['preset_id'] : $v['slicer'] . '|' . $v['preset'];
}

function superslice_sizes( array $o ) {
	$s = array_values( array_unique( array_map( function ( $p ) {
		return superslice_nozzle_of( $p['preset'] );
	}, $o['printers'] ) ) );
	sort( $s );
	return $s;
}

/** The rows a copartner can add to a charge, key => label. A nozzle size only when there are two. */
function superslice_case_options( array $o ) {
	$out   = array();
	$sizes = superslice_sizes( $o );
	if ( count( $sizes ) > 1 ) {
		foreach ( $sizes as $size ) {
			/* translators: %s: nozzle size in mm */
			$out[ 'nozzle:' . $size ] = sprintf( __( 'Any printer with a %s mm nozzle', 'superslice' ), $size );
		}
	}
	foreach ( $o['printers'] as $p ) {
		$out[ 'printer:' . superslice_printer_key( $p ) ] = superslice_printer_name( $p['preset'] );
	}
	foreach ( array_unique( wp_list_pluck( $o['materials'], 'label' ) ) as $label ) {
		$out[ 'material:' . $label ] = $label;
	}
	foreach ( $o['colours'] as $name ) {
		/* translators: %s: colour name */
		$out[ 'colour:' . $name ] = sprintf( __( 'Colour: %s', 'superslice' ), $name );
	}
	return $out;
}

function superslice_case_key( array $c ) {
	switch ( $c['on'] ) {
		case 'nozzle':
			return 'nozzle:' . $c['size'];
		case 'printer':
			return 'printer:' . superslice_printer_key( $c['printer'] );
		case 'material':
			return 'material:' . $c['label'];
		case 'colour':
			return 'colour:' . $c['name'];
	}
	return 'kept';
}

/** A case from its option key, or null for a key the shop no longer offers. */
function superslice_case_from_key( $key, $amount, array $o ) {
	list( $on, $rest ) = array_pad( explode( ':', $key, 2 ), 2, '' );
	if ( 'nozzle' === $on && in_array( $rest, superslice_sizes( $o ), true ) ) {
		return array( 'on' => 'nozzle', 'size' => $rest, 'amount' => $amount );
	}
	if ( 'printer' === $on ) {
		foreach ( $o['printers'] as $p ) {
			if ( superslice_printer_key( $p ) === $rest ) {
				return array( 'on' => 'printer', 'printer' => $p, 'amount' => $amount );
			}
		}
	}
	if ( 'material' === $on && in_array( $rest, wp_list_pluck( $o['materials'], 'label' ), true ) ) {
		return array( 'on' => 'material', 'label' => $rest, 'amount' => $amount );
	}
	if ( 'colour' === $on && in_array( $rest, $o['colours'], true ) ) {
		return array( 'on' => 'colour', 'name' => $rest, 'amount' => $amount );
	}
	return null;
}

/** What a kept variation applies to, in words a copartner knows. */
function superslice_kept_label( array $v, array $o ) {
	switch ( $v['kind'] ) {
		case 'machine':
			return superslice_printer_name( $v['preset'] );
		case 'filament':
			foreach ( $o['materials'] as $m ) {
				if ( superslice_filament_key( $m ) === superslice_variation_key( $v ) ) {
					/* translators: 1: material, 2: printer */
					return sprintf( __( '%1$s on %2$s', 'superslice' ), $m['label'], superslice_printer_name( $m['printer'] ) );
				}
			}
			return preg_replace( '/ @.*$/', '', $v['preset'] );
		case 'process':
			/* translators: %s: print quality */
			return sprintf( __( 'Quality %s', 'superslice' ), superslice_quality_label( $v['preset'] ) );
		case 'supports':
			/* translators: %s: on or off */
			return sprintf( __( 'Supports %s', 'superslice' ), $v['value'] );
		case 'setting':
			if ( SUPERSLICE_INFILL_KEY[ $v['slicer'] ] === $v['key'] ) {
				/* translators: %s: infill, like 15% */
				return sprintf( __( 'Infill %s', 'superslice' ), $v['value'] );
			}
			/* translators: 1: setting, 2: value */
			return sprintf( __( 'Setting %1$s = %2$s', 'superslice' ), $v['key'], $v['value'] );
	}
	/* translators: 1: order detail, 2: value */
	return sprintf( __( 'Order detail %1$s = %2$s', 'superslice' ), $v['key'], $v['value'] );
}

/**
 * The API's variations as rows. Variations with one amount that together cover a nozzle size or a material become
 * one row; a machine variation for a printer the shop offers becomes a printer row; the rest are kept as they are.
 */
function superslice_to_cases( array $variations, array $o ) {
	$used  = array();
	$cases = array();
	$cover = function ( $kind, $amount, array $keys ) use ( $variations, &$used ) {
		$hits = array();
		foreach ( $variations as $j => $v ) {
			if ( empty( $used[ $j ] ) && isset( $v['preset'] ) && $v['kind'] === $kind && $v['amount'] === $amount && in_array( superslice_variation_key( $v ), $keys, true ) ) {
				$hits[ $j ] = superslice_variation_key( $v );
			}
		}
		return $keys && count( array_unique( $hits ) ) === count( array_unique( $keys ) ) ? array_keys( $hits ) : null;
	};
	foreach ( $variations as $i => $v ) {
		if ( ! empty( $used[ $i ] ) ) {
			continue;
		}
		$hits = null;
		$row  = array( 'on' => 'kept', 'variation' => $v, 'amount' => $v['amount'] );
		if ( 'machine' === $v['kind'] ) {
			$size = superslice_nozzle_of( $v['preset'] );
			// A size only one printer has reads the same as that printer, so it shows as the printer.
			$same = array();
			foreach ( $o['printers'] as $p ) {
				if ( superslice_nozzle_of( $p['preset'] ) === $size ) {
					$same[] = superslice_printer_key( $p );
				}
			}
			$hits = count( superslice_sizes( $o ) ) > 1 && count( $same ) > 1 ? $cover( 'machine', $v['amount'], $same ) : null;
			if ( $hits ) {
				$row = array( 'on' => 'nozzle', 'size' => $size, 'amount' => $v['amount'] );
			} else {
				foreach ( $o['printers'] as $p ) {
					if ( superslice_printer_key( $p ) === superslice_variation_key( $v ) ) {
						$row = array( 'on' => 'printer', 'printer' => $p, 'amount' => $v['amount'] );
					}
				}
			}
		} elseif ( 'filament' === $v['kind'] ) {
			$label = null;
			foreach ( $o['materials'] as $m ) {
				if ( superslice_filament_key( $m ) === superslice_variation_key( $v ) ) {
					$label = $m['label'];
				}
			}
			if ( null !== $label ) {
				$keys = array();
				foreach ( $o['materials'] as $m ) {
					if ( $m['label'] === $label ) {
						$keys[] = superslice_filament_key( $m );
					}
				}
				$hits = $cover( 'filament', $v['amount'], $keys );
				if ( $hits ) {
					$row = array( 'on' => 'material', 'label' => $label, 'amount' => $v['amount'] );
				}
			}
		} elseif ( 'metadata' === $v['kind'] && SUPERSLICE_COLOUR_KEY === $v['key'] && in_array( $v['value'], $o['colours'], true ) ) {
			$row = array( 'on' => 'colour', 'name' => $v['value'], 'amount' => $v['amount'] );
		}
		foreach ( $hits ? $hits : array( $i ) as $j ) {
			$used[ $j ] = true;
		}
		$cases[] = $row;
	}
	return $cases;
}

/** Rows back to API variations for the shop's current printers and materials. A later duplicate is dropped: the first row wins. */
function superslice_to_variations( array $cases, array $o ) {
	$seen = array();
	$out  = array();
	foreach ( $cases as $c ) {
		$list = array();
		if ( 'nozzle' === $c['on'] ) {
			foreach ( $o['printers'] as $p ) {
				if ( superslice_nozzle_of( $p['preset'] ) === $c['size'] ) {
					$list[] = superslice_machine_variation( $p, $c['amount'] );
				}
			}
		} elseif ( 'printer' === $c['on'] ) {
			$list[] = superslice_machine_variation( $c['printer'], $c['amount'] );
		} elseif ( 'material' === $c['on'] ) {
			foreach ( $o['materials'] as $m ) {
				if ( $m['label'] === $c['label'] ) {
					$list[] = array( 'kind' => 'filament', 'slicer' => $m['slicer'], 'amount' => $c['amount'], 'preset' => $m['filament'], 'preset_id' => ! empty( $m['filament_id'] ) ? $m['filament_id'] : null );
				}
			}
		} elseif ( 'colour' === $c['on'] ) {
			$list[] = array( 'kind' => 'metadata', 'key' => SUPERSLICE_COLOUR_KEY, 'value' => $c['name'], 'amount' => $c['amount'] );
		} else {
			$list[] = array_merge( $c['variation'], array( 'amount' => $c['amount'] ) );
		}
		foreach ( $list as $v ) {
			$k = isset( $v['preset'] ) ? $v['kind'] . '|' . superslice_variation_key( $v ) : wp_json_encode( array_merge( $v, array( 'amount' => '' ) ) );
			if ( ! isset( $seen[ $k ] ) ) {
				$seen[ $k ] = true;
				$out[]      = $v;
			}
		}
	}
	return $out;
}

function superslice_machine_variation( array $p, $amount ) {
	return array( 'kind' => 'machine', 'slicer' => $p['slicer'], 'amount' => $amount, 'preset' => $p['preset'], 'preset_id' => ! empty( $p['id'] ) ? $p['id'] : null );
}

/** GET returns a preset variation with its name and id; PUT takes the id for the shop's own presets, else the name. */
function superslice_request_line( array $l ) {
	$vars = array();
	foreach ( isset( $l['variations'] ) ? $l['variations'] : array() as $v ) {
		if ( isset( $v['preset'] ) ) {
			$r = array( 'kind' => $v['kind'], 'slicer' => $v['slicer'], 'amount' => $v['amount'] );
			if ( ! empty( $v['preset_id'] ) ) {
				$r['preset_id'] = $v['preset_id'];
			} else {
				$r['preset'] = $v['preset'];
			}
			$v = $r;
		}
		$vars[] = $v;
	}
	return array( 'name' => $l['name'], 'basis' => $l['basis'], 'amount' => $l['amount'], 'variations' => $vars );
}

/** The case keys that fit a print of this material, for the example price: the first row that fits wins, as in the API. */
function superslice_fitting_keys( array $m ) {
	return array(
		'nozzle:' . superslice_nozzle_of( $m['printer'] ),
		'printer:' . superslice_printer_key( array( 'id' => $m['printer_id'], 'slicer' => $m['slicer'], 'preset' => $m['printer'] ) ),
		'material:' . $m['label'],
	);
}

/** The API's reasons for refusing prices, in a copartner's words. */
function superslice_price_error( WP_Error $e ) {
	if ( 400 !== superslice_error_status( $e ) ) {
		return superslice_api_message( $e );
	}
	$errors = (array) $e->get_error_data()['errors'];
	$text   = implode( ' ', array_map( function ( $x ) {
		return $x['path'] . ' ' . $x['message'];
	}, $errors ) ) . ' ' . $e->get_error_message();
	if ( preg_match( '/decimal|whole number/', $text ) ) {
		return __( 'Some amounts have too many decimal places for your currency. Round them and save again.', 'superslice' );
	}
	if ( false !== strpos( $text, 'two lines are named' ) ) {
		return __( 'Two charges have the same name. Give each charge its own name.', 'superslice' );
	}
	if ( false !== strpos( $text, 'preset' ) ) {
		return __( 'A different amount points at a printer or material you no longer offer. Remove that row and save again.', 'superslice' );
	}
	return __( "We couldn't save your prices. Check every amount is a number and try again.", 'superslice' );
}
