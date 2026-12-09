( function ( wp ) {
	var el = wp.element.createElement;
	wp.blocks.registerBlockType( 'superslice/quote-box', {
		edit: function () {
			return el(
				'div',
				wp.blockEditor.useBlockProps( { style: { border: '1px solid #c3c4c7', borderRadius: '4px', padding: '20px' } } ),
				el( 'strong', null, 'Superslice quote box' ),
				el( 'p', { style: { margin: '6px 0 0' } }, 'Shoppers upload a 3D file here and see a price and print time.' )
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp );
