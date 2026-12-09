<?php
// Stand-ins for what the Superslice API will return. Phase 1 only: nothing here is fetched.
defined( 'ABSPATH' ) || exit;

function superslice_catalogue() {
	$nozzles = array( '0.2', '0.4', '0.6' );
	$list    = function ( array $names, array $sizes = null ) use ( $nozzles ) {
		return array_map( function ( $n ) use ( $sizes, $nozzles ) {
			return array( 'label' => $n, 'nozzles' => $sizes ? $sizes : $nozzles );
		}, $names );
	};
	return array(
		'slicers'   => array(
			'bambu-studio'   => array(
				'label'    => 'Bambu Studio',
				'hint'     => 'For Bambu Lab printers',
				'printers' => $list( array( 'Bambu Lab A1', 'Bambu Lab A1 mini', 'Bambu Lab P1P', 'Bambu Lab P1S', 'Bambu Lab X1 Carbon', 'Bambu Lab H2D' ) ),
			),
			'prusa-slicer'   => array(
				'label'    => 'PrusaSlicer',
				'hint'     => 'For Prusa and many other printers',
				'printers' => $list( array( 'Prusa MK4S', 'Prusa MK3S+', 'Prusa MINI+', 'Prusa XL', 'Prusa Core One' ), array( '0.25', '0.4', '0.6' ) ),
			),
			'creality-print' => array(
				'label'    => 'Creality Print',
				'hint'     => 'For Creality printers',
				'printers' => $list( array( 'Creality Ender-3 V3 KE', 'Creality K1', 'Creality K1 Max', 'Creality K2 Plus', 'Creality Hi' ), array( '0.4', '0.6' ) ),
			),
			'elegoo-slicer'  => array(
				'label'    => 'ElegooSlicer',
				'hint'     => 'For Elegoo printers',
				'printers' => $list( array( 'Elegoo Centauri Carbon', 'Elegoo Neptune 4 Pro', 'Elegoo Neptune 4 Max' ), array( '0.4', '0.6' ) ),
			),
		),
		'materials' => array( 'Generic PLA', 'Generic PETG', 'Generic ABS', 'Generic TPU' ),
		'starters'  => array( 'Generic PLA', 'Generic PETG' ),
		'qualities' => array( '0.08mm Extra Fine', '0.12mm Fine', '0.16mm Optimal', '0.20mm Standard', '0.24mm Draft', '0.28mm Extra Draft' ),
		'infills'   => array( '10', '15', '20', '30', '50', '100' ),
		'colours'   => array(
			'Black'  => '#1a1a1a', 'White' => '#f7f7f7', 'Grey' => '#8a8a8a', 'Silver' => '#c0c4c8',
			'Red'    => '#d0312d', 'Orange' => '#f28c28', 'Yellow' => '#f5d132', 'Green' => '#3a9d4a',
			'Blue'   => '#2a5db0', 'Purple' => '#7b4bb7', 'Pink' => '#f4a7b9', 'Brown' => '#7a5230',
		),
	);
}

// Same starting prices as the Shopify app. Other currencies start empty.
function superslice_price_defaults( $currency ) {
	$d = array(
		'USD' => array( '0.10', '1.50', '5.00' ),
		'EUR' => array( '0.10', '1.50', '5.00' ),
		'GBP' => array( '0.08', '1.20', '4.00' ),
		'AUD' => array( '0.15', '2.20', '8.00' ),
		'CAD' => array( '0.14', '2.00', '7.00' ),
		'IDR' => array( '1000', '15000', '50000' ),
	);
	$row = isset( $d[ $currency ] ) ? $d[ $currency ] : array( '', '', '' );
	return array( 'gram' => $row[0], 'hour' => $row[1], 'minimum' => $row[2] );
}

function superslice_plans() {
	return array( 'free' => 'Free', 'starter' => 'Starter', 'pro' => 'Pro' );
}

function superslice_mock_usage() {
	return array( 'plan' => 'free', 'used' => 37, 'limit' => 50, 'period_end' => strtotime( 'first day of next month 00:00' ) );
}

function superslice_mock_daily() {
	return array( 0, 1, 2, 0, 1, 3, 2, 1, 0, 1, 2, 4, 2, 1, 0, 0, 1, 3, 2, 2, 1, 0, 2, 3, 1, 1, 2, 0, 1, 2 );
}

// Prices are in the shop's own currency: the base figures are USD-like and scaled by the currency's smallest-order default.
function superslice_mock_quotes() {
	$scale = ( (float) superslice_price_defaults( superslice_currency() )['minimum'] ) / 5;
	$scale = $scale ? $scale : 1;
	$rows  = array(
		array( 'phone-stand.stl', 'Generic PLA', 'Black', 3 * 3600 + 540, 7.5, 'priced', 'shopper', 2 * 3600 ),
		array( 'gearbox-housing.3mf', 'Generic PETG', 'Blue', 9 * 3600 + 1200, 21.8, 'priced', 'shopper', 7 * 3600 ),
		array( 'cable-clip.stl', 'Generic PLA', 'White', 1200, 5, 'priced', 'test', 26 * 3600 ),
		array( 'drone-frame.stl', 'Generic ABS', 'Grey', 14 * 3600, 34.2, 'priced', 'shopper', 30 * 3600 ),
		array( 'broken-mesh.stl', 'Generic PLA', '', 0, 0, 'failed', 'shopper', 50 * 3600 ),
		array( 'planter-pot.3mf', 'Generic PETG', 'Green', 5 * 3600 + 900, 12.4, 'priced', 'shopper', 3 * 86400 ),
		array( 'phone-case.stl', 'Generic TPU', 'Red', 4 * 3600, 11.1, 'priced', 'shopper', 4 * 86400 ),
		array( 'bracket-set.stl', 'Generic PLA', 'Orange', 2 * 3600 + 1800, 6.9, 'priced', 'shopper', 5 * 86400 ),
		array( 'desk-organizer.3mf', 'Generic PLA', 'White', 11 * 3600, 26.7, 'priced', 'shopper', 6 * 86400 ),
		array( 'chess-knight.stl', 'Generic PLA', 'Black', 2 * 3600, 5.6, 'priced', 'shopper', 8 * 86400 ),
		array( 'hinge.stl', 'Generic PETG', 'Grey', 3600 + 600, 5, 'priced', 'shopper', 9 * 86400 ),
		array( 'lamp-shade.3mf', 'Generic PLA', 'Pink', 7 * 3600, 16.3, 'priced', 'shopper', 12 * 86400 ),
		array( 'oversized-part.stl', 'Generic PLA', '', 0, 0, 'failed', 'shopper', 14 * 86400 ),
		array( 'figurine.stl', 'Generic PLA', 'Purple', 6 * 3600 + 1500, 14.9, 'priced', 'shopper', 16 * 86400 ),
	);
	$now = time();
	return array_map( function ( $r, $i ) use ( $scale, $now ) {
		return array(
			'id' => $i + 1, 'file' => $r[0], 'material' => $r[1], 'colour' => $r[2], 'print_s' => $r[3],
			'price' => round( $r[4] * $scale, $scale >= 100 ? 0 : 2 ), 'status' => $r[5], 'source' => $r[6], 'at' => $now - $r[7],
			'error' => 'failed' === $r[5] ? 'The slicer stopped on this file.' : '',
		);
	}, $rows, array_keys( $rows ) );
}
