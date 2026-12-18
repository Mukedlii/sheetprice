/**
 * SheetPrice Gutenberg block (editor side).
 *
 * Plain JavaScript, no build step. The block is dynamic: the server-side
 * render callback in sheetprice.php produces the front-end markup, and the
 * editor shows a live server-side preview.
 */
( function ( wp ) {
	'use strict';

	if ( ! wp || ! wp.blocks ) {
		return;
	}

	var registerBlockType = wp.blocks.registerBlockType;
	var el = wp.element.createElement;
	var blockEditor = wp.blockEditor || wp.editor;
	var InspectorControls = blockEditor.InspectorControls;
	var useBlockProps = blockEditor.useBlockProps;
	var PanelBody = wp.components.PanelBody;
	var TextControl = wp.components.TextControl;
	var ServerSideRender = wp.serverSideRender;

	registerBlockType( 'sheetprice/price-list', {
		edit: function ( props ) {
			var listId = props.attributes.listId || '';
			// apiVersion 3 (iframe editor): the edit component must spread
			// useBlockProps() onto its outer element.
			var blockProps = useBlockProps();

			return el(
				'div',
				blockProps,
				el(
					InspectorControls,
					{ key: 'inspector' },
					el(
						PanelBody,
						{ title: 'SheetPrice', initialOpen: true },
						el( TextControl, {
							label: 'List ID',
							help: 'The shortcode ID of the list, e.g. "menu". Create lists under SheetPrice in the admin menu.',
							value: listId,
							onChange: function ( value ) {
								props.setAttributes( { listId: value } );
							}
						} )
					)
				),
				listId
					? el( ServerSideRender, {
							key: 'preview',
							block: 'sheetprice/price-list',
							attributes: props.attributes
					  } )
					: el(
							'p',
							{ key: 'preview' },
							'SheetPrice: enter a list ID in the block settings (right sidebar).'
					  )
			);
		},
		save: function () {
			return null; // Dynamic block: rendered on the server.
		}
	} );
} )( window.wp );
