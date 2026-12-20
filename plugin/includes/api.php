<?php
// The Superslice API: the public /v1 API and the /woocommerce site routes, both with the shop's own key.
defined( 'ABSPATH' ) || exit;

const SUPERSLICE_CATALOGUE_TTL = HOUR_IN_SECONDS;

/**
 * Calls the API and returns the decoded JSON body (null for 204), or a WP_Error whose data holds
 * { status, code, title, errors, retry_after }. Status 0 means Superslice couldn't be reached.
 *
 * $form sends multipart instead of JSON: field => string, or field => array( filename, bytes ).
 * A 429 is retried after the wait the API asks for, a few times, except on shoppers' requests, which can't wait.
 */
function superslice_api( $method, $path, $body = null, $form = null, $key = null ) {
	$shopper = ! is_admin();
	$own     = null === $key;
	$key = $own ? superslice_api_key() : $key;
	if ( ! $key && $own ) {
		return superslice_api_error( 401, 'unauthorized', 'not connected' );
	}
	$args = array(
		'method'  => $method,
		'timeout' => $form ? 120 : ( $shopper ? 10 : 30 ),
		'headers' => array(
			'Accept'     => 'application/json',
			'User-Agent' => 'Superslice-WooCommerce/' . SUPERSLICE_VERSION,
		),
	);
	if ( $key ) {
		$args['headers']['Authorization'] = 'Bearer ' . $key;
	}
	if ( $form ) {
		$boundary                        = 'superslice' . wp_generate_password( 24, false );
		$args['body']                    = superslice_multipart( $form, $boundary );
		$args['headers']['Content-Type'] = 'multipart/form-data; boundary=' . $boundary;
	} elseif ( null !== $body ) {
		$args['body']                    = wp_json_encode( $body );
		$args['headers']['Content-Type'] = 'application/json';
	}
	$url = untrailingslashit( SUPERSLICE_API_URL ) . $path;
	for ( $attempt = 0; ; $attempt++ ) {
		$r = wp_remote_request( $url, $args );
		if ( is_wp_error( $r ) ) {
			return superslice_api_error( 0, 'unreachable', $r->get_error_message() );
		}
		$status = (int) wp_remote_retrieve_response_code( $r );
		$wait   = (int) wp_remote_retrieve_header( $r, 'retry-after' );
		if ( 429 === $status && $attempt < 3 && ! $shopper ) {
			sleep( max( 1, min( $wait, 5 ) ) );
			continue;
		}
		break;
	}
	$json = json_decode( wp_remote_retrieve_body( $r ), true );
	if ( $status >= 200 && $status < 300 ) {
		return 204 === $status || is_array( $json ) ? $json : superslice_api_error( 502, 'bad_response', 'the response is not a JSON object' );
	}
	if ( 401 === $status && $own ) {
		superslice_mark_revoked();
	}
	$p = is_array( $json ) ? $json : array();
	return superslice_api_error(
		$status,
		isset( $p['code'] ) && is_string( $p['code'] ) ? $p['code'] : 'http_' . $status,
		isset( $p['title'] ) && is_string( $p['title'] ) ? $p['title'] : 'http_' . $status,
		isset( $p['errors'] ) && is_array( $p['errors'] ) ? $p['errors'] : array(),
		$wait
	);
}

function superslice_api_error( $status, $code, $title, array $errors = array(), $retry_after = 0 ) {
	return new WP_Error( 'superslice_api', $title, array( 'status' => $status, 'code' => $code, 'title' => $title, 'errors' => $errors, 'retry_after' => $retry_after ) );
}

function superslice_error_status( $e ) {
	return is_wp_error( $e ) ? (int) $e->get_error_data()['status'] : 0;
}

function superslice_error_code( $e ) {
	return is_wp_error( $e ) && isset( $e->get_error_data()['code'] ) ? $e->get_error_data()['code'] : '';
}

function superslice_multipart( array $form, $boundary ) {
	$out = '';
	foreach ( $form as $name => $value ) {
		$out .= '--' . $boundary . "\r\n";
		if ( is_array( $value ) ) {
			$file = str_replace( array( '"', "\r", "\n" ), '', $value[0] );
			$out .= 'Content-Disposition: form-data; name="' . $name . '"; filename="' . $file . "\"\r\nContent-Type: application/octet-stream\r\n\r\n" . $value[1] . "\r\n";
		} else {
			$out .= 'Content-Disposition: form-data; name="' . $name . "\"\r\n\r\n" . $value . "\r\n";
		}
	}
	return $out . '--' . $boundary . "--\r\n";
}

/**
 * GET with two caches. Catalogue reads (/v1/engines…) are the same for every shop and fixed per release, so they're
 * kept an hour. Every other read is kept for the rest of this request only, since a page asks /v1/slicers once per printer.
 */
function superslice_get( $path ) {
	static $memo = array();
	if ( isset( $memo[ $path ] ) ) {
		return $memo[ $path ];
	}
	$catalogue = 0 === strpos( $path, '/v1/engines/' );
	$key       = 'superslice_cat_' . md5( $path );
	$hit       = $catalogue ? get_transient( $key ) : false;
	if ( false !== $hit ) {
		return $memo[ $path ] = $hit;
	}
	$value = superslice_api( 'GET', $path );
	if ( ! is_wp_error( $value ) && $catalogue ) {
		set_transient( $key, $value, SUPERSLICE_CATALOGUE_TTL );
	}
	return $memo[ $path ] = $value;
}

/** What a copartner reads when a call fails, in plain words. */
function superslice_api_message( WP_Error $e ) {
	$status = superslice_error_status( $e );
	if ( 0 === $status ) {
		return __( "We couldn't reach Superslice. Check your site's internet connection and try again in a minute.", 'superslice' );
	}
	if ( 401 === $status ) {
		return __( 'Superslice no longer accepts this shop. Reconnect it from the Superslice home page.', 'superslice' );
	}
	if ( 402 === $status ) {
		return __( "You've used every quote in your plan this month. Change plan to keep quoting.", 'superslice' );
	}
	if ( 429 === $status ) {
		return __( 'Superslice is busy with lots of requests from your shop. Try again in a minute.', 'superslice' );
	}
	if ( $status >= 500 ) {
		return __( 'Superslice had a problem on its side. Try again in a few minutes.', 'superslice' );
	}
	if ( 'slicer_off' === superslice_error_code( $e ) ) {
		// The API names the slicer as the request did, by id or by name: "bambu-studio is turned off for this organisation".
		$name = __( 'This slicer', 'superslice' );
		foreach ( superslice_slicers() as $id => $s ) {
			if ( false !== strpos( $e->get_error_message(), $id ) || false !== strpos( $e->get_error_message(), $s['label'] ) ) {
				$name = $s['label'];
			}
		}
		/* translators: %s: slicer name, like Bambu Studio */
		return sprintf( __( '%s is turned off for your Superslice organisation. Turn it on in the Superslice console under Slicers & presets, or pick another slicer in setup.', 'superslice' ), $name );
	}
	return __( "Superslice couldn't do that. Try again, or contact us if it keeps happening.", 'superslice' );
}

/* ---------- The connection ---------- */

function superslice_connection() {
	$c = get_option( 'superslice_connection' );
	return is_array( $c ) && ! empty( $c['api_key'] ) ? $c : null;
}

function superslice_api_key() {
	$c = superslice_connection();
	return $c && empty( $c['revoked'] ) ? $c['api_key'] : '';
}

/** Connected with a key Superslice still accepts. */
function superslice_connected() {
	return '' !== superslice_api_key();
}

function superslice_mark_revoked() {
	$c = superslice_connection();
	if ( $c && empty( $c['revoked'] ) ) {
		$c['revoked'] = true;
		update_option( 'superslice_connection', $c, false );
	}
}

/** The shop's site record: { org, plan, usage: { used, limit, resets_at }, console_url }, or a WP_Error. */
function superslice_site() {
	$s = superslice_get( '/woocommerce/site' );
	if ( is_wp_error( $s ) ) {
		return $s;
	}
	$u  = isset( $s['usage'] ) && is_array( $s['usage'] ) ? $s['usage'] : array();
	$ok = isset( $u['used'], $u['resets_at'], $s['plan']['name'], $s['org']['name'] ) && array_key_exists( 'limit', $u )
		&& is_numeric( $u['used'] ) && ( null === $u['limit'] || is_numeric( $u['limit'] ) ) && is_string( $u['resets_at'] )
		&& is_scalar( $s['plan']['name'] ) && is_scalar( $s['org']['name'] );
	return $ok ? $s : superslice_api_error( 502, 'bad_response', 'the site record is missing fields' );
}

/** This shop's host with its port, as the API names the site and slices record it in metadata.site. */
function superslice_site_host() {
	$u = wp_parse_url( home_url() );
	return ( isset( $u['host'] ) ? $u['host'] : '' ) . ( isset( $u['port'] ) ? ':' . $u['port'] : '' );
}
