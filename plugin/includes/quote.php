<?php
// Quotes: what the quote box offers, how a shopper's picks become a slice, and the quote the cart sells. Ported from
// the Shopify app's storefront.server.ts, quote.server.ts and order-lines.ts. The storefront and the admin's test
// quote both price through superslice_start_quote, so they can't drift apart.
defined( 'ABSPATH' ) || exit;

const SUPERSLICE_EXTENSIONS = array( 'stl', '3mf' );
const SUPERSLICE_QUOTE_TTL  = WEEK_IN_SECONDS;
const SUPERSLICE_UNITS      = array( 'mm' => 1, 'cm' => 10, 'in' => 25.4 );

/**
 * The largest file the API takes, or the server's own upload limit when that is lower, or a quarter of PHP's memory
 * limit, since a file is read and rebuilt in memory.
 */
function superslice_max_bytes() {
	$memory = wp_convert_hr_to_bytes( (string) ini_get( 'memory_limit' ) );
	return (int) min( 95000000, wp_max_upload_size(), $memory > 0 ? $memory / 4 : PHP_INT_MAX );
}

/** What a shopper is told when something stops them. */
function superslice_shopper_error( $code ) {
	$mb = number_format_i18n( floor( superslice_max_bytes() / MB_IN_BYTES ) );
	$e  = array(
		'refresh'     => __( 'This page needs a refresh. Reload it and try again.', 'superslice' ),
		'no_file'     => __( 'Choose a 3D file first.', 'superslice' ),
		'wrong_type'  => __( 'Upload an .stl or .3mf file. Most 3D programs can export one.', 'superslice' ),
		/* translators: %s: size in MB */
		'too_big'     => sprintf( __( 'That file is over %s MB. Try exporting it with fewer triangles.', 'superslice' ), $mb ),
		'size_range'  => __( 'Choose a size between 10% and 1000%.', 'superslice' ),
		'busy_store'  => __( 'Lots of files are being priced right now. Try again in a little while, or contact the shop.', 'superslice' ),
		'busy'        => __( "We're busy right now. Try again in a minute.", 'superslice' ),
		'unavailable' => __( "Instant quotes aren't available right now. Please contact the shop for a price.", 'superslice' ),
		'file_failed' => __( "We couldn't price this file. It may be broken or too big for the printer. Try another file.", 'superslice' ),
		'not_found'   => __( 'Quote not found. Reload the page and try again.', 'superslice' ),
		'expired'     => __( 'This price has expired. Upload your file again for a fresh price.', 'superslice' ),
	);
	return $e[ $code ];
}

/* ---------- What the box offers ---------- */

/**
 * Null while the shop can't price yet. One setup per printer preset; a material lists the setups it prints on as
 * `ways`, and per way the plates it allows when shoppers pick the plate and the material rules some out (an index
 * into plateSets, null for all). Rebuilt at most every 5 minutes, or when the setup or prices are saved.
 */
function superslice_offer() {
	$setup = superslice_setup();
	if ( ! superslice_connected() || ! $setup['completed_at'] || ! $setup['materials'] ) {
		return null;
	}
	$saved = isset( $setup['saved_at'] ) ? (string) $setup['saved_at'] : '';
	$hit   = get_transient( 'superslice_offer' );
	if ( is_array( $hit ) && $hit['saved'] === $saved ) {
		return $hit['offer'];
	}
	$offer = superslice_build_offer( $setup );
	if ( is_wp_error( $offer ) ) {
		// Remembered for a minute, so shoppers' pages don't each wait on Superslice while it can't answer.
		set_transient( 'superslice_offer', array( 'saved' => $saved, 'offer' => null ), MINUTE_IN_SECONDS );
		return null;
	}
	set_transient( 'superslice_offer', array( 'saved' => $saved, 'offer' => $offer ), 5 * MINUTE_IN_SECONDS );
	return $offer;
}

function superslice_build_offer( array $setup ) {
	$pricing = superslice_pricing();
	if ( is_wp_error( $pricing ) ) {
		return $pricing;
	}
	if ( ! $pricing || ! $pricing['enabled'] || ! $pricing['lines'] || superslice_currency() !== $pricing['currency'] ) {
		return null;
	}
	$own = superslice_own_presets();
	if ( is_wp_error( $own ) ) {
		return $own;
	}
	$choices = $setup['choices'];
	$print   = $setup['print_settings'];
	$grouped = superslice_group( $setup['materials'] );
	$index   = array();
	$setups  = array();
	foreach ( $grouped as $ways ) {
		foreach ( $ways as $w ) {
			$k = $w['material']['slicer'] . '|' . $w['material']['printer'];
			if ( isset( $index[ $k ] ) ) {
				continue;
			}
			$index[ $k ] = count( $setups );
			$s           = array( 'printer' => $w['printer'], 'nozzle' => $w['nozzle'], 'quality' => null, 'qualities' => array(), 'plate' => null, 'plates' => array() );
			if ( $choices['quality'] || $choices['plate'] ) {
				$m        = $w['material'];
				$base     = superslice_base_name( $own, $m['printer_id'], $m['printer'] );
				$defaults = superslice_printer_defaults( $m['slicer'], $base );
				if ( $choices['quality'] ) {
					// The shop's quality starts the list where this printer has it, and stays offered even when left off the list.
					$all   = superslice_qualities( $m['slicer'], $base, $own );
					$start = $defaults['process'];
					foreach ( $all as $q ) {
						if ( $q['label'] === $print['quality'] ) {
							$start = $q['value'];
						}
					}
					$s['quality']   = $start;
					$s['qualities'] = array_values( array_filter( $all, function ( $q ) use ( $start, $print ) {
						return $q['value'] === $start || ! $print['qualities'] || in_array( $q['label'], $print['qualities'], true );
					} ) );
				}
				if ( $choices['plate'] ) {
					$s['plate']  = $defaults['plate'];
					$s['plates'] = $defaults['plates'];
				}
			}
			$setups[] = $s;
		}
	}
	$plate_sets = array();
	$materials  = array();
	foreach ( $grouped as $label => $ways ) {
		$at     = array();
		$plates = array();
		foreach ( $ways as $i => $w ) {
			$m    = $w['material'];
			$at[] = $index[ $m['slicer'] . '|' . $m['printer'] ];
			if ( $choices['plate'] ) {
				$fits = superslice_printer_defaults( $m['slicer'], superslice_base_name( $own, $m['printer_id'], $m['printer'] ), superslice_base_name( $own, $m['filament_id'], $m['filament'] ) )['plates'];
				if ( count( $fits ) === count( $setups[ $at[ $i ] ]['plates'] ) ) {
					$plates[] = null;
				} else {
					$k = array_search( $fits, $plate_sets, true );
					if ( false === $k ) {
						$k            = count( $plate_sets );
						$plate_sets[] = $fits;
					}
					$plates[] = $k;
				}
			}
		}
		$entry = array(
			'label'   => (string) $label,
			'name'    => superslice_shopper_name( $setup, $label ),
			'colours' => array_values( isset( $setup['material_info'][ $label ]['colours'] ) ? (array) $setup['material_info'][ $label ]['colours'] : array() ),
			'ways'    => $at,
		);
		if ( array_filter( $plates, 'is_int' ) ) {
			$entry['plates'] = $plates;
		}
		$materials[] = $entry;
	}
	return array_merge(
		array(
			'choices'      => $choices,
			'fileSettings' => $setup['file_settings'],
			'setups'       => $setups,
			'materials'    => $materials,
			'plateSets'    => $plate_sets,
		),
		superslice_infill_offer( $print )
	);
}

