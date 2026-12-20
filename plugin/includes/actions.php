<?php
// Every form posts here. One nonce check for the form's action, one capability check, then a handler from the table that
// returns where to go next.
defined( 'ABSPATH' ) || exit;

add_action( 'admin_post_superslice', 'superslice_dispatch' );
function superslice_dispatch() {
	// PHP drops every field of a post over post_max_size, the nonce too, so the form can only be sent back with a reason.
	if ( ! $_POST && isset( $_SERVER['CONTENT_LENGTH'] ) && (int) $_SERVER['CONTENT_LENGTH'] > 0 ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nothing is read or changed; this only says why
		$from = wp_get_referer();
		$from = $from ? $from : superslice_url( 'superslice-quote-box' );
		superslice_flash( 'error', false !== strpos( $from, 'page=superslice-presets' ) ? superslice_preset_too_big() : superslice_shopper_error( 'too_big' ) );
		wp_safe_redirect( $from );
		exit;
	}
	$do = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked on the next line
	check_admin_referer( 'superslice_' . $do );
	superslice_verified( true );
	if ( ! current_user_can( SUPERSLICE_CAP ) ) {
		wp_die( esc_html__( 'You are not allowed to do that.', 'superslice' ), 403 );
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
		'add_preset'    => 'superslice_do_add_preset',
		'delete_preset' => 'superslice_do_delete_preset',
	);
	if ( ! isset( $handlers[ $do ] ) ) {
		wp_die( esc_html__( 'Unknown action.', 'superslice' ), 400 );
	}
	$result = call_user_func( $handlers[ $do ] );
	if ( ! empty( $result['flash'] ) ) {
		superslice_flash( $result['flash'][0], $result['flash'][1] );
	}
	if ( ! empty( $result['external'] ) ) {
		add_filter( 'allowed_redirect_hosts', function ( $hosts ) {
			$hosts[] = wp_parse_url( SUPERSLICE_CONSOLE_URL, PHP_URL_HOST );
			return $hosts;
		} );
	}
	wp_safe_redirect( $result['to'] );
	exit;
}

/** Whether superslice_dispatch has checked this request's nonce; true is passed only right after it has. */
function superslice_verified( $now = false ) {
	static $verified = false;
	$verified = $verified || $now;
	return $verified;
}

// Reads a field of the request that superslice_dispatch has already verified. Unslashed and sanitized, arrays too.
function superslice_in( $key, $default = '' ) {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce is checked in superslice_dispatch
	return superslice_verified() && isset( $_POST[ $key ] ) ? map_deep( wp_unslash( $_POST[ $key ] ), 'sanitize_text_field' ) : $default;
}

/** A field read as text: an array sent where one value belongs reads as ''. */
function superslice_text( $value ) {
	return is_scalar( $value ) ? (string) $value : '';
}

/** An uploaded file of the verified request: { name, tmp_name }, null when none was sent, or an error code. */
function superslice_uploaded( $key, array $extensions, $max ) {
	$f = superslice_verified() && isset( $_FILES[ $key ] ) ? $_FILES[ $key ] : null; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- the nonce is checked in superslice_dispatch, the file field by field below
	if ( ! $f || UPLOAD_ERR_NO_FILE === $f['error'] ) {
		return null;
	}
	if ( UPLOAD_ERR_INI_SIZE === $f['error'] || UPLOAD_ERR_FORM_SIZE === $f['error'] || $f['size'] > $max ) {
		return 'too_big';
	}
	$name = sanitize_file_name( $f['name'] );
	if ( UPLOAD_ERR_OK !== $f['error'] || ! in_array( strtolower( pathinfo( $name, PATHINFO_EXTENSION ) ), $extensions, true ) || ! is_uploaded_file( $f['tmp_name'] ) ) {
		return 'wrong_type';
	}
	return array( 'name' => $name, 'tmp_name' => $f['tmp_name'] );
}

