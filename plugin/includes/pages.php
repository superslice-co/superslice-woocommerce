<?php
// Home, Quotes and Plan & usage.
defined( 'ABSPATH' ) || exit;

function superslice_quote_status( $status ) {
	return 'priced' === $status ? array( 'success', 'Priced' ) : array( 'critical', "Couldn't price" );
}

function superslice_page_home() {
	if ( ! superslice_connection() ) {
		echo '<div class="wrap"><div class="superslice-connect"><h1>Superslice</h1><p>Instant 3D printing quotes on your shop. Shoppers upload a 3D file and see a price and print time in under a minute.</p>';
		superslice_form( 'connect' );
		echo '<p><button class="button button-primary button-hero">Connect to Superslice</button></p></form></div></div>';
		return;
	}
	$setup   = superslice_setup();
	$pricing = superslice_pricing();
	$live    = superslice_has_placement( $setup );
	superslice_page_start( 'Superslice' );

	$guide = ! $setup['guide_dismissed'];
	if ( $guide ) {
		$steps = array(
			array( 'Choose printers, materials and prices', 'Done in setup. Change them any time.', true, 'Review', superslice_url( 'superslice-printers' ) ),
			array( 'Try a test quote', 'Check your prices look right.', (bool) $setup['test_quoted_at'], 'Try a test quote', superslice_url( 'superslice-quote-box' ) . '#superslice-test' ),
			array( 'Add the quote box to your shop', 'On its own page, on product pages, or as a block.', $live, 'Add to shop', superslice_url( 'superslice-quote-box' ) ),
		);
		$done = count( array_filter( wp_list_pluck( $steps, 2 ) ) );
		$next = array_search( false, wp_list_pluck( $steps, 2 ), true );
		superslice_card( 'Get ready for your first quote', '<span class="superslice-muted">' . esc_html( $done . ' of ' . count( $steps ) . ' done' ) . '</span>' );
		foreach ( $steps as $i => $s ) {
			printf(
				'<div class="superslice-row"><span class="dashicons %s"></span><div><strong>%s</strong><br><span class="superslice-muted">%s</span></div><a class="%s" href="%s">%s</a></div>',
				esc_attr( $s[2] ? 'dashicons-yes-alt' : 'dashicons-marker' ), esc_html( $s[0] ), esc_html( $s[1] ), esc_attr( $s[2] ? '' : ( $i === $next ? 'button button-primary' : 'button' ) ), esc_url( $s[4] ), esc_html( $s[3] )
			);
		}
		if ( $done === count( $steps ) ) {
			superslice_form( 'dismiss_guide' );
			echo '<p><button class="button-link">Hide guide</button></p></form>';
		}
		superslice_card_end();
	}

	$u      = superslice_mock_usage();
	$issues = array();
	if ( ! $pricing['lines'] ) {
		$issues[] = array( 'warning', "You haven't set any prices, so quotes have no price.", 'Set prices', superslice_url( 'superslice-prices' ) );
	}
	if ( $u['used'] >= $u['limit'] ) {
		$issues[] = array( 'critical', "You've used every quote this month.", 'Change plan', superslice_url( 'superslice-plan' ) );
	} elseif ( $u['used'] >= 0.8 * $u['limit'] ) {
		$issues[] = array( 'warning', "You're close to this month's quote limit.", 'See usage', superslice_url( 'superslice-plan' ) );
	}
	if ( ! $guide && ! $live ) {
		$issues[] = array( 'warning', "The quote box isn't on your shop yet.", 'Add to shop', superslice_url( 'superslice-quote-box' ) );
	}
	// While the guide is open it already says what's missing, so this card only appears for problems or once it's gone.
	if ( $issues || ! $guide ) {
		$critical = (bool) wp_list_filter( $issues, array( 0 => 'critical' ) );
		superslice_card( 'Shop status', '<span class="superslice-badge superslice-badge-' . esc_attr( $issues ? ( $critical ? 'critical' : 'warning' ) : 'success' ) . '">' . esc_html( $issues ? 'Needs attention' : 'Taking quotes' ) . '</span>' );
		if ( ! $issues ) {
			echo '<p>Shoppers can get quotes. Your quote box is on your shop and everything it needs is set up.</p>';
		}
		foreach ( $issues as $i ) {
			printf(
				'<div class="superslice-row"><span class="dashicons dashicons-warning"></span><span>%s</span><a class="button" href="%s">%s</a></div>',
				esc_html( $i[1] ), esc_url( $i[3] ), esc_html( $i[2] )
			);
		}
		superslice_card_end();
	}

	superslice_usage_card();
	superslice_home_setup( $setup, $pricing );
	superslice_page_end();
}