function superslice_plates_of( array $offer, array $material, $i ) {
	$set = isset( $material['plates'][ $i ] ) ? $material['plates'][ $i ] : null;
	return null === $set ? $offer['setups'][ $material['ways'][ $i ] ]['plates'] : $offer['plateSets'][ $set ];
}

/** The way a shopper's printer and nozzle land on, among a material's ways; the first when they picked nothing that fits. */
function superslice_way_index( array $offer, array $material, $printer, $nozzle ) {
	$c = $offer['choices'];
	foreach ( $material['ways'] as $i => $at ) {
		$s  = $offer['setups'][ $at ];
		$pm = ! $c['printer'] || $s['printer'] === $printer;
		$nm = ! $c['nozzle'] || $s['nozzle'] === $nozzle;
		if ( $pm && $nm ) {
			return $i;
		}
	}
	return 0;
}

/**
 * The box's fields as a quote: the material the picks land on, the picks the shop allows, and what to store on the
 * quote's metadata so the order reads back what was priced rather than what a browser sends later.
 * $field reads one submitted field as a string. Returns { material, picks, metadata, scale }; scale null is out of range.
 */
function superslice_quote_from_fields( array $setup, array $offer, $field, $filename, $source ) {
	$choices  = $offer['choices'];
	$grouped  = superslice_group( $setup['materials'] );
	$material = $offer['materials'][0];
	foreach ( $offer['materials'] as $m ) {
		if ( $m['label'] === $field( 'material' ) ) {
			$material = $m;
		}
	}
	$i         = superslice_way_index( $offer, $material, $field( 'printer' ), $field( 'nozzle' ) );
	$way       = $offer['setups'][ $material['ways'][ $i ] ];
	$colour    = in_array( $field( 'colour' ), wp_list_pluck( $material['colours'], 'name' ), true ) ? $field( 'colour' ) : '';
	$is_3mf    = $filename && '3mf' === strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) );
	$from_file = 'file' === $offer['fileSettings'] && $is_3mf;
	$picks     = array( 'from_file' => $from_file, 'process' => null, 'infill' => null, 'supports' => null, 'plate' => null );
	$quality   = null;
	if ( ! $from_file ) {
		foreach ( $choices['quality'] ? $way['qualities'] : array() as $q ) {
			if ( $q['value'] === $field( 'quality' ) || $q['label'] === $field( 'quality' ) ) {
				$picks['process'] = $q['value'];
				$quality          = $q['label'];
			}
		}
		$picks['infill']   = $choices['infill'] && in_array( $field( 'infill' ), $offer['infills'], true ) ? $field( 'infill' ) : null;
		$picks['supports'] = 'shopper' === $choices['supports'] ? '' !== $field( 'supports' ) : 'auto' === $choices['supports'];
		$picks['plate']    = $choices['plate'] && in_array( $field( 'plate' ), superslice_plates_of( $offer, $material, $i ), true ) ? $field( 'plate' ) : null;
	}
	$meta = array( 'source' => $source, 'site' => superslice_site_host(), 'material' => $material['name'] );
	if ( $colour ) {
		$meta['colour'] = $colour;
	}
	if ( $choices['printer'] ) {
		$meta['printer'] = $way['printer'];
	}
	if ( $choices['nozzle'] ) {
		$meta['nozzle'] = $way['nozzle'] . ' mm';
	}
	if ( $quality ) {
		$meta['quality'] = $quality;
	}
	if ( $picks['infill'] ) {
		$meta['infill'] = $picks['infill'] . '%';
	}
	if ( 'shopper' === $choices['supports'] && ! $from_file ) {
		$meta['supports'] = $picks['supports'] ? __( 'Yes', 'superslice' ) : __( 'No', 'superslice' );
	}
	if ( $picks['plate'] ) {
		$meta['plate'] = $picks['plate'];
	}
	if ( $from_file ) {
		$meta['settings'] = __( 'From the file', 'superslice' );
	}
	$scale = 1;
	if ( ! empty( $choices['size'] ) && $filename && 'stl' === strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) ) ) {
		$scale = superslice_scale_factor( $field( 'size' ), $field( 'unit' ) ? $field( 'unit' ) : 'mm' );
		if ( null !== $scale && 1 != $scale ) { // phpcs:ignore Universal.Operators.StrictComparisons -- a float factor
			$meta['size'] = ( '' === $field( 'size' ) ? '100' : (string) (float) $field( 'size' ) ) . '%';
			if ( 'mm' !== $field( 'unit' ) && '' !== $field( 'unit' ) ) {
				$meta['units'] = 'in' === $field( 'unit' ) ? __( 'File in inches', 'superslice' ) : __( 'File in centimetres', 'superslice' );
			}
		}
	}
	$picked = $grouped[ $material['label'] ][ $i ]['material'];
	return array( 'material' => $picked, 'picks' => $picks, 'metadata' => $meta, 'scale' => $scale );
}

/* ---------- Sizing an STL ---------- */

/** The factor for a size in percent and the file's units, or null when out of range or not a number. */
function superslice_scale_factor( $percent, $unit ) {
	$p = '' === (string) $percent ? 100.0 : ( is_numeric( $percent ) ? (float) $percent : -1 );
	if ( $p < 10 || $p > 1000 || ! isset( SUPERSLICE_UNITS[ $unit ] ) ) {
		return null;
	}
	return $p / 100 * SUPERSLICE_UNITS[ $unit ];
}

/**
 * Reads an STL and writes it back as binary STL scaled by $factor: a fixed header, the triangles and nothing else, so
 * no text from the shopper's file (a solid name, a header, trailing bytes) is kept. False when it isn't an STL with
 * triangles. A uniform scale leaves the normals as they are.
 */
