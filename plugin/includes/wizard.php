<?php
// The setup wizard as a table: each step has its copy, a readiness test, a render callback and a save callback.
// A step without a save callback asks nothing (welcome, done).
defined( 'ABSPATH' ) || exit;

function superslice_wizard_steps() {
	return array(
		'welcome'   => array(
			'heading' => __( 'Welcome to Superslice', 'superslice' ),
			'title'   => __( 'Instant 3D printing quotes on your shop', 'superslice' ),
			'ready'   => function () {
				return true;
			},
			'render'  => 'superslice_step_welcome',
			'save'    => null,
		),
		'slicer'    => array(
			'title'  => __( 'Which slicer do you use?', 'superslice' ),
			'ready'  => function () {
				return true;
			},
			'render' => 'superslice_step_slicer',
			'save'   => 'superslice_save_slicer',
		),
		'printer'   => array(
			'title'  => __( 'Which printers do you print orders on?', 'superslice' ),
			'ready'  => function ( $s ) {
				return (bool) $s['slicers'];
			},
			'render' => 'superslice_step_printer',
			'save'   => 'superslice_save_printer',
		),
		'materials' => array(
			'title'  => __( 'Which materials can shoppers order?', 'superslice' ),
			'ready'  => function ( $s ) {
				return (bool) $s['printers'];
			},
			'render' => 'superslice_step_materials',
			'save'   => 'superslice_save_materials',
		),
		'pricing'   => array(
			'title'  => __( 'How much do you charge?', 'superslice' ),
			'ready'  => function ( $s ) {
				return (bool) $s['materials'];
			},
			'render' => 'superslice_step_pricing',
			'save'   => 'superslice_save_pricing',
		),
		'done'      => array(
			'heading' => __( "You're set up", 'superslice' ),
			'title'   => __( 'Your quote box is ready to add to your shop', 'superslice' ),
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
	superslice_page_start( $editing ? __( 'Change your setup', 'superslice' ) : __( 'Set up quoting', 'superslice' ) );
	superslice_card( $def['title'], $editing ? '' : '<span class="superslice-muted">' . /* translators: 1: step number, 2: number of steps */
		esc_html( sprintf( __( 'Step %1$d of %2$d', 'superslice' ), $i + 1, count( $qs ) ) ) . '</span>' );
	if ( ! $editing ) {
		printf( '<progress class="superslice-progress" value="%d" max="%d"></progress>', (int) $i + 1, count( $qs ) );
	}
	superslice_form( 'wizard', array( 'step' => $step ) );
	call_user_func( $def['render'], $setup );
	echo '<p class="submit">';
	if ( $editing ) {
		echo '<a class="button" href="' . esc_url( superslice_url( 'pricing' === $step ? 'superslice-prices' : 'superslice-printers' ) ) . '">' . esc_html__( 'Cancel', 'superslice' ) . '</a> ';
	} elseif ( $i > 0 ) {
		echo '<a class="button" href="' . esc_url( superslice_url( 'superslice-setup', array( 'step' => $qs[ $i - 1 ] ) ) ) . '">' . esc_html__( 'Back', 'superslice' ) . '</a> ';
	}
	echo '<button type="submit" class="button button-primary">' . esc_html( $editing ? __( 'Save', 'superslice' ) : ( 'pricing' === $step ? __( 'Finish setup', 'superslice' ) : __( 'Next', 'superslice' ) ) ) . '</button></p></form>';
	superslice_card_end();
	superslice_page_end();
}

function superslice_step_welcome() {
	$how = array(
		array( 'dashicons-upload', __( 'A shopper uploads a 3D file', 'superslice' ), __( 'From a quote box on your shop.', 'superslice' ) ),
		array( 'dashicons-admin-generic', __( 'We slice it like you would', 'superslice' ), __( 'In a real slicer, with your printer and material.', 'superslice' ) ),
		array( 'dashicons-money-alt', __( 'They see the price and order', 'superslice' ), __( 'Price and print time in under a minute.', 'superslice' ) ),
	);
	echo '<div class="superslice-steps">';
	foreach ( $how as $n => $h ) {
		printf( '<div><span class="dashicons %s"></span><p><strong>%s</strong></p><p class="superslice-muted">%s</p></div>', esc_attr( $h[0] ), esc_html( ( $n + 1 ) . '. ' . $h[1] ), esc_html( $h[2] ) );
	}
	echo '</div><p>' . esc_html__( '4 questions, about 3 minutes. You can change every answer later.', 'superslice' ) . '</p>';
	echo '<p><a class="button button-primary" href="' . esc_url( superslice_url( 'superslice-setup', array( 'step' => 'slicer' ) ) ) . '">' . esc_html__( 'Start setup', 'superslice' ) . '</a></p>';
}

function superslice_wizard_error( WP_Error $e ) {
	echo '<div class="notice notice-error inline"><p>' . esc_html( superslice_api_message( $e ) ) . '</p></div>';
}

function superslice_step_slicer( array $setup ) {
	echo '<div class="superslice-cards">';
	foreach ( superslice_slicers() as $id => $s ) {
		printf(
			'<label class="superslice-pick"><input type="checkbox" name="slicers[]" value="%s" %s><span><strong>%s</strong><small>%s</small></span></label>',
			esc_attr( $id ),
			checked( in_array( $id, $setup['slicers'], true ), true, false ),
			esc_html( $s['label'] ),
			esc_html( $s['hint'] )
		);
	}
	echo '</div><p class="description">' . esc_html__( 'The program you print from. We price with the same one, so our numbers match yours. Use more than one? Tick them all.', 'superslice' ) . '</p>';
}

function superslice_save_slicer( array $setup ) {
	$slicers = array_values( array_intersect( array_keys( superslice_slicers() ), (array) superslice_in( 'slicers' ) ) );
	if ( ! $slicers ) {
		return array( 'error' => __( "Tick at least one slicer. Not sure? Pick the one made by your printer's brand.", 'superslice' ) );
	}
	$keep = function ( $x ) use ( $slicers ) {
		return in_array( $x['slicer'], $slicers, true );
	};
	$printers = array_values( array_filter( $setup['printers'], $keep ) );
	superslice_update_setup( array( 'slicers' => $slicers, 'printers' => $printers, 'materials' => array_values( array_filter( $setup['materials'], $keep ) ) ) );
	// A shop changing its setup goes back to it, unless a slicer it just added has no printer yet.
	$new  = array_diff( $slicers, wp_list_pluck( $printers, 'slicer' ) );
	$back = $setup['completed_at'] && ! $new;
	return array( 'to' => $back ? superslice_url( 'superslice-printers' ) : superslice_url( 'superslice-setup', array( 'step' => 'printer' ) ) );
}

function superslice_own_or_none() {
	$own = superslice_own_presets();
	return is_wp_error( $own ) ? array() : $own;
}

function superslice_step_printer( array $setup ) {
	$own    = superslice_own_or_none();
	$chosen = wp_list_pluck( $setup['printers'], 'preset' );
	foreach ( $setup['slicers'] as $sid ) {
		$models = superslice_catalogue_printers( $sid, $own );
		echo '<h3>' . esc_html( superslice_slicer_label( $sid ) ) . '</h3>';
		if ( is_wp_error( $models ) ) {
			superslice_wizard_error( $models );
			continue;
		}
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Printer', 'superslice' ) . '</th><th>' . esc_html__( 'Nozzle sizes', 'superslice' ) . '</th></tr></thead><tbody>';
		foreach ( $models as $i => $p ) {
			$presets = wp_list_pluck( $p['nozzles'], 'preset' );
			$mine    = array_values( array_intersect( $presets, $chosen ) );
			// Only ticked printers pre-tick a nozzle: a box ticked on every row sends a field per printer, and OrcaSlicer's
			// list alone would pass PHP's max_input_vars (1000), dropping later printers. Saving falls back to the default.
			$sizes   = $mine;
			printf( '<tr><td><label><input type="checkbox" name="printers[%s][%d]" value="1" %s> %s</label>%s</td><td>', esc_attr( $sid ), (int) $i, checked( (bool) $mine, true, false ), esc_html( $p['label'] ), $p['own_id'] ? ' <span class="superslice-muted">' . esc_html__( 'Your own profile', 'superslice' ) . '</span>' : '' );
			foreach ( $p['nozzles'] as $n ) {
				printf( '<label class="superslice-nozzle"><input type="checkbox" name="nozzles[%s][%d][]" value="%s" %s> %s mm</label>', esc_attr( $sid ), (int) $i, esc_attr( $n['preset'] ), checked( in_array( $n['preset'], $sizes, true ), true, false ), esc_html( $n['size'] ) );
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';
	}
	echo '<p class="description">' . esc_html__( 'Tick each printer and every nozzle size you own. Most come with 0.4 mm.', 'superslice' ) . ' <a href="mailto:hello@superslice.co?subject=Missing%20printer">' . esc_html__( 'Printer missing? Tell us.', 'superslice' ) . '</a></p>';
}

function superslice_save_printer( array $setup ) {
	$own    = superslice_own_or_none();
	$ticked = (array) superslice_in( 'printers' );
	$sizes  = (array) superslice_in( 'nozzles' );
	$picked = array();
	foreach ( $setup['slicers'] as $sid ) {
		$models = superslice_catalogue_printers( $sid, $own );
		if ( is_wp_error( $models ) ) {
			return array( 'error' => superslice_api_message( $models ) );
		}
		foreach ( $models as $i => $p ) {
			if ( empty( $ticked[ $sid ][ $i ] ) ) {
				continue;
			}
			$n = isset( $sizes[ $sid ][ $i ] ) ? array_values( array_intersect( wp_list_pluck( $p['nozzles'], 'preset' ), (array) $sizes[ $sid ][ $i ] ) ) : array();
			foreach ( $n ? $n : array( $p['default_preset'] ) as $preset ) {
				$picked[] = array_filter( array( 'slicer' => $sid, 'preset' => $preset, 'id' => $p['own_id'] ) );
			}
		}
	}
	if ( ! $picked ) {
		return array( 'error' => __( 'Tick at least one printer.', 'superslice' ) );
	}
	// Materials are matched to printers again, since the printer that quotes each one may change. A shop changing its
	// setup keeps the materials it offers, now on the printers that print them, and asks again only if none fit.
	$kept = array();
	if ( $setup['completed_at'] ) {
		$all = superslice_materials_for( $picked, $own );
		if ( is_wp_error( $all ) ) {
			return array( 'error' => superslice_api_message( $all ) );
		}
		$labels = superslice_material_labels( $setup );
		$kept   = array_values( array_filter( $all, function ( $m ) use ( $labels ) {
			return in_array( $m['label'], $labels, true );
		} ) );
	}
	superslice_update_setup( array_merge( array( 'printers' => $picked ), $kept ? array( 'materials' => $kept ) : array() ) );
	return array( 'to' => $kept ? superslice_url( 'superslice-printers' ) : superslice_url( 'superslice-setup', array( 'step' => 'materials' ) ) );
}

function superslice_step_materials( array $setup ) {
	$all = superslice_materials_for( $setup['printers'], superslice_own_or_none() );
	if ( is_wp_error( $all ) ) {
		superslice_wizard_error( $all );
		return;
	}
	$labels   = array_values( array_unique( wp_list_pluck( $all, 'label' ) ) );
	$first    = ! $setup['materials'];
	$chosen   = $first ? array( 'Generic PLA', 'Generic PETG' ) : superslice_material_labels( $setup );
	$families = array();
	foreach ( $labels as $l ) {
		$families[ superslice_family_of( $l ) ][] = $l;
	}
	// Families match fibre before PLA, but shoppers mostly order PLA and PETG, so those are listed first.
	$keys  = array_keys( superslice_families() );
	$order = array_merge( array_slice( $keys, 3 ), array_slice( $keys, 0, 3 ), array( __( 'Other', 'superslice' ) ) );
	foreach ( $order as $family ) {
		if ( empty( $families[ $family ] ) ) {
			continue;
		}
		echo '<h4>' . esc_html( $family ) . '</h4><div class="superslice-list">';
		foreach ( $families[ $family ] as $label ) {
			printf( '<label><input type="checkbox" name="materials[]" value="%s" %s> %s</label>', esc_attr( $label ), checked( in_array( $label, $chosen, true ), true, false ), esc_html( $label ) );
		}
		echo '</div>';
	}
	echo '<p class="description">' . esc_html( $first ? __( 'PLA and PETG are the most common. Shoppers pick one of these. Generic fits most brands. Rename them and add colours later.', 'superslice' ) : __( 'Shoppers pick one of these. Generic fits most brands. Rename them and add colours later.', 'superslice' ) ) . '</p>';
}

function superslice_save_materials( array $setup ) {
	$all = superslice_materials_for( $setup['printers'], superslice_own_or_none() );
	if ( is_wp_error( $all ) ) {
		return array( 'error' => superslice_api_message( $all ) );
	}
	$labels    = (array) superslice_in( 'materials' );
	$materials = array_values( array_filter( $all, function ( $m ) use ( $labels ) {
		return in_array( $m['label'], $labels, true );
	} ) );
	if ( ! $materials ) {
		return array( 'error' => __( 'Tick at least one material.', 'superslice' ) );
	}
	superslice_update_setup( array(
		'materials'     => $materials,
		'material_info' => array_intersect_key( $setup['material_info'], array_flip( $labels ) ),
	) );
	return array( 'to' => $setup['completed_at'] ? superslice_url( 'superslice-printers' ) : superslice_url( 'superslice-setup', array( 'step' => 'pricing' ) ) );
}

function superslice_rate( array $pricing, $basis ) {
	$hit = wp_list_filter( $pricing['lines'], array( 'basis' => $basis ) );
	return $hit ? reset( $hit )['amount'] : null;
}

function superslice_step_pricing() {
	$cur = superslice_currency();
	$p   = superslice_pricing();
	if ( is_wp_error( $p ) ) {
		superslice_wizard_error( $p );
		$p = null;
	}
	$p    = $p ? $p : array( 'minimum' => null, 'lines' => array() );
	$d    = superslice_price_defaults( $cur );
	$gram = superslice_rate( $p, 'gram' );
	$hour = superslice_rate( $p, 'hour' );
	$rows = array(
		array( 'gram', __( 'Per gram of material', 'superslice' ), null === $gram ? $d['gram'] : $gram, __( 'Filament plus your profit, supports included.', 'superslice' ) ),
		array( 'hour', __( 'Per hour of printing', 'superslice' ), null === $hour ? $d['hour'] : $hour, __( "Power, wear and your time. 0 if you don't charge for time.", 'superslice' ) ),
		array( 'minimum', __( 'Smallest order', 'superslice' ), null === $p['minimum'] ? $d['minimum'] : $p['minimum'], __( 'No quote costs less than this.', 'superslice' ) ),
	);
	echo '<div data-superslice-sample data-currency="' . esc_attr( $cur ) . '"><table class="form-table" role="presentation">';
	foreach ( $rows as $r ) {
		$is_min = 'minimum' === $r[0];
		echo '<tr' . ( $is_min ? '' : ' data-line data-basis="' . esc_attr( $r[0] ) . '"' ) . '><th scope="row"><label for="superslice-' . esc_attr( $r[0] ) . '">' . esc_html( $r[1] ) . '</label></th><td>';
		echo esc_html( get_woocommerce_currency_symbol( $cur ) ) . ' <input id="superslice-' . esc_attr( $r[0] ) . '" name="' . esc_attr( $r[0] ) . '" type="text" inputmode="decimal" class="small-text" value="' . esc_attr( $r[2] ) . '" required' . ( $is_min ? ' data-minimum' : '' ) . '>';
		echo '<p class="description">' . esc_html( $r[3] ) . '</p></td></tr>';
	}
	echo '<tr><th scope="row">' . esc_html__( 'Example', 'superslice' ) . '</th><td>' . esc_html__( 'A 50 g print that takes 3 hours costs', 'superslice' ) . ' <strong data-superslice-out></strong><p class="description">' . esc_html__( 'Typical prices, filled in for you. Add packing fees or a margin on the Prices page later.', 'superslice' ) . '</p></td></tr></table></div>';
}

function superslice_save_pricing( array $setup ) {
	$v = array( 'gram' => trim( superslice_text( superslice_in( 'gram' ) ) ), 'hour' => trim( superslice_text( superslice_in( 'hour' ) ) ), 'minimum' => trim( superslice_text( superslice_in( 'minimum' ) ) ) );
	foreach ( $v as $x ) {
		if ( ! superslice_is_number( $x ) ) {
			return array( 'error' => __( "Enter a number in each box. Use 0 for anything you don't charge.", 'superslice' ) );
		}
	}
	$pricing = superslice_pricing();
	if ( is_wp_error( $pricing ) ) {
		return array( 'error' => superslice_api_message( $pricing ) );
	}
	// Only the per-gram and per-hour amounts change here; any other charges the shop added stay as they are.
	$set   = function ( array $lines, $basis, $name, $amount ) {
		foreach ( $lines as &$l ) {
			if ( $l['basis'] === $basis ) {
				$l['amount'] = $amount;
				return $lines;
			}
		}
		$lines[] = array( 'name' => $name, 'basis' => $basis, 'amount' => $amount );
		return $lines;
	};
	$lines = $set( $set( $pricing ? $pricing['lines'] : array(), 'gram', __( 'Material', 'superslice' ), $v['gram'] ), 'hour', __( 'Printing time', 'superslice' ), $v['hour'] );
	$r     = superslice_save_pricing_lines( $v['minimum'], $lines );
	if ( is_wp_error( $r ) ) {
		return array( 'error' => superslice_price_error( $r ) );
	}
	superslice_update_setup( array( 'completed_at' => $setup['completed_at'] ? $setup['completed_at'] : time() ) );
	return array( 'to' => $setup['completed_at'] ? superslice_url( 'superslice-prices' ) : superslice_url( 'superslice-setup', array( 'step' => 'done' ) ) );
}

function superslice_step_done( array $setup ) {
	$names = array();
	foreach ( $setup['printers'] as $p ) {
		$names[] = superslice_printer_label( $p['preset'] ) . ' ' . superslice_nozzle_of( $p['preset'] ) . ' mm (' . superslice_slicer_label( $p['slicer'] ) . ')';
	}
	$pricing = superslice_pricing();
	echo '<table class="form-table" role="presentation"><tr><th scope="row">' . esc_html__( 'Printers', 'superslice' ) . '</th><td>' . esc_html( implode( ', ', $names ) ) . '</td></tr>';
	echo '<tr><th scope="row">' . esc_html__( 'Materials', 'superslice' ) . '</th><td>' . esc_html( implode( ', ', superslice_material_labels( $setup ) ) ) . '</td></tr>';
	if ( is_array( $pricing ) ) {
		echo '<tr><th scope="row">' . esc_html__( 'Prices', 'superslice' ) . '</th><td>' . esc_html__( 'A 50 g print that takes 3 hours costs', 'superslice' ) . ' ' . wp_kses_post( superslice_money( superslice_sample_price( $pricing ) ) ) . '</td></tr>';
	}
	echo '</table><h3>' . esc_html__( 'Put the quote box on your shop', 'superslice' ) . '</h3><p>' . esc_html__( 'This makes a page called "Get a 3D print quote". Add it to your menu, or place the box elsewhere later.', 'superslice' ) . '</p><div class="superslice-actions">';
	superslice_form( 'create_page' );
	echo '<button class="button button-primary">' . esc_html__( 'Create my quote page', 'superslice' ) . '</button></form>';
	echo '<a class="button" href="' . esc_url( superslice_url( 'superslice-quote-box' ) . '#superslice-test' ) . '">' . esc_html__( 'Try a test quote first', 'superslice' ) . '</a>';
	echo '<a href="' . esc_url( superslice_url() ) . '">' . esc_html__( 'Go to home', 'superslice' ) . '</a></div>';
}
