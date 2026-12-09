<?php
// The setup wizard as a table: each step has its copy, a readiness test, a render callback and a save callback.
// A step without a save callback asks nothing (welcome, done).
defined( 'ABSPATH' ) || exit;

function superslice_wizard_steps() {
	return array(
		'welcome'   => array(
			'heading' => 'Welcome to Superslice',
			'title'   => 'Instant 3D printing quotes on your shop',
			'ready'   => function () {
				return true;
			},
			'render'  => 'superslice_step_welcome',
			'save'    => null,
		),
		'slicer'    => array(
			'title'  => 'Which slicer do you use?',
			'ready'  => function () {
				return true;
			},
			'render' => 'superslice_step_slicer',
			'save'   => 'superslice_save_slicer',
		),
		'printer'   => array(
			'title'  => 'Which printers do you print orders on?',
			'ready'  => function ( $s ) {
				return (bool) $s['slicers'];
			},
			'render' => 'superslice_step_printer',
			'save'   => 'superslice_save_printer',
		),
		'materials' => array(
			'title'  => 'Which materials can shoppers order?',
			'ready'  => function ( $s ) {
				return (bool) $s['printers'];
			},
			'render' => 'superslice_step_materials',
			'save'   => 'superslice_save_materials',
		),
		'pricing'   => array(
			'title'  => 'How much do you charge?',
			'ready'  => function ( $s ) {
				return (bool) $s['materials'];
			},
			'render' => 'superslice_step_pricing',
			'save'   => 'superslice_save_pricing',
		),
		'done'      => array(
			'heading' => "You're set up",
			'title'   => 'Your quote box is ready to add to your shop',
			'ready'   => function ( $s ) {
				return (bool) $s['completed_at'];
			},
			'render'  => 'superslice_step_done',
			'save'    => null,
		),
	);
}

function superslice_wizard_questions( array $steps ) {
	return array_keys( array_filter( $steps, function ( $s ) {
		return (bool) $s['save'];
	} ) );
}

// A question opens only once the ones before it are answered; otherwise the furthest answered one opens.
function superslice_wizard_current( array $steps, array $setup ) {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- reading which step to show
	$asked = isset( $_GET['step'] ) ? sanitize_key( wp_unslash( $_GET['step'] ) ) : '';
	$qs    = superslice_wizard_questions( $steps );
	$open  = $qs[0];
	foreach ( $qs as $k ) {
		if ( ! $steps[ $k ]['ready']( $setup ) ) {
			break;
		}
		$open = $k;
	}
	if ( ! isset( $steps[ $asked ] ) ) {
		return $setup['slicers'] ? $open : 'welcome';
	}
	if ( ! $steps[ $asked ]['save'] ) {
		return $steps[ $asked ]['ready']( $setup ) ? $asked : ( 'done' === $asked ? $open : $asked );
	}
	return array_search( $asked, $qs, true ) <= array_search( $open, $qs, true ) ? $asked : $open;
}

function superslice_page_setup() {
	$steps   = superslice_wizard_steps();
	$setup   = superslice_setup();
	$step    = superslice_wizard_current( $steps, $setup );
	$def     = $steps[ $step ];
	$editing = (bool) $setup['completed_at'];

	if ( ! $def['save'] ) {
		superslice_page_start( $def['heading'] );
		superslice_card( $def['title'] );
		call_user_func( $def['render'], $setup );
		superslice_card_end();
		superslice_page_end();
		return;
	}

	$qs = superslice_wizard_questions( $steps );
	$i  = (int) array_search( $step, $qs, true );
	superslice_page_start( $editing ? 'Change your setup' : 'Set up quoting' );
	superslice_card( $def['title'], $editing ? '' : '<span class="superslice-muted">' . esc_html( sprintf( 'Step %d of %d', $i + 1, count( $qs ) ) ) . '</span>' );
	if ( ! $editing ) {
		printf( '<progress class="superslice-progress" value="%d" max="%d"></progress>', (int) $i + 1, count( $qs ) );
	}
	superslice_form( 'wizard', array( 'step' => $step ) );
	call_user_func( $def['render'], $setup );
	echo '<p class="submit">';
	if ( $editing ) {
		echo '<a class="button" href="' . esc_url( superslice_url( 'pricing' === $step ? 'superslice-prices' : 'superslice-printers' ) ) . '">Cancel</a> ';
	} elseif ( $i > 0 ) {
		echo '<a class="button" href="' . esc_url( superslice_url( 'superslice-setup', array( 'step' => $qs[ $i - 1 ] ) ) ) . '">Back</a> ';
	}
	echo '<button type="submit" class="button button-primary">' . esc_html( $editing ? 'Save' : ( 'pricing' === $step ? 'Finish setup' : 'Next' ) ) . '</button></p></form>';
	superslice_card_end();
	superslice_page_end();
}

