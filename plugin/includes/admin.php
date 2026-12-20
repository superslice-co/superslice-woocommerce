<?php
// Menu, access rules and the markup helpers every page shares.
defined( 'ABSPATH' ) || exit;

const SUPERSLICE_CAP = 'manage_woocommerce';

function superslice_pages() {
	return array(
		'superslice'           => array( __( 'Home', 'superslice' ), 'superslice_page_home' ),
		'superslice-quotes'    => array( __( 'Quotes', 'superslice' ), 'superslice_page_quotes' ),
		'superslice-printers'  => array( __( 'Printers & materials', 'superslice' ), 'superslice_page_printers' ),
		'superslice-prices'    => array( __( 'Prices', 'superslice' ), 'superslice_page_prices' ),
		'superslice-quote-box' => array( __( 'Quote box', 'superslice' ), 'superslice_page_quote_box' ),
		'superslice-plan'      => array( __( 'Plan & usage', 'superslice' ), 'superslice_page_plan' ),
	);
}

add_action( 'admin_menu', 'superslice_menu' );
function superslice_menu() {
	add_menu_page( 'Superslice', 'Superslice', SUPERSLICE_CAP, 'superslice', 'superslice_page_home', 'dashicons-products', 56 );
	foreach ( superslice_pages() as $slug => $page ) {
		add_submenu_page( 'superslice', $page[0], esc_html( $page[0] ), SUPERSLICE_CAP, $slug, $page[1] );
	}
	add_submenu_page( 'superslice', __( 'Set up quoting', 'superslice' ), __( 'Set up quoting', 'superslice' ), SUPERSLICE_CAP, 'superslice-setup', 'superslice_page_setup' );
	add_submenu_page( 'superslice', __( 'Your own slicer settings', 'superslice' ), __( 'Your own slicer settings', 'superslice' ), SUPERSLICE_CAP, 'superslice-presets', 'superslice_page_presets' );
}

// The wizard is reached from Home and the profiles page from Printers & materials, so they keep their pages but lose
// their menu entries. Removing them any earlier than admin_head also drops the pages, and WordPress then refuses the URL.
add_action( 'admin_head', function () {
	remove_submenu_page( 'superslice', 'superslice-setup' );
	remove_submenu_page( 'superslice', 'superslice-presets' );
} );
add_filter( 'submenu_file', function ( $file ) {
	$parent = array( 'superslice-setup' => 'superslice', 'superslice-presets' => 'superslice-printers' );
	$page   = superslice_current_page();
	return isset( $parent[ $page ] ) ? $parent[ $page ] : $file;
} );

function superslice_current_page() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- reading which admin page this is
	$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
	return 0 === strpos( $page, 'superslice' ) ? $page : '';
}

// Not connected, or the key was revoked: only Home (the Connect screen). Connected but not set up: Home sends to the wizard.
add_action( 'admin_init', function () {
	$page = superslice_current_page();
	if ( ! $page || wp_doing_ajax() || ! current_user_can( SUPERSLICE_CAP ) ) {
		return;
	}
	$to = null;
	if ( ! superslice_connected() ) {
		$to = 'superslice' === $page ? null : superslice_url();
	} elseif ( ! superslice_is_set_up() ) {
		$to = 'superslice' === $page ? superslice_url( 'superslice-setup', array( 'step' => 'welcome' ) ) : ( in_array( $page, array( 'superslice-setup', 'superslice-presets' ), true ) ? null : superslice_url() );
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
	echo '<p class="superslice-help"><a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html__( 'Help and guides', 'superslice' ) . '</a> &middot; <a href="mailto:hello@superslice.co">' . esc_html__( 'Contact us', 'superslice' ) . '</a></p></div>';
}

// Headings carry a title only: any explanation belongs next to the field it explains.
function superslice_card( $title, $actions = '' ) {
	echo '<div class="postbox superslice-card"><div class="postbox-header"><h2>' . esc_html( $title ) . '</h2>';
	if ( $actions ) {
		echo '<div class="superslice-card-actions">' . wp_kses_post( $actions ) . '</div>';
	}
	echo '</div><div class="inside">';
}

function superslice_card_end() {
	echo '</div></div>';
}

// Every form posts to admin-post.php with a nonce for its own action; the action name picks the handler in actions.php.
// The action is in the address, so a post too big for PHP, which arrives with no fields, still reaches superslice_dispatch.
function superslice_form( $do, $extra = array(), $attrs = array() ) {
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php?action=superslice' ) ) . '"';
	foreach ( $attrs as $k => $v ) {
		echo ' ' . esc_attr( $k ) . '="' . esc_attr( $v ) . '"';
	}
	echo '>';
	echo '<input type="hidden" name="do" value="' . esc_attr( $do ) . '">';
	foreach ( $extra as $k => $v ) {
		echo '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( $v ) . '">';
	}
	wp_nonce_field( 'superslice_' . $do );
}

function superslice_badge( $tone, $text ) {
	echo '<span class="superslice-badge superslice-badge-' . esc_attr( $tone ) . '">' . esc_html( $text ) . '</span>';
}

function superslice_notice( $text, $type = 'error' ) {
	echo '<div class="notice notice-' . esc_attr( $type ) . ' inline"><p>' . esc_html( $text ) . '</p></div>';
}

/** Where the copartner manages plan and billing: the organisation in the Superslice console, never another host. */
function superslice_console_url( $site = null ) {
	$url = is_array( $site ) && isset( $site['console_url'] ) && is_string( $site['console_url'] ) ? $site['console_url'] : '';
	return $url && wp_parse_url( $url, PHP_URL_HOST ) === wp_parse_url( SUPERSLICE_CONSOLE_URL, PHP_URL_HOST ) ? $url : SUPERSLICE_CONSOLE_URL;
}

function superslice_usage_card( $site, $with_plan_link = true ) {
	if ( is_wp_error( $site ) ) {
		superslice_card( __( 'Quotes this month', 'superslice' ) );
		superslice_notice( superslice_api_message( $site ) );
		superslice_card_end();
		return;
	}
	$u    = $site['usage'];
	$used = (int) $u['used'];
	$link = $with_plan_link
		? '<a href="' . esc_url( superslice_url( 'superslice-plan' ) ) . '">' . esc_html( sprintf( /* translators: %s: plan name */ __( '%s plan', 'superslice' ), $site['plan']['name'] ) ) . '</a>'
		: '<a href="' . esc_url( superslice_console_url( $site ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Manage plan', 'superslice' ) . '</a>';
	superslice_card( __( 'Quotes this month', 'superslice' ), $link );
	$resets = wp_date( 'j F', strtotime( $u['resets_at'] ) );
	if ( null === $u['limit'] ) {
		printf(
			'<p><strong>%s</strong> <span class="superslice-muted">&middot; %s</span></p>',
			/* translators: %s: quotes used */
			esc_html( sprintf( _n( '%s used', '%s used', $used, 'superslice' ), number_format_i18n( $used ) ) ),
			/* translators: %s: reset date */
			esc_html( sprintf( __( 'No limit on your plan, counts again from %s', 'superslice' ), $resets ) )
		);
		superslice_card_end();
		return;
	}
	$limit = (int) $u['limit'];
	$share = $limit ? $used / $limit : 1;
	$note  = '';
	if ( $share >= 1 ) {
		$note = __( "Shoppers can't get new prices until it resets or you change plan.", 'superslice' );
	} elseif ( $share >= 0.8 ) {
		$note = __( "Almost used up. When it runs out, shoppers can't get new prices until it resets.", 'superslice' );
	}
	printf(
		'<p><strong>%s</strong> <span class="superslice-muted">&middot; %s</span></p><progress class="superslice-progress %s" value="%d" max="%d"></progress>',
		/* translators: 1: quotes used, 2: monthly limit */
		esc_html( sprintf( __( '%1$s of %2$s used', 'superslice' ), number_format_i18n( $used ), number_format_i18n( $limit ) ) ),
		/* translators: 1: quotes left, 2: reset date */
		esc_html( sprintf( __( '%1$s left, resets %2$s', 'superslice' ), number_format_i18n( max( 0, $limit - $used ) ), $resets ) ),
		esc_attr( $share >= 1 ? 'is-critical' : ( $share >= 0.8 ? 'is-warning' : '' ) ),
		(int) min( $used, $limit ),
		(int) max( $limit, 1 )
	);
	if ( $note ) {
		echo '<p class="description">' . esc_html( $note ) . '</p>';
	}
	superslice_card_end();
}