function superslice_clean_stl( $bytes, $factor = 1 ) {
	$out  = str_pad( 'Superslice', 84, ' ' );
	$emit = function ( array $v ) use ( &$out, $factor ) {
		for ( $i = 3; $i < 12; $i++ ) {
			$v[ $i ] *= $factor;
		}
		$out .= pack( 'g12', ...$v ) . "\0\0";
	};
	$count = strlen( $bytes ) >= 84 ? unpack( 'V', substr( $bytes, 80, 4 ) )[1] : 0;
	// Text at offset 80 reads as a count over 150 million, far past any upload, so ASCII never passes for binary. Fewer
	// than 50 bytes after the last triangle are dropped: some exporters leave a few.
	if ( $count > 0 && intdiv( strlen( $bytes ) - 84, 50 ) === $count ) {
		for ( $t = 0; $t < $count; $t++ ) {
			$emit( array_values( unpack( 'g12', substr( $bytes, 84 + $t * 50, 48 ) ) ) );
		}
	} else {
		$n     = '\s+([-+]?(?:\d+\.?\d*|\.\d+)(?:e[-+]?\d+)?)';
		$lines = array( "/^facet\s+normal$n$n$n\z/i", '/^outer\s+loop\z/i', "/^vertex$n$n$n\z/i", "/^vertex$n$n$n\z/i", "/^vertex$n$n$n\z/i", '/^endloop\z/i', '/^endfacet\z/i' );
		$step  = 0;
		$tri   = array();
		$line  = strtok( $bytes, "\r\n" );
		if ( false === $line || ! preg_match( '/^\s*solid\b/i', $line ) ) {
			return false;
		}
		for ( $line = strtok( "\r\n" ); false !== $line; $line = strtok( "\r\n" ) ) {
			$line = trim( $line );
			if ( '' === $line || ( 0 === $step && preg_match( '/^(end)?solid\b/i', $line ) ) ) {
				continue;
			}
			if ( ! preg_match( $lines[ $step ], $line, $m ) ) {
				return false;
			}
			array_push( $tri, ...array_map( 'floatval', array_slice( $m, 1 ) ) );
			$step = ( $step + 1 ) % 7;
			if ( 0 === $step ) {
				$emit( $tri );
				$tri = array();
			}
		}
		$count = 0 === $step ? ( strlen( $out ) - 84 ) / 50 : 0;
	}
	if ( ! $count ) {
		return false;
	}
	// Written in place: a copy of a file this size could pass the memory limit.
	foreach ( str_split( pack( 'V', $count ) ) as $i => $c ) {
		$out[ 80 + $i ] = $c;
	}
	// Float bytes can still be chosen to spell code or a zip's end record, which no real mesh does.
	return superslice_has_code( $out ) || false !== strpos( $out, "PK\x05\x06" ) ? false : $out;
}

/** An ASCII STL of a closed box, so a shop can test without a 3D file of its own. */
function superslice_box_stl( $x = 40, $y = 30, $z = 20 ) {
	$v     = array( array( 0, 0, 0 ), array( $x, 0, 0 ), array( $x, $y, 0 ), array( 0, $y, 0 ), array( 0, 0, $z ), array( $x, 0, $z ), array( $x, $y, $z ), array( 0, $y, $z ) );
	$faces = array( array( 0, 2, 1 ), array( 0, 3, 2 ), array( 4, 5, 6 ), array( 4, 6, 7 ), array( 0, 1, 5 ), array( 0, 5, 4 ), array( 1, 2, 6 ), array( 1, 6, 5 ), array( 2, 3, 7 ), array( 2, 7, 6 ), array( 3, 0, 4 ), array( 3, 4, 7 ) );
	$body  = '';
	foreach ( $faces as $f ) {
		$body .= "facet normal 0 0 0\nouter loop\n";
		foreach ( $f as $i ) {
			$body .= 'vertex ' . implode( ' ', $v[ $i ] ) . "\n";
		}
		$body .= "endloop\nendfacet\n";
	}
	return "solid box\n" . $body . "endsolid box\n";
}

/* ---------- Starting a slice ---------- */

/**
 * Starts slicing $bytes with one of the shop's materials and stores a pending quote. Returns the stored quote with its
 * token, or a WP_Error from the API. $kept names the shop's copy of the file, kept for the order (see superslice_keep_file).
 */
function superslice_start_quote( array $setup, array $material, $filename, $bytes, $kept, array $metadata, array $picks ) {
	$own = superslice_own_presets();
	if ( is_wp_error( $own ) ) {
		return $own;
	}
	$base     = superslice_base_name( $own, $material['printer_id'], $material['printer'] );
	$defaults = superslice_printer_defaults( $material['slicer'], $base, superslice_base_name( $own, $material['filament_id'], $material['filament'] ) );
	// A 3MF priced with its own settings keeps them: the shop's quality, infill and support style stay out.
	$shop    = $picks['from_file'] ? superslice_setup_defaults()['print_settings'] : $setup['print_settings'];
	$process = $picks['process'];
	if ( ! $process && $shop['quality'] ) {
		foreach ( superslice_qualities( $material['slicer'], $base, $own ) as $q ) {
			if ( $q['label'] === $shop['quality'] ) {
				$process = $q['value'];
			}
		}
	}
	$process = $process ? $process : $defaults['process'];
	if ( ! $process ) {
		return superslice_api_error( 400, 'preset_not_found', 'no default print settings for ' . $base );
	}
	$infill  = $picks['infill'] ? $picks['infill'] : $shop['infill'];
	$type    = superslice_support_type( $material['slicer'], $shop['support_style'] );
	$request = array(
		'slicer'   => $material['slicer'],
		'printer'  => $material['printer_id'] ? array( 'preset_id' => $material['printer_id'] ) : $material['printer'],
		'process'  => superslice_process_ref( $process ),
		'filament' => $material['filament_id'] ? array( 'preset_id' => $material['filament_id'] ) : $material['filament'],
		'metadata' => array_merge( array( 'material' => $material['label'] ), $metadata ),
	);
	$plate = $picks['plate'] ? $picks['plate'] : $defaults['plate'];
	if ( $plate ) {
		$request['plate_type'] = $plate;
	}
	if ( $infill ) {
		$request['overrides'] = array( SUPERSLICE_INFILL_KEY[ $material['slicer'] ] => $infill . '%' );
	}
	if ( null !== $picks['supports'] ) {
		$request['supports'] = array( 'enabled' => $picks['supports'] );
		if ( $picks['supports'] && $type ) {
			$request['supports']['type'] = $type;
		}
		if ( $picks['supports'] && $shop['build_plate_only'] ) {
			$request['supports']['build_plate_only'] = true;
		}
	}
	// Sent either way, so the org's default from the console never decides for the shop.
	if ( '3mf' === strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) ) ) {
		$request['model_settings'] = $picks['from_file'] ? 'model' : 'preset';
	}
	$slice = superslice_api( 'POST', '/v1/slices', null, array( 'request' => wp_json_encode( $request ), 'file' => array( $filename, $bytes ) ) );
	if ( is_wp_error( $slice ) ) {
		return $slice;
	}
	$token = bin2hex( random_bytes( 12 ) ); // lowercase hex: tokens pass through sanitize_key on the way back
	$quote = array(
		'slice_id' => $slice['id'],
		'source'   => $metadata['source'],
		'status'   => 'pricing',
		'file'     => $filename,
		'path'     => $kept,
		'metadata' => $metadata,
	);
	return array_merge( superslice_absorb( $token, $quote, $slice ), array( 'token' => $token ) );
}

/* ---------- The stored quote ---------- */

function superslice_get_quote( $token ) {
	$token = sanitize_key( (string) $token );
	$quote = $token ? get_transient( 'superslice_quote_' . $token ) : false;
	return is_array( $quote ) && isset( $quote['slice_id'], $quote['status'] ) ? $quote : false;
}

/** The stored quote, asking the API once more while it's still being priced, at most every 2 seconds per quote. */
function superslice_refresh_quote( $token ) {
	$quote = superslice_get_quote( $token );
	$lock  = 'superslice_lock_' . sanitize_key( $token );
	if ( ! $quote || 'pricing' !== $quote['status'] || get_transient( $lock ) ) {
		return $quote;
	}
	set_transient( $lock, 1, 2 );
	$slice = superslice_api( 'GET', '/v1/slices/' . rawurlencode( $quote['slice_id'] ) );
	return is_wp_error( $slice ) ? $quote : superslice_absorb( sanitize_key( $token ), $quote, $slice );
}

/**
 * Takes a slice's state into the stored quote. Priced: its total in the shop's currency. Failed: whether the shopper's
 * file caused it, or the shop's setup, which Home then shows.
 */
function superslice_absorb( $token, array $quote, array $slice ) {
	if ( 'succeeded' === $slice['status'] ) {
		$price = isset( $slice['price'] ) && is_array( $slice['price'] ) ? $slice['price'] : null;
		if ( $price ) {
			// Amounts are added up and shown later, so they're stored as the whole numbers they should be.
			$price['total_minor']              = isset( $price['total_minor'] ) ? (int) $price['total_minor'] : 0;
			$price['minimum_adjustment_minor'] = isset( $price['minimum_adjustment_minor'] ) ? (int) $price['minimum_adjustment_minor'] : 0;
			$price['lines']                    = isset( $price['lines'] ) && is_array( $price['lines'] ) ? $price['lines'] : array();
			foreach ( $price['lines'] as $i => $l ) {
				$price['lines'][ $i ]['amount_minor'] = isset( $l['amount_minor'] ) ? (int) $l['amount_minor'] : 0;
			}
		}
		if ( ! $price || ! isset( $price['currency'] ) || superslice_currency() !== $price['currency'] ) {
			$quote['status'] = 'failed';
			$quote['error']  = 'unavailable';
			superslice_note_problem( $price ? __( "Your prices are in another currency than your shop's, so quotes can't be priced. Save your prices again.", 'superslice' ) : __( 'Quotes came back without a price. Check your prices are switched on in the Superslice console.', 'superslice' ) );
		} else {
			$quote['status']    = 'priced';
			$quote['priced_at'] = time();
			$quote['currency']  = $price['currency'];
			$quote['price']     = $price;
			$quote['total']     = superslice_from_minor( $price['total_minor'], $price['currency'] );
			$quote['grams']     = round( (float) $slice['result']['filament_g'], 1 );
			$quote['time']      = (int) $slice['result']['print_time_s'];
			$quote['support']   = $slice['result']['support'];
			superslice_clear_problem();
		}
	} elseif ( 'failed' === $slice['status'] ) {
		$code            = isset( $slice['error']['code'] ) ? (string) $slice['error']['code'] : '';
		$quote['status'] = 'failed';
		// The engine failing on every attempt is almost always the mesh; a real outage fails every file and alerts Superslice.
		$quote['error']  = ! $code || 'engine_crashed' === $code || 0 === strpos( $code, 'model_' ) ? 'file_failed' : 'unavailable';
		$quote['reason'] = isset( $slice['error']['message'] ) ? sanitize_text_field( (string) $slice['error']['message'] ) : '';
		if ( 'unavailable' === $quote['error'] ) {
			superslice_note_problem( $quote['reason'] );
		}
	}
	// A file that can't be ordered isn't kept.
	if ( 'failed' === $quote['status'] && superslice_kept_path( $quote['path'] ) ) {
		wp_delete_file( superslice_kept_path( $quote['path'] ) );
	}
	set_transient( 'superslice_quote_' . $token, $quote, SUPERSLICE_QUOTE_TTL );
	return $quote;
}

/** Whether the print got supports, in words: with them on, the slicer adds none where nothing overhangs. */
function superslice_supports_text( array $quote ) {
	$s = isset( $quote['support'] ) ? $quote['support'] : null;
	if ( empty( $s['enabled'] ) ) {
		return __( 'No', 'superslice' );
	}
	/* translators: %d: grams */
	return ! empty( $s['filament_g'] ) ? sprintf( __( 'Yes, about %d g', 'superslice' ), round( $s['filament_g'] ) ) : __( 'Not needed', 'superslice' );
}

/** The quote's picks as label/value pairs, in the order a job sheet reads. */
function superslice_quote_specs( array $quote ) {
	$m     = $quote['metadata'];
	$names = array(
		'material' => __( 'Material', 'superslice' ),
		'colour'   => __( 'Colour', 'superslice' ),
		'printer'  => __( 'Printer', 'superslice' ),
		'nozzle'   => __( 'Nozzle', 'superslice' ),
		'quality'  => __( 'Quality', 'superslice' ),
		'infill'   => __( 'Infill', 'superslice' ),
		'plate'    => __( 'Build plate', 'superslice' ),
		'size'     => __( 'Size', 'superslice' ),
		'units'    => __( 'Units', 'superslice' ),
		'settings' => __( 'Settings', 'superslice' ),
	);
	$rows  = array();
	foreach ( $names as $k => $label ) {
		if ( ! empty( $m[ $k ] ) ) {
			$rows[] = array( $label, (string) $m[ $k ] );
		}
	}
	if ( 'priced' === $quote['status'] ) {
		$rows[] = array( __( 'Supports', 'superslice' ), superslice_supports_text( $quote ) );
	}
	return $rows;
}

/** What a shopper may see of a quote: no preset names, no slice id. */
function superslice_quote_view( $token, array $quote ) {
	$view = array( 'id' => $token, 'status' => $quote['status'], 'file' => $quote['file'] );
	if ( 'priced' === $quote['status'] ) {
		$view['price'] = html_entity_decode( wp_strip_all_tags( wc_price( $quote['total'] ) ) );
		$view['grams'] = $quote['grams'];
		$view['time']  = superslice_duration( $quote['time'] );
		$view['specs'] = superslice_quote_specs( $quote );
	} elseif ( 'failed' === $quote['status'] ) {
		$view['error'] = superslice_shopper_error( $quote['error'] );
	}
	return $view;
}

/**
 * Splits a one-print quote into what an order of several prints costs. The API prices one slice: lines per gram and per
 * hour are per print, a per-order line (the setup fee) is once, percent lines scale both, and the minimum applies to the
 * whole order. Returns [ print unit, setup, minimum top-up ] in minor units.
 */
function superslice_order_lines( array $price, $quantity ) {
	if ( 1 === (int) $quantity ) {
		return array( 'unit' => $price['total_minor'], 'setup' => 0, 'top_up' => 0 );
	}
	$sum = array( 'print' => 0, 'order' => 0, 'percent' => 0 );
	foreach ( $price['lines'] as $l ) {
		$k          = in_array( $l['basis'], array( 'gram', 'hour' ), true ) ? 'print' : $l['basis'];
		$sum[ $k ] += (int) $l['amount_minor'];
	}
	$scale   = $sum['print'] + $sum['order'] > 0 ? 1 + $sum['percent'] / ( $sum['print'] + $sum['order'] ) : 1;
	$unit    = (int) round( $sum['print'] * $scale );
	$setup   = (int) round( $sum['order'] * $scale );
	$minimum = $price['minimum_adjustment_minor'] > 0 ? $price['total_minor'] : 0;
	return array( 'unit' => $unit, 'setup' => $setup, 'top_up' => max( 0, $minimum - ( $unit * $quantity + $setup ) ) );
}

/* ---------- Limits and files ---------- */

/**
 * True and counted when every bucket is under its limit for this clock hour; nothing is counted otherwise. The count is
 * one atomic upsert per bucket, so parallel requests can't both slip under the cap.
 */
function superslice_allow( array $limits ) {
	global $wpdb;
	$hour  = (int) floor( time() / HOUR_IN_SECONDS );
	$taken = array();
	$ok    = true;
	foreach ( $limits as $bucket => $max ) {
		// The new count comes back as the insert id. A count that can't be taken lets nothing through.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- an atomic counter has no WordPress API
		if ( false === $wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->prefix}superslice_limits (bucket, hour, n) VALUES (%s, %d, LAST_INSERT_ID(1)) ON DUPLICATE KEY UPDATE n = LAST_INSERT_ID(n + 1)", $bucket, $hour ) ) ) {
			$ok = false;
			break;
		}
		$taken[] = $bucket;
		if ( (int) $wpdb->insert_id > $max ) {
			$ok = false;
			break;
		}
	}
	if ( ! $ok ) {
		foreach ( $taken as $bucket ) {
			$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}superslice_limits SET n = n - 1 WHERE bucket = %s AND hour = %d", $bucket, $hour ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- gives back the count taken above
		}
	}
	return $ok;
}

/** A visitor's bucket: the address, or for IPv6 its /64, since one subscriber holds a whole /64 and can rotate within it. */
function superslice_visitor_bucket( $ip ) {
	$bin = filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ? inet_pton( $ip ) : false;
	if ( false !== $bin ) {
		$ip = bin2hex( substr( $bin, 0, 8 ) );
	}
	return 'v' . hash_hmac( 'md5', $ip, wp_salt( 'nonce' ) );
}

// Cloudflare's published ranges (https://www.cloudflare.com/ips/), as of December 2026.
const SUPERSLICE_CLOUDFLARE_RANGES = array(
	'173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20',
	'188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13', '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
	'2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
);

function superslice_ip_in_range( $ip, $cidr ) {
	list( $base, $bits ) = explode( '/', $cidr );
	$a = inet_pton( $ip );
	$b = inet_pton( $base );
	if ( false === $a || false === $b || strlen( $a ) !== strlen( $b ) ) {
		return false;
	}
	$bytes = intdiv( (int) $bits, 8 );
	$rest  = (int) $bits % 8;
	if ( substr( $a, 0, $bytes ) !== substr( $b, 0, $bytes ) ) {
		return false;
	}
	return 0 === $rest || ( ord( $a[ $bytes ] ) & ( 0xFF << ( 8 - $rest ) ) ) === ( ord( $b[ $bytes ] ) & ( 0xFF << ( 8 - $rest ) ) );
}

/** The visitor's address. CF-Connecting-IP counts only when the request really came from Cloudflare; the filter can say otherwise. */
function superslice_visitor_ip() {
	$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	if ( ! empty( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) {
		$from_cf = array_filter( SUPERSLICE_CLOUDFLARE_RANGES, function ( $range ) use ( $ip ) {
			return superslice_ip_in_range( $ip, $range );
		} );
		$claimed = sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) );
		if ( $from_cf && filter_var( $claimed, FILTER_VALIDATE_IP ) ) {
			$ip = $claimed;
		}
	}
	return (string) apply_filters( 'superslice_visitor_ip', $ip );
}

/** Caps the files one visitor and the whole shop price per hour, so a few visitors can't spend the month's quotes. */
function superslice_allow_quote( $per_shop ) {
	return superslice_allow( array( superslice_visitor_bucket( superslice_visitor_ip() ) => 10, 'shop' => $per_shop ) );
}

/** Drops counts of hours gone by. */
add_action( 'superslice_daily', function () {
	global $wpdb;
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}superslice_limits WHERE hour < %d", (int) floor( time() / HOUR_IN_SECONDS ) - 1 ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- clears our own counter table
} );

/* ---------- Checking an upload ---------- */

// Code a server or a browser could run. A tag needs the character that ends its name to open an element, and asking
// for it keeps "<svg" from turning up by chance in big binary files.
const SUPERSLICE_CODE = '<\?php|__halt_compiler|<(?:script|html|svg|iframe|embed)[\s\/>]|javascript:';

/** Whether bytes hold code of any kind. A failed search counts as found. */
function superslice_has_code( $bytes ) {
	return 0 !== preg_match( '/' . SUPERSLICE_CODE . '/i', $bytes );
}

// The model parts a 3MF is read from unzip to at most this much; past it the file is treated as a zip bomb.
const SUPERSLICE_3MF_UNZIPPED = 2 * GB_IN_BYTES;
// At most this many vertices and triangles, and this many objects, components and build items.
const SUPERSLICE_3MF_POINTS = 20000000;
const SUPERSLICE_3MF_SHAPES = 100000;
const SUPERSLICE_3MF_CORE   = 'http://schemas.microsoft.com/3dmanufacturing/core/2015/02';
// Bambu Studio and OrcaSlicer keep each object's mesh in its own part, named by a component's path.
const SUPERSLICE_3MF_PRODUCTION = 'http://schemas.microsoft.com/3dmanufacturing/production/2015/06';
const SUPERSLICE_3MF_UNITS      = array( 'micron', 'millimeter', 'centimeter', 'inch', 'foot', 'meter' );
const SUPERSLICE_3MF_TYPES      = array( 'model', 'solidsupport', 'support', 'surface', 'other' );
// The parts a rebuilt 3MF holds besides its model.
const SUPERSLICE_3MF_FIXED = array(
	'[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="model" ContentType="application/vnd.ms-package.3dmanufacturing-3dmodel+xml"/></Types>',
	'_rels/.rels'         => '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Target="/3D/3dmodel.model" Id="rel0" Type="http://schemas.microsoft.com/3dmanufacturing/2013/01/3dmodel"/></Relationships>',
);

/**
 * A shopper's 3MF rebuilt from its shapes alone: a new 3MF with three fixed parts, holding the meshes, components and
 * build of what the file prints. Nothing is copied from the shopper's file, not even a name: the new one is our own
 * markup and the numbers we parsed. Settings, colours, thumbnails and every other part are left behind. False when the
 * file isn't a 3MF this can read. $path is the uploaded file.
 */
