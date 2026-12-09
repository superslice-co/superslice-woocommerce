( function ( wp ) {
	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	wp.blocks.registerBlockType( 'superslice/quote-box', {
		edit: function () {
			return el(
				'div',
				wp.blockEditor.useBlockProps( { style: { border: '1px solid #c3c4c7', borderRadius: '4px', padding: '20px' } } ),
				el( 'strong', null, __( 'Superslice quote box', 'superslice' ) ),
				el( 'p', { style: { margin: '6px 0 0' } }, __( 'Shoppers upload a 3D file here and see a price and print time.', 'superslice' ) )
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp );
