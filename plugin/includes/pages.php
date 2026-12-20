<?php
// Home, Quotes and Plan & usage.
defined( 'ABSPATH' ) || exit;

function superslice_page_connect() {
	$revoked = (bool) superslice_connection();
	$flash   = get_transient( 'superslice_flash_' . get_current_user_id() );
	delete_transient( 'superslice_flash_' . get_current_user_id() );
	echo '<div class="wrap"><div class="superslice-connect"><h1>Superslice</h1>';
	if ( $flash ) {
		printf( '<div class="notice notice-%s inline"><p>%s</p></div>', esc_attr( 'error' === $flash[0] ? 'error' : 'success' ), esc_html( $flash[1] ) );
	}
	echo '<p>' . esc_html( $revoked
		? __( 'Superslice no longer accepts this shop, so shoppers get no prices. Reconnect to start quoting again. Your setup is kept.', 'superslice' )
		: __( 'Instant 3D printing quotes on your shop. Shoppers upload a 3D file and see a price and print time in under a minute.', 'superslice' ) ) . '</p>';
	superslice_form( 'connect' );
	echo '<p><button class="button button-primary button-hero">' . esc_html( $revoked ? __( 'Reconnect', 'superslice' ) : __( 'Connect to Superslice', 'superslice' ) ) . '</button></p></form></div></div>';
}

function superslice_page_home() {
	if ( ! superslice_connected() ) {
		superslice_page_connect();
		return;
	}
	$setup   = superslice_setup();
	$pricing = superslice_pricing();
	$site    = superslice_site_record();
	$live    = superslice_has_placement( $setup );
	superslice_page_start( 'Superslice' );

	$guide = ! $setup['guide_dismissed'];
	if ( $guide ) {
		$steps = array(
			array( __( 'Choose printers, materials and prices', 'superslice' ), __( 'Done in setup. Change them any time.', 'superslice' ), true, __( 'Review', 'superslice' ), superslice_url( 'superslice-printers' ) ),
			array( __( 'Try a test quote', 'superslice' ), __( 'Check your prices look right.', 'superslice' ), (bool) $setup['test_quoted_at'], __( 'Try a test quote', 'superslice' ), superslice_url( 'superslice-quote-box' ) . '#superslice-test' ),
			array( __( 'Add the quote box to your shop', 'superslice' ), __( 'On its own page, on product pages, or as a block.', 'superslice' ), $live, __( 'Add to shop', 'superslice' ), superslice_url( 'superslice-quote-box' ) ),
		);
		$done  = count( array_filter( wp_list_pluck( $steps, 2 ) ) );
		$next  = array_search( false, wp_list_pluck( $steps, 2 ), true );
		superslice_card( __( 'Get ready for your first quote', 'superslice' ), '<span class="superslice-muted">' . esc_html( sprintf( /* translators: 1: steps done, 2: number of steps */ __( '%1$d of %2$d done', 'superslice' ), $done, count( $steps ) ) ) . '</span>' );
		foreach ( $steps as $i => $s ) {
			printf(
				'<div class="superslice-row"><span class="dashicons %s"></span><div><strong>%s</strong><br><span class="superslice-muted">%s</span></div><a class="%s" href="%s">%s</a></div>',
				esc_attr( $s[2] ? 'dashicons-yes-alt' : 'dashicons-marker' ), esc_html( $s[0] ), esc_html( $s[1] ), esc_attr( $s[2] ? '' : ( $i === $next ? 'button button-primary' : 'button' ) ), esc_url( $s[4] ), esc_html( $s[3] )
			);
		}
		if ( count( $steps ) === $done ) {
			superslice_form( 'dismiss_guide' );
			echo '<p><button class="button-link">' . esc_html__( 'Hide guide', 'superslice' ) . '</button></p></form>';
		}
		superslice_card_end();
	}

	$issues = array();
	if ( is_wp_error( $pricing ) ) {
		$issues[] = array( superslice_api_message( $pricing ), __( 'Try again', 'superslice' ), superslice_url() );
	} elseif ( ! $pricing || ! $pricing['lines'] ) {
		$issues[] = array( __( "You haven't set any prices, so quotes have no price.", 'superslice' ), __( 'Set prices', 'superslice' ), superslice_url( 'superslice-prices' ) );
	} elseif ( ! $pricing['enabled'] ) {
		$issues[] = array( __( 'Prices are switched off in the Superslice console, so quotes have no price.', 'superslice' ), __( 'Open the console', 'superslice' ), superslice_console_url( $site ) );
	} elseif ( superslice_currency() !== $pricing['currency'] ) {
		$issues[] = array( __( "Your prices are in another currency than your shop's. Save them again in your shop's currency.", 'superslice' ), __( 'Set prices', 'superslice' ), superslice_url( 'superslice-prices' ) );
	}
	if ( ! is_wp_error( $site ) && null !== $site['usage']['limit'] ) {
		if ( $site['usage']['used'] >= $site['usage']['limit'] ) {
			$issues[] = array( __( "You've used every quote this month.", 'superslice' ), __( 'Change plan', 'superslice' ), superslice_url( 'superslice-plan' ) );
		} elseif ( $site['usage']['used'] >= 0.8 * $site['usage']['limit'] ) {
			$issues[] = array( __( "You're close to this month's quote limit.", 'superslice' ), __( 'See usage', 'superslice' ), superslice_url( 'superslice-plan' ) );
		}
	}
	if ( $setup['review'] ) {
		$issues[] = array( __( 'This shop now uses a different Superslice organisation, so your uploaded profiles are gone. Look over your printers and materials.', 'superslice' ), __( 'Check printers', 'superslice' ), superslice_url( 'superslice-printers' ) );
	}
	$problem = get_option( 'superslice_problem' );
	if ( is_array( $problem ) && isset( $problem['message'] ) ) {
		/* translators: %s: what stopped the quote */
		$issues[] = array( sprintf( __( "A shopper couldn't get a price because of your setup. %s", 'superslice' ), $problem['message'] ), __( 'Check printers', 'superslice' ), superslice_url( 'superslice-printers' ) );
	}
	$misticked = superslice_quote_products( false );
	if ( $misticked ) {
		/* translators: %s: product names */
		$issues[] = array( sprintf( __( "These products are ticked for quotes but aren't simple products, so they sell at their own prices: %s", 'superslice' ), implode( ', ', array_map( 'get_the_title', $misticked ) ) ), __( 'See products', 'superslice' ), admin_url( 'edit.php?post_type=product' ) );
	}
	if ( ! $guide && ! $live ) {
		$issues[] = array( __( "The quote box isn't on your shop yet.", 'superslice' ), __( 'Add to shop', 'superslice' ), superslice_url( 'superslice-quote-box' ) );
	}
	// While the guide is open it already says what's missing, so this card only appears for problems or once it's gone.
	if ( $issues || ! $guide ) {
		superslice_card( __( 'Shop status', 'superslice' ), '<span class="superslice-badge superslice-badge-' . esc_attr( $issues ? 'warning' : 'success' ) . '">' . esc_html( $issues ? __( 'Needs attention', 'superslice' ) : __( 'Taking quotes', 'superslice' ) ) . '</span>' );
		if ( ! $issues ) {
			echo '<p>' . esc_html__( 'Shoppers can get quotes. Your quote box is on your shop and everything it needs is set up.', 'superslice' ) . '</p>';
		}
		foreach ( $issues as $i ) {
			printf( '<div class="superslice-row"><span class="dashicons dashicons-warning"></span><span>%s</span><a class="button" href="%s">%s</a></div>', esc_html( $i[0] ), esc_url( $i[2] ), esc_html( $i[1] ) );
		}
		superslice_card_end();
	}

	superslice_usage_card( $site );
	superslice_home_setup( $setup, is_array( $pricing ) ? $pricing : null );
	superslice_page_end();
}

