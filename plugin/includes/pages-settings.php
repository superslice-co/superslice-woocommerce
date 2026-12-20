<?php
// Printers & materials, Prices, Quote box and the shop's own slicer profiles.
defined( 'ABSPATH' ) || exit;

function superslice_page_printers() {
	$setup     = superslice_setup();
	$own       = superslice_own_presets();
	$error     = is_wp_error( $own ) ? $own : null;
	$own       = $error ? array() : $own;
	$can       = superslice_possible_choices( $setup );
	$models    = superslice_printer_models( $setup['printers'] );
	$qualities = superslice_quality_labels( $setup, $own );
	$print     = $setup['print_settings'];
	$step      = function ( $s, $text ) {
		return '<a href="' . esc_url( superslice_url( 'superslice-setup', array( 'step' => $s ) ) ) . '">' . esc_html( $text ) . '</a>';
	};
	superslice_page_start( __( 'Printers & materials', 'superslice' ) );
	if ( $error ) {
		superslice_notice( superslice_api_message( $error ) );
	}
	superslice_form( 'printers' );

	$own_link = '<a href="' . esc_url( superslice_url( 'superslice-presets' ) ) . '">' . esc_html__( 'Your own slicer settings', 'superslice' ) . '</a>';
	superslice_card( __( 'Printers', 'superslice' ), $step( 'slicer', __( 'Change slicers', 'superslice' ) ) . ' &middot; ' . $step( 'printer', __( 'Change printers', 'superslice' ) ) . ' &middot; ' . $own_link );
	echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Printer', 'superslice' ) . '</th><th>' . esc_html__( 'Slicer', 'superslice' ) . '</th><th>' . esc_html__( 'Nozzle sizes', 'superslice' ) . '</th></tr></thead><tbody>';
	foreach ( $setup['slicers'] as $sid ) {
		$mine = wp_list_filter( $models, array( 'slicer' => $sid ) );
		foreach ( $mine as $m ) {
			echo '<tr><td>' . esc_html( $m['label'] ) . '</td><td>' . esc_html( superslice_slicer_label( $sid ) ) . '</td><td>' . esc_html( implode( ', ', $m['nozzles'] ) . ' mm' ) . '</td></tr>';
		}
		if ( ! $mine ) {
			echo '<tr><td>' . wp_kses_post( $step( 'printer', __( 'Pick a printer', 'superslice' ) ) ) . '</td><td>' . esc_html( superslice_slicer_label( $sid ) ) . '</td><td></td></tr>';
		}
	}
	echo '</tbody></table>';
	superslice_card_end();

	superslice_card( __( 'Materials', 'superslice' ), $step( 'materials', __( 'Add or remove', 'superslice' ) ) );
	$common = superslice_common_colours();
	foreach ( superslice_material_labels( $setup ) as $i => $label ) {
		$info    = isset( $setup['material_info'][ $label ] ) ? $setup['material_info'][ $label ] : array();
		$name    = isset( $info['name'] ) ? $info['name'] : '';
		$colours = isset( $info['colours'] ) ? $info['colours'] : array();
		// The common colours, then any of the shop's own that aren't among them.
		$offered = $common;
		foreach ( $colours as $c ) {
			$offered[ $c['name'] ] = $c['hex'];
		}
		$have = array();
		foreach ( $colours as $c ) {
			$have[] = $c['name'] . '|' . $c['hex'];
		}
		echo '<details class="superslice-row superslice-material"><summary><strong>' . esc_html( $name ? $name : $label ) . '</strong> ';
		foreach ( $colours as $c ) {
			echo '<span class="superslice-swatch" style="background:' . esc_attr( $c['hex'] ) . '" title="' . esc_attr( $c['name'] ) . '"></span> ';
		}
		echo '<span class="superslice-muted">' . esc_html( $colours ? '' : __( 'No colours', 'superslice' ) ) . '</span></summary><table class="form-table" role="presentation">';
		printf(
			'<tr><th scope="row"><label for="superslice-name-%1$d">%5$s</label></th><td><input id="superslice-name-%1$d" type="text" class="regular-text" name="info[%1$d][name]" placeholder="%2$s" value="%3$s"><p class="description">%4$s</p></td></tr>',
			(int) $i,
			esc_attr( $label ),
			esc_attr( $name ),
			/* translators: %s: the slicer's material name */
			esc_html( sprintf( __( 'Your slicer calls it %s.', 'superslice' ), $label ) ),
			esc_html__( 'Name shoppers see', 'superslice' )
		);
		echo '<tr><th scope="row">' . esc_html__( 'Colours you stock', 'superslice' ) . '</th><td class="superslice-colours">';
		foreach ( $offered as $cname => $hex ) {
			$value = $cname . '|' . ( isset( $common[ $cname ] ) && ! in_array( $cname, wp_list_pluck( $colours, 'name' ), true ) ? $common[ $cname ] : $hex );
			printf(
				'<label><input type="checkbox" name="info[%d][colours][]" value="%s" %s><span class="superslice-swatch" style="background:%s"></span> %s</label>',
				(int) $i, esc_attr( $value ), checked( in_array( $value, $have, true ), true, false ), esc_attr( $hex ), esc_html( $cname )
			);
		}
		printf(
			'<p class="superslice-actions"><label>%s <input type="text" class="superslice-colour-name" name="info[%d][new_name]" maxlength="40" placeholder="%s"></label><label>%s <input type="color" name="info[%d][new_hex]" value="#ff7a00"></label></p>',
			esc_html__( 'Other colour', 'superslice' ), (int) $i, esc_attr__( 'Name, such as Galaxy Black', 'superslice' ), esc_html__( 'Colour', 'superslice' ), (int) $i
		);
		echo '</td></tr></table></details>';
	}
	superslice_card_end();

	// One row per setting: what every quote uses, and whether shoppers may pick it instead.
	superslice_card( __( 'Print settings', 'superslice' ) );
	$choose = function ( $k, $blocked_hint = '' ) use ( $setup ) {
		printf(
			'<label class="superslice-choose"><input type="checkbox" name="choice[%s]" value="1" %s %s> %s</label>',
			esc_attr( $k ), checked( ! $blocked_hint && ! empty( $setup['choices'][ $k ] ), true, false ), disabled( (bool) $blocked_hint, true, false ), esc_html__( 'Shoppers choose', 'superslice' )
		);
		if ( $blocked_hint ) {
			echo '<p class="description">' . esc_html( $blocked_hint ) . '</p>';
		}
	};
	echo '<table class="form-table" role="presentation">';
	echo '<tr><th scope="row">' . esc_html__( 'Printer', 'superslice' ) . '</th><td>';
	$choose( 'printer', $can['printer'] ? '' : __( 'Add a second printer to offer this.', 'superslice' ) );
	echo '</td></tr><tr><th scope="row">' . esc_html__( 'Nozzle size', 'superslice' ) . '</th><td>';
	$choose( 'nozzle', $can['nozzle'] ? '' : __( 'Tick a second nozzle size on a printer to offer this.', 'superslice' ) );
	echo '</td></tr><tr><th scope="row">' . esc_html__( 'Build plate', 'superslice' ) . '</th><td>';
	$choose( 'plate', $can['plate'] ? '' : __( 'None of your printers takes more than one plate.', 'superslice' ) );
	if ( $can['plate'] ) {
		echo '<p class="description">' . esc_html__( 'Otherwise quotes use a textured plate where the printer has one.', 'superslice' ) . '</p>';
	}
	echo '</td></tr>';
	$selects = array(
		array( 'quality', __( 'Quality', 'superslice' ), __( "Each printer's usual", 'superslice' ), $qualities, 'qualities', '', __( 'A printer without this quality uses its usual one.', 'superslice' ) ),
		array( 'infill', __( 'Infill', 'superslice' ), __( "The quality's usual", 'superslice' ), SUPERSLICE_INFILLS, 'infills', '%', __( 'More infill: stronger, heavier, slower.', 'superslice' ) ),
	);
	foreach ( $selects as $s ) {
		echo '<tr><th scope="row"><label for="superslice-' . esc_attr( $s[0] ) . '">' . esc_html( $s[1] ) . '</label></th><td><select id="superslice-' . esc_attr( $s[0] ) . '" name="' . esc_attr( $s[0] ) . '"><option value="">' . esc_html( $s[2] ) . '</option>';
		foreach ( $s[3] as $v ) {
			printf( '<option value="%s" %s>%s</option>', esc_attr( $v ), selected( $v, $print[ $s[0] ], false ), esc_html( $v . $s[5] ) );
		}
		echo '</select> ';
		$choose( $s[0] );
		echo '<p class="description">' . esc_html( $s[6] ) . '</p>';
		superslice_pick_list( $s[4], $s[3], $print[ $s[4] ], $s[5] );
		echo '</td></tr>';
	}
	echo '<tr><th scope="row">' . esc_html__( 'Supports', 'superslice' ) . '</th><td><fieldset class="superslice-inline">';
	foreach ( array( 'auto' => __( 'Automatic', 'superslice' ), 'shopper' => __( 'Shoppers choose', 'superslice' ), 'never' => __( 'Never', 'superslice' ) ) as $v => $l ) {
		printf( '<label><input type="radio" name="supports" value="%s" %s> %s</label>', esc_attr( $v ), checked( $setup['choices']['supports'], $v, false ), esc_html( $l ) );
	}
	echo '</fieldset><p class="description">' . esc_html__( 'Automatic adds supports only where the print overhangs.', 'superslice' ) . '</p></td></tr>';
	echo '<tr><th scope="row"><label for="superslice-style">' . esc_html__( 'Support style', 'superslice' ) . '</label></th><td><select id="superslice-style" name="support_style">';
	foreach ( array( 'preset' => __( "The quality's usual", 'superslice' ), 'tree' => __( 'Tree', 'superslice' ), 'normal' => __( 'Normal', 'superslice' ) ) as $v => $l ) {
		printf( '<option value="%s" %s>%s</option>', esc_attr( $v ), selected( $v, $print['support_style'], false ), esc_html( $l ) );
	}
	echo '</select><p class="description">' . esc_html__( 'Tree uses less material but prints slower.', 'superslice' ) . '</p></td></tr>';
	echo '<tr><th scope="row">' . esc_html__( 'Build plate only', 'superslice' ) . '</th><td><label><input type="checkbox" name="build_plate_only" value="1" ' . checked( $print['build_plate_only'], true, false ) . '> ' . esc_html__( 'Supports stand only on the build plate', 'superslice' ) . '</label><p class="description">' . esc_html__( 'Cleaner surfaces, but some overhangs may print poorly.', 'superslice' ) . '</p></td></tr>';
	echo '<tr><th scope="row">' . esc_html__( 'Size', 'superslice' ) . '</th><td>';
	$choose( 'size' );
	echo '<p class="description">' . esc_html__( 'Shoppers can print an STL file bigger or smaller, and say if it was made in centimetres or inches.', 'superslice' ) . '</p></td></tr></table>';
	superslice_card_end();
	echo '<p class="submit"><button class="button button-primary">' . esc_html__( 'Save', 'superslice' ) . '</button></p></form>';
	superslice_page_end( 'printers' );
}

