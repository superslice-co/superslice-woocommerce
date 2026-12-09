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

	function mount( box ) {
		var config = JSON.parse( box.getAttribute( 'data-config' ) );
		var offer = config.offer;
		var body = box.querySelector( '[data-qb-body]' );
		var state = { file: null, material: offer.materials[ 0 ].label, colour: '', printer: offer.printers[ 0 ] || '', nozzle: offer.nozzles[ 0 ] || '', quality: offer.qualities[ 0 ] || '', infill: offer.infills[ 0 ] || '', supports: false };
		if ( offer.nozzles.indexOf( '0.4' ) >= 0 ) { state.nozzle = '0.4'; }
		var fields = el( 'div', { 'class': 'superslice-qb-fields' } );
		var result = el( 'div', { 'aria-live': 'polite' } );
		var fileName = el( 'span', {}, 'Drop your 3D file here, or click to choose one' );
		var input = el( 'input', { type: 'file', accept: config.types.map( function ( t ) { return '.' + t; } ).join( ',' ), 'aria-label': '3D file', onchange: function () { pick( input.files[ 0 ] ); } } );
		var drop = el( 'label', { 'class': 'superslice-qb-drop' }, input, fileName );
		var go = el( 'button', { type: 'button', 'class': 'button alt wp-element-button', disabled: true, onclick: price }, 'Get price' );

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
			if ( config.types.indexOf( ext( f ) ) < 0 ) { return error( 'Upload an .stl, .3mf, .obj or .step file. Most 3D programs can export one.' ); }
			if ( f.size > config.max_mb * 1048576 ) { return error( 'That file is over ' + config.max_mb + ' MB. Try exporting it with fewer triangles.' ); }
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

		function render() {
			var m = material();
			if ( ! m.colours.some( function ( c ) { return c.name === state.colour; } ) ) { state.colour = m.colours[ 0 ] ? m.colours[ 0 ].name : ''; }
			var kids = [ field( 'Material', select( offer.materials.map( function ( x ) { return [ x.label, x.name ]; } ), state.material, set( 'material' ) ) ) ];
			if ( m.colours.length ) {
				kids.push( el.apply( null, [ 'fieldset', { 'class': 'superslice-qb-field' }, el( 'legend', {}, 'Colour: ' + state.colour ),
					el.apply( null, [ 'div', { 'class': 'superslice-qb-swatches' } ].concat( m.colours.map( function ( c ) {
						return el( 'label', { 'class': 'superslice-qb-swatch', title: c.name },
							el( 'input', { type: 'radio', name: 'superslice-colour', value: c.name, checked: c.name === state.colour, 'aria-label': c.name, onchange: set( 'colour' ) } ),
							el( 'span', { style: 'background:' + c.hex } ) );
					} ) ) ) ] ) );
			}
			if ( offer.printers.length ) { kids.push( field( 'Printer', select( pairs( offer.printers ), state.printer, set( 'printer' ) ) ) ); }
			if ( offer.nozzles.length ) { kids.push( field( 'Nozzle', select( pairs( offer.nozzles, ' mm' ), state.nozzle, set( 'nozzle' ) ) ) ); }
			if ( fromFile() ) {
				kids.push( el( 'p', { 'class': 'superslice-qb-muted' }, "We'll print it with the settings saved in your 3MF file." ) );
			} else {
				if ( offer.qualities.length ) { kids.push( field( 'Quality', select( pairs( offer.qualities ), state.quality, set( 'quality' ) ) ) ); }
				if ( offer.infills.length ) { kids.push( field( 'Infill', select( pairs( offer.infills, '%' ), state.infill, set( 'infill' ) ) ) ); }
				if ( offer.supports ) {
					kids.push( el( 'label', { 'class': 'superslice-qb-field superslice-qb-check' }, el( 'input', { type: 'checkbox', checked: state.supports, onchange: set( 'supports' ) } ), 'Add supports' ) );
				}
			}
			fields.replaceChildren.apply( fields, kids );
			result.replaceChildren();
		}
		render();

		function error( msg ) { result.replaceChildren( el( 'p', { 'class': 'superslice-qb-error', role: 'alert' }, msg ) ); }

		function price() {
			go.setAttribute( 'disabled', '' );
			result.replaceChildren( el( 'p', { 'class': 'superslice-qb-muted' }, el( 'span', { 'class': 'superslice-qb-spinner', 'aria-hidden': 'true' } ), 'Working out the price…' ) );
			var form = new FormData();
			form.set( 'file', state.file );
			[ 'material', 'colour', 'printer', 'nozzle', 'quality', 'infill' ].forEach( function ( k ) { if ( state[ k ] ) { form.set( k, state[ k ] ); } } );
			if ( state.supports ) { form.set( 'supports', '1' ); }
			fetch( config.rest, { method: 'POST', body: form, headers: { 'X-WP-Nonce': config.nonce } } )
				.then( function ( r ) { return r.json().then( function ( d ) { return { ok: r.ok, data: d }; } ); } )
				.then( function ( r ) { return r.ok ? priced( r.data ) : error( r.data.message || 'Something went wrong. Check your connection and try again.' ); } )
				.catch( function () { error( 'Something went wrong. Check your connection and try again.' ); } )
				.finally( function () { go.removeAttribute( 'disabled' ); } );
		}

		function priced( q ) {
			var specs = [];
			q.specs.forEach( function ( s ) { specs.push( el( 'dt', {}, s[ 0 ] ), el( 'dd', {}, s[ 1 ] ) ); } );
			var qty = el( 'input', { type: 'number', name: 'quantity', min: '1', max: '100', value: '1' } );
			var note = el( 'textarea', { name: 'note', rows: '2', maxlength: '500', placeholder: 'Anything the shop should know, like a deadline or which side should look best' } );
			result.replaceChildren( el( 'div', { 'class': 'superslice-qb-result' },
				el( 'p', { 'class': 'superslice-qb-price' }, q.price ),
				el( 'p', { 'class': 'superslice-qb-facts' }, el( 'span', {}, q.grams + ' g of material' ), el( 'span', {}, 'Prints in about ' + q.time ) ),
				el.apply( null, [ 'dl', { 'class': 'superslice-qb-specs' } ].concat( specs ) ),
				el( 'form', { method: 'post', action: '' },
					el( 'input', { type: 'hidden', name: 'superslice_add_quote', value: q.id } ),
					el( 'input', { type: 'hidden', name: 'superslice_product', value: String( config.product || '' ) } ),
					field( 'Note for the shop (optional)', note ),
					el( 'div', { 'class': 'superslice-qb-actions' }, field( 'Quantity', qty ), el( 'button', { type: 'submit', 'class': 'button alt wp-element-button' }, 'Add to cart' ) ) ) ) );
		}
	}

	document.querySelectorAll( '[data-superslice-quote-box]' ).forEach( mount );
}() );