function superslice_home_setup( array $setup, $pricing ) {
	$models = superslice_printer_models( $setup['printers'] );
	$bits   = array();
	foreach ( $setup['slicers'] as $i => $sid ) {
		$n = count( wp_list_filter( $models, array( 'slicer' => $sid ) ) );
		/* translators: 1: number of printers, 2: slicer */
		$bits[] = $i ? sprintf( __( '%1$d on %2$s', 'superslice' ), $n, superslice_slicer_label( $sid ) ) : sprintf( /* translators: 1: number of printers, 2: slicer */ _n( '%1$d printer on %2$s', '%1$d printers on %2$s', $n, 'superslice' ), $n, superslice_slicer_label( $sid ) );
	}
	$labels   = superslice_material_labels( $setup );
	$coloured = count( array_filter( $setup['material_info'], function ( $m ) {
		return ! empty( $m['colours'] );
	} ) );
	$picks    = array( __( 'Material', 'superslice' ) );
	if ( $coloured ) {
		$picks[] = __( 'Colour', 'superslice' );
	}
	$names = array(
		'printer' => __( 'Printer', 'superslice' ),
		'nozzle'  => __( 'Nozzle size', 'superslice' ),
		'plate'   => __( 'Build plate', 'superslice' ),
		'quality' => __( 'Quality', 'superslice' ),
		'infill'  => __( 'Infill', 'superslice' ),
		'size'    => __( 'Size', 'superslice' ),
	);
	foreach ( $names as $k => $name ) {
		if ( ! empty( $setup['choices'][ $k ] ) ) {
			$picks[] = $name;
		}
	}
	if ( 'shopper' === $setup['choices']['supports'] ) {
		$picks[] = __( 'Supports', 'superslice' );
	}
	$parts = array( $bits ? implode( ', ', $bits ) : __( 'No printers', 'superslice' ), sprintf( /* translators: %d: number of materials */ _n( '%d material', '%d materials', count( $labels ), 'superslice' ), count( $labels ) ) );
	if ( $coloured ) {
		/* translators: %d: number of materials */
		$parts[] = sprintf( __( 'colours on %d', 'superslice' ), $coloured );
	}
	superslice_card( __( 'Your setup', 'superslice' ) );
	$rows = array(
		array( __( 'Printers and materials', 'superslice' ), implode( ' · ', $parts ), superslice_url( 'superslice-printers' ) ),
		array( __( 'Shoppers pick', 'superslice' ), implode( ' · ', $picks ), superslice_url( 'superslice-printers' ) ),
		array( __( 'Prices', 'superslice' ), $pricing && $pricing['lines'] ? implode( ' · ', wp_list_pluck( $pricing['lines'], 'name' ) ) : __( 'No prices yet', 'superslice' ), superslice_url( 'superslice-prices' ) ),
	);
	foreach ( $rows as $r ) {
		printf( '<div class="superslice-row superslice-row-2"><div><strong>%s</strong><br><span class="superslice-muted">%s</span></div><a href="%s">%s</a></div>', esc_html( $r[0] ), esc_html( $r[1] ), esc_url( $r[2] ), esc_html__( 'Change', 'superslice' ) );
	}
	superslice_card_end();
}

/* ---------- Quotes ---------- */

// Walks the newest 1,000 of the organisation's slices, so a shop quoting more than that sees the newest only.
/** This site's quotes, newest first: slices from its quote box or its test quotes, or a WP_Error. */
function superslice_site_quotes() {
	$host   = superslice_site_host();
	$out    = array();
	$cursor = null;
	for ( $page = 0; $page < 5; $page++ ) {
		$r = superslice_api( 'GET', '/v1/slices?limit=200' . ( $cursor ? '&cursor=' . rawurlencode( $cursor ) : '' ) );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		if ( ! isset( $r['data'] ) || ! is_array( $r['data'] ) ) {
			return superslice_api_error( 502, 'bad_response', 'no slice list' );
		}
		foreach ( $r['data'] as $q ) {
			$m = isset( $q['metadata'] ) && is_array( $q['metadata'] ) ? $q['metadata'] : array();
			if ( isset( $q['id'], $q['status'], $q['created_at'], $m['site'], $m['source'] ) && $host === $m['site'] && in_array( $m['source'], array( 'woocommerce-storefront', 'woocommerce-admin-test' ), true ) ) {
				$out[] = $q;
			}
		}
		$cursor = isset( $r['next_cursor'] ) && is_string( $r['next_cursor'] ) ? $r['next_cursor'] : null;
		if ( ! $cursor ) {
			break;
		}
	}
	return $out;
}