function superslice_step_welcome() {
	$how = array(
		array( 'dashicons-upload', 'A shopper uploads a 3D file', 'From a quote box on your shop.' ),
		array( 'dashicons-admin-generic', 'We slice it like you would', 'In a real slicer, with your printer and material.' ),
		array( 'dashicons-money-alt', 'They see the price and order', 'Price and print time in under a minute.' ),
	);
	echo '<div class="superslice-steps">';
	foreach ( $how as $n => $h ) {
		printf( '<div><span class="dashicons %s"></span><p><strong>%s</strong></p><p class="superslice-muted">%s</p></div>', esc_attr( $h[0] ), esc_html( ( $n + 1 ) . '. ' . $h[1] ), esc_html( $h[2] ) );
	}
	echo '</div><p>4 questions, about 3 minutes. You can change every answer later.</p>';
	echo '<p><a class="button button-primary" href="' . esc_url( superslice_url( 'superslice-setup', array( 'step' => 'slicer' ) ) ) . '">Start setup</a></p>';
}

function superslice_step_slicer( array $setup ) {
	echo '<div class="superslice-cards">';
	foreach ( superslice_catalogue()['slicers'] as $id => $s ) {
		printf(
			'<label class="superslice-pick"><input type="checkbox" name="slicers[]" value="%s" %s><span><strong>%s</strong><small>%s</small></span></label>',
			esc_attr( $id ),
			checked( in_array( $id, $setup['slicers'], true ), true, false ),
			esc_html( $s['label'] ),
			esc_html( $s['hint'] )
		);
	}
	echo '</div><p class="description">' . esc_html( "The program you print from. We price with the same one, so our numbers match yours. Use more than one? Tick them all." ) . '</p>';
}

function superslice_save_slicer( array $setup ) {
	$all     = array_keys( superslice_catalogue()['slicers'] );
	$slicers = array_values( array_intersect( $all, (array) superslice_in( 'slicers' ) ) );
	if ( ! $slicers ) {
		return array( 'error' => "Tick at least one slicer. Not sure? Pick the one made by your printer's brand." );
	}
	$printers = array_values( array_filter( $setup['printers'], function ( $p ) use ( $slicers ) {
		return in_array( $p['slicer'], $slicers, true );
	} ) );
	$labels = superslice_material_labels( $setup );
	superslice_update_setup( array( 'slicers' => $slicers, 'printers' => $printers, 'materials' => superslice_materials_for( $printers, $labels ) ) );
	// A shop changing its setup goes back to it, unless a slicer it just added has no printer yet.
	$has = wp_list_pluck( $printers, 'slicer' );
	$new = array_diff( $slicers, $has );
	return array( 'to' => superslice_url( $setup['completed_at'] && ! $new ? 'superslice-printers' : 'superslice-setup', $setup['completed_at'] && ! $new ? array() : array( 'step' => 'printer' ) ) );
}