function superslice_home_setup( array $setup, array $pricing ) {
	$cat    = superslice_catalogue();
	$models = superslice_printer_models( $setup['printers'] );
	$bits   = array();
	foreach ( $setup['slicers'] as $i => $sid ) {
		$n      = count( wp_list_filter( $models, array( 'slicer' => $sid ) ) );
		$bits[] = ( $i ? $n : $n . ( 1 === $n ? ' printer' : ' printers' ) ) . ' on ' . $cat['slicers'][ $sid ]['label'];
	}
	$labels  = superslice_material_labels( $setup );
	$coloured = count( array_filter( $setup['material_info'], function ( $m ) {
		return ! empty( $m['colours'] );
	} ) );
	$picks = array( 'Material' );
	if ( $coloured ) {
		$picks[] = 'Colour';
	}
	foreach ( array( 'printer' => 'Printer', 'nozzle' => 'Nozzle size', 'quality' => 'Quality', 'infill' => 'Infill' ) as $k => $name ) {
		if ( $setup['choices'][ $k ] ) {
			$picks[] = $name;
		}
	}
	if ( 'shopper' === $setup['choices']['supports'] ) {
		$picks[] = 'Supports';
	}
	superslice_card( 'Your setup' );
	$rows = array(
		array( 'Printers and materials', superslice_printers_summary( $bits, $labels, $coloured ), superslice_url( 'superslice-printers' ) ),
		array( 'Shoppers pick', implode( ' · ', $picks ), superslice_url( 'superslice-printers' ) ),
		array( 'Prices', $pricing['lines'] ? implode( ' · ', wp_list_pluck( $pricing['lines'], 'name' ) ) : 'No prices yet', superslice_url( 'superslice-prices' ) ),
	);
	foreach ( $rows as $r ) {
		printf( '<div class="superslice-row superslice-row-2"><div><strong>%s</strong><br><span class="superslice-muted">%s</span></div><a href="%s">Change</a></div>', esc_html( $r[0] ), esc_html( $r[1] ), esc_url( $r[2] ) );
	}
	superslice_card_end();
}

function superslice_printers_summary( array $bits, array $labels, $coloured ) {
	$parts = array( $bits ? implode( ', ', $bits ) : 'No printers', count( $labels ) . ( 1 === count( $labels ) ? ' material' : ' materials' ) );
	if ( $coloured ) {
		$parts[] = 'colours on ' . $coloured;
	}
	return implode( ' · ', $parts );
}