// None ticked means every option is offered.
function superslice_pick_list( $name, array $options, array $picked, $suffix = '' ) {
	$n = count( $picked );
	/* translators: 1: number picked, 2: number of options */
	$summary = $n ? sprintf( __( 'Shoppers pick from %1$d of %2$d', 'superslice' ), $n, count( $options ) ) : sprintf( /* translators: %d: number of options */ __( 'Shoppers pick from all %d', 'superslice' ), count( $options ) );
	echo '<details class="superslice-picks"><summary>' . esc_html( $summary ) . '</summary><div class="superslice-list">';
	foreach ( $options as $o ) {
		printf( '<label><input type="checkbox" name="%s[]" value="%s" %s> %s</label>', esc_attr( $name ), esc_attr( $o ), checked( in_array( $o, $picked, true ), true, false ), esc_html( $o . $suffix ) );
	}
	echo '</div><p class="description">' . esc_html__( 'Tick two or more to limit the list. None ticked offers all.', 'superslice' ) . '</p></details>';
}

/* ---------- Prices ---------- */

function superslice_page_prices() {
	$setup   = superslice_setup();
	$p       = superslice_prices_draft( $setup );
	$offer   = superslice_price_offer( $setup );
	$options = superslice_case_options( $offer );
	$cur     = superslice_currency();
	$sym     = get_woocommerce_currency_symbol( $cur );
	superslice_page_start( __( 'Prices', 'superslice' ) );
	if ( is_wp_error( $p ) ) {
		superslice_notice( superslice_api_message( $p ) );
		superslice_page_end( 'prices' );
		return;
	}
	$basis = superslice_basis();
	superslice_form( 'prices', array(), array( 'data-superslice-sample' => '', 'data-currency' => $cur ) );
	// Enter in a field must save, so a hidden Save comes before the add and remove buttons.
	echo '<button type="submit" name="op" value="" class="screen-reader-text" tabindex="-1">' . esc_html__( 'Save', 'superslice' ) . '</button>';

	superslice_card( __( 'Charges', 'superslice' ) );
	echo '<div class="superslice-charges"><div class="superslice-charge superslice-charge-head"><span>' . esc_html__( 'Name', 'superslice' ) . '</span><span>' . esc_html__( 'Charged', 'superslice' ) . '</span><span>' . esc_html__( 'Amount', 'superslice' ) . '</span><span></span></div>';
	foreach ( $p['lines'] as $i => $l ) {
		echo '<div data-line><div class="superslice-charge">';
		printf( '<input type="text" name="lines[%d][name]" value="%s" aria-label="%s">', (int) $i, esc_attr( $l['name'] ), esc_attr__( 'Name', 'superslice' ) );
		printf( '<select name="lines[%d][basis]" aria-label="%s">', (int) $i, esc_attr__( 'Charged', 'superslice' ) );
		foreach ( $basis as $b => $label ) {
			printf( '<option value="%s" %s>%s</option>', esc_attr( $b ), selected( $b, $l['basis'], false ), esc_html( $label ) );
		}
		printf( '</select><input type="text" inputmode="decimal" name="lines[%d][amount]" value="%s" aria-label="%s" data-amount>', (int) $i, esc_attr( $l['amount'] ), esc_attr( 'percent' === $l['basis'] ? __( 'Percent', 'superslice' ) : __( 'Amount', 'superslice' ) ) );
		/* translators: %s: charge name */
		printf( '<button class="button-link-delete" name="op" value="remove:%d" formnovalidate aria-label="%s"><span class="dashicons dashicons-trash"></span></button></div>', (int) $i, esc_attr( sprintf( __( 'Remove %s', 'superslice' ), $l['name'] ) ) );
		superslice_price_cases( $i, $l, $options, $offer );
		echo '</div>';
	}
	echo '</div><p class="superslice-actions">';
	$names = wp_list_pluck( $p['lines'], 'name' );
	foreach ( superslice_extras() as $key => $x ) {
		if ( ! in_array( $x['name'], $names, true ) ) {
			printf( '<button class="button" name="op" value="add:%s" formnovalidate>+ %s</button>', esc_attr( $key ), esc_html( $x['label'] ) );
		}
	}
	echo '<button class="button" name="op" value="add:other" formnovalidate>+ ' . esc_html__( 'Other charge', 'superslice' ) . '</button></p>';
	echo '<table class="form-table" role="presentation">';
	printf( '<tr><th scope="row"><label for="superslice-minimum">%s</label></th><td>%s <input id="superslice-minimum" type="text" inputmode="decimal" class="small-text" name="minimum" value="%s" data-minimum><p class="description">%s</p></td></tr>', esc_html__( 'Smallest order', 'superslice' ), esc_html( $sym ), esc_attr( $p['minimum'] ), esc_html__( 'No quote costs less than this.', 'superslice' ) );
	echo '<tr><th scope="row">' . esc_html__( 'Example', 'superslice' ) . '</th><td><label><input type="number" min="0" step="1" class="small-text" value="50" data-sample="grams"> g</label> &nbsp; <label><input type="number" min="0" step="0.5" class="small-text" value="3" data-sample="hours"> ' . esc_html__( 'hours', 'superslice' ) . '</label> &nbsp; ' . esc_html__( 'costs the shopper', 'superslice' ) . ' <strong data-superslice-out></strong>';
	$has_cases = array_filter( wp_list_pluck( $p['lines'], 'cases' ) );
	if ( $has_cases && count( $setup['materials'] ) > 1 ) {
		echo '<p><label>' . esc_html__( 'Printed with', 'superslice' ) . ' <select data-sample="way">';
		foreach ( $setup['materials'] as $m ) {
			/* translators: 1: material, 2: printer */
			printf( '<option data-fits="%s">%s</option>', esc_attr( wp_json_encode( superslice_fitting_keys( $m ) ) ), esc_html( sprintf( __( '%1$s on %2$s', 'superslice' ), $m['label'], superslice_printer_name( $m['printer'] ) ) ) );
		}
		echo '</select></label></p>';
	} elseif ( $setup['materials'] ) {
		echo '<input type="hidden" data-sample="way" data-fits="' . esc_attr( wp_json_encode( superslice_fitting_keys( $setup['materials'][0] ) ) ) . '">';
	}
	if ( $offer['colours'] && $has_cases ) {
		echo '<p><label>' . esc_html__( 'Colour', 'superslice' ) . ' <select data-sample="colour"><option value="">' . esc_html__( 'Any other colour', 'superslice' ) . '</option>';
		foreach ( $offer['colours'] as $c ) {
			printf( '<option value="%s">%s</option>', esc_attr( 'colour:' . $c ), esc_html( $c ) );
		}
		echo '</select></label></p>';
	}
	echo '</td></tr></table>';
	superslice_card_end();
	echo '<p class="submit"><button class="button button-primary" name="op" value="">' . esc_html__( 'Save', 'superslice' ) . '</button></p></form>';
	superslice_page_end( 'prices' );
}

/** A charge's different amounts: one row per nozzle size, printer, material or colour; the first that fits a print counts. */
function superslice_price_cases( $i, array $line, array $options, array $offer ) {
	$used = array_map( 'superslice_case_key', $line['cases'] );
	if ( $line['cases'] ) {
		echo '<div class="superslice-cases"><p class="superslice-muted">' . esc_html__( 'Different amount for', 'superslice' ) . '</p>';
		foreach ( $line['cases'] as $j => $c ) {
			echo '<div class="superslice-case" data-case>';
			if ( 'kept' === $c['on'] ) {
				printf( '<span>%s</span><input type="hidden" name="lines[%d][cases][%d][key]" value="%s">', esc_html( superslice_kept_label( $c['variation'], $offer ) ), (int) $i, (int) $j, esc_attr( superslice_kept_key( $c['variation'] ) ) );
			} else {
				$key = superslice_case_key( $c );
				printf( '<select name="lines[%d][cases][%d][key]" aria-label="%s">', (int) $i, (int) $j, esc_attr__( 'Applies to', 'superslice' ) );
				foreach ( $options as $k => $label ) {
					if ( $k === $key || ! in_array( $k, $used, true ) ) {
						printf( '<option value="%s" %s>%s</option>', esc_attr( $k ), selected( $k, $key, false ), esc_html( $label ) );
					}
				}
				echo '</select>';
			}
			printf( '<input type="text" inputmode="decimal" name="lines[%d][cases][%d][amount]" value="%s" aria-label="%s">', (int) $i, (int) $j, esc_attr( $c['amount'] ), esc_attr__( 'Amount', 'superslice' ) );
			printf( '<button class="button-link-delete" name="op" value="remove_case:%d:%d" formnovalidate aria-label="%s"><span class="dashicons dashicons-no-alt"></span></button></div>', (int) $i, (int) $j, esc_attr__( 'Remove this amount', 'superslice' ) );
		}
		if ( count( $line['cases'] ) > 1 ) {
			echo '<p class="description">' . esc_html__( 'When a print fits more than one, the top one counts.', 'superslice' ) . '</p>';
		}
		echo '</div>';
	}
	if ( array_diff( array_keys( $options ), $used ) ) {
		printf( '<p><button class="button-link" name="op" value="add_case:%d" formnovalidate>+ %s</button></p>', (int) $i, esc_html__( 'Different amount for a nozzle, printer, material or colour', 'superslice' ) );
	}
}

/* ---------- Quote box ---------- */

function superslice_page_quote_box() {
	$setup    = superslice_setup();
	$live     = superslice_quote_page_live( $setup );
	$products = superslice_quote_products();
	$pages    = superslice_block_pages( $setup );
	$links    = function ( array $ids ) {
		return implode( ', ', array_map( function ( $pid ) {
			return '<a href="' . esc_url( get_permalink( $pid ) ) . '" target="_blank" rel="noopener">' . esc_html( get_the_title( $pid ) ) . '</a>';
		}, $ids ) );
	};
	superslice_page_start( __( 'Quote box', 'superslice' ) );

	superslice_card( __( 'Where shoppers see it', 'superslice' ) );
	// $action prints the row's button.
	$row = function ( $title, $text, $badge, callable $action ) {
		echo '<div class="superslice-row superslice-row-place"><div><strong>' . esc_html( $title ) . '</strong><br><span class="superslice-muted">' . wp_kses_post( $text ) . '</span></div><span>';
		superslice_badge( $badge[0], $badge[1] );
		echo '</span><div class="superslice-actions">';
		$action();
		echo '</div></div>';
	};
	$button = function ( $url, $label ) {
		return function () use ( $url, $label ) {
			echo '<a class="button" href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>';
		};
	};
	if ( $live ) {
		$row( __( 'Quote page', 'superslice' ), $links( array( $setup['quote_page_id'] ) ) . ' &middot; ' . esc_html__( 'add it to your menu', 'superslice' ), array( 'success', __( 'Live', 'superslice' ) ), $button( get_edit_post_link( $setup['quote_page_id'], 'raw' ), __( 'Edit page', 'superslice' ) ) );
	} else {
		$row( __( 'Quote page', 'superslice' ), esc_html__( 'A page of its own with the quote box.', 'superslice' ), array( 'warning', __( 'Not added', 'superslice' ) ), function () {
			superslice_form( 'create_page' );
			echo '<button class="button button-primary">' . esc_html__( 'Create quote page', 'superslice' ) . '</button></form>';
		} );
	}
	$row(
		__( 'Product pages', 'superslice' ),
		$products ? $links( $products ) : esc_html__( 'On a product, tick "Quote with Superslice" under General.', 'superslice' ),
		/* translators: %d: number of products */
		$products ? array( 'success', sprintf( _n( '%d product', '%d products', count( $products ), 'superslice' ), count( $products ) ) ) : array( 'info', __( 'None', 'superslice' ) ),
		$button( admin_url( 'edit.php?post_type=product' ), __( 'Products', 'superslice' ) )
	);
	$row(
		__( 'Block', 'superslice' ),
		$pages ? $links( $pages ) : esc_html__( 'Add "Superslice quote box" in the block editor.', 'superslice' ),
		/* translators: %d: number of pages */
		$pages ? array( 'success', sprintf( _n( '%d page', '%d pages', count( $pages ), 'superslice' ), count( $pages ) ) ) : array( 'info', __( 'None', 'superslice' ) ),
		$button( admin_url( 'post-new.php?post_type=page' ), __( 'New page', 'superslice' ) )
	);
	superslice_card_end();

	superslice_form( 'quote_box' );
	superslice_card( __( 'Settings', 'superslice' ) );
	echo '<table class="form-table" role="presentation"><tr><th scope="row"><label for="superslice-files">' . esc_html__( '3MF files', 'superslice' ) . '</label></th><td><select id="superslice-files" name="file_settings">';
	foreach ( array( 'shop' => __( 'Use my settings', 'superslice' ), 'file' => __( 'Use the settings saved in the file', 'superslice' ) ) as $v => $l ) {
		printf( '<option value="%s" %s>%s</option>', esc_attr( $v ), selected( $v, $setup['file_settings'], false ), esc_html( $l ) );
	}
	echo '</select><p class="description">' . esc_html__( 'A 3MF can carry quality, infill, supports and settings for each object. Printer and material always come from the quote box. With "Use the settings saved in the file", the price uses those settings, but the file you download from an order holds the shapes only and the order doesn\'t list them, so ask the shopper for their settings before you print.', 'superslice' ) . '</p></td></tr>';
	printf( '<tr><th scope="row"><label for="superslice-hourly">%s</label></th><td><input id="superslice-hourly" type="number" min="1" max="1000" class="small-text" name="quotes_per_hour" value="%d"><p class="description">%s</p></td></tr></table>', esc_html__( 'Quotes per hour', 'superslice' ), (int) $setup['quotes_per_hour'], esc_html__( "The most your shop gives in an hour, so a few visitors can't use up your month. Each visitor also gets 10 an hour.", 'superslice' ) );
	superslice_card_end();
	echo '<p class="submit"><button class="button button-primary">' . esc_html__( 'Save', 'superslice' ) . '</button></p></form>';

	superslice_test_quote( $setup );
	superslice_page_end( 'quote-box' );
}

function superslice_test_quote( array $setup ) {
	$offer  = superslice_offer();
	$select = function ( $name, $label, array $options, $value = '' ) {
		echo '<label>' . esc_html( $label ) . '<select name="' . esc_attr( $name ) . '">';
		foreach ( $options as $v => $l ) {
			echo '<option value="' . esc_attr( $v ) . '"' . selected( (string) $v, (string) $value, false ) . '>' . esc_html( $l ) . '</option>';
		}
		echo '</select></label>';
	};
	echo '<div id="superslice-test"></div>';
	superslice_card( __( 'Test quote', 'superslice' ) );
	if ( ! $offer ) {
		echo '<p>' . esc_html__( "Quotes can't be priced yet. Check your prices are set and your materials are picked.", 'superslice' ) . '</p>';
		superslice_card_end();
		return;
	}
	$c = $offer['choices'];
	superslice_form( 'test_quote', array(), array( 'enctype' => 'multipart/form-data' ) );
	echo '<div class="superslice-fields">';
	$select( 'material', __( 'Material', 'superslice' ), array_combine( wp_list_pluck( $offer['materials'], 'label' ), wp_list_pluck( $offer['materials'], 'name' ) ) );
	$colours = array();
	foreach ( $offer['materials'] as $m ) {
		foreach ( $m['colours'] as $col ) {
			$colours[ $col['name'] ] = $col['name'];
		}
	}
	if ( $colours ) {
		$select( 'colour', __( 'Colour', 'superslice' ), $colours );
	}
	$printers = array_unique( wp_list_pluck( $offer['setups'], 'printer' ) );
	$nozzles  = array_unique( wp_list_pluck( $offer['setups'], 'nozzle' ) );
	if ( $c['printer'] && count( $printers ) > 1 ) {
		$select( 'printer', __( 'Printer', 'superslice' ), array_combine( $printers, $printers ) );
	}
	if ( $c['nozzle'] && count( $nozzles ) > 1 ) {
		$select( 'nozzle', __( 'Nozzle', 'superslice' ), array_combine( $nozzles, array_map( function ( $n ) {
			return $n . ' mm';
		}, $nozzles ) ), '0.4' );
	}
	$plates = array_unique( array_merge( array(), ...wp_list_pluck( $offer['setups'], 'plates' ) ) );
	if ( $c['plate'] && count( $plates ) > 1 ) {
		$select( 'plate', __( 'Build plate', 'superslice' ), array_combine( $plates, $plates ), $offer['setups'][0]['plate'] );
	}
	if ( $c['quality'] ) {
		$labels = array_unique( wp_list_pluck( array_merge( array(), ...wp_list_pluck( $offer['setups'], 'qualities' ) ), 'label' ) );
		$start  = '';
		foreach ( $offer['setups'][0]['qualities'] as $q ) {
			$start = $q['value'] === $offer['setups'][0]['quality'] ? $q['label'] : $start;
		}
		$select( 'quality', __( 'Quality', 'superslice' ), array_combine( $labels, $labels ), $start );
	}
	if ( $c['infill'] ) {
		$select( 'infill', __( 'Infill', 'superslice' ), array_combine( $offer['infills'], array_map( function ( $n ) {
			return $n . '%';
		}, $offer['infills'] ) ), $offer['infill'] );
	}
	if ( 'shopper' === $c['supports'] ) {
		echo '<label class="superslice-check"><input type="checkbox" name="supports" value="1"> ' . esc_html__( 'Add supports', 'superslice' ) . '</label>';
	}
	echo '<label class="superslice-file">' . esc_html__( '3D file', 'superslice' ) . ' <input type="file" name="file" accept=".stl,.3mf"><span class="description">' . esc_html__( 'Optional. Without one we price a sample box, 40 × 30 × 20 mm.', 'superslice' ) . '</span></label></div>';
	echo '<p class="superslice-actions"><button class="button">' . esc_html__( 'Get price', 'superslice' ) . '</button><span class="description">' . esc_html__( 'Test quotes count toward your monthly quotes.', 'superslice' ) . '</span></p></form>';

	$token = get_transient( 'superslice_test_' . get_current_user_id() );
	$quote = $token ? superslice_refresh_quote( $token ) : null;
	if ( $quote && 'pricing' === $quote['status'] ) {
		printf(
			'<div class="superslice-result" data-superslice-poll="%s" data-nonce="%s"><p><span class="spinner is-active"></span>%s</p></div>',
			esc_url( rest_url( 'superslice/v1/quote/' . $token ) ), esc_attr( wp_create_nonce( 'wp_rest' ) ), esc_html__( 'Working out the price…', 'superslice' )
		);
	} elseif ( $quote && 'priced' === $quote['status'] ) {
		$specs = wp_list_pluck( array_slice( superslice_quote_specs( $quote ), 0, 2 ), 1 );
		echo '<div class="superslice-result"><p><strong>' . wp_kses_post( superslice_money( $quote['total'] ) ) . '</strong></p>';
		/* translators: %s: grams */
		echo '<p>' . esc_html( implode( ' · ', array_merge( array( $quote['file'], implode( ', ', $specs ), superslice_duration( $quote['time'] ) ), array( sprintf( __( '%s g of material', 'superslice' ), number_format_i18n( $quote['grams'], 1 ) ) ) ) ) ) . '</p></div>';
	} elseif ( $quote ) {
		echo '<div class="superslice-result"><p>' . esc_html( 'file_failed' === $quote['error'] ? __( "The slicer couldn't print this file. Try another file.", 'superslice' ) : __( "This setup couldn't be priced. Check your printers, materials and prices.", 'superslice' ) ) . '</p>';
		if ( ! empty( $quote['reason'] ) ) {
			/* translators: %s: what Superslice said */
			echo '<p class="superslice-muted">' . esc_html( sprintf( __( 'Superslice said: %s', 'superslice' ), $quote['reason'] ) ) . '</p>';
		}
		echo '</div>';
	}
	superslice_card_end();
}

