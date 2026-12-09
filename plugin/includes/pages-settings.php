<?php
// Printers & materials, Prices and Quote box.
defined( 'ABSPATH' ) || exit;

function superslice_page_printers() {
	$setup  = superslice_setup();
	$cat    = superslice_catalogue();
	$can    = superslice_possible_choices( $setup );
	$models = superslice_printer_models( $setup['printers'] );
	$print  = $setup['print_settings'];
	$step   = function ( $s, $text ) {
		return '<a href="' . esc_url( superslice_url( 'superslice-setup', array( 'step' => $s ) ) ) . '">' . esc_html( $text ) . '</a>';
	};
	superslice_page_start( 'Printers & materials' );
	superslice_form( 'printers' );

	superslice_card( 'Printers', $step( 'slicer', 'Change slicers' ) . ' &middot; ' . $step( 'printer', 'Change printers' ) );
	echo '<table class="widefat striped"><thead><tr><th>Printer</th><th>Slicer</th><th>Nozzle sizes</th></tr></thead><tbody>';
	foreach ( $setup['slicers'] as $sid ) {
		$mine = wp_list_filter( $models, array( 'slicer' => $sid ) );
		foreach ( $mine as $m ) {
			echo '<tr><td>' . esc_html( $m['label'] ) . '</td><td>' . esc_html( $cat['slicers'][ $sid ]['label'] ) . '</td><td>' . esc_html( implode( ', ', $m['nozzles'] ) . ' mm' ) . '</td></tr>';
		}
		if ( ! $mine ) {
			echo '<tr><td>' . wp_kses_post( $step( 'printer', 'Pick a printer' ) ) . '</td><td>' . esc_html( $cat['slicers'][ $sid ]['label'] ) . '</td><td></td></tr>';
		}
	}
	echo '</tbody></table>';
	superslice_card_end();

	superslice_card( 'Materials', $step( 'materials', 'Add or remove' ) );
	foreach ( superslice_material_labels( $setup ) as $i => $label ) {
		$info    = isset( $setup['material_info'][ $label ] ) ? $setup['material_info'][ $label ] : array();
		$name    = isset( $info['name'] ) ? $info['name'] : '';
		$colours = isset( $info['colours'] ) ? $info['colours'] : array();
		$have    = wp_list_pluck( $colours, 'name' );
		echo '<details class="superslice-row superslice-material"><summary><strong>' . esc_html( $name ? $name : $label ) . '</strong> ';
		foreach ( $colours as $c ) {
			echo '<span class="superslice-swatch" style="background:' . esc_attr( $c['hex'] ) . '" title="' . esc_attr( $c['name'] ) . '"></span> ';
		}
		echo '<span class="superslice-muted">' . esc_html( $colours ? '' : 'No colours' ) . '</span></summary><table class="form-table" role="presentation">';
		printf(
			'<tr><th scope="row"><label for="superslice-name-%1$d">Name shoppers see</label></th><td><input id="superslice-name-%1$d" type="text" class="regular-text" name="info[%1$d][name]" placeholder="%2$s" value="%3$s"><p class="description">%4$s</p></td></tr>',
			(int) $i, esc_attr( $label ), esc_attr( $name ), esc_html( 'Your slicer calls it ' . $label . '.' )
		);
		echo '<tr><th scope="row">Colours you stock</th><td class="superslice-colours">';
		foreach ( $cat['colours'] as $cname => $hex ) {
			printf(
				'<label><input type="checkbox" name="info[%d][colours][]" value="%s" %s><span class="superslice-swatch" style="background:%s"></span> %s</label>',
				(int) $i, esc_attr( $cname ), checked( in_array( $cname, $have, true ), true, false ), esc_attr( $hex ), esc_html( $cname )
			);
		}
		echo '</td></tr></table></details>';
	}
	superslice_card_end();

	// One row per setting: what every quote uses, and whether shoppers may pick it instead.
	superslice_card( 'Print settings' );
	$choose = function ( $k, $blocked_hint = '' ) use ( $setup ) {
		printf(
			'<label class="superslice-choose"><input type="checkbox" name="choice[%s]" value="1" %s %s> Shoppers choose</label>',
			esc_attr( $k ), checked( ! $blocked_hint && $setup['choices'][ $k ], true, false ), disabled( (bool) $blocked_hint, true, false )
		);
		if ( $blocked_hint ) {
			echo '<p class="description">' . esc_html( $blocked_hint ) . '</p>';
		}
	};
	echo '<table class="form-table" role="presentation">';
	echo '<tr><th scope="row">Printer</th><td>';
	$choose( 'printer', $can['printer'] ? '' : 'Add a second printer to offer this.' );
	echo '</td></tr><tr><th scope="row">Nozzle size</th><td>';
	$choose( 'nozzle', $can['nozzle'] ? '' : 'Tick a second nozzle size on a printer to offer this.' );
	echo '</td></tr>';
	$selects = array(
		array( 'quality', 'Quality', "Each printer's usual", $cat['qualities'], 'qualities', '', 'A printer without this quality uses its usual one.' ),
		array( 'infill', 'Infill', "The quality's usual", $cat['infills'], 'infills', '%', 'More infill: stronger, heavier, slower.' ),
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
	echo '<tr><th scope="row">Supports</th><td><fieldset class="superslice-inline">';
	foreach ( array( 'auto' => 'Automatic', 'shopper' => 'Shoppers choose', 'never' => 'Never' ) as $v => $l ) {
		printf( '<label><input type="radio" name="supports" value="%s" %s> %s</label>', esc_attr( $v ), checked( $setup['choices']['supports'], $v, false ), esc_html( $l ) );
	}
	echo '</fieldset><p class="description">Automatic adds supports only where the print overhangs.</p></td></tr>';
	echo '<tr><th scope="row"><label for="superslice-style">Support style</label></th><td><select id="superslice-style" name="support_style">';
	foreach ( array( 'preset' => "The quality's usual", 'tree' => 'Tree', 'normal' => 'Normal' ) as $v => $l ) {
		printf( '<option value="%s" %s>%s</option>', esc_attr( $v ), selected( $v, $print['support_style'], false ), esc_html( $l ) );
	}
	echo '</select><p class="description">Tree uses less material but prints slower.</p></td></tr>';
	echo '<tr><th scope="row">Build plate only</th><td><label><input type="checkbox" name="build_plate_only" value="1" ' . checked( $print['build_plate_only'], true, false ) . '> Supports stand only on the build plate</label><p class="description">Cleaner surfaces, but some overhangs may print poorly.</p></td></tr></table>';
	superslice_card_end();
	echo '<p class="submit"><button class="button button-primary">Save</button></p></form>';
	superslice_page_end( 'printers' );
}

// None ticked means every option is offered.
function superslice_pick_list( $name, array $options, array $picked, $suffix = '' ) {
	$n = count( $picked );
	echo '<details class="superslice-picks"><summary>' . esc_html( 'Shoppers pick from ' . ( $n ? $n . ' of ' . count( $options ) : 'all ' . count( $options ) ) ) . '</summary><div class="superslice-list">';
	foreach ( $options as $o ) {
		printf( '<label><input type="checkbox" name="%s[]" value="%s" %s> %s</label>', esc_attr( $name ), esc_attr( $o ), checked( in_array( $o, $picked, true ), true, false ), esc_html( $o . $suffix ) );
	}
	echo '</div><p class="description">Tick two or more to limit the list. None ticked offers all.</p></details>';
}

function superslice_page_prices() {
	$p   = superslice_pricing();
	$cur = superslice_currency();
	$sym = get_woocommerce_currency_symbol( $cur );
	superslice_page_start( 'Prices' );
	superslice_form( 'prices', array(), array( 'data-superslice-sample' => '', 'data-currency' => $cur ) );
	// Enter in a field must save, so a hidden Save comes before the add and remove buttons.
	echo '<button type="submit" name="op" value="" class="screen-reader-text" tabindex="-1">Save</button>';

	superslice_card( 'Charges' );
	echo '<div class="superslice-charges"><div class="superslice-charge superslice-charge-head"><span>Name</span><span>Charged</span><span>Amount</span><span></span></div>';
	foreach ( $p['lines'] as $i => $l ) {
		echo '<div class="superslice-charge" data-line>';
		printf( '<input type="text" name="lines[%d][name]" value="%s" aria-label="Name">', (int) $i, esc_attr( $l['name'] ) );
		printf( '<select name="lines[%d][basis]" aria-label="Charged">', (int) $i );
		foreach ( SUPERSLICE_BASIS as $b => $label ) {
			printf( '<option value="%s" %s>%s</option>', esc_attr( $b ), selected( $b, $l['basis'], false ), esc_html( $label ) );
		}
		printf( '</select><input type="text" inputmode="decimal" name="lines[%d][amount]" value="%s" aria-label="%s">', (int) $i, esc_attr( $l['amount'] ), esc_attr( 'percent' === $l['basis'] ? 'Percent' : 'Amount' ) );
		printf( '<button class="button-link-delete" name="op" value="remove:%d" formnovalidate aria-label="%s"><span class="dashicons dashicons-trash"></span></button></div>', (int) $i, esc_attr( 'Remove ' . $l['name'] ) );
	}
	echo '</div><p class="superslice-actions">';
	$names = wp_list_pluck( $p['lines'], 'name' );
	foreach ( superslice_extras() as $key => $x ) {
		if ( ! in_array( $x['name'], $names, true ) ) {
			printf( '<button class="button" name="op" value="add:%s" formnovalidate>+ %s</button>', esc_attr( $key ), esc_html( $x['label'] ) );
		}
	}
	echo '<button class="button" name="op" value="add:other" formnovalidate>+ Other charge</button></p>';
	echo '<table class="form-table" role="presentation">';
	printf( '<tr><th scope="row"><label for="superslice-minimum">Smallest order</label></th><td>%s <input id="superslice-minimum" type="text" inputmode="decimal" class="small-text" name="minimum" value="%s" data-minimum><p class="description">No quote costs less than this.</p></td></tr>', esc_html( $sym ), esc_attr( $p['minimum'] ) );
	echo '<tr><th scope="row">Example</th><td><label><input type="number" min="0" step="1" class="small-text" value="50" data-sample="grams"> g</label> &nbsp; <label><input type="number" min="0" step="0.5" class="small-text" value="3" data-sample="hours"> hours</label> &nbsp; costs the shopper <strong data-superslice-out></strong></td></tr></table>';
	superslice_card_end();
	echo '<p class="submit"><button class="button button-primary" name="op" value="">Save</button></p></form>';
	superslice_page_end( 'prices' );
}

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
	superslice_page_start( 'Quote box' );

	superslice_card( 'Where shoppers see it' );
	$row = function ( $title, $text, $badge, $action ) {
		echo '<div class="superslice-row superslice-row-place"><div><strong>' . esc_html( $title ) . '</strong><br><span class="superslice-muted">' . wp_kses_post( $text ) . '</span></div><span>';
		superslice_badge( $badge[0], $badge[1] );
		echo '</span><div class="superslice-actions">' . $action . '</div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts below
	};
	if ( $live ) {
		$row( 'Quote page', $links( array( $setup['quote_page_id'] ) ) . ' &middot; add it to your menu', array( 'success', 'Live' ), '<a class="button" href="' . esc_url( get_edit_post_link( $setup['quote_page_id'], 'raw' ) ) . '">Edit page</a>' );
	} else {
		ob_start();
		superslice_form( 'create_page' );
		echo '<button class="button button-primary">Create quote page</button></form>';
		$row( 'Quote page', esc_html( 'A page of its own with the quote box.' ), array( 'warning', 'Not added' ), ob_get_clean() );
	}
	$row(
		'Product pages',
		$products ? $links( $products ) : esc_html( 'On a product, tick "Quote with Superslice" under General.' ),
		$products ? array( 'success', count( $products ) . ( 1 === count( $products ) ? ' product' : ' products' ) ) : array( 'info', 'None' ),
		'<a class="button" href="' . esc_url( admin_url( 'edit.php?post_type=product' ) ) . '">Products</a>'
	);
	$row(
		'Block',
		$pages ? $links( $pages ) : esc_html( 'Add "Superslice quote box" in the block editor.' ),
		$pages ? array( 'success', count( $pages ) . ( 1 === count( $pages ) ? ' page' : ' pages' ) ) : array( 'info', 'None' ),
		'<a class="button" href="' . esc_url( admin_url( 'post-new.php?post_type=page' ) ) . '">New page</a>'
	);
	superslice_card_end();

	superslice_form( 'quote_box' );
	superslice_card( 'Settings' );
	echo '<table class="form-table" role="presentation"><tr><th scope="row"><label for="superslice-files">3MF files</label></th><td><select id="superslice-files" name="file_settings">';
	foreach ( array( 'shop' => 'Use my settings', 'file' => 'Use the settings saved in the file' ) as $v => $l ) {
		printf( '<option value="%s" %s>%s</option>', esc_attr( $v ), selected( $v, $setup['file_settings'], false ), esc_html( $l ) );
	}
	echo '</select><p class="description">A 3MF can carry quality, infill and supports. Printer and material always come from the quote box.</p></td></tr>';
	printf( '<tr><th scope="row"><label for="superslice-hourly">Quotes per hour</label></th><td><input id="superslice-hourly" type="number" min="1" max="1000" class="small-text" name="quotes_per_hour" value="%d"><p class="description">The most your shop gives in an hour, so a few visitors can\'t use up your month. Each visitor also gets 10 an hour.</p></td></tr></table>', (int) $setup['quotes_per_hour'] );
	superslice_card_end();
	echo '<p class="submit"><button class="button button-primary">Save</button></p></form>';

	superslice_test_quote( $setup );
	superslice_page_end( 'quote-box' );
}

function superslice_test_quote( array $setup ) {
	$cat     = superslice_catalogue();
	$choices = $setup['choices'];
	$print   = $setup['print_settings'];
	$models  = superslice_printer_models( $setup['printers'] );
	$offer   = superslice_offer();
	$select  = function ( $name, $label, array $options, $value = '' ) {
		echo '<label>' . esc_html( $label ) . '<select name="' . esc_attr( $name ) . '">';
		foreach ( $options as $v => $l ) {
			echo '<option value="' . esc_attr( $v ) . '"' . selected( (string) $v, (string) $value, false ) . '>' . esc_html( $l ) . '</option>';
		}
		echo '</select></label>';
	};
	echo '<div id="superslice-test"></div>';
	superslice_card( 'Test quote' );
	superslice_form( 'test_quote', array(), array( 'enctype' => 'multipart/form-data' ) );
	echo '<div class="superslice-fields">';

	$labels = superslice_material_labels( $setup );
	$mats   = array();
	foreach ( $labels as $l ) {
		$n          = ! empty( $setup['material_info'][ $l ]['name'] ) ? $setup['material_info'][ $l ]['name'] : $l;
		$mats[ $n ] = $n;
	}
	$select( 'material', 'Material', $mats );
	$colours = array();
	foreach ( $setup['material_info'] as $info ) {
		foreach ( (array) ( isset( $info['colours'] ) ? $info['colours'] : array() ) as $c ) {
			$colours[ $c['name'] ] = $c['name'];
		}
	}
	if ( $colours ) {
		$select( 'colour', 'Colour', $colours );
	}
	if ( $choices['printer'] && count( $models ) > 1 ) {
		$select( 'printer', 'Printer', array_combine( wp_list_pluck( $models, 'label' ), wp_list_pluck( $models, 'label' ) ) );
	}
	$sizes = array_unique( array_merge( array(), ...wp_list_pluck( $models, 'nozzles' ) ) );
	if ( $choices['nozzle'] && count( $sizes ) > 1 ) {
		$select( 'nozzle', 'Nozzle', array_combine( $sizes, array_map( function ( $n ) {
			return $n . ' mm';
		}, $sizes ) ), '0.4' );
	}
	if ( $choices['quality'] ) {
		$q = $print['qualities'] ? $print['qualities'] : $cat['qualities'];
		$select( 'quality', 'Quality', array_combine( $q, $q ), $offer ? $offer['quality'] : '' );
	}
	if ( $choices['infill'] ) {
		$i = $print['infills'] ? $print['infills'] : $cat['infills'];
		$select( 'infill', 'Infill', array_combine( $i, array_map( function ( $n ) {
			return $n . '%';
		}, $i ) ), $offer ? $offer['infill'] : '' );
	}
	if ( 'shopper' === $choices['supports'] ) {
		echo '<label class="superslice-check"><input type="checkbox" name="supports" value="1"> Add supports</label>';
	}
	echo '<label class="superslice-file">3D file <input type="file" accept=".stl,.3mf"><span class="description">Optional. Without one we price a sample phone stand.</span></label></div>';
	echo '<p class="superslice-actions"><button class="button">Get price</button><span class="description">Test quotes count toward your monthly quotes.</span></p></form>';

	$key    = 'superslice_result_' . get_current_user_id();
	$result = get_transient( $key );
	delete_transient( $key );
	if ( $result ) {
		echo '<div class="superslice-result"><p><strong>' . wp_kses_post( superslice_money( $result['price'] ) ) . '</strong></p>';
		echo '<p>' . esc_html( trim( $result['material'] . ( $result['colour'] ? ', ' . $result['colour'] : '' ) ) . ' · ' . superslice_duration( $result['time'] ) . ' · ' . $result['grams'] . ' g of material' ) . '</p></div>';
	}
	superslice_card_end();
}
