<?php
// Printers & materials, Prices and Quote box.
defined( 'ABSPATH' ) || exit;

function superslice_page_printers() {
	$setup  = superslice_setup();
	$cat    = superslice_catalogue();
	$can    = superslice_possible_choices( $setup );
	$models = superslice_printer_models( $setup['printers'] );
	$print  = $setup['print_settings'];
	$change = '<a href="' . esc_url( superslice_url( 'superslice-setup', array( 'step' => 'slicer' ) ) ) . '">Change slicers</a><a href="' . esc_url( superslice_url( 'superslice-setup', array( 'step' => 'printer' ) ) ) . '">Change printers</a>';
	superslice_page_start( 'Printers & materials' );

	superslice_card( 'Slicers and printers', 'Quotes are sliced in these programs, on these printers.', $change );
	foreach ( $setup['slicers'] as $sid ) {
		$mine = wp_list_filter( $models, array( 'slicer' => $sid ) );
		echo '<h3>' . esc_html( $cat['slicers'][ $sid ]['label'] . ' (' . count( $mine ) . ')' ) . '</h3>';
		if ( ! $mine ) {
			superslice_badge( 'warning', 'No printers' );
			echo ' <a href="' . esc_url( superslice_url( 'superslice-setup', array( 'step' => 'printer' ) ) ) . '">Pick a printer</a>';
			continue;
		}
		echo '<table class="widefat striped"><thead><tr><th>Printer</th><th>Nozzle sizes</th></tr></thead><tbody>';
		foreach ( $mine as $m ) {
			echo '<tr><td>' . esc_html( $m['label'] ) . '</td><td>' . esc_html( implode( ', ', $m['nozzles'] ) . ' mm' ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}
	superslice_card_end();

	superslice_form( 'printers' );
	superslice_card( 'Materials shoppers can pick (' . count( superslice_material_labels( $setup ) ) . ')', 'Rename a material to what shoppers know it as, and add the colours you stock.', '<a href="' . esc_url( superslice_url( 'superslice-setup', array( 'step' => 'materials' ) ) ) . '">Add or remove</a>' );
	foreach ( superslice_material_labels( $setup ) as $i => $label ) {
		$info    = isset( $setup['material_info'][ $label ] ) ? $setup['material_info'][ $label ] : array();
		$name    = isset( $info['name'] ) ? $info['name'] : '';
		$colours = isset( $info['colours'] ) ? $info['colours'] : array();
		$have    = wp_list_pluck( $colours, 'name' );
		echo '<details class="superslice-row" style="display:block"><summary><strong>' . esc_html( $name && $name !== $label ? $name . ' (' . $label . ')' : $label ) . '</strong> ';
		foreach ( $colours as $c ) {
			echo '<span class="superslice-swatch" style="background:' . esc_attr( $c['hex'] ) . '" title="' . esc_attr( $c['name'] ) . '"></span> ';
		}
		echo ! $colours ? '<span class="superslice-muted">Colours not asked</span>' : '';
		echo '</summary><p><label>Name shoppers see<br><input type="text" class="regular-text" name="info[' . (int) $i . '][name]" placeholder="' . esc_attr( $label ) . '" value="' . esc_attr( $name ) . '"></label><br><span class="description">Your slicer calls it ' . esc_html( $label ) . '.</span></p>';
		echo '<p>Colours you stock</p><div class="superslice-colours">';
		foreach ( $cat['colours'] as $cname => $hex ) {
			printf(
				'<label><input type="checkbox" name="info[%d][colours][]" value="%s" %s><span class="superslice-swatch" style="background:%s"></span> %s</label>',
				(int) $i, esc_attr( $cname ), checked( in_array( $cname, $have, true ), true, false ), esc_attr( $hex ), esc_html( $cname )
			);
		}
		echo '</div></details>';
	}
	superslice_card_end();

	superslice_card( 'How you print', 'Every quote is sliced this way, unless you let shoppers choose below.' );
	echo '<table class="form-table" role="presentation">';
	$selects = array(
		array( 'quality', 'Quality', "Each printer's usual", $cat['qualities'], 'A printer without this quality uses its usual one.' ),
		array( 'infill', 'Infill', "The quality's usual", $cat['infills'], 'How solid the inside is. More infill: stronger, heavier, slower.' ),
	);
	foreach ( $selects as $s ) {
		echo '<tr><th scope="row"><label for="superslice-' . esc_attr( $s[0] ) . '">' . esc_html( $s[1] ) . '</label></th><td><select id="superslice-' . esc_attr( $s[0] ) . '" name="' . esc_attr( $s[0] ) . '"><option value="">' . esc_html( $s[2] ) . '</option>';
		foreach ( $s[3] as $v ) {
			printf( '<option value="%s" %s>%s</option>', esc_attr( $v ), selected( $v, $print[ $s[0] ], false ), esc_html( 'infill' === $s[0] ? $v . '%' : $v ) );
		}
		echo '</select><p class="description">' . esc_html( $s[4] ) . '</p></td></tr>';
	}
	echo '<tr><th scope="row"><label for="superslice-style">Support style</label></th><td><select id="superslice-style" name="support_style">';
	foreach ( array( 'preset' => "The quality's usual", 'tree' => 'Tree', 'normal' => 'Normal' ) as $v => $l ) {
		printf( '<option value="%s" %s>%s</option>', esc_attr( $v ), selected( $v, $print['support_style'], false ), esc_html( $l ) );
	}
	echo '</select><p class="description">Tree supports use less material but print slower. Normal supports print faster but use more.</p></td></tr>';
	echo '<tr><th scope="row">Supports</th><td><label><input type="checkbox" name="build_plate_only" value="1" ' . checked( $print['build_plate_only'], true, false ) . '> Supports only from the build plate</label><p class="description">No supports standing on the print itself. Cleaner surfaces, but some overhangs may print poorly.</p></td></tr></table>';
	superslice_card_end();

	superslice_card( 'What shoppers can choose', 'Shoppers always pick a material, and a colour if you add colours above. Switch on more for shoppers who know 3D printing.' );
	$choices = array(
		'printer' => array( 'Printer', 'Shoppers pick which of your printers prints their file.', ! $can['printer'] ? 'Add a second printer to offer this.' : '' ),
		'nozzle'  => array( 'Nozzle size', 'Smaller nozzles print finer detail but take longer.', ! $can['nozzle'] ? 'Tick a second nozzle size under your printers to offer this.' : '' ),
		'quality' => array( 'Quality (layer height)', "From your slicer's settings, like 0.12mm Fine or 0.20mm Standard. Off: the quality set under How you print.", '' ),
		'infill'  => array( 'Infill', 'How solid the inside is, from 10% to 100%. Off: the infill set under How you print.', '' ),
	);
	foreach ( $choices as $k => $c ) {
		$blocked = (bool) $c[2];
		printf(
			'<p><label><input type="checkbox" name="choice[%s]" value="1" %s %s> <strong>%s</strong></label><br><span class="description">%s</span></p>',
			esc_attr( $k ), checked( ! $blocked && $setup['choices'][ $k ], true, false ), disabled( $blocked, true, false ), esc_html( $c[0] ), esc_html( trim( $c[1] . ' ' . $c[2] ) )
		);
	}
	superslice_pick_list( 'qualities', 'Qualities shoppers can pick', $cat['qualities'], $print['qualities'] );
	superslice_pick_list( 'infills', 'Infill shoppers can pick', $cat['infills'], $print['infills'], '%' );
	$sup = array(
		'auto'    => array( 'Automatic (recommended)', "Every quote is sliced with supports on, so they're added only where the print overhangs. Shoppers see whether their print needed them." ),
		'shopper' => array( 'Shopper decides', 'Shoppers tick whether they want supports. Good for shoppers who know 3D printing.' ),
		'never'   => array( 'Never', 'Quotes never include supports.' ),
	);
	echo '<p><strong>Supports</strong></p>';
	foreach ( $sup as $v => $s ) {
		printf( '<p><label><input type="radio" name="supports" value="%s" %s> %s</label><br><span class="description">%s</span></p>', esc_attr( $v ), checked( $setup['choices']['supports'], $v, false ), esc_html( $s[0] ), esc_html( $s[1] ) );
	}
	superslice_card_end();
	echo '<p class="submit"><button class="button button-primary">Save</button></p></form>';
	superslice_page_end( 'printers' );
}

// None ticked means every option is offered.
function superslice_pick_list( $name, $label, array $options, array $picked, $suffix = '' ) {
	$n = count( $picked );
	echo '<details><summary>' . esc_html( $label . ' (' . ( $n ? $n . ' of ' . count( $options ) : 'all ' . count( $options ) ) . ')' ) . '</summary><div class="superslice-list">';
	foreach ( $options as $o ) {
		printf( '<label><input type="checkbox" name="%s[]" value="%s" %s> %s</label>', esc_attr( $name ), esc_attr( $o ), checked( in_array( $o, $picked, true ), true, false ), esc_html( $o . $suffix ) );
	}
	echo '</div><p class="description">Tick two or more to limit the list. Tick none to offer all of them.</p></details><p></p>';
}

function superslice_page_prices() {
	$p   = superslice_pricing();
	$cur = superslice_currency();
	superslice_page_start( 'Prices' );
	superslice_form( 'prices', array(), array( 'data-superslice-sample' => '', 'data-currency' => $cur ) );
	// Enter in a field must save, so a hidden Save comes before the add and remove buttons.
	echo '<button type="submit" name="op" value="" class="screen-reader-text" tabindex="-1">Save</button>';

	superslice_card( 'Try a print', 'See what a shopper would pay. Change the numbers to try other sizes.' );
	echo '<p><label>Material used <input type="number" min="0" step="1" class="small-text" value="50" data-sample="grams"> g</label> &nbsp; <label>Print time <input type="number" min="0" step="0.5" class="small-text" value="3" data-sample="hours"> hours</label></p>';
	echo '<p>Shopper pays <strong class="superslice-result" style="padding:2px 8px" data-superslice-out></strong></p>';
	superslice_card_end();

	superslice_card( 'Your charges', 'Every quote adds these up. Edit an amount, rename a charge, or add one.' );
	foreach ( $p['lines'] as $i => $l ) {
		echo '<div class="superslice-row" style="grid-template-columns:2fr 2fr 1fr auto" data-line>';
		printf( '<label>Name<br><input type="text" class="widefat" name="lines[%d][name]" value="%s"></label>', (int) $i, esc_attr( $l['name'] ) );
		printf( '<label>Charged<br><select class="widefat" name="lines[%d][basis]">', (int) $i );
		foreach ( SUPERSLICE_BASIS as $b => $info ) {
			printf( '<option value="%s" %s>%s</option>', esc_attr( $b ), selected( $b, $l['basis'], false ), esc_html( $info['label'] ) );
		}
		printf( '</select></label><label>%s<br><input type="text" inputmode="decimal" class="widefat" name="lines[%d][amount]" value="%s"></label>', esc_html( 'percent' === $l['basis'] ? 'Percent' : 'Amount' ), (int) $i, esc_attr( $l['amount'] ) );
		printf( '<button class="button-link-delete" name="op" value="remove:%d" formnovalidate aria-label="%s"><span class="dashicons dashicons-trash"></span></button></div>', (int) $i, esc_attr( 'Remove ' . $l['name'] ) );
		echo '<p class="description" style="margin-top:-6px">' . esc_html( SUPERSLICE_BASIS[ $l['basis'] ]['help'] ) . '</p>';
	}
	echo '<p class="superslice-actions">';
	$names = wp_list_pluck( $p['lines'], 'name' );
	foreach ( superslice_extras() as $key => $x ) {
		if ( ! in_array( $x['name'], $names, true ) ) {
			printf( '<button class="button" name="op" value="add:%s" formnovalidate>+ %s</button> ', esc_attr( $key ), esc_html( $x['label'] ) );
		}
	}
	echo '<button class="button-link" name="op" value="add:other" formnovalidate>+ Other charge</button></p>';
	superslice_card_end();

	superslice_card( 'Smallest order', 'No quote costs less than this, so tiny prints are still worth printing.' );
	printf( '<p>%s <input type="text" inputmode="decimal" class="small-text" name="minimum" value="%s" data-minimum aria-label="Smallest order"></p>', esc_html( get_woocommerce_currency_symbol( $cur ) ), esc_attr( $p['minimum'] ) );
	superslice_card_end();
	echo '<p class="submit"><button class="button button-primary" name="op" value="">Save</button></p></form>';
	superslice_page_end( 'prices' );
}

function superslice_page_quote_box() {
	$setup = superslice_setup();
	$live  = superslice_quote_page_live( $setup );
	superslice_page_start( 'Quote box' );

	superslice_card( 'The quote page', 'A page of its own with the quote box on it. Add it to your menu.' );
	superslice_badge( $live ? 'success' : 'warning', $live ? 'Live' : 'Not added yet' );
	if ( $live ) {
		echo '<p>Shoppers can see your quote box on the page "' . esc_html( get_the_title( $setup['quote_page_id'] ) ) . '". To move it or change its heading, edit the page.</p><p>';
		echo '<a class="button button-primary" href="' . esc_url( get_permalink( $setup['quote_page_id'] ) ) . '" target="_blank" rel="noopener">View the page</a> ';
		echo '<a class="button" href="' . esc_url( get_edit_post_link( $setup['quote_page_id'], 'raw' ) ) . '" target="_blank" rel="noopener">Edit the page</a></p>';
	} else {
		superslice_form( 'create_page' );
		echo '<p>We make a page called "Get a 3D print quote" with the quote box on it.</p><p><button class="button button-primary">Create my quote page</button></p></form>';
	}
	superslice_card_end();

	$products = superslice_quote_products();
	superslice_card( 'Product pages', 'Shoppers upload a file on the product page instead of seeing a fixed price.' );
	superslice_badge( $products ? 'success' : 'info', $products ? count( $products ) . ( 1 === count( $products ) ? ' product' : ' products' ) : 'None yet' );
	if ( $products ) {
		echo '<ul>';
		foreach ( $products as $pid ) {
			printf( '<li>%s <a href="%s">Edit</a> &middot; <a href="%s" target="_blank" rel="noopener">View</a></li>', esc_html( get_the_title( $pid ) ), esc_url( get_edit_post_link( $pid, 'raw' ) ), esc_url( get_permalink( $pid ) ) );
		}
		echo '</ul>';
	}
	echo '<p class="description">To add it to a product, open the product, tick "Quote with Superslice" under General, and update.</p>';
	superslice_card_end();

	$pages = superslice_block_pages( $setup );
	superslice_card( 'Quote box block', 'Put the quote box anywhere in the block editor.' );
	echo '<p>In the block inserter, add the block called "Superslice quote box".</p>';
	if ( $pages ) {
		echo '<p class="description">Used on: ';
		echo wp_kses_post( implode( ', ', array_map( function ( $pid ) {
			return '<a href="' . esc_url( get_permalink( $pid ) ) . '">' . esc_html( get_the_title( $pid ) ) . '</a>';
		}, $pages ) ) ) . '</p>';
	}
	superslice_card_end();

	superslice_form( 'quote_box', array( 'part' => 'files' ) );
	superslice_card( 'Files with print settings', "A 3MF file can carry the shopper's own quality, infill and supports. Printer and material always come from your quote box." );
	echo '<p><label>When a shopper uploads a 3MF<br><select name="file_settings">';
	foreach ( array( 'shop' => 'Use my settings', 'file' => 'Use the settings saved in the file' ) as $v => $l ) {
		printf( '<option value="%s" %s>%s</option>', esc_attr( $v ), selected( $v, $setup['file_settings'], false ), esc_html( $l ) );
	}
	echo '</select></label> <button class="button">Save</button></p>';
	superslice_card_end();
	echo '</form>';

	superslice_form( 'quote_box', array( 'part' => 'hourly' ) );
	superslice_card( 'Quote limit', 'Stops a few visitors from using up your monthly quotes. Each visitor can also price up to 10 files an hour.' );
	printf( '<p><label>Most quotes your shop gives in an hour<br><input type="number" min="1" max="1000" class="small-text" name="quotes_per_hour" value="%d"></label> <button class="button">Save</button></p>', (int) $setup['quotes_per_hour'] );
	superslice_card_end();
	echo '</form>';

	superslice_test_quote( $setup );
	superslice_page_end( 'quote-box' );
}

function superslice_test_quote( array $setup ) {
	$cat     = superslice_catalogue();
	$choices = $setup['choices'];
	$print   = $setup['print_settings'];
	$models  = superslice_printer_models( $setup['printers'] );
	$select  = function ( $name, $label, array $options ) {
		echo '<p><label>' . esc_html( $label ) . '<br><select name="' . esc_attr( $name ) . '">';
		foreach ( $options as $v => $l ) {
			echo '<option value="' . esc_attr( $v ) . '">' . esc_html( $l ) . '</option>';
		}
		echo '</select></label></p>';
	};
	superslice_card( 'Try a test quote', 'The same choices your shoppers get. Test quotes count toward your monthly quotes.' );
	echo '<div id="superslice-test"></div>';
	superslice_form( 'test_quote', array(), array( 'enctype' => 'multipart/form-data' ) );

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
		}, $sizes ) ) );
	}
	if ( $choices['quality'] ) {
		$q = $print['qualities'] ? $print['qualities'] : $cat['qualities'];
		$select( 'quality', 'Quality', array_combine( $q, $q ) );
	}
	if ( $choices['infill'] ) {
		$i = $print['infills'] ? $print['infills'] : $cat['infills'];
		$select( 'infill', 'Infill', array_combine( $i, array_map( function ( $n ) {
			return $n . '%';
		}, $i ) ) );
	}
	if ( 'shopper' === $choices['supports'] ) {
		echo '<p><label><input type="checkbox" name="supports" value="1"> Add supports</label></p>';
	}
	echo '<p><label>Your 3D file (optional)<br><input type="file" accept=".stl,.3mf"></label><br><span class="description">No file? We\'ll use a sample phone stand.</span></p>';
	echo '<p><button class="button button-primary">Get price</button></p></form>';

	$key    = 'superslice_result_' . get_current_user_id();
	$result = get_transient( $key );
	delete_transient( $key );
	if ( $result ) {
		echo '<div class="superslice-result"><p><strong>' . wp_kses_post( superslice_money( $result['price'] ) ) . '</strong></p>';
		echo '<p>' . esc_html( trim( $result['material'] . ( $result['colour'] ? ', ' . $result['colour'] : '' ) ) . ' · ' . superslice_duration( $result['time'] ) . ' · ' . $result['grams'] . ' g of material' ) . '</p></div>';
	}
	superslice_card_end();
}
