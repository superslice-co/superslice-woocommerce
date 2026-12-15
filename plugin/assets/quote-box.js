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
	function select( options, value, onchange ) {
		return el.apply( null, [ 'select', { onchange: onchange } ].concat( options.map( function ( o ) {
			return el( 'option', { value: o[ 0 ], selected: o[ 0 ] === value }, o[ 1 ] );
		} ) ) );
	}
	function unique( list ) { return list.filter( function ( v, i ) { return list.indexOf( v ) === i; } ); }
	function fill( text, value ) { return text.replace( '%s', value ); }

	function mount( box ) {
		var config = JSON.parse( box.getAttribute( 'data-config' ) );
		var offer = config.offer;
		var c = offer.choices;
		var t = config.t;
		var body = box.querySelector( '[data-qb-body]' );
		var state = { file: null, material: offer.materials[ 0 ].label, colour: '', printer: '', nozzle: '', quality: '', infill: offer.infill, supports: false, plate: '', size: '100', unit: 'mm' };
		var fields = el( 'div', { 'class': 'superslice-qb-fields' } );
		var result = el( 'div', { 'aria-live': 'polite' } );
		var fileName = el( 'span', {}, t.drop );
		var input = el( 'input', { type: 'file', accept: config.types.map( function ( x ) { return '.' + x; } ).join( ',' ), 'aria-label': t.file, onchange: function () { pick( input.files[ 0 ] ); } } );
		var drop = el( 'label', { 'class': 'superslice-qb-drop' }, input, fileName );
		var go = el( 'button', { type: 'button', 'class': 'button alt wp-element-button', disabled: true, onclick: price }, t.get );

		drop.addEventListener( 'dragover', function ( e ) { e.preventDefault(); drop.classList.add( 'is-over' ); } );
		drop.addEventListener( 'dragleave', function () { drop.classList.remove( 'is-over' ); } );
		drop.addEventListener( 'drop', function ( e ) {
			e.preventDefault();
			drop.classList.remove( 'is-over' );
			if ( e.dataTransfer.files[ 0 ] ) { pick( e.dataTransfer.files[ 0 ] ); }
		} );
		body.replaceChildren( drop, fields, el( 'div', { 'class': 'superslice-qb-actions' }, go ), result );

		function ext( f ) { return f.name.split( '.' ).pop().toLowerCase(); }
		function fromFile() { return offer.fileSettings === 'file' && state.file && ext( state.file ) === '3mf'; }
		function pick( f ) {
			if ( ! f ) { return; }
			result.replaceChildren();
			if ( config.types.indexOf( ext( f ) ) < 0 ) { return error( t.wrongType ); }
			if ( f.size > config.max_mb * 1048576 ) { return error( t.tooBig ); }
			state.file = f;
			fileName.textContent = f.name;
			go.removeAttribute( 'disabled' );
			render();
		}
		function set( k ) {
			return function ( e ) { state[ k ] = e.target.type === 'checkbox' ? e.target.checked : e.target.value; render(); };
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
			var kids = [ field( t.material, select( offer.materials.map( function ( x ) { return [ x.label, x.name ]; } ), state.material, set( 'material' ) ) ) ];
			if ( m.colours.length ) {
				kids.push( el.apply( null, [ 'fieldset', { 'class': 'superslice-qb-field' }, el( 'legend', {}, t.colour + ': ' + state.colour ),
					el.apply( null, [ 'div', { 'class': 'superslice-qb-swatches' } ].concat( m.colours.map( function ( x ) {
						return el( 'label', { 'class': 'superslice-qb-swatch', title: x.name },
							el( 'input', { type: 'radio', name: 'superslice-colour', value: x.name, checked: x.name === state.colour, 'aria-label': x.name, onchange: set( 'colour' ) } ),
							el( 'span', { style: 'background:' + x.hex } ) );
					} ) ) ) ] ) );
			}
			if ( c.printer && w.printers.length > 1 ) { kids.push( field( t.printer, select( pairs( w.printers ), state.printer, set( 'printer' ) ) ) ); }
			if ( c.nozzle && w.nozzles.length > 1 ) { kids.push( field( t.nozzle, select( pairs( w.nozzles, ' mm' ), state.nozzle, set( 'nozzle' ) ) ) ); }
			if ( c.plate && w.plates.length > 1 ) {
				state.plate = keep( w.plates, state.plate, w.setup.plate );
				kids.push( field( t.plate, select( pairs( w.plates ), state.plate, set( 'plate' ) ) ) );
			}
			if ( fromFile() ) {
				kids.push( el( 'p', { 'class': 'superslice-qb-muted' }, t.fromFile ) );
			} else {
				if ( c.quality && w.setup.qualities.length ) {
					var values = w.setup.qualities.map( function ( q ) { return q.value; } );
					state.quality = keep( values, state.quality, w.setup.quality );
					kids.push( field( t.quality, select( w.setup.qualities.map( function ( q ) { return [ q.value, q.label ]; } ), state.quality, set( 'quality' ) ) ) );
				}
				if ( c.infill ) { kids.push( field( t.infill, select( pairs( offer.infills, '%' ), state.infill, set( 'infill' ) ) ) ); }
				if ( c.supports === 'shopper' ) {
					kids.push( el( 'label', { 'class': 'superslice-qb-field superslice-qb-check' }, el( 'input', { type: 'checkbox', checked: state.supports, onchange: set( 'supports' ) } ), t.supports ) );
				}
			}
			if ( c.size && state.file && ext( state.file ) === 'stl' ) {
				kids.push( field( t.size, el( 'input', { type: 'number', min: '10', max: '1000', step: '1', value: state.size, oninput: function ( e ) { state.size = e.target.value; } } ) ) );
				kids.push( field( t.units, select( [ [ 'mm', t.mm ], [ 'cm', t.cm ], [ 'in', t.in ] ], state.unit, set( 'unit' ) ) ) );
			}
			fields.replaceChildren.apply( fields, kids );
			result.replaceChildren();
		}
		render();

		function error( msg ) { result.replaceChildren( el( 'p', { 'class': 'superslice-qb-error', role: 'alert' }, msg ) ); }

		function send( url, options ) {
			return fetch( url, options ).then( function ( r ) {
				return r.json().then( function ( d ) { if ( ! r.ok ) { throw new Error( r.status === 403 ? t.refresh : d.message || t.failed ); } return d; } );
			} );
		}

		function price() {
			go.setAttribute( 'disabled', '' );
			result.replaceChildren( el( 'p', { 'class': 'superslice-qb-muted' }, el( 'span', { 'class': 'superslice-qb-spinner', 'aria-hidden': 'true' } ), t.working ) );
			var form = new FormData();
			form.set( 'file', state.file );
			[ 'material', 'colour', 'printer', 'nozzle', 'quality', 'infill', 'plate', 'size', 'unit' ].forEach( function ( k ) { if ( state[ k ] ) { form.set( k, state[ k ] ); } } );
			if ( state.supports ) { form.set( 'supports', '1' ); }
			var started = Date.now();
			function settle( q ) {
				if ( q.status === 'priced' ) {
					// Add to cart needs a nonce for this visitor, which a cached page can't carry.
					var ask = new FormData();
					ask.set( 'action', 'superslice_cart_nonce' );
					return send( config.ajax, { method: 'POST', body: ask } ).then( function ( r ) { priced( q, r.data ); } );
				}
				if ( q.status === 'failed' ) { return error( q.error ); }
				// Most files price in under a minute; past ten the worker is stuck, and waiting longer helps no one.
				if ( Date.now() - started > 600000 ) { return error( t.failed ); }
				return new Promise( function ( ok ) { setTimeout( ok, 2000 ); } )
					.then( function () { return send( config.rest + '/' + q.id, { method: 'GET' } ); } )
					.then( settle );
			}
			send( config.rest, { method: 'POST', body: form } )
				.then( settle )
				.catch( function ( e ) { error( e.message || t.failed ); } )
				.finally( function () { go.removeAttribute( 'disabled' ); } );
		}

		// The picks the price was worked out for are still on screen above it, so the result shows only what's new.
		function priced( q, nonce ) {
			var qty = el( 'input', { type: 'number', name: 'quantity', min: '1', max: '100', value: '1' } );
			var note = el( 'textarea', { name: 'note', rows: '2', maxlength: '500', placeholder: t.notePlace } );
			result.replaceChildren( el( 'div', { 'class': 'superslice-qb-result' },
				el( 'p', { 'class': 'superslice-qb-price' }, q.price ),
				el( 'p', { 'class': 'superslice-qb-facts' }, el( 'span', {}, fill( t.prints, q.time ) ), el( 'span', {}, fill( t.grams, q.grams ) ) ),
				el( 'form', { method: 'post', action: '' },
					el( 'input', { type: 'hidden', name: 'superslice_add_quote', value: q.id } ),
					el( 'input', { type: 'hidden', name: '_wpnonce', value: nonce } ),
					el( 'input', { type: 'hidden', name: 'superslice_product', value: String( config.product || '' ) } ),
					field( t.note, note ),
					el( 'div', { 'class': 'superslice-qb-actions' }, field( t.quantity, qty ), el( 'button', { type: 'submit', 'class': 'button alt wp-element-button' }, t.addToCart ) ) ) ) );
		}
	}

	document.querySelectorAll( '[data-superslice-quote-box]' ).forEach( mount );
}() );
