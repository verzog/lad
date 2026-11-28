/**
 * "Locate a Doctor Map" block for the WordPress block editor.
 *
 * Written in plain JavaScript (no JSX / build step). It lets an editor drop the
 * map onto a page and choose the region and map height, with a live preview.
 */
( function ( blocks, element, blockEditor, components, serverSideRender, i18n ) {
	'use strict';

	var el = element.createElement;
	var __ = i18n.__;
	var InspectorControls = blockEditor.InspectorControls;
	var PanelBody = components.PanelBody;
	var SelectControl = components.SelectControl;
	var RangeControl = components.RangeControl;

	blocks.registerBlockType( 'locate-a-doctor/map', {
		title: __( 'Locate a Doctor Map', 'locate-a-doctor' ),
		description: __( 'A searchable map of doctors with pins and result cards.', 'locate-a-doctor' ),
		icon: 'location',
		category: 'widgets',
		attributes: {
			region: { type: 'string', default: '' },
			height: { type: 'number', default: 520 }
		},

		edit: function ( props ) {
			var attrs = props.attributes;

			var controls = el(
				InspectorControls,
				{},
				el(
					PanelBody,
					{ title: __( 'Map settings', 'locate-a-doctor' ), initialOpen: true },
					el( SelectControl, {
						label: __( 'Region', 'locate-a-doctor' ),
						value: attrs.region,
						options: [
							{ label: __( 'All regions', 'locate-a-doctor' ), value: '' },
							{ label: __( 'Australia (AU)', 'locate-a-doctor' ), value: 'AU' },
							{ label: __( 'New Zealand (NZ)', 'locate-a-doctor' ), value: 'NZ' }
						],
						onChange: function ( value ) {
							props.setAttributes( { region: value } );
						}
					} ),
					el( RangeControl, {
						label: __( 'Map height (pixels)', 'locate-a-doctor' ),
						value: attrs.height,
						min: 300,
						max: 900,
						onChange: function ( value ) {
							props.setAttributes( { height: value } );
						}
					} )
				)
			);

			var preview = el( serverSideRender, {
				block: 'locate-a-doctor/map',
				attributes: attrs
			} );

			return el( 'div', props.blockProps ? props.blockProps() : {}, controls, preview );
		},

		// Rendering happens in PHP (dynamic block), so nothing to save here.
		save: function () {
			return null;
		}
	} );
} )(
	window.wp.blocks,
	window.wp.element,
	window.wp.blockEditor,
	window.wp.components,
	window.wp.serverSideRender,
	window.wp.i18n
);
