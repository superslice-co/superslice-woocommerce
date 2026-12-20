// The storefront quote box: pick a 3D file, a material and whatever else the shop offers, see the price, add it to the cart.
( function () {
	function el( tag, attrs ) {
		var n = document.createElement( tag );
		Object.keys( attrs || {} ).forEach( function ( k ) {
			var v = attrs[ k ];
			if ( v === null || v === undefined || v === false ) { return; }
			if ( k.indexOf( 'on' ) === 0 ) { n.addEventListener( k.slice( 2 ), v ); } else { n.setAttribute( k, v === true ? '' : v ); }
		} );
		for ( var i = 2; i < arguments.length; i++ ) {
			if ( arguments[ i ] !== null && arguments[ i ] !== undefined ) { n.append( arguments[ i ] ); }
		}
		return n;
	}
	function field( label, control ) { return el( 'label', { 'class': 'superslice-qb-field' }, label, control ); }
	function unique( list ) { return list.filter( function ( v, i ) { return list.indexOf( v ) === i; } ); }
	function fill( text, value ) { return text.split( '%s' ).join( value ); }

	var boxes = 0;

	function mount( box ) {
		var id = ++boxes;
		// Bumped whenever the picks change, so a price still on its way for old picks never lands.
		var run = 0;
		var config = JSON.parse( box.getAttribute( 'data-config' ) );
		var offer = config.offer;
		var c = offer.choices;
		var t = config.t;
		var body = box.querySelector( '[data-qb-body]' );
		var state = { file: null, material: offer.materials[ 0 ].label, colour: '', printer: '', nozzle: '', quality: '', infill: offer.infill, supports: false, plate: '', size: '100', unit: 'mm' };
		var fields = el( 'div', { 'class': 'superslice-qb-fields' } );
		// Only the price and its facts are announced; the Add to cart form sits outside the live region.
		var status = el( 'div', { 'aria-live': 'polite' } );
		var cart = el( 'div' );
		var fileName = el( 'span', { id: 'superslice-qb-file-' + id }, t.drop );
		var input = el( 'input', { type: 'file', accept: config.types.map( function ( x ) { return '.' + x; } ).join( ',' ), 'aria-describedby': 'superslice-qb-file-' + id, onchange: function () { pick( input.files[ 0 ] ); } } );
		var drop = el( 'label', { 'class': 'superslice-qb-drop' }, input, fileName );
		// aria-disabled rather than disabled, so the button stays in the tab order and screen readers still find it.
		var go = el( 'button', { type: 'button', 'class': 'button alt wp-element-button', 'aria-disabled': 'true', onclick: price }, t.get );

		drop.addEventListener( 'dragover', function ( e ) { e.preventDefault(); drop.classList.add( 'is-over' ); } );
		drop.addEventListener( 'dragleave', function () { drop.classList.remove( 'is-over' ); } );
		drop.addEventListener( 'drop', function ( e ) {
			e.preventDefault();
			drop.classList.remove( 'is-over' );
			if ( e.dataTransfer.files[ 0 ] ) { pick( e.dataTransfer.files[ 0 ] ); }
		} );
		body.replaceChildren( drop, fields, el( 'div', { 'class': 'superslice-qb-actions' }, go ), status, cart );

		function ext( f ) { return f.name.split( '.' ).pop().toLowerCase(); }
		function fromFile() { return offer.fileSettings === 'file' && state.file && ext( state.file ) === '3mf'; }
		function pick( f ) {
			if ( ! f ) { return; }
			stale();
			var refused = config.types.indexOf( ext( f ) ) < 0 ? t.wrongType : f.size > config.max_mb * 1048576 ? t.tooBig : '';
			if ( refused ) {
				input.value = '';
				return error( refused );
			}
			state.file = f;
			fileName.textContent = f.name;
			render();
		}
		function stale() {
			run++;
			status.replaceChildren();
			cart.replaceChildren();
			if ( state.file ) { go.removeAttribute( 'aria-disabled' ); }
		}
		function set( k ) {
			return function ( e ) { state[ k ] = e.target.type === 'checkbox' ? e.target.checked : e.target.value; render(); };
		}
		// Each control carries data-k, so render() can hand focus back to its replacement.
		function select( k, options ) {
			return el.apply( null, [ 'select', { 'data-k': k, onchange: set( k ) } ].concat( options.map( function ( o ) {
				return el( 'option', { value: o[ 0 ], selected: o[ 0 ] === state[ k ] }, o[ 1 ] );
			} ) ) );
		}
		function material() { return offer.materials.filter( function ( m ) { return m.label === state.material; } )[ 0 ]; }
		function pairs( list, suffix ) { return list.map( function ( v ) { return [ v, v + ( suffix || '' ) ]; } ); }
		function keep( list, value, fallback ) { return list.indexOf( value ) >= 0 ? value : ( list.indexOf( fallback ) >= 0 ? fallback : list[ 0 ] || '' ); }

		// The printer and nozzle land on one of the material's ways; each way has its own qualities and plates.
		function way( m ) {
			var setups = m.ways.map( function ( i ) { return offer.setups[ i ]; } );
			var printers = unique( setups.map( function ( s ) { return s.printer; } ) );
			state.printer = keep( printers, state.printer );
			var onPrinter = setups.filter( function ( s ) { return ! c.printer || s.printer === state.printer; } );
			var nozzles = unique( onPrinter.map( function ( s ) { return s.nozzle; } ) );
			state.nozzle = keep( nozzles, state.nozzle, '0.4' );
			var i = setups.findIndex( function ( s ) { return ( ! c.printer || s.printer === state.printer ) && ( ! c.nozzle || s.nozzle === state.nozzle ); } );
			i = i < 0 ? 0 : i;
			var set = m.plates && m.plates[ i ] !== null && m.plates[ i ] !== undefined ? m.plates[ i ] : null;
			return { setup: setups[ i ], printers: printers, nozzles: nozzles, plates: set === null ? setups[ i ].plates : offer.plateSets[ set ] };
		}

		function render() {
			var m = material();
			var w = way( m );
			if ( ! m.colours.some( function ( x ) { return x.name === state.colour; } ) ) { state.colour = m.colours[ 0 ] ? m.colours[ 0 ].name : ''; }
			var kids = [ field( t.material, select( 'material', offer.materials.map( function ( x ) { return [ x.label, x.name ]; } ) ) ) ];
			if ( m.colours.length ) {
				kids.push( el.apply( null, [ 'fieldset', { 'class': 'superslice-qb-field' }, el( 'legend', {}, fill( t.colourIs, state.colour ) ),
					el.apply( null, [ 'div', { 'class': 'superslice-qb-swatches' } ].concat( m.colours.map( function ( x ) {
						return el( 'label', { 'class': 'superslice-qb-swatch', title: x.name },
							el( 'input', { type: 'radio', name: 'superslice-colour-' + id, 'data-k': 'colour:' + x.name, value: x.name, checked: x.name === state.colour, 'aria-label': x.name, onchange: set( 'colour' ) } ),
							el( 'span', { style: 'background:' + x.hex } ) );
					} ) ) ) ] ) );
			}
			if ( c.printer && w.printers.length > 1 ) { kids.push( field( t.printer, select( 'printer', pairs( w.printers ) ) ) ); }
			if ( c.nozzle && w.nozzles.length > 1 ) { kids.push( field( t.nozzle, select( 'nozzle', pairs( w.nozzles, ' mm' ) ) ) ); }
			if ( fromFile() ) {
				kids.push( el( 'p', { 'class': 'superslice-qb-muted' }, t.fromFile ) );
			} else {
				if ( c.plate && w.plates.length > 1 ) {
					state.plate = keep( w.plates, state.plate, w.setup.plate );
					kids.push( field( t.plate, select( 'plate', pairs( w.plates ) ) ) );
				}
				if ( c.quality && w.setup.qualities.length ) {
					var values = w.setup.qualities.map( function ( q ) { return q.value; } );
					state.quality = keep( values, state.quality, w.setup.quality );
					kids.push( field( t.quality, select( 'quality', w.setup.qualities.map( function ( q ) { return [ q.value, q.label ]; } ) ) ) );
				}
				if ( c.infill ) { kids.push( field( t.infill, select( 'infill', pairs( offer.infills, '%' ) ) ) ); }
				if ( c.supports === 'shopper' ) {
					kids.push( el( 'label', { 'class': 'superslice-qb-field superslice-qb-check' }, el( 'input', { type: 'checkbox', 'data-k': 'supports', checked: state.supports, onchange: set( 'supports' ) } ), t.supports ) );
				}
			}
			if ( c.size && state.file && ext( state.file ) === 'stl' ) {
				kids.push( field( t.size + ' (%)', el( 'input', { type: 'number', 'data-k': 'size', min: '10', max: '1000', step: '1', value: state.size, oninput: function ( e ) { state.size = e.target.value; stale(); } } ) ) );
				kids.push( field( t.units, select( 'unit', [ [ 'mm', t.mm ], [ 'cm', t.cm ], [ 'in', t.in ] ] ) ) );
			}
			var a = document.activeElement;
			var k = fields.contains( a ) && a.getAttribute( 'data-k' );
			fields.replaceChildren.apply( fields, kids );
			Array.prototype.some.call( fields.querySelectorAll( '[data-k]' ), function ( n ) { return n.getAttribute( 'data-k' ) === k && ( n.focus(), true ); } );
			stale();
		}
		render();

		function error( msg ) {
			status.replaceChildren( el( 'p', { 'class': 'superslice-qb-error' }, msg ) );
			cart.replaceChildren();
		}

		// Only messages we picked reach the shopper (marked shown), which are the errors with a superslice_ code. Anything
		// else, a network or parse error included, says t.failed.
		function send( url, options ) {
			return fetch( url, options ).then( function ( r ) {
				return r.json().catch( function () { return null; } ).then( function ( d ) {
					if ( r.ok && d ) { return d; }
					var ours = d && typeof d.code === 'string' && d.code.indexOf( 'superslice_' ) === 0 && d.message;
					var e = new Error( r.status === 403 ? t.refresh : r.status === 413 ? t.tooBig : ours || t.failed );
					e.shown = true;
					throw e;
				} );
			} );
		}

		function price() {
			if ( go.getAttribute( 'aria-disabled' ) ) { return; }
			var mine = ++run;
			function live() { return mine === run; }
			go.setAttribute( 'aria-disabled', 'true' );
			cart.replaceChildren();
			status.replaceChildren( el( 'p', { 'class': 'superslice-qb-muted' }, el( 'span', { 'class': 'superslice-qb-spinner', 'aria-hidden': 'true' } ), t.working ) );
			var form = new FormData();
			form.set( 'file', state.file );
			[ 'material', 'colour', 'printer', 'nozzle', 'quality', 'infill', 'plate', 'size', 'unit' ].forEach( function ( k ) { if ( state[ k ] ) { form.set( k, state[ k ] ); } } );
			if ( state.supports ) { form.set( 'supports', '1' ); }
			if ( config.product ) { form.set( 'product', String( config.product ) ); }
			var started = Date.now();
			function settle( q ) {
				if ( ! live() ) { return; }
				if ( q.status === 'priced' ) { return priced( q ); }
				if ( q.status === 'failed' ) { return error( q.error ); }
				// Most files price in under a minute; past ten the worker is stuck, and waiting longer helps no one.
				if ( Date.now() - started > 600000 ) { return error( t.failed ); }
				return new Promise( function ( ok ) { setTimeout( ok, 2000 ); } )
					.then( function () { return send( config.rest + '/' + q.id, { method: 'GET' } ); } )
					.then( settle );
			}
			send( config.rest, { method: 'POST', body: form } )
				.then( settle )
				.catch( function ( e ) { if ( live() ) { error( e.shown ? e.message : t.failed ); } } )
				.finally( function () { if ( live() ) { go.removeAttribute( 'aria-disabled' ); } } );
		}

		// The picks the price was worked out for are still on screen above it, so the result shows only what's new.
		function priced( q ) {
			var qty = el( 'input', { type: 'number', name: 'quantity', min: '1', max: '100', value: '1' } );
			var note = el( 'textarea', { name: 'note', rows: '2', maxlength: '500', placeholder: t.notePlace } );
			var nonce = el( 'input', { type: 'hidden', name: '_wpnonce', value: '' } );
			var sending = false;
			// Add to cart needs a nonce for this visitor, which a cached page can't carry. It's asked for as the form is
			// sent, so a tab left open for a day still gets a fresh one. If the ask fails the form goes anyway, and the
			// shop answers with its own "refresh the page".
			function submit( e ) {
				e.preventDefault();
				if ( sending ) { return; }
				sending = true;
				var ask = new FormData();
				ask.set( 'action', 'superslice_cart_nonce' );
				send( config.ajax, { method: 'POST', body: ask } )
					.then( function ( r ) { nonce.value = r.data; } )
					.catch( function () {} )
					.then( function () {
						sending = false;
						form.submit();
					} );
			}
			var form = el( 'form', { method: 'post', action: '', 'class': 'superslice-qb-cart', onsubmit: submit },
				el( 'input', { type: 'hidden', name: 'superslice_add_quote', value: q.id } ),
				nonce,
				el( 'input', { type: 'hidden', name: 'superslice_product', value: String( config.product || '' ) } ),
				field( t.note, note ),
				el( 'div', { 'class': 'superslice-qb-actions' }, field( t.quantity, qty ), el( 'button', { type: 'submit', 'class': 'button alt wp-element-button' }, t.addToCart ) ) );
			var amount = el( 'p', { 'class': 'superslice-qb-price', tabindex: '-1' }, q.price );
			status.replaceChildren( el( 'div', { 'class': 'superslice-qb-result' },
				amount,
				el( 'p', { 'class': 'superslice-qb-facts' }, el( 'span', {}, fill( t.prints, q.time ) ), el( 'span', {}, fill( t.grams, q.grams ) ) ) ) );
			cart.replaceChildren( form );
			amount.focus();
		}
	}

	document.querySelectorAll( '[data-superslice-quote-box]' ).forEach( mount );
}() );
