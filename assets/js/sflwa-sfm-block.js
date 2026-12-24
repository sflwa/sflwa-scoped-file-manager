/**
 * Gutenberg Block Editor Script for SFM Folder Explorer
 *
 * @package    SFLWA_Scoped_File_Manager
 * @subpackage Assets/JS
 * @version    1.0.0
 * @since      1.0.0
 * @author     SFLWA
 * @license    GPL-2.0-or-later
 */

( function ( wp ) {
	'use strict';

	if ( ! wp || ! wp.blocks || ! wp.element || ! wp.blockEditor || ! wp.components ) {
		return;
	}

	const el                = wp.element.createElement;
	const registerBlockType = wp.blocks.registerBlockType;
	const InspectorControls = wp.blockEditor.InspectorControls;
	const useBlockProps     = wp.blockEditor.useBlockProps;
	const PanelBody         = wp.components.PanelBody;
	const TextControl       = wp.components.TextControl;
	const SelectControl     = wp.components.SelectControl;
	const ServerSideRender  = wp.serverSideRender || ( wp.components && wp.components.ServerSideRender );

	registerBlockType( 'sflwa-scoped-file-manager/folder-explorer', {
		edit: function ( props ) {
			const attributes    = props.attributes || {};
			const setAttributes = props.setAttributes;
			const blockProps    = useBlockProps();

			const path  = attributes.path || '';
			const sort  = attributes.sort || 'alpha';
			const order = attributes.order || '';

			const controls = el(
				InspectorControls,
				{},
				el(
					PanelBody,
					{
						title: 'Explorer Settings',
						initialOpen: true,
					},
					el( TextControl, {
						label: 'Folder Path',
						help: 'Relative folder inside the configured container (leave blank for root).',
						value: path,
						onChange: function ( value ) {
							setAttributes( { path: value } );
						},
					} ),
					el( SelectControl, {
						label: 'Sort By',
						value: sort,
						options: [
							{ label: 'Alphabetical', value: 'alpha' },
							{ label: 'Date Modified', value: 'date' },
						],
						onChange: function ( value ) {
							setAttributes( { sort: value } );
						},
					} ),
					el( SelectControl, {
						label: 'Sort Order',
						value: order,
						options: [
							{ label: 'Default', value: '' },
							{ label: 'Ascending', value: 'asc' },
							{ label: 'Descending', value: 'desc' },
						],
						onChange: function ( value ) {
							setAttributes( { order: value } );
						},
					} )
				)
			);

			const preview = ServerSideRender
				? el( ServerSideRender, {
					block: 'sflwa-scoped-file-manager/folder-explorer',
					attributes: {
						path: path,
						sort: sort,
						order: order,
					},
				} )
				: el(
					'div',
					{
						style: {
							padding: '16px',
							border: '1px solid #cbd5e1',
							borderRadius: '8px',
							background: '#f8fafc',
						},
					},
					'SFM Folder Explorer (' + ( path ? '/' + path : '/' ) + ')'
				);

			return el( 'div', blockProps, controls, preview );
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp );
