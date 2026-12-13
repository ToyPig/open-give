/**
 * "Manage my donation" block. Rendered on the server; no settings.
 */
( function ( wp ) {
	var el = wp.element.createElement;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var ServerSideRender = wp.serverSideRender;
	var Disabled = wp.components.Disabled;

	wp.blocks.registerBlockType( 'opengive/manage-donation', {
		edit: function () {
			return el(
				'div',
				useBlockProps(),
				el( Disabled, null, el( ServerSideRender, { block: 'opengive/manage-donation' } ) )
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp );
