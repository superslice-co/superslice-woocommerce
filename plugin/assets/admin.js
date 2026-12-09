// Live example price next to the price fields. Rows are [data-line] with a fixed data-basis or a basis <select>.
( function () {
	function value( el ) {
		var n = parseFloat( String( el.value ).replace( ',', '.' ) );
		return isNaN( n ) ? 0 : n;
	}
	function update( root ) {
		var grams = root.querySelector( '[data-sample=grams]' );
		var hours = root.querySelector( '[data-sample=hours]' );
		var qty = { gram: grams ? value( grams ) : 50, hour: hours ? value( hours ) : 3, order: 1 };
		var base = 0, pct = 0;
		root.querySelectorAll( '[data-line]' ).forEach( function ( row ) {
			var sel = row.querySelector( 'select' );
			var basis = row.dataset.basis || ( sel && sel.value );
			var amount = value( row.querySelector( 'input[inputmode=decimal]' ) );
			if ( basis === 'percent' ) { pct += amount; } else { base += qty[ basis ] * amount; }
		} );
		var min = root.querySelector( '[data-minimum]' );
		var total = Math.max( base + ( base * pct ) / 100, min ? value( min ) : 0 );
		var out = root.querySelector( '[data-superslice-out]' );
		try {
			out.textContent = new Intl.NumberFormat( document.documentElement.lang || undefined, { style: 'currency', currency: root.dataset.currency } ).format( total );
		} catch ( e ) {
			out.textContent = total.toFixed( 2 );
		}
	}
	document.querySelectorAll( '[data-superslice-sample]' ).forEach( function ( root ) {
		root.addEventListener( 'input', function () { update( root ); } );
		root.addEventListener( 'change', function () { update( root ); } );
		update( root );
	} );
}() );
