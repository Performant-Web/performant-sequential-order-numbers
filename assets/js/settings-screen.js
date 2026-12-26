/**
 * WooCommerce → Order Numbers (SPEC F1, §9 Admin UI). Plain JavaScript on the wp.* globals: no build step.
 * @param {Object} wp The WordPress globals (wp.element, wp.components, wp.apiFetch, wp.i18n).
 */
( function ( wp ) {
	const {
		createElement: el,
		useState,
		useEffect,
		useRef,
		createRoot,
		render,
	} = wp.element;
	const {
		TextControl,
		CheckboxControl,
		Button,
		Notice,
		Spinner,
		Card,
		CardHeader,
		CardBody,
	} = wp.components;
	const apiFetch = wp.apiFetch;
	const { __, sprintf } = wp.i18n;

	const PATH = '/performant-sequential-order-numbers/v1/settings';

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
			return __(
				'There are no WooCommerce orders on this site yet.',
				'performant-sequential-order-numbers'
			);
		}
		return sprintf(
			/* translators: %d: the highest WooCommerce order id. */
			__(
				'The highest WooCommerce order id on this site is %d.',
				'performant-sequential-order-numbers'
			),
			highestId
		);
	}

	function errorText( error ) {
		return (
			( error && error.message ) ||
			__(
				'Something went wrong. Try again.',
				'performant-sequential-order-numbers'
			)
		);
	}

	function line( text ) {
		return el( 'p', { style: { margin: '0 0 4px' } }, text );
	}

	function warningNotice( warning, gaveUp ) {
		const orders = 'gave_up' === warning.code ? gaveUp : [];
		return el(
			Notice,
			{
				key: warning.code,
				status: 'red' === warning.level ? 'error' : 'warning',
				isDismissible: false,
			},
			el( 'p', null, warning.message ),
			orders.length > 0 &&
				el(
					'ul',
					null,
					orders.map( ( order ) =>
						el(
							'li',
							{ key: order.order_id },
							el(
								'a',
								{ href: order.edit_url },
								sprintf(
									/* translators: %d: order id. */
									__(
										'Order #%d',
										'performant-sequential-order-numbers'
									),
									order.order_id
								)
							)
						)
					)
				),
			el( 'p', null, warning.fix ),
			el(
				'p',
				null,
				el(
					'a',
					{
						href: warning.learn_more,
						target: '_blank',
						rel: 'noopener noreferrer',
					},
					__( 'Learn more', 'performant-sequential-order-numbers' )
				)
			)
		);
	}

	function StatusBlock( { status } ) {
		const waiting = status.waiting_capped
			? __( '500 or more', 'performant-sequential-order-numbers' )
			: String( status.waiting );
		const storage = status.hpos
			? __( 'HPOS', 'performant-sequential-order-numbers' )
			: __( 'posts (legacy)', 'performant-sequential-order-numbers' );
		const engine =
			status.engine ||
			__( 'unknown', 'performant-sequential-order-numbers' );
		const notices = status.warnings.map( ( warning ) =>
			warningNotice( warning, status.gave_up )
		);
		const noProblems = el(
			'p',
			null,
			__( 'No problems found.', 'performant-sequential-order-numbers' )
		);
		return el(
			'div',
			{ style: { maxWidth: '480px', marginTop: '24px' } },
			el(
				Card,
				null,
				el(
					CardHeader,
					null,
					el(
						'strong',
						null,
						__( 'Status', 'performant-sequential-order-numbers' )
					)
				),
				el(
					CardBody,
					null,
					line(
						sprintf(
							/* translators: %d: a number. */
							__(
								'Last number given: %d',
								'performant-sequential-order-numbers'
							),
							status.last_number
						)
					),
					line(
						sprintf(
							/* translators: %d: a number. */
							__(
								'Next number: %d',
								'performant-sequential-order-numbers'
							),
							status.next_number
						)
					),
					line(
						sprintf(
							/* translators: %s: a database storage engine. */
							__(
								'Storage engine: %s',
								'performant-sequential-order-numbers'
							),
							engine
						)
					),
					line(
						sprintf(
							/* translators: %s: HPOS or posts (legacy). */
							__(
								'Order storage: %s',
								'performant-sequential-order-numbers'
							),
							storage
						)
					),
					line(
						sprintf(
							/* translators: %s: a count. */
							__(
								'Paid orders without a number: %s',
								'performant-sequential-order-numbers'
							),
							waiting
						)
					)
				)
			),
			notices.length ? notices : noProblems
		);
	}

	function Screen() {
		const [ loaded, setLoaded ] = useState( null );
		const [ form, setForm ] = useState( null );
		const [ loadError, setLoadError ] = useState( null );
		const [ saveError, setSaveError ] = useState( null );
		const [ saved, setSaved ] = useState( false );
		const [ busy, setBusy ] = useState( false );
		const fields = {
			prefix: useRef(),
			next_number: useRef(),
			min_digits: useRef(),
		};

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
			return ( value ) =>
				setForm( Object.assign( {}, form, { [ name ]: value } ) );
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
					const field =
						error && error.data && fields[ error.data.field ];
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
				el(
					Button,
					{ variant: 'secondary', onClick: load },
					__( 'Try again', 'performant-sequential-order-numbers' )
				)
			);
		}
		if ( ! loaded || ! form ) {
			return el( Spinner );
		}

		return el(
			wp.element.Fragment,
			null,
			el(
				'form',
				{ onSubmit: save, style: { maxWidth: '480px' } },
				saveError &&
					el(
						Notice,
						{ status: 'error', isDismissible: false },
						saveError
					),
				saved &&
					el(
						Notice,
						{
							status: 'success',
							isDismissible: true,
							onRemove: () => setSaved( false ),
						},
						__(
							'Settings saved.',
							'performant-sequential-order-numbers'
						)
					),
				el( TextControl, {
					label: __(
						'Prefix',
						'performant-sequential-order-numbers'
					),
					value: form.prefix,
					onChange: set( 'prefix' ),
					ref: fields.prefix,
					help: __(
						'Orders that already have a number keep it. A new prefix is used for orders numbered after you save.',
						'performant-sequential-order-numbers'
					),
					__nextHasNoMarginBottom: true,
					__next40pxDefaultSize: true,
				} ),
				el( 'br' ),
				el( TextControl, {
					label: __(
						'Next number',
						'performant-sequential-order-numbers'
					),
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
					label: __(
						'Minimum digits',
						'performant-sequential-order-numbers'
					),
					value: form.min_digits,
					onChange: set( 'min_digits' ),
					ref: fields.min_digits,
					inputMode: 'numeric',
					help: __(
						'Numbers shorter than this get leading zeros. Example: 7 with 4 digits shows as 0007.',
						'performant-sequential-order-numbers'
					),
					__nextHasNoMarginBottom: true,
					__next40pxDefaultSize: true,
				} ),
				el( 'br' ),
				el( CheckboxControl, {
					label: __(
						'Keep the settings and log when the plugin is deleted',
						'performant-sequential-order-numbers'
					),
					checked: form.keep_data,
					onChange: set( 'keep_data' ),
					__nextHasNoMarginBottom: true,
				} ),
				el( 'br' ),
				el(
					Button,
					{
						variant: 'primary',
						type: 'submit',
						isBusy: busy,
						disabled: busy,
						__next40pxDefaultSize: true,
					},
					__( 'Save', 'performant-sequential-order-numbers' )
				)
			),
			loaded.status && el( StatusBlock, { status: loaded.status } )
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
