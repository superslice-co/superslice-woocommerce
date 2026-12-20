<?php
// Connecting the shop to a Superslice organisation: a browser hand-off to the console modelled on OAuth's authorization
// code flow with PKCE (docs/design/woocommerce-connect.md). The console sends the browser back with a one-time code,
// which this server trades for the organisation's API key.
defined( 'ABSPATH' ) || exit;

const SUPERSLICE_CONNECT_TTL = 15 * MINUTE_IN_SECONDS;

function superslice_base64url( $bytes ) {
	return rtrim( strtr( base64_encode( $bytes ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- the PKCE challenge is base64url by definition
}

/** The shop's name as people read it: get_bloginfo() escapes for HTML, which would show up as &amp; in the console. */
function superslice_shop_name() {
	return mb_substr( wp_strip_all_tags( html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' ) ), 0, 100 );
}

// The console adds state and code to this address and keeps what it already holds. Not wp_nonce_url, which escapes & for HTML.
function superslice_connect_callback() {
	return add_query_arg( array( 'action' => 'superslice_connected', '_wpnonce' => wp_create_nonce( 'superslice_connected' ) ), admin_url( 'admin-post.php' ) );
}

/** Sends the copartner to the console with a fresh state and PKCE challenge, both remembered for 15 minutes. */
function superslice_do_connect() {
	$state    = bin2hex( random_bytes( 16 ) );
	$verifier = bin2hex( random_bytes( 32 ) );
	set_transient( 'superslice_connect_' . $state, array( 'verifier' => $verifier, 'user' => get_current_user_id() ), SUPERSLICE_CONNECT_TTL );
	$url = add_query_arg( array_map( 'rawurlencode', array(
		'site'      => home_url(),
		'name'      => superslice_shop_name(),
		'return'    => superslice_connect_callback(),
		'state'     => $state,
		'challenge' => superslice_base64url( hash( 'sha256', $verifier, true ) ),
	) ), untrailingslashit( SUPERSLICE_CONSOLE_URL ) . '/connect/woocommerce' );
	return array( 'to' => $url, 'external' => true );
}

// The console sends the browser back here. The state, stored for this user's own Connect click, is checked too.
add_action( 'admin_post_superslice_connected', 'superslice_connected_callback' );
function superslice_connected_callback() {
	if ( ! current_user_can( SUPERSLICE_CAP ) ) {
		wp_die( esc_html__( 'You are not allowed to do that.', 'superslice' ), 403 );
	}
	check_admin_referer( 'superslice_connected' );
	$state = isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : '';
	$code  = isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : '';
	$error = isset( $_GET['error'] ) ? sanitize_key( wp_unslash( $_GET['error'] ) ) : '';
	$saved = $state && preg_match( '/^[A-Za-z0-9]+$/', $state ) ? get_transient( 'superslice_connect_' . $state ) : false;
	if ( $saved ) {
		delete_transient( 'superslice_connect_' . $state );
	}
	$expired = __( "This connection link has expired or isn't valid. Start again from WordPress.", 'superslice' );
	if ( ! $saved || (int) $saved['user'] !== get_current_user_id() ) {
		superslice_flash( 'error', $expired );
	} elseif ( 'access_denied' === $error ) {
		superslice_flash( 'error', __( 'You cancelled connecting. Connect again whenever you are ready.', 'superslice' ) );
	} elseif ( ! $code ) {
		superslice_flash( 'error', $expired );
	} else {
		$r   = superslice_api( 'POST', '/woocommerce/token', array( 'code' => $code, 'verifier' => $saved['verifier'], 'site' => home_url() ), null, '' );
		$key = ! is_wp_error( $r ) && isset( $r['api_key'] ) && is_string( $r['api_key'] ) ? sanitize_text_field( $r['api_key'] ) : '';
		if ( is_wp_error( $r ) ) {
			superslice_flash( 'error', 400 === superslice_error_status( $r ) ? $expired : superslice_api_message( $r ) );
		} elseif ( '' === $key ) {
			superslice_flash( 'error', superslice_api_message( superslice_api_error( 502, 'bad_response', 'no api_key' ) ) );
		} else {
			$org = isset( $r['org'] ) && is_array( $r['org'] ) ? $r['org'] : array();
			$org = array(
				'id'   => isset( $org['id'] ) && is_scalar( $org['id'] ) ? sanitize_text_field( (string) $org['id'] ) : '',
				'name' => isset( $org['name'] ) && is_scalar( $org['name'] ) ? sanitize_text_field( (string) $org['name'] ) : '',
			);
			$old = superslice_connection();
			update_option( 'superslice_connection', array( 'api_key' => $key, 'org' => $org, 'connected_at' => time() ), false );
			superslice_forget_cache();
			if ( $old && $old['api_key'] !== $key ) {
				// The old key would keep working for an organisation this shop no longer belongs to. Failing to revoke it changes nothing here.
				if ( empty( $old['revoked'] ) ) {
					superslice_api( 'DELETE', '/woocommerce/site', null, null, $old['api_key'] );
				}
				if ( isset( $old['org']['id'] ) && $old['org']['id'] !== $org['id'] ) {
					superslice_drop_own_profiles();
				}
			}
		}
	}
	wp_safe_redirect( superslice_url() );
	exit;
}

/**
 * Revokes the site's key at Superslice, then forgets it, even when Superslice can't be reached, so a shop can always
 * disconnect. The setup stays, so connecting again picks up where it was.
 */
function superslice_do_disconnect() {
	$r = superslice_connected() ? superslice_api( 'DELETE', '/woocommerce/site' ) : null;
	delete_option( 'superslice_connection' );
	superslice_forget_cache();
	// 401 and 404: the key or the site is already gone at Superslice.
	if ( is_wp_error( $r ) && ! in_array( superslice_error_status( $r ), array( 401, 404 ), true ) ) {
		return array( 'to' => superslice_url(), 'flash' => array( 'error', __( "Disconnected, but Superslice couldn't release this shop's key. Revoke it in the Superslice console under API keys.", 'superslice' ) ) );
	}
	return array( 'to' => superslice_url() );
}

/** Another organisation doesn't have this one's uploaded profiles, so the setup forgets them and asks to be looked over. */
function superslice_drop_own_profiles() {
	$setup    = superslice_setup();
	$printers = array_values( array_filter( $setup['printers'], function ( $p ) {
		return empty( $p['id'] );
	} ) );
	$materials = array_values( array_filter( $setup['materials'], function ( $m ) {
		return empty( $m['printer_id'] ) && empty( $m['filament_id'] );
	} ) );
	$patch = array( 'printers' => $printers, 'materials' => $materials, 'review' => true );
	if ( ! $printers || ! $materials ) {
		$patch['completed_at'] = null;
	}
	superslice_update_setup( $patch );
}

/** Drops what was read with the old key: another organisation may have other prices and profiles. */
function superslice_forget_cache() {
	delete_transient( 'superslice_offer' );
}