/** Orders of the last 30 days holding Superslice lines: slice id => { paid, total }. Read 100 orders at a time. */
function superslice_ordered_slices( $since ) {
	$out = array();
	for ( $page = 1; ; $page++ ) {
		$orders = wc_get_orders( array( 'date_created' => '>' . $since, 'limit' => 100, 'paged' => $page, 'type' => 'shop_order' ) );
		foreach ( $orders as $order ) {
			foreach ( $order->get_items( array( 'line_item', 'fee' ) ) as $item ) {
				$id = $item->get_meta( '_superslice_slice_id' );
				if ( ! $id ) {
					continue;
				}
				$paid       = $order->has_status( wc_get_is_paid_statuses() );
				$out[ $id ] = array(
					'paid'  => $paid || ! empty( $out[ $id ]['paid'] ),
					'total' => ( isset( $out[ $id ]['total'] ) ? $out[ $id ]['total'] : 0 ) + ( $paid ? (float) $item->get_total() : 0 ),
				);
			}
		}
		if ( count( $orders ) < 100 ) {
			return $out;
		}
	}
}

function superslice_quote_state( array $q ) {
	if ( 'succeeded' === $q['status'] ) {
		return ! empty( $q['price'] ) ? array( 'success', __( 'Priced', 'superslice' ) ) : array( 'warning', __( 'No price', 'superslice' ) );
	}
	return 'failed' === $q['status'] ? array( 'critical', __( "Couldn't price", 'superslice' ) ) : array( 'info', __( 'Pricing', 'superslice' ) );
}

/** Why a quote failed, said for the copartner: the shopper's file, or the shop's setup. Read as superslice_absorb reads it. */
function superslice_quote_reason( array $q ) {
	if ( 'failed' !== $q['status'] ) {
		return '';
	}
	$code = isset( $q['error']['code'] ) && is_scalar( $q['error']['code'] ) ? (string) $q['error']['code'] : '';
	return ! $code || 'engine_crashed' === $code || 0 === strpos( $code, 'model_' ) ? __( "The slicer couldn't print this file.", 'superslice' ) : __( 'Your setup stopped this quote. Check your printers and materials.', 'superslice' );
}

function superslice_page_quotes() {
	$all = superslice_site_quotes();
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- filters and paging only change what is listed
	$show   = isset( $_GET['show'] ) ? sanitize_key( wp_unslash( $_GET['show'] ) ) : 'all';
	$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : 'all';
	$paged  = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
	// phpcs:enable
	$show   = in_array( $show, array( 'all', 'shoppers', 'tests' ), true ) ? $show : 'all';
	$status = in_array( $status, array( 'all', 'priced', 'failed', 'pricing' ), true ) ? $status : 'all';
	superslice_page_start( __( 'Quotes', 'superslice' ), '<a class="page-title-action" href="' . esc_url( superslice_url( 'superslice-quote-box' ) . '#superslice-test' ) . '">' . esc_html__( 'Try a test quote', 'superslice' ) . '</a>' );
	if ( is_wp_error( $all ) ) {
		superslice_notice( superslice_api_message( $all ) );
		superslice_page_end( 'quotes' );
		return;
	}
	$test = function ( $q ) {
		return 'woocommerce-admin-test' === $q['metadata']['source'];
	};
	$rows = array_values( array_filter( $all, function ( $q ) use ( $show, $status, $test ) {
		$state = 'succeeded' === $q['status'] ? 'priced' : ( 'failed' === $q['status'] ? 'failed' : 'pricing' );
		return ( 'all' === $show || ( 'tests' === $show ) === $test( $q ) ) && ( 'all' === $status || $status === $state );
	} ) );

	$since    = time() - 30 * DAY_IN_SECONDS;
	$shoppers = array_filter( $all, function ( $q ) use ( $test, $since ) {
		return ! $test( $q ) && strtotime( $q['created_at'] ) >= $since;
	} );
	$daily    = array_fill( 0, 30, 0 );
	foreach ( $shoppers as $q ) {
		$day = max( 0, (int) floor( ( time() - strtotime( $q['created_at'] ) ) / DAY_IN_SECONDS ) );
		++$daily[ 29 - min( 29, $day ) ];
	}
	$priced  = count( array_filter( $shoppers, function ( $q ) {
		return 'succeeded' === $q['status'] && ! empty( $q['price'] );
	} ) );
	$orders  = array_intersect_key( superslice_ordered_slices( $since ), array_flip( wp_list_pluck( $shoppers, 'id' ) ) );
	$paid    = array_filter( $orders, function ( $o ) {
		return $o['paid'];
	} );
	$ordered = count( $orders );

	/* translators: shown next to the last 30 days of quotes */
	superslice_card( __( 'Last 30 days', 'superslice' ), '<span class="superslice-muted">' . esc_html__( 'Shoppers only, not your tests', 'superslice' ) . '</span>' );
	$tiles = array(
		array( __( 'Quotes', 'superslice' ), number_format_i18n( count( $shoppers ) ), '' ),
		array( __( 'Priced', 'superslice' ), number_format_i18n( $priced ), '' ),
		array( __( 'Ordered', 'superslice' ), number_format_i18n( $ordered ), $priced ? sprintf( /* translators: %d: percent */ __( '%d%% of priced', 'superslice' ), round( $ordered / $priced * 100 ) ) : '' ),
		array( __( 'Paid', 'superslice' ), number_format_i18n( count( $paid ) ), '' ),
		array( __( 'Paid total', 'superslice' ), superslice_money( array_sum( wp_list_pluck( $paid, 'total' ) ) ), '' ),
	);
	echo '<div class="superslice-tiles">';
	foreach ( $tiles as $t ) {
		echo '<div class="superslice-tile"><span>' . esc_html( $t[0] ) . '</span><strong>' . wp_kses_post( $t[1] ) . '</strong>' . ( $t[2] ? '<span>' . esc_html( $t[2] ) . '</span>' : '' ) . '</div>';
	}
	echo '</div><p><strong>' . esc_html__( 'Quotes per day', 'superslice' ) . '</strong></p><div class="superslice-bars" role="img" aria-label="' . esc_attr__( 'Quotes per day, last 30 days', 'superslice' ) . '">';
	foreach ( $daily as $n ) {
		echo '<i style="height:' . (int) ( $n * 100 / max( 1, max( $daily ) ) ) . '%" title="' . esc_attr( $n ) . '"></i>';
	}
	echo '</div>';
	superslice_card_end();

	echo '<form method="get" class="tablenav top"><input type="hidden" name="page" value="superslice-quotes"><div class="alignleft actions">';
	$filters = array(
		'show'   => array( __( 'Show', 'superslice' ), array( 'all' => __( 'All quotes', 'superslice' ), 'shoppers' => __( 'From shoppers', 'superslice' ), 'tests' => __( 'Your test quotes', 'superslice' ) ) ),
		'status' => array( __( 'Status', 'superslice' ), array( 'all' => __( 'Any status', 'superslice' ), 'priced' => __( 'Priced', 'superslice' ), 'failed' => __( "Couldn't price", 'superslice' ), 'pricing' => __( 'Pricing', 'superslice' ) ) ),
	);
	foreach ( $filters as $name => $f ) {
		echo '<label class="screen-reader-text" for="superslice-' . esc_attr( $name ) . '">' . esc_html( $f[0] ) . '</label><select id="superslice-' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '">';
		foreach ( $f[1] as $v => $l ) {
			printf( '<option value="%s" %s>%s</option>', esc_attr( $v ), selected( $v, 'show' === $name ? $show : $status, false ), esc_html( $l ) );
		}
		echo '</select> ';
	}
	echo '<button class="button">' . esc_html__( 'Filter', 'superslice' ) . '</button></div></form>';

	$per = 10;
	echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'File', 'superslice' ) . '</th><th>' . esc_html__( 'Material', 'superslice' ) . '</th><th>' . esc_html__( 'Print time', 'superslice' ) . '</th><th>' . esc_html__( 'Price', 'superslice' ) . '</th><th>' . esc_html__( 'Status', 'superslice' ) . '</th><th>' . esc_html__( 'When', 'superslice' ) . '</th></tr></thead><tbody>';
	foreach ( array_slice( $rows, ( $paged - 1 ) * $per, $per ) as $q ) {
		$st     = superslice_quote_state( $q );
		$m      = $q['metadata'];
		$reason = superslice_quote_reason( $q );
		$file   = isset( $q['model']['filename'] ) ? $q['model']['filename'] : '';
		/* translators: %s: file name */
		echo '<tr><td>' . esc_html( $test( $q ) ? sprintf( __( '%s (test)', 'superslice' ), $file ) : $file ) . '</td><td>' . esc_html( trim( ( isset( $m['material'] ) ? $m['material'] : '' ) . ( ! empty( $m['colour'] ) ? ', ' . $m['colour'] : '' ) ) ) . '</td>';
		echo '<td>' . esc_html( isset( $q['result']['print_time_s'] ) ? superslice_duration( (int) $q['result']['print_time_s'] ) : '' ) . '</td><td>' . ( isset( $q['price']['total_minor'], $q['price']['currency'] ) && is_string( $q['price']['currency'] ) ? wp_kses_post( wc_price( superslice_from_minor( (int) $q['price']['total_minor'], $q['price']['currency'] ), array( 'currency' => $q['price']['currency'] ) ) ) : '' ) . '</td>';
		echo '<td><span class="superslice-badge superslice-badge-' . esc_attr( $st[0] ) . '">' . esc_html( $st[1] ) . '</span>' . ( $reason ? '<br><span class="superslice-muted">' . esc_html( $reason ) . '</span>' : '' ) . '</td>';
		echo '<td>' . esc_html( wp_date( 'j M Y, H:i', strtotime( $q['created_at'] ) ) ) . '</td></tr>';
	}
	if ( ! $rows ) {
		echo '<tr><td colspan="6">' . esc_html( $all ? __( 'No quotes match. Try another filter.', 'superslice' ) : __( 'No quotes yet. Try a test quote to see one here.', 'superslice' ) ) . '</td></tr>';
	}
	echo '</tbody></table>';
	$links = paginate_links( array(
		'base'    => add_query_arg( 'paged', '%#%', superslice_url( 'superslice-quotes', array( 'show' => $show, 'status' => $status ) ) ),
		'format'  => '',
		'current' => $paged,
		'total'   => max( 1, (int) ceil( count( $rows ) / $per ) ),
	) );
	if ( $links ) {
		echo '<div class="tablenav"><div class="tablenav-pages">' . wp_kses_post( $links ) . '</div></div>';
	}
	superslice_page_end( 'quotes' );
}

/* ---------- Plan & usage ---------- */

/** The shop's site record, or a bad_response error when it lacks what Home and Plan & usage read from it. */
function superslice_site_record() {
	$site = superslice_site();
	if ( is_wp_error( $site ) || ( isset( $site['usage']['used'], $site['usage']['resets_at'], $site['plan']['name'], $site['org']['name'] ) && array_key_exists( 'limit', $site['usage'] ) ) ) {
		return $site;
	}
	return superslice_api_error( 502, 'bad_response', 'the site record lacks usage, plan or org' );
}

function superslice_page_plan() {
	$site = superslice_site_record();
	$conn = superslice_connection();
	superslice_page_start( __( 'Plan & usage', 'superslice' ) );
	superslice_usage_card( $site, false );

	superslice_card( __( 'Account', 'superslice' ) );
	echo '<table class="form-table" role="presentation">';
	if ( ! is_wp_error( $site ) ) {
		echo '<tr><th scope="row">' . esc_html__( 'Plan', 'superslice' ) . '</th><td><strong>' . esc_html( $site['plan']['name'] ) . '</strong></td></tr>';
	}
	$org = is_wp_error( $site ) ? ( isset( $conn['org']['name'] ) ? $conn['org']['name'] : '' ) : $site['org']['name'];
	echo '<tr><th scope="row">' . esc_html__( 'Superslice account', 'superslice' ) . '</th><td><strong>' . esc_html( $org ) . '</strong><p class="description">' . esc_html__( 'Billing, team members and account deletion are in the Superslice console.', 'superslice' ) . '</p></td></tr></table>';
	echo '<div class="superslice-actions"><a class="button" href="' . esc_url( superslice_console_url( $site ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Open the Superslice console', 'superslice' ) . '</a>';
	superslice_form( 'disconnect' );
	echo '<button class="superslice-linkbtn">' . esc_html__( 'Disconnect this shop', 'superslice' ) . '</button></form></div>';
	superslice_card_end();
	superslice_page_end( 'plan' );
}