/* ---------- The shop's own slicer profiles ---------- */

function superslice_export_steps() {
	return array(
		'bambu-studio'   => __( 'In Bambu Studio, choose File, Export, Export Preset Bundle, then upload the file it saves.', 'superslice' ),
		'prusa-slicer'   => __( 'In PrusaSlicer, choose File, Export, Export Config, then upload the .ini file.', 'superslice' ),
		'creality-print' => __( 'In Creality Print, choose File, Export, Export Presets, then upload the file it saves.', 'superslice' ),
		'elegoo-slicer'  => __( 'In ElegooSlicer, choose File, Export, Export Preset Bundle, then upload the file it saves.', 'superslice' ),
		'orca-slicer'    => __( 'In OrcaSlicer, choose File, Export, Export Preset Bundle, then upload the file it saves.', 'superslice' ),
	);
}

function superslice_page_presets() {
	$setup   = superslice_setup();
	$presets = superslice_own_presets();
	superslice_page_start( __( 'Your own slicer settings', 'superslice' ), '<a class="page-title-action" href="' . esc_url( superslice_url( 'superslice-printers' ) ) . '">' . esc_html__( 'Printers & materials', 'superslice' ) . '</a>' );
	superslice_card( __( 'Upload a profile', 'superslice' ) );
	echo '<p>' . esc_html__( 'Tuned a printer, filament or print settings in your slicer? Upload the profile so quotes use your settings.', 'superslice' ) . '</p>';
	superslice_form( 'add_preset', array(), array( 'enctype' => 'multipart/form-data' ) );
	echo '<table class="form-table" role="presentation">';
	$steps = superslice_export_steps();
	echo '<tr><th scope="row"><label for="superslice-slicer">' . esc_html__( 'Which slicer is it from?', 'superslice' ) . '</label></th><td><select id="superslice-slicer" name="slicer">';
	foreach ( $setup['slicers'] as $sid ) {
		printf( '<option value="%s">%s</option>', esc_attr( $sid ), esc_html( superslice_slicer_label( $sid ) ) );
	}
	echo '</select>';
	foreach ( $setup['slicers'] as $sid ) {
		echo '<p class="description">' . esc_html( $steps[ $sid ] ) . '</p>';
	}
	echo '</td></tr><tr><th scope="row"><label for="superslice-profile">' . esc_html__( 'Profile file', 'superslice' ) . '</label></th><td><input id="superslice-profile" type="file" name="file" accept=".' . esc_attr( implode( ',.', SUPERSLICE_PRESET_FILES ) ) . '" required></td></tr></table>';
	echo '<p class="submit"><button class="button button-primary">' . esc_html__( 'Upload', 'superslice' ) . '</button></p></form>';
	superslice_card_end();

	if ( is_wp_error( $presets ) ) {
		superslice_notice( superslice_api_message( $presets ) );
		superslice_page_end( 'own-profiles' );
		return;
	}
	$kind   = array(
		'machine'  => array( __( 'Printer profile', 'superslice' ), __( 'Shows up as a printer you can pick.', 'superslice' ) ),
		'filament' => array( __( 'Filament profile', 'superslice' ), __( 'Shows up as a material you can offer.', 'superslice' ) ),
		'process'  => array( __( 'Print settings', 'superslice' ), __( 'Shows up as a quality you can pick, and shoppers too if you let them.', 'superslice' ) ),
	);
	$status = array(
		'ready'      => array( 'success', __( 'Ready', 'superslice' ) ),
		'validating' => array( 'info', __( 'Checking', 'superslice' ) ),
		'failed'     => array( 'critical', __( "Didn't work", 'superslice' ) ),
	);
	foreach ( array_keys( superslice_slicers() ) as $sid ) {
		$mine = wp_list_filter( $presets, array( 'slicer' => $sid ) );
		if ( ! $mine ) {
			continue;
		}
		superslice_card( superslice_slicer_label( $sid ) );
		foreach ( $mine as $p ) {
			$reason = '';
			foreach ( 'failed' === $p['status'] ? $p['releases'] : array() as $r ) {
				$reason = ! empty( $r['error']['message'] ) ? $r['error']['message'] : $reason;
			}
			// A kind or status a newer API adds reads as a plain profile that is being checked.
			$k = isset( $kind[ $p['kind'] ] ) ? $kind[ $p['kind'] ] : array( __( 'Profile', 'superslice' ), '' );
			$s = isset( $status[ $p['status'] ] ) ? $status[ $p['status'] ] : $status['validating'];
			echo '<div class="superslice-row superslice-row-place"><div><strong>' . esc_html( $p['name'] ) . '</strong><br><span class="superslice-muted">' . esc_html( trim( $k[0] . '. ' . $k[1] ) ) . '</span>';
			if ( 'failed' === $p['status'] ) {
				echo '<br><span class="superslice-error">' . esc_html( __( "The slicer couldn't load it.", 'superslice' ) . ( $reason ? ' ' . sprintf( /* translators: %s: the slicer's message */ __( 'It said: "%s".', 'superslice' ), $reason ) : '' ) . ' ' . __( 'Fix it in your slicer, export it again, delete this one and upload the new file.', 'superslice' ) ) . '</span>';
			}
			echo '</div><span>';
			superslice_badge( $s[0], $s[1] );
			echo '</span>';
			superslice_form( 'delete_preset', array( 'id' => $p['id'] ), array( 'data-superslice-confirm' => __( 'Delete this profile? Materials that use it are removed from your quote box, so shoppers can\'t pick them any more.', 'superslice' ) ) );
			/* translators: %s: profile name */
			echo '<button class="superslice-linkbtn" aria-label="' . esc_attr( sprintf( __( 'Delete %s', 'superslice' ), $p['name'] ) ) . '">' . esc_html__( 'Delete', 'superslice' ) . '</button></form></div>';
		}
		superslice_card_end();
	}
	superslice_page_end( 'own-profiles' );
}