function superslice_step_printer( array $setup ) {
	$cat = superslice_catalogue()['slicers'];
	foreach ( $setup['slicers'] as $sid ) {
		echo '<h3>' . esc_html( $cat[ $sid ]['label'] ) . '</h3><table class="widefat striped"><thead><tr><th>Printer</th><th>Nozzle sizes</th></tr></thead><tbody>';
		foreach ( $cat[ $sid ]['printers'] as $i => $p ) {
			$mine  = wp_list_filter( $setup['printers'], array( 'slicer' => $sid, 'preset' => $p['label'] ) );
			$sizes = $mine ? wp_list_pluck( $mine, 'nozzle' ) : array( in_array( '0.4', $p['nozzles'], true ) ? '0.4' : $p['nozzles'][0] );
			printf( '<tr><td><label><input type="checkbox" name="printers[%s][%d]" value="1" %s> %s</label></td><td>', esc_attr( $sid ), (int) $i, checked( (bool) $mine, true, false ), esc_html( $p['label'] ) );
			foreach ( $p['nozzles'] as $n ) {
				printf( '<label style="margin-right:12px"><input type="checkbox" name="nozzles[%s][%d][]" value="%s" %s> %s mm</label>', esc_attr( $sid ), (int) $i, esc_attr( $n ), checked( in_array( $n, $sizes, true ), true, false ), esc_html( $n ) );
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';
	}
	echo '<p class="description">Tick each printer and every nozzle size you own. Most come with 0.4 mm. <a href="mailto:hello@superslice.co?subject=Missing%20printer">' . esc_html( "Printer missing? Tell us." ) . '</a></p>';
}

function superslice_save_printer( array $setup ) {
	$cat    = superslice_catalogue()['slicers'];
	$ticked = (array) superslice_in( 'printers' );
	$sizes  = (array) superslice_in( 'nozzles' );
	$picked = array();
	foreach ( $setup['slicers'] as $sid ) {
		foreach ( $cat[ $sid ]['printers'] as $i => $p ) {
			if ( empty( $ticked[ $sid ][ $i ] ) ) {
				continue;
			}
			$n = isset( $sizes[ $sid ][ $i ] ) ? array_values( array_intersect( $p['nozzles'], (array) $sizes[ $sid ][ $i ] ) ) : array();
			foreach ( $n ? $n : array( '0.4' ) as $nozzle ) {
				$picked[] = array( 'slicer' => $sid, 'preset' => $p['label'], 'nozzle' => $nozzle );
			}
		}
	}
	if ( ! $picked ) {
		return array( 'error' => 'Tick at least one printer.' );
	}
	// Materials are matched to printers again, since each material prints on every picked printer.
	$labels = superslice_material_labels( $setup );
	superslice_update_setup( array( 'printers' => $picked, 'materials' => superslice_materials_for( $picked, $labels ) ) );
	return array( 'to' => $setup['completed_at'] && $labels ? superslice_url( 'superslice-printers' ) : superslice_url( 'superslice-setup', array( 'step' => 'materials' ) ) );
}

function superslice_step_materials( array $setup ) {
	$cat    = superslice_catalogue();
	$first  = ! $setup['materials'];
	$chosen = $first ? $cat['starters'] : superslice_material_labels( $setup );
	echo '<div class="superslice-list">';
	foreach ( $cat['materials'] as $label ) {
		printf( '<label><input type="checkbox" name="materials[]" value="%s" %s> %s</label>', esc_attr( $label ), checked( in_array( $label, $chosen, true ), true, false ), esc_html( $label ) );
	}
	echo '</div><p class="description">' . esc_html( ( $first ? 'PLA and PETG are the most common. ' : '' ) . 'Shoppers pick one of these. Generic fits most brands. Rename them and add colours later.' ) . '</p>';
}

function superslice_save_materials( array $setup ) {
	$labels = array_values( array_intersect( superslice_catalogue()['materials'], (array) superslice_in( 'materials' ) ) );
	if ( ! $labels ) {
		return array( 'error' => 'Tick at least one material.' );
	}
	superslice_update_setup( array(
		'materials'     => superslice_materials_for( $setup['printers'], $labels ),
		'material_info' => array_intersect_key( $setup['material_info'], array_flip( $labels ) ),
	) );
	return array( 'to' => $setup['completed_at'] ? superslice_url( 'superslice-printers' ) : superslice_url( 'superslice-setup', array( 'step' => 'pricing' ) ) );
}

function superslice_rate( array $pricing, $basis ) {
	$hit = wp_list_filter( $pricing['lines'], array( 'basis' => $basis ) );
	return $hit ? reset( $hit )['amount'] : null;
}

function superslice_step_pricing() {
	$cur   = superslice_currency();
	$p     = superslice_pricing();
	$d     = superslice_price_defaults( $cur );
	$gram  = superslice_rate( $p, 'gram' );
	$hour  = superslice_rate( $p, 'hour' );
	$rows  = array(
		array( 'gram', 'Per gram of material', null === $gram ? $d['gram'] : $gram, 'Filament plus your profit, supports included.' ),
		array( 'hour', 'Per hour of printing', null === $hour ? $d['hour'] : $hour, 'Power, wear and your time. 0 if you don\'t charge for time.' ),
		array( 'minimum', 'Smallest order', $p['lines'] ? $p['minimum'] : $d['minimum'], 'No quote costs less than this.' ),
	);
	echo '<div data-superslice-sample data-currency="' . esc_attr( $cur ) . '"><table class="form-table" role="presentation">';
	foreach ( $rows as $r ) {
		$is_min = 'minimum' === $r[0];
		echo '<tr' . ( $is_min ? '' : ' data-line data-basis="' . esc_attr( $r[0] ) . '"' ) . '><th scope="row"><label for="superslice-' . esc_attr( $r[0] ) . '">' . esc_html( $r[1] ) . '</label></th><td>';
		echo esc_html( get_woocommerce_currency_symbol( $cur ) ) . ' <input id="superslice-' . esc_attr( $r[0] ) . '" name="' . esc_attr( $r[0] ) . '" type="text" inputmode="decimal" class="small-text" value="' . esc_attr( $r[2] ) . '" required' . ( $is_min ? ' data-minimum' : '' ) . '>';
		echo '<p class="description">' . esc_html( $r[3] ) . '</p></td></tr>';
	}
	echo '<tr><th scope="row">Example</th><td>A 50 g print that takes 3 hours costs <strong data-superslice-out></strong><p class="description">Typical prices, filled in for you. Add packing fees or a margin on the Prices page later.</p></td></tr></table></div>';
}

function superslice_save_pricing( array $setup ) {
	$v = array( 'gram' => trim( superslice_in( 'gram' ) ), 'hour' => trim( superslice_in( 'hour' ) ), 'minimum' => trim( superslice_in( 'minimum' ) ) );
	foreach ( $v as $x ) {
		if ( ! superslice_is_number( $x ) ) {
			return array( 'error' => "Enter a number in each box. Use 0 for anything you don't charge." );
		}
	}
	// Only the per-gram and per-hour amounts change here; any other charges the shop added stay as they are.
	$pricing = superslice_pricing();
	$set     = function ( array $lines, $basis, $name, $amount ) {
		foreach ( $lines as &$l ) {
			if ( $l['basis'] === $basis ) {
				$l['amount'] = $amount;
				return $lines;
			}
		}
		$lines[] = array( 'name' => $name, 'basis' => $basis, 'amount' => $amount );
		return $lines;
	};
	$lines = $set( $set( $pricing['lines'], 'gram', 'Material', $v['gram'] ), 'hour', 'Printing time', $v['hour'] );
	update_option( 'superslice_pricing', array( 'minimum' => $v['minimum'], 'lines' => $lines ), false );
	superslice_update_setup( array( 'completed_at' => $setup['completed_at'] ? $setup['completed_at'] : time() ) );
	return array( 'to' => $setup['completed_at'] ? superslice_url( 'superslice-prices' ) : superslice_url( 'superslice-setup', array( 'step' => 'done' ) ) );
}

function superslice_step_done( array $setup ) {
	$cat   = superslice_catalogue()['slicers'];
	$names = array();
	foreach ( superslice_printer_models( $setup['printers'] ) as $m ) {
		$names[] = $m['label'] . ' ' . implode( ', ', $m['nozzles'] ) . ' mm (' . $cat[ $m['slicer'] ]['label'] . ')';
	}
	echo '<table class="form-table" role="presentation"><tr><th scope="row">Printers</th><td>' . esc_html( implode( ', ', $names ) ) . '</td></tr>';
	echo '<tr><th scope="row">Materials</th><td>' . esc_html( implode( ', ', superslice_material_labels( $setup ) ) ) . '</td></tr>';
	echo '<tr><th scope="row">Prices</th><td>A 50 g print that takes 3 hours costs ' . superslice_money( superslice_sample_price( superslice_pricing() ) ) . '</td></tr></table>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- superslice_money escapes
	echo '<h3>Put the quote box on your shop</h3><p>This makes a page called "Get a 3D print quote". Add it to your menu, or place the box elsewhere later.</p><div class="superslice-actions">';
	superslice_form( 'create_page' );
	echo '<button class="button button-primary">Create my quote page</button></form>';
	echo '<a class="button" href="' . esc_url( superslice_url( 'superslice-quote-box' ) . '#superslice-test' ) . '">Try a test quote first</a>';
	echo '<a href="' . esc_url( superslice_url() ) . '">Go to home</a></div>';
}
