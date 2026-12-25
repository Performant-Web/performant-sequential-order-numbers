/**
 * WooCommerce → Order Numbers (SPEC F1, §9 Admin UI). Plain JavaScript on the wp.* globals: no build step.
 */
( function ( wp ) {
	const { createElement: el, useState, useEffect, useRef, createRoot, render } = wp.element;
	const { TextControl, CheckboxControl, Button, Notice, Spinner } = wp.components;
	const apiFetch = wp.apiFetch;
	const { __, sprintf } = wp.i18n;

	const PATH = '/performant-sequential-order-numbers/v1/settings';
	const DOMAIN = 'performant-sequential-order-numbers';

	function toForm( data ) {
		return {
			prefix: data.prefix,
			next_number: String( data.next_number ),
			min_digits: String( data.min_digits ),
			keep_data: !! data.keep_data,
		};
	}

	function hint( highestId ) {
		if ( null === highestId || undefined === highestId ) {
			return __( 'There are no WooCommerce orders on this site yet.', DOMAIN );
		}
		/* translators: %d: the highest WooCommerce order id. */
		return sprintf( __( 'The highest WooCommerce order id on this site is %d.', DOMAIN ), highestId );
	}

	function errorText( error ) {
		return ( error && error.message ) || __( 'Something went wrong. Try again.', DOMAIN );
	}

	function Screen() {
		const [ loaded, setLoaded ] = useState( null );
		const [ form, setForm ] = useState( null );
		const [ loadError, setLoadError ] = useState( null );
		const [ saveError, setSaveError ] = useState( null );
		const [ saved, setSaved ] = useState( false );
		const [ busy, setBusy ] = useState( false );
		const fields = { prefix: useRef(), next_number: useRef(), min_digits: useRef() };

		function load() {
			setLoadError( null );
			setLoaded( null );
			apiFetch( { path: PATH } )
				.then( ( data ) => {
					setLoaded( data );
					setForm( toForm( data ) );
				} )
				.catch( ( error ) => setLoadError( errorText( error ) ) );
		}

		useEffect( load, [] );

		function set( name ) {
			return ( value ) => setForm( Object.assign( {}, form, { [ name ]: value } ) );
		}

		function save( event ) {
			event.preventDefault();
			setBusy( true );
			setSaved( false );
			setSaveError( null );
			apiFetch( { path: PATH, method: 'POST', data: form } )
				.then( ( data ) => {
					setLoaded( data );
					setForm( toForm( data ) );
					setSaved( true );
				} )
				.catch( ( error ) => {
					setSaveError( errorText( error ) );
					const field = error && error.data && fields[ error.data.field ];
					if ( field && field.current ) {
						field.current.focus();
					}
				} )
				.finally( () => setBusy( false ) );
		}

		if ( loadError ) {
			return el(
				Notice,
				{ status: 'error', isDismissible: false },
				el( 'p', null, loadError ),
				el( Button, { variant: 'secondary', onClick: load }, __( 'Try again', DOMAIN ) )
			);
		}
		if ( ! loaded || ! form ) {
			return el( Spinner );
		}

		return el(
			'form',
			{ onSubmit: save, style: { maxWidth: '480px' } },
			saveError && el( Notice, { status: 'error', isDismissible: false }, saveError ),
			saved &&
				el(
					Notice,
					{ status: 'success', isDismissible: true, onRemove: () => setSaved( false ) },
					__( 'Settings saved.', DOMAIN )
				),
			el( TextControl, {
				label: __( 'Prefix', DOMAIN ),
				value: form.prefix,
				onChange: set( 'prefix' ),
				ref: fields.prefix,
				help: __(
					'Orders that already have a number keep it. A new prefix is used for orders numbered after you save.',
					DOMAIN
				),
				__nextHasNoMarginBottom: true,
				__next40pxDefaultSize: true,
			} ),
			el( 'br' ),
			el( TextControl, {
				label: __( 'Next number', DOMAIN ),
				value: form.next_number,
				onChange: set( 'next_number' ),
				ref: fields.next_number,
				inputMode: 'numeric',
				help: hint( loaded.highest_order_id ),
				__nextHasNoMarginBottom: true,
				__next40pxDefaultSize: true,
			} ),
			el( 'br' ),
			el( TextControl, {
				label: __( 'Minimum digits', DOMAIN ),
				value: form.min_digits,
				onChange: set( 'min_digits' ),
				ref: fields.min_digits,
				inputMode: 'numeric',
				help: __( 'Numbers shorter than this get leading zeros. Example: 7 with 4 digits shows as 0007.', DOMAIN ),
				__nextHasNoMarginBottom: true,
				__next40pxDefaultSize: true,
			} ),
			el( 'br' ),
			el( CheckboxControl, {
				label: __( 'Keep the settings and log when the plugin is deleted', DOMAIN ),
				checked: form.keep_data,
				onChange: set( 'keep_data' ),
				__nextHasNoMarginBottom: true,
			} ),
			el( 'br' ),
			el(
				Button,
				{ variant: 'primary', type: 'submit', isBusy: busy, disabled: busy, __next40pxDefaultSize: true },
				__( 'Save', DOMAIN )
			)
		);
	}

	function mount() {
		const root = document.getElementById( 'perfson-settings' );
		if ( ! root ) {
			return;
		}
		if ( createRoot ) {
			createRoot( root ).render( el( Screen ) );
		} else {
			render( el( Screen ), root );
		}
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', mount );
	} else {
		mount();
	}
} )( window.wp );
