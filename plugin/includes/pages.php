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
			array( 'Choose your printers, materials and prices', 'Done in the setup you just finished. You can change it any time.', true, 'Review', superslice_url( 'superslice-printers' ), false ),
			array( 'Try a test quote', 'Price a sample file the way a shopper would, to check your prices look right.', (bool) $setup['test_quoted_at'], 'Try a test quote', superslice_url( 'superslice-quote-box' ) . '#superslice-test', false ),
			array( 'Add the quote box to your shop', 'On a page of its own, on your product pages, or anywhere with the quote box block.', $live, 'Add to shop', superslice_url( 'superslice-quote-box' ), false ),
		);
		$done  = count( array_filter( wp_list_pluck( $steps, 2 ) ) );
		$next  = array_search( false, wp_list_pluck( $steps, 2 ), true );
		superslice_card( 'Get ready for your first quote', 'Three steps. Most shops finish in about 5 minutes.', $done === count( $steps ) ? '' : '<span class="superslice-muted">' . esc_html( $done . ' of ' . count( $steps ) . ' done' ) . '</span>' );
		printf( '<progress class="superslice-progress" value="%d" max="%d"></progress>', (int) $done, count( $steps ) );
		foreach ( $steps as $i => $s ) {
			printf(
				'<div class="superslice-row"><span class="dashicons %s"></span><div><strong>%s</strong><br><span class="superslice-muted">%s</span></div><a class="button %s" href="%s">%s</a></div>',
				esc_attr( $s[2] ? 'dashicons-yes-alt' : 'dashicons-marker' ), esc_html( $s[0] ), esc_html( $s[1] ), esc_attr( $i === $next ? 'button-primary' : '' ), esc_url( $s[4] ), esc_html( $s[3] )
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
		$issues[] = array( 'warning', "You haven't set any prices yet, so quotes have no price.", 'Set prices', superslice_url( 'superslice-prices' ) );
	}
	if ( $u['used'] >= $u['limit'] ) {
		$issues[] = array( 'critical', "You've used every quote this month. Shoppers can't get new prices until it resets.", 'Change plan', superslice_url( 'superslice-plan' ) );
	} elseif ( $u['used'] >= 0.8 * $u['limit'] ) {
		$issues[] = array( 'warning', "You're close to this month's quote limit.", 'See usage', superslice_url( 'superslice-plan' ) );
	}
	if ( ! $guide && ! $live ) {
		$issues[] = array( 'warning', "The quote box isn't on your shop yet, so shoppers can't see it.", 'Add to shop', superslice_url( 'superslice-quote-box' ) );
	}
	$ok = ! $issues && ! $guide;
	superslice_card( 'Can shoppers get quotes?' );
	superslice_badge( $ok ? 'success' : ( wp_list_filter( $issues, array( 0 => 'critical' ) ) ? 'critical' : 'warning' ), $ok ? 'Yes' : 'Not yet' );
	if ( ! $issues ) {
		echo '<p>' . esc_html( $ok ? 'Yes. Your quote box is on your shop and everything it needs is set up.' : 'Almost. Finish the steps above and they can.' ) . '</p>';
	}
	foreach ( $issues as $i ) {
		printf(
			'<div class="superslice-row"><span class="dashicons dashicons-warning"></span><span>%s</span><a class="button" href="%s">%s</a></div>',
			esc_html( $i[1] ), esc_url( $i[3] ), esc_html( $i[2] )
		);
	}
	superslice_card_end();

	superslice_usage_card();
	superslice_home_setup( $setup, $pricing );

	superslice_card( 'Latest quotes', '', '<a href="' . esc_url( superslice_url( 'superslice-quotes' ) ) . '">See all</a>' );
	foreach ( array_slice( superslice_mock_quotes(), 0, 5 ) as $q ) {
		$st = superslice_quote_status( $q['status'] );
		printf(
			'<div class="superslice-row" style="grid-template-columns:1fr auto auto"><div><strong>%s</strong><br><span class="superslice-muted">%s</span></div><span>%s</span><span>%s</span></div>',
			esc_html( $q['file'] ),
			esc_html( $q['material'] . ' · ' . wp_date( 'j M Y, H:i', $q['at'] ) ),
			'priced' === $q['status'] ? wp_kses_post( superslice_money( $q['price'] ) ) : '',
			'<span class="superslice-badge superslice-badge-' . esc_attr( $st[0] ) . '">' . esc_html( $st[1] ) . '</span>'
		);
	}
	superslice_card_end();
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
		array( 'Prices', $pricing['lines'] ? count( $pricing['lines'] ) . ' price lines' : 'No prices yet', superslice_url( 'superslice-prices' ) ),
	);
	foreach ( $rows as $r ) {
		printf( '<div class="superslice-row" style="grid-template-columns:1fr auto"><div><strong>%s</strong><br><span class="superslice-muted">%s</span></div><a href="%s">Change</a></div>', esc_html( $r[0] ), esc_html( $r[1] ), esc_url( $r[2] ) );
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
	superslice_card( 'Last 30 days', 'Quotes from shoppers only. Your test quotes are not counted.' );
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

	echo '<form method="get"><input type="hidden" name="page" value="superslice-quotes"><p class="superslice-muted superslice-actions">';
	foreach ( array(
		'show'   => array( 'Show', array( 'all' => 'All quotes', 'shoppers' => 'From shoppers', 'tests' => 'Your test quotes' ) ),
		'status' => array( 'Status', array( 'all' => 'Any status', 'priced' => 'Priced', 'failed' => "Couldn't price" ) ),
	) as $name => $f ) {
		echo '<label>' . esc_html( $f[0] ) . ' <select name="' . esc_attr( $name ) . '">';
		foreach ( $f[1] as $v => $l ) {
			printf( '<option value="%s" %s>%s</option>', esc_attr( $v ), selected( $v, 'show' === $name ? $show : $status, false ), esc_html( $l ) );
		}
		echo '</select></label> ';
	}
	echo '<button class="button">Filter</button></p></form>';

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

	superslice_card( 'Plan', 'Every plan has every feature. They differ only in how many quotes you get each month.' );
	echo '<p>This shop is on the <strong>' . esc_html( $plans[ superslice_mock_usage()['plan'] ] ) . '</strong> plan.</p>';
	echo '<p><a class="button" href="' . esc_url( SUPERSLICE_CONSOLE_URL ) . '" target="_blank" rel="noopener">Manage plan</a></p>';
	superslice_card_end();

	superslice_card( 'Superslice account', 'Your shop\'s prices, printers and quotes live in this Superslice account.' );
	echo '<p>This shop uses the account <strong>' . esc_html( $conn['org_name'] ) . '</strong>.</p>';
	echo '<p>Adding team members, choosing slicer versions and deleting your account are done in the Superslice console.</p>';
	echo '<p><a class="button" href="' . esc_url( SUPERSLICE_CONSOLE_URL ) . '" target="_blank" rel="noopener">Open the Superslice console</a></p>';
	superslice_form( 'disconnect' );
	echo '<p><button class="superslice-linkbtn">Disconnect this shop</button></p></form>';
	superslice_card_end();
	superslice_page_end( 'plan' );
}
