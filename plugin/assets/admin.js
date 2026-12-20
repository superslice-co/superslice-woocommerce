// Live example price next to the price fields. Rows are [data-line] with a fixed data-basis or a basis <select>, and
// optional [data-case] rows: a different amount for the printer and material picked in [data-sample=way], the first that fits winning.
( function () {
	function value( el ) {
		var n = parseFloat( String( el.value ).replace( ',', '.' ) );
		return isNaN( n ) ? 0 : n;
	}
	function fits( root ) {
		var way = root.querySelector( '[data-sample=way]' );
		var pick = way && ( way.selectedOptions ? way.selectedOptions[ 0 ] : way );
		var keys = pick && pick.dataset.fits ? JSON.parse( pick.dataset.fits ) : [];
		var colour = root.querySelector( '[data-sample=colour]' );
		if ( colour && colour.value ) { keys.push( colour.value ); }
		return keys;
	}
	function amount( row, keys ) {
		var cases = Array.prototype.slice.call( row.querySelectorAll( '[data-case]' ) );
		for ( var i = 0; i < cases.length; i++ ) {
			var key = cases[ i ].querySelector( 'select, input[type=hidden]' ).value;
			if ( keys.indexOf( key ) >= 0 ) { return value( cases[ i ].querySelector( 'input[inputmode=decimal]' ) ); }
		}
		return value( row.querySelector( 'input[inputmode=decimal]' ) );
	}
	function update( root ) {
		var grams = root.querySelector( '[data-sample=grams]' );
		var hours = root.querySelector( '[data-sample=hours]' );
		var qty = { gram: grams ? value( grams ) : 50, hour: hours ? value( hours ) : 3, order: 1 };
		var keys = fits( root );
		var base = 0, pct = 0;
		root.querySelectorAll( '[data-line]' ).forEach( function ( row ) {
			var sel = row.querySelector( 'select' );
			var basis = row.dataset.basis || ( sel && sel.value );
			var a = amount( row, keys );
			if ( basis === 'percent' ) { pct += a; } else { base += qty[ basis ] * a; }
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

	// A test quote still being priced: ask every few seconds, and show the result once it's in. Only a quote that's gone
	// reloads the page; any other failure asks again a little later, until the ten minutes are up.
	document.querySelectorAll( '[data-superslice-poll]' ).forEach( function ( box ) {
		var started = Date.now();
		var nonce = box.getAttribute( 'data-nonce' );
		function again( ms ) {
			if ( Date.now() - started < 600000 ) { setTimeout( poll, ms ); }
		}
		function poll() {
			fetch( box.getAttribute( 'data-superslice-poll' ), { headers: nonce ? { 'X-WP-Nonce': nonce } : {} } )
				.then( function ( r ) {
					if ( r.status === 404 ) { window.location.reload(); return null; }
					if ( ! r.ok ) { again( 5000 ); return null; }
					return r.json();
				} )
				.then( function ( q ) {
					if ( ! q ) { return; }
					if ( q.status && q.status !== 'pricing' ) { window.location.reload(); } else { again( 3000 ); }
				} )
				.catch( function () { again( 5000 ); } );
		}
		poll();
	} );

	document.querySelectorAll( '[data-superslice-confirm]' ).forEach( function ( form ) {
		form.addEventListener( 'submit', function ( e ) {
			if ( ! window.confirm( form.dataset.supersliceConfirm ) ) { e.preventDefault(); }
		} );
	} );
}() );
