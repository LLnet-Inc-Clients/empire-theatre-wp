/* Empire blocks in the editor: live server preview plus settings built from the block's attributes. */
( function ( wp ) {
	'use strict';
	if ( ! wp || ! wp.blocks || ! window.EMPIRE_BLOCKS ) {
		return;
	}
	var el = wp.element.createElement;
	var SSR = wp.serverSideRender;
	var be = wp.blockEditor;
	var c = wp.components;

	function control( key, def, value, set ) {
		var lab = key.replace( /([A-Z])/g, ' $1' ).replace( /^./, function ( s ) { return s.toUpperCase(); } );
		var on = function ( v ) { var o = {}; o[ key ] = v; set( o ); };
		if ( def.enum ) {
			return el( c.SelectControl, { key: key, label: lab, value: value, options: def.enum.map( function ( v ) { return { label: v, value: v }; } ), onChange: on, __nextHasNoMarginBottom: true } );
		}
		if ( def.type === 'boolean' ) {
			return el( c.ToggleControl, { key: key, label: lab, checked: !! value, onChange: on, __nextHasNoMarginBottom: true } );
		}
		if ( /imageId$/.test( key ) ) {
			return el( be.MediaUploadCheck, { key: key }, el( be.MediaUpload, {
				allowedTypes: [ 'image' ],
				value: value,
				onSelect: function ( m ) { on( m.id ); },
				render: function ( p ) {
					return el( 'div', {}, [
						el( c.Button, { key: 'b', variant: 'secondary', onClick: p.open }, value ? 'Change image' : 'Choose image' ),
						value ? el( c.Button, { key: 'r', variant: 'link', isDestructive: true, onClick: function () { on( 0 ); } }, 'Remove' ) : null
					] );
				}
			} ) );
		}
		if ( def.type === 'number' ) {
			return el( c.TextControl, { key: key, label: lab, type: 'number', value: value || 0, onChange: function ( v ) { on( parseInt( v, 10 ) || 0 ); }, __nextHasNoMarginBottom: true } );
		}
		return el( c.TextControl, { key: key, label: lab, value: value || '', onChange: on, __nextHasNoMarginBottom: true } );
	}

	Object.keys( window.EMPIRE_BLOCKS ).forEach( function ( name ) {
		var defs = window.EMPIRE_BLOCKS[ name ];
		var block = wp.blocks.getBlockType( name );
		if ( ! block ) {
			return;
		}
		wp.blocks.unregisterBlockType( name );
		wp.blocks.registerBlockType( name, Object.assign( {}, block, {
			edit: function ( props ) {
				var keys = Object.keys( defs );
				return el( 'div', be.useBlockProps(), [
					keys.length ? el( be.InspectorControls, { key: 'i' }, el( c.PanelBody, { title: 'Settings' }, keys.map( function ( k ) {
						return control( k, defs[ k ], props.attributes[ k ], props.setAttributes );
					} ) ) ) : null,
					el( c.Disabled, { key: 'p' }, el( SSR, { block: name, attributes: props.attributes, EmptyResponsePlaceholder: function () {
						return el( c.Placeholder, { label: block.title, instructions: 'Nothing to show right now: this block fills itself from the Empire data.' } );
					} } ) )
				] );
			},
			save: function () { return null; }
		} ) );
	} );
}( window.wp ) );
