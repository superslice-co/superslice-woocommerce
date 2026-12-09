<?php
// Menu, access rules and the markup helpers every page shares.
defined( 'ABSPATH' ) || exit;

const SUPERSLICE_CAP = 'manage_woocommerce';

function superslice_pages() {
	return array(
		'superslice'           => array( 'Home', 'superslice_page_home' ),
		'superslice-quotes'    => array( 'Quotes', 'superslice_page_quotes' ),
		'superslice-printers'  => array( 'Printers &amp; materials', 'superslice_page_printers' ),
		'superslice-prices'    => array( 'Prices', 'superslice_page_prices' ),
		'superslice-quote-box' => array( 'Quote box', 'superslice_page_quote_box' ),
		'superslice-plan'      => array( 'Plan &amp; usage', 'superslice_page_plan' ),
	);
}

add_action( 'admin_menu', 'superslice_menu' );
function superslice_menu() {
	add_menu_page( 'Superslice', 'Superslice', SUPERSLICE_CAP, 'superslice', 'superslice_page_home', 'dashicons-products', 56 );
	foreach ( superslice_pages() as $slug => $page ) {
		add_submenu_page( 'superslice', wp_strip_all_tags( html_entity_decode( $page[0] ) ), $page[0], SUPERSLICE_CAP, $slug, $page[1] );
	}
	add_submenu_page( 'superslice', 'Set up quoting', 'Set up quoting', SUPERSLICE_CAP, 'superslice-setup', 'superslice_page_setup' );
}

// The wizard is reached from Home, so it keeps its page but loses its menu entry. Removing it any earlier than
// admin_head also drops the page itself, and WordPress then refuses the URL.
add_action( 'admin_head', function () {
	remove_submenu_page( 'superslice', 'superslice-setup' );
} );
add_filter( 'submenu_file', function ( $file ) {
	return 'superslice-setup' === superslice_current_page() ? 'superslice' : $file;
} );
add_filter( 'submenu_file', function ( $file ) {
	return 'superslice-setup' === superslice_current_page() ? 'superslice' : $file;
} );

function superslice_current_page() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- reading which admin page this is
	$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
	return 0 === strpos( $page, 'superslice' ) ? $page : '';
}

// Not connected: only Home (the Connect screen). Connected but not set up: Home sends to the wizard.
add_action( 'admin_init', function () {
	$page = superslice_current_page();
	if ( ! $page || wp_doing_ajax() || ! current_user_can( SUPERSLICE_CAP ) ) {
		return;
	}
	$to = null;
	if ( ! superslice_connection() ) {
		$to = 'superslice' === $page ? null : superslice_url();
	} elseif ( ! superslice_is_set_up() ) {
		$to = 'superslice' === $page ? superslice_url( 'superslice-setup', array( 'step' => 'welcome' ) ) : ( 'superslice-setup' === $page ? null : superslice_url() );
	}
	if ( $to ) {
		wp_safe_redirect( $to );
		exit;
	}
} );

add_action( 'admin_enqueue_scripts', function ( $hook ) {
	if ( false === strpos( $hook, 'superslice' ) ) {
		return;
	}
	wp_enqueue_style( 'superslice-admin', SUPERSLICE_URL . 'assets/admin.css', array(), SUPERSLICE_VERSION );
	wp_enqueue_script( 'superslice-admin', SUPERSLICE_URL . 'assets/admin.js', array(), SUPERSLICE_VERSION, true );
} );

function superslice_flash( $type, $message ) {
	set_transient( 'superslice_flash_' . get_current_user_id(), array( $type, $message ), 60 );
}

function superslice_page_start( $title, $actions = '' ) {
	$flash = get_transient( 'superslice_flash_' . get_current_user_id() );
	delete_transient( 'superslice_flash_' . get_current_user_id() );
	echo '<div class="wrap superslice-wrap"><h1 class="wp-heading-inline">' . esc_html( $title ) . '</h1> ' . wp_kses_post( $actions ) . '<hr class="wp-header-end">';
	if ( $flash ) {
		printf( '<div class="notice notice-%s is-dismissible"><p>%s</p></div>', esc_attr( 'error' === $flash[0] ? 'error' : 'success' ), esc_html( $flash[1] ) );
	}
}

function superslice_page_end( $docs = '' ) {
	$url = SUPERSLICE_DOCS_URL . ( $docs ? '/' . $docs : '' );
	echo '<p class="superslice-help"><a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">Help and guides</a> &middot; <a href="mailto:hello@superslice.co">Contact us</a></p></div>';
}

function superslice_card( $title, $sub = '', $actions = '' ) {
	echo '<div class="postbox superslice-card"><div class="postbox-header"><h2>' . esc_html( $title ) . '</h2>';
	if ( $actions ) {
		echo '<div class="superslice-card-actions">' . wp_kses_post( $actions ) . '</div>';
	}
	echo '</div><div class="inside">';
	if ( $sub ) {
		echo '<p class="description">' . esc_html( $sub ) . '</p>';
	}
}

function superslice_card_end() {
	echo '</div></div>';
}

// Every form posts to admin-post.php with a nonce; the action name picks the handler in actions.php.
function superslice_form( $do, $extra = array(), $attrs = array() ) {
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"';
	foreach ( $attrs as $k => $v ) {
		echo ' ' . esc_attr( $k ) . '="' . esc_attr( $v ) . '"';
	}
	echo '>';
	echo '<input type="hidden" name="action" value="superslice"><input type="hidden" name="do" value="' . esc_attr( $do ) . '">';
	foreach ( $extra as $k => $v ) {
		echo '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( $v ) . '">';
	}
	wp_nonce_field( 'superslice' );
}

function superslice_badge( $tone, $text ) {
	echo '<span class="superslice-badge superslice-badge-' . esc_attr( $tone ) . '">' . esc_html( $text ) . '</span>';
}

function superslice_usage_card( $with_plan_link = true ) {
	$u     = superslice_mock_usage();
	$share = $u['limit'] ? $u['used'] / $u['limit'] : 1;
	$left  = max( 0, $u['limit'] - $u['used'] );
	$plans = superslice_plans();
	$link  = $with_plan_link ? '<a href="' . esc_url( superslice_url( 'superslice-plan' ) ) . '">' . esc_html( $plans[ $u['plan'] ] . ' plan' ) . '</a>' : '';
	superslice_card( 'Quotes this month', '', $link );
	if ( $share >= 1 ) {
		$note = "You've used every quote this month. Shoppers can't get new prices until it resets or you change plan.";
	} elseif ( $share >= 0.8 ) {
		$note = "You're close to this month's limit. When it runs out, shoppers can't get new prices until it resets.";
	} else {
		$note = 'One quote is one 3D file priced for a shopper.';
	}
	printf(
		'<p><strong>%s</strong> <span class="superslice-muted">&middot; %s</span></p><progress class="superslice-progress %s" value="%d" max="%d"></progress><p class="description">%s</p>',
		esc_html( number_format_i18n( $u['used'] ) . ' of ' . number_format_i18n( $u['limit'] ) . ' used' ),
		esc_html( number_format_i18n( $left ) . ' left, resets ' . wp_date( 'j F', $u['period_end'] ) ),
		esc_attr( $share >= 1 ? 'is-critical' : ( $share >= 0.8 ? 'is-warning' : '' ) ),
		(int) min( $u['used'], $u['limit'] ),
		(int) max( $u['limit'], 1 ),
		esc_html( $note )
	);
	superslice_card_end();
}
