/* The block in the editor: what visitors will see, and one choice. */
( function ( blocks, element, editor, components, render, i18n ) {
	const el = element.createElement;
	const __ = i18n.__;
	blocks.registerBlockType( 'openplug/languages', {
		edit( { attributes, setAttributes } ) {
			return el(
				'div',
				editor.useBlockProps(),
				el(
					editor.InspectorControls,
					null,
					el(
						components.PanelBody,
						{ title: __( 'Languages', 'openplug-translations' ) },
						el( components.SelectControl, {
							label: __( 'Show', 'openplug-translations' ),
							value: attributes.show,
							options: [
								{ value: 'names', label: __( 'Names, such as Italiano', 'openplug-translations' ) },
								{ value: 'short', label: __( 'Short codes, such as IT', 'openplug-translations' ) },
								{ value: 'drop', label: __( 'A list that opens', 'openplug-translations' ) },
							],
							onChange: ( show ) => setAttributes( { show } ),
							__next40pxDefaultSize: true,
							__nextHasNoMarginBottom: true,
						} )
					)
				),
				el( components.Disabled, null, el( render, { block: 'openplug/languages', attributes } ) )
			);
		},
		save: () => null,
	} );
} )( window.wp.blocks, window.wp.element, window.wp.blockEditor, window.wp.components, window.wp.serverSideRender, window.wp.i18n );