function superslice_clean_3mf( $path ) {
	// ponytail: hosts without the zip or XMLReader extension can't take 3MF files; read with PclZip if shops on such hosts ask.
	// An empty file would open as a new zip, which PHP 8 warns about and libzip deletes on close.
	if ( ! class_exists( 'ZipArchive' ) || ! class_exists( 'XMLReader' ) || ! filesize( $path ) ) {
		return false;
	}
	$zip = new ZipArchive();
	if ( true !== $zip->open( $path ) ) {
		return false;
	}
	$errors = libxml_use_internal_errors( true );
	$model  = tempnam( get_temp_dir(), 'superslice' );
	$out    = tempnam( get_temp_dir(), 'superslice' );
	$drop   = function () use ( $model, $out ) {
		wp_delete_file( $model );
		wp_delete_file( $out );
	};
	// A big file can run the request out of time partway, which skips the end of this function.
	register_shutdown_function( $drop );
	$shape  = superslice_3mf_shape( $zip, $path );
	$new    = new ZipArchive();
	$made   = $shape && $model && $out && superslice_3mf_write( $path, $shape, $model ) && true === $new->open( $out, ZipArchive::OVERWRITE );
	foreach ( SUPERSLICE_3MF_FIXED as $name => $xml ) {
		$made = $made && $new->addFromString( $name, $xml );
	}
	// Deflate level 1: about 20% bigger than libzip's default level 9 and 16 times faster, and the shopper waits for it.
	$made   = $made && $new->addFile( $model, '3D/3dmodel.model' ) && $new->setCompressionName( '3D/3dmodel.model', ZipArchive::CM_DEFLATE, 1 ) && $new->close();
	$bytes  = $made ? file_get_contents( $out ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions -- reads back our own temp file
	$zip->close();
	$drop();
	libxml_use_internal_errors( $errors );
	// Deflated numbers can still spell code or a second zip end record, which no real mesh does.
	return $bytes && ! superslice_has_code( $bytes ) && strlen( $bytes ) - 22 === strpos( $bytes, "PK\x05\x06" ) ? $bytes : false;
}

/**
 * Walks a part's XML, calling $visit( $reader, $end ) at each element's start and end; an empty element has no end.
 * No DTD is read, so no entity is expanded and nothing is fetched. False on a DOCTYPE, bad XML, or when $visit says stop.
 */
function superslice_3mf_read( $path, $part, callable $visit ) {
	libxml_clear_errors();
	$r = new XMLReader();
	if ( ! $r->open( 'zip://' . $path . '#' . $part, null, LIBXML_NONET ) ) {
		return false;
	}
	$ok = true;
	while ( $ok && $r->read() ) {
		if ( XMLReader::DOC_TYPE === $r->nodeType ) {
			$ok = false;
		} elseif ( XMLReader::ELEMENT === $r->nodeType ) {
			$ok = $visit( $r, false );
		} elseif ( XMLReader::END_ELEMENT === $r->nodeType ) {
			$ok = $visit( $r, true );
		}
	}
	$r->close();
	$ok = $ok && ! libxml_get_errors();
	libxml_clear_errors();
	return $ok;
}

/**
 * A model part's name in the zip, from a path in a 3MF; false unless it ends .model, has no "..", backslash or control
 * character, and the zip holds it. OrcaSlicer names parts after the model, spaces and all. The name is only looked up.
 */
function superslice_3mf_part( ZipArchive $zip, $target ) {
	return preg_match( '#^/?([^\\\\\x00-\x1f\x7f]+\.model)\z#', (string) $target, $m ) && false === strpos( $m[1], '..' ) && false !== $zip->locateName( $m[1] ) ? $m[1] : false;
}

/** A number as we write it, or false: a decimal that parses to a finite float, so no hex, NaN or infinity gets through. */
function superslice_3mf_number( $text ) {
	return preg_match( '/^[-+]?(?:\d+\.?\d*|\.\d+)(?:[eE][-+]?\d+)?\z/', (string) $text ) && is_finite( (float) $text ) ? wp_json_encode( (float) $text ) : false;
}

/** A transform as we write it, or false unless it is exactly 12 numbers. */
function superslice_3mf_transform( $text ) {
	$n = preg_split( '/\s+/', trim( (string) $text ) );
	$n = 12 === count( $n ) ? array_map( 'superslice_3mf_number', $n ) : array( false );
	return in_array( false, $n, true ) ? false : implode( ' ', $n );
}

/**
 * The shape of a 3MF: its objects keyed "part#id", each a mesh or a list of components, the build items, the unit, and
 * the new id of each object the build uses, in the order they are written (meshes, then what is built from them, each
 * after what it uses). Reads the root model part and every part a component or item points at; vertices are only
 * counted later. Components and items are [ object key, transform or '' ]. False when the file can't be rebuilt.
 */
function superslice_3mf_shape( ZipArchive $zip, $path ) {
	$size = 0;
	$read = function ( $part, callable $visit ) use ( $zip, $path, &$size ) {
		$size += (int) $zip->statName( $part )['size'];
		return $size <= SUPERSLICE_3MF_UNZIPPED && superslice_3mf_read( $path, $part, $visit );
	};
	$root = false;
	if ( false !== $zip->locateName( '_rels/.rels' ) ) {
		$read( '_rels/.rels', function ( XMLReader $r, $end ) use ( $zip, &$root ) {
			$model = ! $end && 'Relationship' === $r->localName && '/3dmodel' === substr( (string) $r->getAttribute( 'Type' ), -8 );
			$root  = $model ? superslice_3mf_part( $zip, $r->getAttribute( 'Target' ) ) : false;
			return ! $root;
		} );
	}
	$root    = $root ? $root : superslice_3mf_part( $zip, '3D/3dmodel.model' );
	$parts   = array( $root );
	$queued  = array( $root => true );
	$unit    = 'millimeter';
	$objects = array();
	$items   = array();
	$shapes  = 0;
	for ( $i = 0; $root && isset( $parts[ $i ] ); $i++ ) {
		$part    = $parts[ $i ];
		$current = null;
		$ref     = function ( XMLReader $r ) use ( $zip, $part, &$parts, &$queued, &$shapes ) {
			$to        = $r->getAttributeNs( 'path', SUPERSLICE_3MF_PRODUCTION );
			$to        = null === $to ? $part : superslice_3mf_part( $zip, $to );
			$id        = (string) $r->getAttribute( 'objectid' );
			$transform = null === $r->getAttribute( 'transform' ) ? '' : superslice_3mf_transform( $r->getAttribute( 'transform' ) );
			if ( ! $to || ! preg_match( '/^\d{1,9}\z/', $id ) || false === $transform || ++$shapes > SUPERSLICE_3MF_SHAPES ) {
				return false;
			}
			if ( ! isset( $queued[ $to ] ) ) {
				$parts[]       = $to;
				$queued[ $to ] = true;
			}
			return array( $to . '#' . (int) $id, $transform );
		};
		$ok = $read( $part, function ( XMLReader $r, $end ) use ( $part, $root, $ref, &$current, &$objects, &$items, &$unit, &$shapes ) {
			if ( SUPERSLICE_3MF_CORE !== $r->namespaceURI ) {
				return true;
			}
			$name = $r->localName;
			if ( $end ) {
				if ( 'object' !== $name ) {
					return true;
				}
				$o       = $objects[ $current ];
				$current = null;
				return $o['mesh'] !== (bool) $o['components'];
			}
			if ( 'model' === $name && $part === $root ) {
				$unit = in_array( $r->getAttribute( 'unit' ), SUPERSLICE_3MF_UNITS, true ) ? $r->getAttribute( 'unit' ) : 'millimeter';
			} elseif ( 'object' === $name ) {
				$id   = (string) $r->getAttribute( 'id' );
				$type = $r->getAttribute( 'type' );
				if ( null !== $current || $r->isEmptyElement || ! preg_match( '/^\d{1,9}\z/', $id ) || isset( $objects[ $part . '#' . (int) $id ] ) || ++$shapes > SUPERSLICE_3MF_SHAPES ) {
					return false;
				}
				$current             = $part . '#' . (int) $id;
				$objects[ $current ] = array( 'part' => $part, 'type' => in_array( $type, SUPERSLICE_3MF_TYPES, true ) ? $type : 'model', 'mesh' => false, 'components' => array() );
			} elseif ( 'mesh' === $name ) {
				if ( null === $current || $objects[ $current ]['mesh'] ) {
					return false;
				}
				$objects[ $current ]['mesh'] = true;
			} elseif ( 'component' === $name ) {
				$c = null === $current ? false : $ref( $r );
				if ( ! $c ) {
					return false;
				}
				$objects[ $current ]['components'][] = $c;
			} elseif ( 'item' === $name && $part === $root ) {
				$c = $ref( $r );
				if ( ! $c ) {
					return false;
				}
				$items[] = $c;
			}
			return true;
		} );
		if ( ! $ok ) {
			return false;
		}
	}
	if ( ! $root || ! $items ) {
		return false;
	}
	// Each object the build uses, after everything it is built from. A component met while its object is still open is a cycle.
	$state = array();
	$order = array();
	$visit = function ( $key ) use ( &$visit, &$state, &$order, $objects ) {
		if ( isset( $state[ $key ] ) || ! isset( $objects[ $key ] ) ) {
			return isset( $state[ $key ] ) && 'done' === $state[ $key ];
		}
		$state[ $key ] = 'open';
		foreach ( $objects[ $key ]['components'] as $c ) {
			if ( ! $visit( $c[0] ) ) {
				return false;
			}
		}
		$state[ $key ] = 'done';
		$order[]       = $key;
		return true;
	};
	foreach ( $items as $item ) {
		if ( ! $visit( $item[0] ) ) {
			return false;
		}
	}
	$ids = array();
	foreach ( $objects as $key => $o ) {
		if ( $o['mesh'] && isset( $state[ $key ] ) ) {
			$ids[ $key ] = count( $ids ) + 1;
		}
	}
	foreach ( $order as $key ) {
		if ( ! $objects[ $key ]['mesh'] ) {
			$ids[ $key ] = count( $ids ) + 1;
		}
	}
	return array( 'unit' => $unit, 'objects' => $objects, 'items' => $items, 'ids' => $ids );
}

/**
 * Writes the new model part to $to: each mesh the build uses, read again from its part, then the objects built from
 * them, then the build. Only vertex coordinates and triangle corners are read from a mesh; every other element and
 * attribute is left out.
 */
function superslice_3mf_write( $path, array $shape, $to ) {
	$fh = fopen( $to, 'wb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- streams our own temp file, which WP_Filesystem can't
	if ( ! $fh ) {
		return false;
	}
	$buf    = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<model unit="' . $shape['unit'] . '" xml:lang="en-US" xmlns="' . SUPERSLICE_3MF_CORE . '"><resources>';
	$ok     = true;
	$wrote  = true;
	$points = 0;
	$flush  = function () use ( $fh, &$buf, &$wrote ) {
		$wrote = $wrote && strlen( $buf ) === fwrite( $fh, $buf ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- see fopen above
		$buf   = '';
	};
	$parts = array();
	foreach ( $shape['ids'] as $key => $id ) {
		if ( $shape['objects'][ $key ]['mesh'] ) {
			$parts[ $shape['objects'][ $key ]['part'] ] = true;
		}
	}
	foreach ( array_keys( $parts ) as $part ) {
		$current   = null;
		$vertices  = 0;
		$triangles = 0;
		$ok        = $ok && superslice_3mf_read( $path, $part, function ( XMLReader $r, $end ) use ( $part, $shape, $flush, &$buf, &$current, &$vertices, &$triangles, &$points ) {
			if ( SUPERSLICE_3MF_CORE !== $r->namespaceURI ) {
				return true;
			}
			$name = $r->localName;
			if ( 'object' === $name && ! $end ) {
				$key     = $part . '#' . (int) $r->getAttribute( 'id' );
				$current = isset( $shape['ids'][ $key ] ) && $shape['objects'][ $key ]['mesh'] ? $key : null;
				if ( $current ) {
					$vertices  = 0;
					$triangles = 0;
					$buf      .= '<object id="' . $shape['ids'][ $key ] . '" type="' . $shape['objects'][ $key ]['type'] . '"><mesh><vertices>';
				}
			} elseif ( 'object' === $name && $current ) {
				$current = null;
				$buf    .= '</triangles></mesh></object>';
				return $triangles > 0;
			} elseif ( 'vertex' === $name && $current && ! $end ) {
				$x = superslice_3mf_number( $r->getAttribute( 'x' ) );
				$y = superslice_3mf_number( $r->getAttribute( 'y' ) );
				$z = superslice_3mf_number( $r->getAttribute( 'z' ) );
				if ( $triangles || false === $x || false === $y || false === $z || ++$points > SUPERSLICE_3MF_POINTS ) {
					return false;
				}
				++$vertices;
				$buf .= '<vertex x="' . $x . '" y="' . $y . '" z="' . $z . '"/>';
			} elseif ( 'triangle' === $name && $current && ! $end ) {
				$v = array( (string) $r->getAttribute( 'v1' ), (string) $r->getAttribute( 'v2' ), (string) $r->getAttribute( 'v3' ) );
				foreach ( $v as $i ) {
					if ( ! preg_match( '/^\d{1,10}\z/', $i ) || (int) $i >= $vertices ) {
						return false;
					}
				}
				if ( ++$points > SUPERSLICE_3MF_POINTS ) {
					return false;
				}
				$buf .= ( $triangles++ ? '' : '</vertices><triangles>' ) . '<triangle v1="' . (int) $v[0] . '" v2="' . (int) $v[1] . '" v3="' . (int) $v[2] . '"/>';
			}
			if ( strlen( $buf ) > MB_IN_BYTES ) {
				$flush();
			}
			return true;
		} );
	}
	$ref = function ( $tag, array $c ) use ( $shape ) {
		return '<' . $tag . ' objectid="' . $shape['ids'][ $c[0] ] . '"' . ( '' === $c[1] ? '' : ' transform="' . $c[1] . '"' ) . '/>';
	};
	foreach ( $shape['ids'] as $key => $id ) {
		$o = $shape['objects'][ $key ];
		if ( ! $o['mesh'] ) {
			$buf .= '<object id="' . $id . '" type="' . $o['type'] . '"><components>';
			foreach ( $o['components'] as $c ) {
				$buf .= $ref( 'component', $c );
			}
			$buf .= '</components></object>';
		}
	}
	$buf .= '</resources><build>';
	foreach ( $shape['items'] as $c ) {
		$buf .= $ref( 'item', $c );
	}
	$buf .= '</build></model>';
	$flush();
	return fclose( $fh ) && $ok && $wrote; // phpcs:ignore WordPress.WP.AlternativeFunctions -- see fopen above
}

/** Where shoppers' files are kept, with what keeps web servers from listing or serving them; false when either can't be made. */
function superslice_upload_dir() {
	$dir = superslice_files_dir();
	if ( ! $dir || ! wp_mkdir_p( $dir ) ) {
		return false;
	}
	$guards = array(
		'index.html' => '',
		'.htaccess'  => "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n",
	);
	foreach ( $guards as $file => $text ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions -- WP_Filesystem may need credentials, which a shopper's request can't give
		if ( ! file_exists( $dir . '/' . $file ) && false === file_put_contents( $dir . '/' . $file, $text ) ) {
			return false;
		}
	}
	return $dir;
}

/**
 * Keeps a file for the shop to print and returns its name in the upload folder, or false. Only an STL or 3MF without
 * code is kept. The shopper's name loses its inner dots, so x.php.stl can't leave a second extension a server would
 * run; the random prefix keeps names from colliding or being guessed.
 */
function superslice_keep_file( $name, $bytes ) {
	$ext = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
	if ( ! in_array( $ext, SUPERSLICE_EXTENSIONS, true ) || superslice_has_code( $bytes ) ) {
		return false;
	}
	$dir  = superslice_upload_dir();
	$base = mb_substr( str_replace( '.', '-', sanitize_file_name( pathinfo( $name, PATHINFO_FILENAME ) ) ), 0, 100 );
	$kept = bin2hex( random_bytes( 10 ) ) . '-' . ( '' === $base ? 'model' : $base ) . '.' . $ext;
	// The bytes are always geometry we rebuilt (superslice_clean_stl or superslice_clean_3mf), never the shopper's upload,
	// and the folder is uploads/superslice from wp_upload_dir(), which superslice_upload_dir guards against direct access.
	return $dir && false !== file_put_contents( $dir . '/' . $kept, $bytes ) ? $kept : false; // phpcs:ignore WordPress.WP.AlternativeFunctions -- WP_Filesystem may need credentials, which a shopper's request can't give
}

/** A kept file's path, from the name a quote or order stores (before 1.0.8, the full path); false for any other name. */
function superslice_kept_path( $kept ) {
	$name = basename( (string) $kept );
	$dir  = superslice_files_dir();
	return $dir && preg_match( '/^[a-z0-9]{20}-[^\/\\\\]+\.(stl|3mf)\z/', $name ) ? $dir . '/' . $name : false;
}

/** A kept file's name as the shopper uploaded it. */
function superslice_kept_name( $kept ) {
	return preg_replace( '/^[a-z0-9]{20}-/', '', basename( (string) $kept ) );
}

/** How a refusal from the API reads to a shopper; the shop's own setup problems are noted for Home. */
function superslice_refusal( WP_Error $e ) {
	$status = superslice_error_status( $e );
	if ( 402 === $status ) {
		superslice_note_problem( __( "You've used every quote in your plan this month, so shoppers can't get prices.", 'superslice' ) );
		return array( 'unavailable', 503 );
	}
	if ( 413 === $status ) {
		return array( 'too_big', 413 );
	}
	if ( 429 === $status || 0 === $status || $status >= 500 ) {
		return array( 'busy', 503 );
	}
	// Anything else is the shop's setup, not the shopper's file: tell the shop, and don't blame the file.
	superslice_note_problem( 'slicer_off' === superslice_error_code( $e ) ? superslice_api_message( $e ) : $e->get_error_message() );
	return array( 'unavailable', 503 );
}
