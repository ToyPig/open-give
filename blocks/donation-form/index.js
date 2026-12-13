/**
 * Donation form block. Plain JavaScript, no build step: the form itself is
 * rendered by PHP, and the editor shows a live server-rendered preview.
 *
 * Every setting is blank by default, which means "use the default from
 * Donations → Settings".
 */
( function ( wp ) {
	var el = wp.element.createElement;
	var Fragment = wp.element.Fragment;
	var __ = wp.i18n.__;
	var be = wp.blockEditor;
	var c = wp.components;
	var useSelect = wp.data.useSelect;
	var ServerSideRender = wp.serverSideRender;
	var data = window.openGiveEditor || { defaults: {}, frequencies: {}, settingsUrl: '' };

	var useDefault = __( 'Use default', 'open-give' );

	function triState( label, value, onChange ) {
		return el( c.SelectControl, {
			label: label,
			value: value,
			options: [
				{ label: useDefault, value: '' },
				{ label: __( 'Yes', 'open-give' ), value: 'yes' },
				{ label: __( 'No', 'open-give' ), value: 'no' },
			],
			onChange: onChange,
			__nextHasNoMarginBottom: true,
			__next40pxDefaultSize: true,
		} );
	}

	function text( label, value, onChange, placeholder, help ) {
		return el( c.TextControl, {
			label: label,
			value: value,
			placeholder: placeholder || '',
			help: help,
			onChange: onChange,
			__nextHasNoMarginBottom: true,
			__next40pxDefaultSize: true,
		} );
	}

	function Edit( props ) {
		var a = props.attributes;
		var set = props.setAttributes;

		var pages = useSelect( function ( select ) {
			return select( 'core' ).getEntityRecords( 'postType', 'page', { per_page: 100, status: 'publish', _fields: 'id,title' } );
		}, [] );

		var pageOptions = [ { label: useDefault, value: '' } ].concat(
			( pages || [] ).map( function ( page ) {
				return { label: page.title && page.title.rendered ? page.title.rendered : '#' + page.id, value: String( page.id ) };
			} )
		);

		var freqKeys = Object.keys( data.frequencies );
		var chosen = a.frequencies || [];

		function toggleFrequency( key, on ) {
			var next = freqKeys.filter( function ( k ) {
				return k === key ? on : chosen.indexOf( k ) !== -1;
			} );
			set( { frequencies: next } );
		}

		var inspector = el(
			be.InspectorControls,
			null,
			el(
				c.PanelBody,
				{ title: __( 'Amounts', 'open-give' ) },
				text( __( 'Preset amounts', 'open-give' ), a.amounts, function ( v ) { set( { amounts: v } ); }, data.defaults.amounts, __( 'Separate with commas. Leave blank for the default.', 'open-give' ) ),
				text( __( 'Selected amount', 'open-give' ), a.defaultAmount, function ( v ) { set( { defaultAmount: v } ); }, data.defaults.defaultAmount ),
				triState( __( 'Allow a custom amount', 'open-give' ), a.allowCustom, function ( v ) { set( { allowCustom: v } ); } ),
				text( __( 'Minimum custom amount', 'open-give' ), a.minAmount, function ( v ) { set( { minAmount: v } ); }, data.defaults.minAmount )
			),
			el(
				c.PanelBody,
				{ title: __( 'Frequency', 'open-give' ), initialOpen: false },
				el( 'p', { className: 'components-base-control__help' }, __( 'Tick none to use the default.', 'open-give' ) ),
				freqKeys.map( function ( key ) {
					return el( c.CheckboxControl, {
						key: key,
						label: data.frequencies[ key ],
						checked: chosen.indexOf( key ) !== -1,
						onChange: function ( on ) { toggleFrequency( key, on ); },
						__nextHasNoMarginBottom: true,
					} );
				} ),
				el( c.SelectControl, {
					label: __( 'Selected first', 'open-give' ),
					value: a.defaultFrequency,
					options: [ { label: useDefault, value: '' } ].concat(
						freqKeys.map( function ( key ) {
							return { label: data.frequencies[ key ], value: key };
						} )
					),
					onChange: function ( v ) { set( { defaultFrequency: v } ); },
					__nextHasNoMarginBottom: true,
					__next40pxDefaultSize: true,
				} )
			),
			el(
				c.PanelBody,
				{ title: __( 'Options', 'open-give' ), initialOpen: false },
				triState( __( 'Offer to cover the processing fee', 'open-give' ), a.coverFee, function ( v ) { set( { coverFee: v } ); } ),
				text( __( 'Button text', 'open-give' ), a.buttonText, function ( v ) { set( { buttonText: v } ); }, data.defaults.buttonText ),
				el( c.SelectControl, {
					label: __( 'Thank-you page', 'open-give' ),
					value: a.thankYouPage,
					options: pageOptions,
					onChange: function ( v ) { set( { thankYouPage: v } ); },
					__nextHasNoMarginBottom: true,
					__next40pxDefaultSize: true,
				} ),
				data.settingsUrl
					? el( 'p', null, el( 'a', { href: data.settingsUrl, target: '_blank', rel: 'noreferrer' }, __( 'Change the defaults in Donations → Settings', 'open-give' ) ) )
					: null
			)
		);

		return el(
			Fragment,
			null,
			inspector,
			el(
				'div',
				be.useBlockProps(),
				el( c.Disabled, null, el( ServerSideRender, { block: 'opengive/donation-form', attributes: a } ) )
			)
		);
	}

	wp.blocks.registerBlockType( 'opengive/donation-form', {
		edit: Edit,
		save: function () {
			return null;
		},
	} );
} )( window.wp );