function superslice_page_quotes() {
	$all = superslice_mock_quotes();
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- filters and paging only change what is listed
	$show   = isset( $_GET['show'] ) ? sanitize_key( wp_unslash( $_GET['show'] ) ) : 'all';
	$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : 'all';
	$paged  = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
	// phpcs:enable
	$rows = array_values( array_filter( $all, function ( $q ) use ( $show, $status ) {
		return ( 'all' === $show || ( 'tests' === $show ) === ( 'test' === $q['source'] ) ) && ( 'all' === $status || $status === $q['status'] );
	} ) );

	$daily    = superslice_mock_daily();
	$quoted   = array_sum( $daily );
	$priced   = $quoted - 3;
	$ordered  = (int) round( $priced * 0.35 );
	$paid     = (int) round( $ordered * 0.6 );
	$shoppers = array_filter( $all, function ( $q ) {
		return 'shopper' === $q['source'] && 'priced' === $q['status'];
	} );
	$average  = $shoppers ? array_sum( wp_list_pluck( $shoppers, 'price' ) ) / count( $shoppers ) : 0;

	superslice_page_start( 'Quotes', '<a class="page-title-action" href="' . esc_url( superslice_url( 'superslice-quote-box' ) . '#superslice-test' ) . '">Try a test quote</a>' );
	superslice_card( 'Last 30 days', '<span class="superslice-muted">' . esc_html( 'Shoppers only, not your tests' ) . '</span>' );
	$tiles = array(
		array( 'Quotes', $quoted, '' ),
		array( 'Priced', $priced, '' ),
		array( 'Ordered', $ordered, round( $ordered / $priced * 100 ) . '% of priced' ),
		array( 'Paid', $paid, '' ),
		array( 'Paid total', superslice_money( $paid * $average ), '' ),
	);
	echo '<div class="superslice-tiles">';
	foreach ( $tiles as $t ) {
		echo '<div class="superslice-tile"><span>' . esc_html( $t[0] ) . '</span><strong>' . wp_kses_post( $t[1] ) . '</strong>' . ( $t[2] ? '<span>' . esc_html( $t[2] ) . '</span>' : '' ) . '</div>';
	}
	echo '</div><p><strong>Quotes per day</strong></p><div class="superslice-bars" role="img" aria-label="Quotes per day, last 30 days">';
	foreach ( $daily as $n ) {
		echo '<i style="height:' . (int) ( $n * 100 / max( $daily ) ) . '%" title="' . esc_attr( $n ) . '"></i>';
	}
	echo '</div>';
	superslice_card_end();

	echo '<form method="get" class="tablenav top"><input type="hidden" name="page" value="superslice-quotes"><div class="alignleft actions">';
	foreach ( array(
		'show'   => array( 'Show', array( 'all' => 'All quotes', 'shoppers' => 'From shoppers', 'tests' => 'Your test quotes' ) ),
		'status' => array( 'Status', array( 'all' => 'Any status', 'priced' => 'Priced', 'failed' => "Couldn't price" ) ),
	) as $name => $f ) {
		echo '<label class="screen-reader-text" for="superslice-' . esc_attr( $name ) . '">' . esc_html( $f[0] ) . '</label><select id="superslice-' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '">';
		foreach ( $f[1] as $v => $l ) {
			printf( '<option value="%s" %s>%s</option>', esc_attr( $v ), selected( $v, 'show' === $name ? $show : $status, false ), esc_html( $l ) );
		}
		echo '</select> ';
	}
	echo '<button class="button">Filter</button></div></form>';

	$per = 10;
	echo '<table class="widefat striped"><thead><tr><th>File</th><th>Material</th><th>Print time</th><th>Price</th><th>Status</th><th>When</th></tr></thead><tbody>';
	foreach ( array_slice( $rows, ( $paged - 1 ) * $per, $per ) as $q ) {
		$st = superslice_quote_status( $q['status'] );
		echo '<tr><td>' . esc_html( $q['file'] . ( 'test' === $q['source'] ? ' (test)' : '' ) ) . '</td><td>' . esc_html( trim( $q['material'] . ( $q['colour'] ? ', ' . $q['colour'] : '' ) ) ) . '</td>';
		echo '<td>' . esc_html( 'priced' === $q['status'] ? superslice_duration( $q['print_s'] ) : '' ) . '</td><td>' . ( 'priced' === $q['status'] ? wp_kses_post( superslice_money( $q['price'] ) ) : '' ) . '</td>';
		echo '<td><span class="superslice-badge superslice-badge-' . esc_attr( $st[0] ) . '">' . esc_html( $st[1] ) . '</span>' . ( $q['error'] ? '<br><span class="superslice-muted">' . esc_html( $q['error'] ) . '</span>' : '' ) . '</td>';
		echo '<td>' . esc_html( wp_date( 'j M Y, H:i', $q['at'] ) ) . '</td></tr>';
	}
	if ( ! $rows ) {
		echo '<tr><td colspan="6">No quotes match. Try another filter.</td></tr>';
	}
	echo '</tbody></table>';
	$links = paginate_links( array(
		'base'    => add_query_arg( 'paged', '%#%' ),
		'format'  => '',
		'current' => $paged,
		'total'   => max( 1, (int) ceil( count( $rows ) / $per ) ),
	) );
	if ( $links ) {
		echo '<div class="tablenav"><div class="tablenav-pages">' . wp_kses_post( $links ) . '</div></div>';
	}
	superslice_page_end( 'quotes' );
}

function superslice_page_plan() {
	$plans = superslice_plans();
	$conn  = superslice_connection();
	superslice_page_start( 'Plan & usage' );
	superslice_usage_card( false );

	superslice_card( 'Account' );
	echo '<table class="form-table" role="presentation">';
	echo '<tr><th scope="row">Plan</th><td><strong>' . esc_html( $plans[ superslice_mock_usage()['plan'] ] ) . '</strong><p class="description">Every plan has every feature. Plans differ only in quotes per month.</p></td></tr>';
	echo '<tr><th scope="row">Superslice account</th><td><strong>' . esc_html( $conn['org_name'] ) . '</strong><p class="description">Billing, team members and account deletion are in the Superslice console.</p></td></tr></table>';
	echo '<div class="superslice-actions"><a class="button" href="' . esc_url( SUPERSLICE_CONSOLE_URL ) . '" target="_blank" rel="noopener">Open the Superslice console</a>';
	superslice_form( 'disconnect' );
	echo '<button class="superslice-linkbtn">Disconnect this shop</button></form></div>';
	superslice_card_end();
	superslice_page_end( 'plan' );
}