function superslice_is_number( $s ) {
	return (bool) preg_match( '/^\d+(\.\d+)?$/', (string) $s );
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

/** Colours ticked or added for one material: each "Name|#rrggbb" once, with a name and a real hex value. */
function superslice_colours_from( array $row ) {
	$out = array();
	$add = function ( $name, $hex ) use ( &$out ) {
		$name = mb_substr( trim( $name ), 0, 40 );
		if ( '' !== $name && preg_match( '/^#[0-9a-f]{6}$/i', $hex ) && ! in_array( $name, wp_list_pluck( $out, 'name' ), true ) ) {
			$out[] = array( 'name' => $name, 'hex' => strtolower( $hex ) );
		}
	};
	foreach ( isset( $row['colours'] ) ? (array) $row['colours'] : array() as $v ) {
		$parts = explode( '|', superslice_text( $v ), 2 );
		$add( $parts[0], isset( $parts[1] ) ? $parts[1] : '' );
	}
	if ( ! empty( $row['new_name'] ) ) {
		$add( superslice_text( $row['new_name'] ), isset( $row['new_hex'] ) ? superslice_text( $row['new_hex'] ) : '' );
	}
	return $out;
}

function superslice_do_printers() {
	$setup = superslice_setup();
	$own   = superslice_own_presets();
	$own   = is_wp_error( $own ) ? array() : $own;
	$can   = superslice_possible_choices( $setup );
	$pick  = (array) superslice_in( 'choice' );
	$sup   = superslice_in( 'supports' );

	$info = array();
	$in   = (array) superslice_in( 'info' );
	foreach ( superslice_material_labels( $setup ) as $i => $label ) {
		$row            = isset( $in[ $i ] ) ? (array) $in[ $i ] : array();
		$info[ $label ] = array( 'name' => isset( $row['name'] ) ? mb_substr( trim( superslice_text( $row['name'] ) ), 0, 60 ) : '', 'colours' => superslice_colours_from( $row ) );
	}

	// Picking just one quality or infill would be a choice with nothing to choose, so it means all.
	$some      = function ( $key, $allowed ) {
		$v = array_values( array_intersect( $allowed, (array) superslice_in( $key ) ) );
		return count( $v ) > 1 ? $v : array();
	};
	$qualities = superslice_quality_labels( $setup, $own );
	$style     = superslice_in( 'support_style' );
	superslice_update_setup( array(
		'review'         => false,
		'choices'        => array(
			'printer'  => ! empty( $pick['printer'] ) && $can['printer'],
			'nozzle'   => ! empty( $pick['nozzle'] ) && $can['nozzle'],
			'quality'  => ! empty( $pick['quality'] ),
			'infill'   => ! empty( $pick['infill'] ),
			'supports' => in_array( $sup, array( 'auto', 'shopper', 'never' ), true ) ? $sup : 'auto',
			'plate'    => ! empty( $pick['plate'] ) && $can['plate'],
			'size'     => ! empty( $pick['size'] ),
		),
		'material_info'  => $info,
		'print_settings' => array(
			'quality'          => in_array( superslice_in( 'quality' ), $qualities, true ) ? superslice_in( 'quality' ) : '',
			'qualities'        => $some( 'qualities', $qualities ),
			'infill'           => in_array( superslice_in( 'infill' ), SUPERSLICE_INFILLS, true ) ? superslice_in( 'infill' ) : '',
			'infills'          => $some( 'infills', SUPERSLICE_INFILLS ),
			'support_style'    => in_array( $style, array( 'preset', 'tree', 'normal' ), true ) ? $style : 'preset',
			'build_plate_only' => (bool) superslice_in( 'build_plate_only' ),
		),
	) );
	return array( 'to' => superslice_url( 'superslice-printers' ), 'flash' => array( 'success', __( 'Saved.', 'superslice' ) ) );
}

/* ---------- Prices ---------- */

function superslice_prices_draft_key() {
	return 'superslice_prices_draft_' . get_current_user_id();
}

/** The prices as the page edits them: { minimum, lines: [ { name, basis, amount, cases } ] }, from an unsaved draft or the API. */
function superslice_prices_draft( array $setup ) {
	$draft = get_transient( superslice_prices_draft_key() );
	if ( is_array( $draft ) ) {
		return $draft;
	}
	$p = superslice_pricing();
	if ( is_wp_error( $p ) ) {
		return $p;
	}
	$offer = superslice_price_offer( $setup );
	$lines = array();
	foreach ( $p ? $p['lines'] : array() as $l ) {
		$lines[] = array( 'name' => $l['name'], 'basis' => $l['basis'], 'amount' => $l['amount'], 'cases' => superslice_to_cases( isset( $l['variations'] ) ? $l['variations'] : array(), $offer ) );
	}
	return array( 'minimum' => $p ? $p['minimum'] : '0', 'lines' => $lines );
}

/** A kept variation's form key: it can't be sent through a form as data, so the page names it by its contents. */
function superslice_kept_key( array $v ) {
	unset( $v['amount'] );
	return 'kept:' . md5( wp_json_encode( $v ) );
}

function superslice_do_prices() {
	$setup = superslice_setup();
	$offer = superslice_price_offer( $setup );
	$back  = array( 'to' => superslice_url( 'superslice-prices' ) );
	$prev  = superslice_prices_draft( $setup );
	$kept  = array();
	foreach ( is_wp_error( $prev ) ? array() : $prev['lines'] as $l ) {
		foreach ( $l['cases'] as $c ) {
			if ( 'kept' === $c['on'] ) {
				$kept[ superslice_kept_key( $c['variation'] ) ] = $c['variation'];
			}
		}
	}
	$basis = superslice_basis();
	$lines = array();
	foreach ( (array) superslice_in( 'lines' ) as $l ) {
		$l     = (array) $l;
		$cases = array();
		foreach ( isset( $l['cases'] ) ? (array) $l['cases'] : array() as $c ) {
			$c      = (array) $c;
			$key    = isset( $c['key'] ) ? superslice_text( $c['key'] ) : '';
			$amount = trim( isset( $c['amount'] ) ? superslice_text( $c['amount'] ) : '' );
			$case   = isset( $kept[ $key ] ) ? array( 'on' => 'kept', 'variation' => $kept[ $key ], 'amount' => $amount ) : superslice_case_from_key( $key, $amount, $offer );
			if ( $case ) {
				$cases[] = $case;
			}
		}
		$b       = isset( $l['basis'] ) ? superslice_text( $l['basis'] ) : '';
		$lines[] = array(
			'name'   => trim( isset( $l['name'] ) ? superslice_text( $l['name'] ) : '' ),
			'basis'  => isset( $basis[ $b ] ) ? $b : 'order',
			'amount' => trim( isset( $l['amount'] ) ? superslice_text( $l['amount'] ) : '' ),
			'cases'  => $cases,
		);
	}
	$minimum = trim( superslice_text( superslice_in( 'minimum' ) ) );
	$op      = superslice_text( superslice_in( 'op' ) );

	if ( '' !== $op ) {
		// Adding or removing a row keeps what was typed as an unsaved draft until Save checks it.
		// "remove:2", "remove_case:2:0", "add_case:2" or "add:packing"; an index that isn't digits matches no line.
		$parts = array_pad( explode( ':', $op, 3 ), 3, '' );
		$at    = ctype_digit( $parts[1] ) ? (int) $parts[1] : -1;
		if ( 'remove' === $parts[0] ) {
			unset( $lines[ $at ] );
		} elseif ( 'remove_case' === $parts[0] && isset( $lines[ $at ] ) && ctype_digit( $parts[2] ) ) {
			array_splice( $lines[ $at ]['cases'], (int) $parts[2], 1 );
		} elseif ( 'add_case' === $parts[0] && isset( $lines[ $at ] ) ) {
			$l    = &$lines[ $at ];
			$used = array_map( 'superslice_case_key', $l['cases'] );
			foreach ( superslice_case_options( $offer ) as $key => $label ) {
				if ( ! in_array( $key, $used, true ) ) {
					$l['cases'][] = superslice_case_from_key( $key, $l['amount'], $offer );
					break;
				}
			}
			unset( $l );
		} elseif ( 'add' === $parts[0] && 'other' === $parts[1] ) {
			$lines[] = array( 'name' => '', 'basis' => 'order', 'amount' => '0', 'cases' => array() );
		} elseif ( 'add' === $parts[0] && isset( superslice_extras()[ $parts[1] ] ) ) {
			$x       = superslice_extras()[ $parts[1] ];
			$lines[] = array( 'name' => $x['name'], 'basis' => $x['basis'], 'amount' => $x['amount'], 'cases' => array() );
		}
		set_transient( superslice_prices_draft_key(), array( 'minimum' => $minimum, 'lines' => array_values( $lines ) ), HOUR_IN_SECONDS );
		return $back;
	}

	$ok    = superslice_is_number( $minimum );
	$names = array();
	foreach ( $lines as $l ) {
		$ok      = $ok && '' !== $l['name'] && superslice_is_number( $l['amount'] );
		$names[] = strtolower( $l['name'] );
		foreach ( $l['cases'] as $c ) {
			$ok = $ok && superslice_is_number( $c['amount'] );
		}
	}
	$draft = array( 'minimum' => $minimum, 'lines' => $lines );
	if ( ! $ok ) {
		set_transient( superslice_prices_draft_key(), $draft, HOUR_IN_SECONDS );
		return $back + array( 'flash' => array( 'error', __( "Every charge needs a name and a number. Use 0 for anything you don't charge.", 'superslice' ) ) );
	}
	if ( count( $names ) !== count( array_unique( $names ) ) ) {
		set_transient( superslice_prices_draft_key(), $draft, HOUR_IN_SECONDS );
		return $back + array( 'flash' => array( 'error', __( 'Two charges have the same name. Give each charge its own name.', 'superslice' ) ) );
	}
	$api_lines = array_map( function ( $l ) use ( $offer ) {
		return array( 'name' => $l['name'], 'basis' => $l['basis'], 'amount' => $l['amount'], 'variations' => superslice_to_variations( $l['cases'], $offer ) );
	}, $lines );
	$r = superslice_save_pricing_lines( $minimum, $api_lines );
	if ( is_wp_error( $r ) ) {
		set_transient( superslice_prices_draft_key(), $draft, HOUR_IN_SECONDS );
		return $back + array( 'flash' => array( 'error', superslice_price_error( $r ) ) );
	}
	delete_transient( superslice_prices_draft_key() );
	return $back + array( 'flash' => array( 'success', __( 'Prices saved.', 'superslice' ) ) );
}

// Charges a shop can add in one click, named the way most print shops name them.
function superslice_extras() {
	return array(
		'packing' => array( 'name' => __( 'Packing', 'superslice' ), 'basis' => 'order', 'amount' => '0', 'label' => __( 'Packing fee', 'superslice' ) ),
		'margin'  => array( 'name' => __( 'Profit margin', 'superslice' ), 'basis' => 'percent', 'amount' => '20', 'label' => __( 'Profit margin', 'superslice' ) ),
		'setup'   => array( 'name' => __( 'Setup fee', 'superslice' ), 'basis' => 'order', 'amount' => '0', 'label' => __( 'Setup fee', 'superslice' ) ),
	);
}

/* ---------- Quote box ---------- */

function superslice_do_quote_box() {
	$back = array( 'to' => superslice_url( 'superslice-quote-box' ) );
	$n    = (int) round( (float) superslice_text( superslice_in( 'quotes_per_hour' ) ) );
	if ( $n < 1 || $n > 1000 ) {
		return $back + array( 'flash' => array( 'error', __( 'Quotes per hour must be a number from 1 to 1000.', 'superslice' ) ) );
	}
	superslice_update_setup( array( 'quotes_per_hour' => $n, 'file_settings' => 'file' === superslice_in( 'file_settings' ) ? 'file' : 'shop' ) );
	return $back + array( 'flash' => array( 'success', __( 'Saved.', 'superslice' ) ) );
}

/** A real quote, like a shopper's, on the shop's file or a sample box. Counts toward the month's quotes. */
function superslice_do_test_quote() {
	$back  = array( 'to' => superslice_url( 'superslice-quote-box' ) . '#superslice-test' );
	$setup = superslice_setup();
	$offer = superslice_offer();
	if ( ! $offer ) {
		return $back + array( 'flash' => array( 'error', __( "Quotes can't be priced yet. Check your prices are set and your materials are picked.", 'superslice' ) ) );
	}
	// The file is read and rebuilt as a shopper's is in superslice_rest_quote, with the same memory, but nothing is kept.
	wp_raise_memory_limit( 'superslice' );
	$file = superslice_uploaded( 'file', superslice_extensions(), superslice_max_bytes() );
	if ( is_string( $file ) ) {
		return $back + array( 'flash' => array( 'error', superslice_shopper_error( $file ) ) );
	}
	$name  = $file ? $file['name'] : 'sample-box.stl';
	$field = function ( $k ) {
		return superslice_text( superslice_in( $k ) );
	};
	$q = superslice_quote_from_fields( $setup, $offer, $field, $name, 'woocommerce-admin-test' );
	if ( null === $q['scale'] ) {
		return $back + array( 'flash' => array( 'error', superslice_shopper_error( 'size_range' ) ) );
	}
	// phpcs:disable WordPress.WP.AlternativeFunctions -- reads the upload from PHP's temp folder
	if ( 'stl' === strtolower( pathinfo( $name, PATHINFO_EXTENSION ) ) ) {
		$bytes = superslice_clean_stl( $file ? file_get_contents( $file['tmp_name'] ) : superslice_box_stl(), $q['scale'] );
	} else {
		$bytes = superslice_clean_3mf( $file['tmp_name'] );
		$bytes = is_string( $bytes ) && $q['picks']['from_file'] ? file_get_contents( $file['tmp_name'] ) : $bytes;
	}
	// phpcs:enable WordPress.WP.AlternativeFunctions
	if ( ! is_string( $bytes ) ) {
		$code = is_wp_error( $bytes ) && 'wrong_type' !== $bytes->get_error_code() ? $bytes->get_error_code() : 'unreadable';
		return $back + array( 'flash' => array( 'error', superslice_shopper_error( $code ) ) );
	}
	$quote = superslice_start_quote( $setup, $q['material'], $name, $bytes, '', $q['metadata'], $q['picks'] );
	if ( is_wp_error( $quote ) ) {
		return $back + array( 'flash' => array( 'error', 400 === superslice_error_status( $quote ) && 'slicer_off' !== superslice_error_code( $quote ) ? __( "Superslice couldn't price with this setup. Check your printers and materials, then try again.", 'superslice' ) : superslice_api_message( $quote ) ) );
	}
	set_transient( 'superslice_test_' . get_current_user_id(), $quote['token'], DAY_IN_SECONDS );
	superslice_update_setup( array( 'test_quoted_at' => $setup['test_quoted_at'] ? $setup['test_quoted_at'] : time() ) );
	return $back;
}

function superslice_do_create_page() {
	$setup = superslice_setup();
	if ( ! current_user_can( 'publish_pages' ) ) {
		return array( 'to' => superslice_url( 'superslice-quote-box' ), 'flash' => array( 'error', __( "Your account can't publish pages. Ask an administrator to create the quote page.", 'superslice' ) ) );
	}
	if ( ! superslice_quote_page_live( $setup ) ) {
		$id = wp_insert_post( array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => __( 'Get a 3D print quote', 'superslice' ),
			'post_content' => '[superslice_quote_box]',
		) );
		if ( is_wp_error( $id ) || ! $id ) {
			return array( 'to' => superslice_url( 'superslice-quote-box' ), 'flash' => array( 'error', __( "We couldn't create the page. Try again.", 'superslice' ) ) );
		}
		superslice_update_setup( array( 'quote_page_id' => $id ) );
	}
	return array( 'to' => superslice_url( 'superslice-quote-box' ), 'flash' => array( 'success', __( 'Your quote page is ready. Shoppers can open it now.', 'superslice' ) ) );
}

function superslice_do_dismiss_guide() {
	superslice_update_setup( array( 'guide_dismissed' => true ) );
	return array( 'to' => superslice_url() );
}

/* ---------- The shop's own slicer profiles ---------- */

// The API takes preset files up to 1,000,000 bytes (LIMITS.fileBytes in superslice-api); a bigger one would only come back as a 413.
const SUPERSLICE_PRESET_BYTES = 1000000;
const SUPERSLICE_PRESET_FILES = array( 'json', 'ini', 'zip', 'bbscfg', 'bbsflmt', 'elegoo_printer', 'elegoo_filament', 'orca_printer', 'orca_filament' );

function superslice_preset_too_big() {
	return __( 'That file is over 1 MB. Export just the profiles you need and try again.', 'superslice' );
}

function superslice_do_add_preset() {
	$back = array( 'to' => superslice_url( 'superslice-presets' ) );
	$file = superslice_uploaded( 'file', SUPERSLICE_PRESET_FILES, SUPERSLICE_PRESET_BYTES );
	if ( 'too_big' === $file ) {
		return $back + array( 'flash' => array( 'error', superslice_preset_too_big() ) );
	}
	if ( 'wrong_type' === $file ) {
		return $back + array( 'flash' => array( 'error', __( "That isn't a profile file. Upload the .json, .ini, .zip or bundle file your slicer exports.", 'superslice' ) ) );
	}
	if ( ! $file ) {
		return $back + array( 'flash' => array( 'error', __( 'Choose a profile file to upload.', 'superslice' ) ) );
	}
	$form = array( 'file' => array( $file['name'], file_get_contents( $file['tmp_name'] ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- reads the upload from PHP's temp folder
	// PrusaSlicer's .ini files name their slicer; every other file needs it picked.
	if ( 'ini' !== strtolower( pathinfo( $file['name'], PATHINFO_EXTENSION ) ) ) {
		$form['slicer'] = superslice_text( superslice_in( 'slicer' ) );
		if ( ! isset( superslice_slicers()[ $form['slicer'] ] ) ) {
			return $back + array( 'flash' => array( 'error', __( 'Pick the slicer the profile is from.', 'superslice' ) ) );
		}
	}
	$r = superslice_api( 'POST', '/v1/presets', null, $form );
	if ( is_wp_error( $r ) ) {
		$status = superslice_error_status( $r );
		$code   = superslice_error_code( $r );
		if ( 'plan_limit_reached' === $code ) {
			$msg = __( "Your plan can't hold more profiles. Delete one, or change plan, then try again.", 'superslice' );
		} elseif ( 413 === $status ) {
			$msg = superslice_preset_too_big();
		} elseif ( 409 === $status ) {
			$msg = __( 'You already have a profile with that name. Delete the old one first, or rename it in your slicer.', 'superslice' );
		} elseif ( 400 === $status ) {
			$msg = __( "We couldn't read that file. In your slicer, export the printer, filament or print settings profile and upload the file it saves.", 'superslice' );
		} else {
			$msg = superslice_api_message( $r );
		}
		return $back + array( 'flash' => array( 'error', $msg ) );
	}
	delete_transient( 'superslice_offer' );
	/* translators: %s: profile names */
	return $back + array( 'flash' => array( 'success', sprintf( __( "Added %s. We're checking it now.", 'superslice' ), implode( ', ', wp_list_pluck( $r['data'], 'name' ) ) ) ) );
}

/** Deletes a profile and takes it out of the setup, with the materials it quoted; an emptied setup reopens the wizard. */
function superslice_do_delete_preset() {
	$id = sanitize_text_field( superslice_in( 'id' ) );
	$r  = superslice_api( 'DELETE', '/v1/presets/' . rawurlencode( $id ) );
	if ( is_wp_error( $r ) && 404 !== superslice_error_status( $r ) ) {
		return array( 'to' => superslice_url( 'superslice-presets' ), 'flash' => array( 'error', superslice_api_message( $r ) ) );
	}
	$setup     = superslice_setup();
	$printers  = array_values( array_filter( $setup['printers'], function ( $p ) use ( $id ) {
		return empty( $p['id'] ) || $p['id'] !== $id;
	} ) );
	$materials = array_values( array_filter( $setup['materials'], function ( $m ) use ( $id ) {
		return $m['printer_id'] !== $id && $m['filament_id'] !== $id;
	} ) );
	$patch     = array( 'printers' => $printers, 'materials' => $materials );
	if ( ! $printers || ! $materials ) {
		$patch['completed_at'] = null;
	}
	superslice_update_setup( $patch );
	return array( 'to' => superslice_url( 'superslice-presets' ), 'flash' => array( 'success', __( 'Profile deleted.', 'superslice' ) ) );
}
