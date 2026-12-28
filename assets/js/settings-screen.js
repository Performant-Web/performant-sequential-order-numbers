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
		SelectControl,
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

	// The refusals that show under their field when saving (F15).
	const RESET_FIELDS = [
		'reset',
		'date_format',
		'date_separator',
		'reset_start',
	];

	function toForm( data ) {
		return {
			prefix: data.prefix,
			suffix: data.suffix,
			date_format: data.date_format,
			date_separator: data.date_separator,
			increment: String( data.increment ),
			next_number: String( data.next_number ),
			min_digits: String( data.min_digits ),
			reset: data.reset,
			reset_start: String( data.reset_start ),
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

	function options( pairs ) {
		return pairs.map( ( pair ) => ( {
			label: pair[ 0 ],
			value: pair[ 1 ],
		} ) );
	}

	function dateOptions() {
		return options( [
			[ __( 'None', 'performant-sequential-order-numbers' ), 'none' ],
			[ 'YYYY', 'Y' ],
			[ 'YY', 'y' ],
			[ 'YYYYMM', 'Ym' ],
			[ 'YYMM', 'ym' ],
			[ 'YYYYMMDD', 'Ymd' ],
			[ 'YYMMDD', 'ymd' ],
		] );
	}

	function separatorOptions() {
		return options( [
			[ __( 'None', 'performant-sequential-order-numbers' ), '' ],
			[ '-', '-' ],
			[ '_', '_' ],
			[ '/', '/' ],
			[ '.', '.' ],
		] );
	}

	function resetOptions() {
		return options( [
			[ __( 'None', 'performant-sequential-order-numbers' ), 'none' ],
			[ __( 'Yearly', 'performant-sequential-order-numbers' ), 'yearly' ],
			[
				__( 'Monthly', 'performant-sequential-order-numbers' ),
				'monthly',
			],
			[ __( 'Daily', 'performant-sequential-order-numbers' ), 'daily' ],
		] );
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

	// The form values as query arguments; an untouched Next number is left out (a new increment would make it too low).
	function unsavedPath( form, loaded ) {
		const args = Object.assign( {}, form );
		delete args.keep_data;
		delete args.reset;
		delete args.reset_start;
		if ( args.next_number === String( loaded.next_number ) ) {
			delete args.next_number;
		}
		const query = Object.keys( args )
			.map(
				( key ) =>
					encodeURIComponent( key ) +
					'=' +
					encodeURIComponent( args[ key ] )
			)
			.join( '&' );
		return PATH + '?' + query;
	}

	function differs( form, loaded ) {
		const base = toForm( loaded );
		return Object.keys( base ).some(
			( key ) => base[ key ] !== form[ key ]
		);
	}

	function previewLines( loaded, unsaved ) {
		const lines = [];
		if ( loaded.preview ) {
			lines.push(
				el(
					'p',
					{ key: 'saved', className: 'perfson-preview' },
					sprintf(
						/* translators: %s: an order number such as WEB-0001. */
						__(
							'The next order will be numbered %s.',
							'performant-sequential-order-numbers'
						),
						loaded.preview
					)
				)
			);
		}
		if ( unsaved && unsaved.preview_unsaved ) {
			lines.push(
				el(
					'p',
					{ key: 'unsaved', className: 'perfson-preview-unsaved' },
					sprintf(
						/* translators: %s: an order number such as WEB-0001. */
						__(
							'After you save, the next order will be numbered %s.',
							'performant-sequential-order-numbers'
						),
						unsaved.preview_unsaved
					)
				)
			);
		}
		return lines;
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
		const [ saveField, setSaveField ] = useState( null );
		const [ saved, setSaved ] = useState( false );
		const [ busy, setBusy ] = useState( false );
		const [ unsaved, setUnsaved ] = useState( null );
		const fields = {
			prefix: useRef(),
			suffix: useRef(),
			date_format: useRef(),
			date_separator: useRef(),
			increment: useRef(),
			next_number: useRef(),
			min_digits: useRef(),
			reset: useRef(),
			reset_start: useRef(),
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

		// The preview of what is typed, 300 ms after the last change; nothing is saved.
		useEffect( () => {
			if ( ! loaded || ! form || ! differs( form, loaded ) ) {
				setUnsaved( null );
				return undefined;
			}
			let current = true;
			const timer = setTimeout( () => {
				apiFetch( { path: unsavedPath( form, loaded ) } )
					.then( ( data ) => current && setUnsaved( data ) )
					.catch( () => current && setUnsaved( null ) );
			}, 300 );
			return () => {
				current = false;
				clearTimeout( timer );
			};
		}, [ form, loaded ] );

		function fieldError( name ) {
			const errors = unsaved && unsaved.preview_errors;
			const text =
				errors && errors[ name ]
					? errors[ name ]
					: saveField && saveField.name === name && saveField.text;
			return text
				? el(
						'p',
						{
							className: 'perfson-field-error',
							style: { color: '#cc1818', margin: '4px 0 0' },
						},
						text
					)
				: null;
		}

		function set( name ) {
			return ( value ) =>
				setForm( Object.assign( {}, form, { [ name ]: value } ) );
		}

		function save( event ) {
			event.preventDefault();
			setBusy( true );
			setSaved( false );
			setSaveError( null );
			setSaveField( null );
			// An untouched Next number is "no change": a new increment would make the shown number too low.
			const body = Object.assign( {}, form );
			if ( body.next_number === String( loaded.next_number ) ) {
				delete body.next_number;
			}
			apiFetch( { path: PATH, method: 'POST', data: body } )
				.then( ( data ) => {
					setLoaded( data );
					setForm( toForm( data ) );
					setSaved( true );
				} )
				.catch( ( error ) => {
					const name = error && error.data && error.data.field;
					if ( name && RESET_FIELDS.includes( name ) ) {
						setSaveField( { name, text: errorText( error ) } );
					}
					setSaveError( errorText( error ) );
					const field = name && fields[ name ];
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
					__( 'Retry', 'performant-sequential-order-numbers' )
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
				fieldError( 'prefix' ),
				el( 'br' ),
				el( TextControl, {
					label: __(
						'Suffix',
						'performant-sequential-order-numbers'
					),
					value: form.suffix,
					onChange: set( 'suffix' ),
					ref: fields.suffix,
					help: __(
						'Orders that already have a number keep it. A new suffix is used for orders numbered after you save.',
						'performant-sequential-order-numbers'
					),
					__nextHasNoMarginBottom: true,
					__next40pxDefaultSize: true,
				} ),
				fieldError( 'suffix' ),
				el( 'br' ),
				el( SelectControl, {
					label: __( 'Date', 'performant-sequential-order-numbers' ),
					value: form.date_format,
					options: dateOptions(),
					onChange: set( 'date_format' ),
					ref: fields.date_format,
					help: __(
						'The date is the day the number is given.',
						'performant-sequential-order-numbers'
					),
					__nextHasNoMarginBottom: true,
					__next40pxDefaultSize: true,
				} ),
				fieldError( 'date_format' ),
				el( 'br' ),
				el( SelectControl, {
					label: __(
						'Separator',
						'performant-sequential-order-numbers'
					),
					value: form.date_separator,
					options: separatorOptions(),
					onChange: set( 'date_separator' ),
					ref: fields.date_separator,
					disabled: 'none' === form.date_format,
					__nextHasNoMarginBottom: true,
					__next40pxDefaultSize: true,
				} ),
				fieldError( 'date_separator' ),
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
				fieldError( 'next_number' ),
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
				fieldError( 'min_digits' ),
				el( 'br' ),
				el( TextControl, {
					label: __(
						'Increment',
						'performant-sequential-order-numbers'
					),
					value: form.increment,
					onChange: set( 'increment' ),
					ref: fields.increment,
					inputMode: 'numeric',
					help: __(
						"Each order's number is this much higher than the one before. Orders that already have a number keep it.",
						'performant-sequential-order-numbers'
					),
					__nextHasNoMarginBottom: true,
					__next40pxDefaultSize: true,
				} ),
				fieldError( 'increment' ),
				el( 'br' ),
				el( SelectControl, {
					label: __( 'Reset', 'performant-sequential-order-numbers' ),
					value: form.reset,
					options: resetOptions(),
					onChange: set( 'reset' ),
					ref: fields.reset,
					help: __(
						'The number goes back to Start when the year, month or day of the date changes. Needs a date at least as fine as the reset, and a separator.',
						'performant-sequential-order-numbers'
					),
					__nextHasNoMarginBottom: true,
					__next40pxDefaultSize: true,
				} ),
				fieldError( 'reset' ),
				el( 'br' ),
				el( TextControl, {
					label: __( 'Start', 'performant-sequential-order-numbers' ),
					value: form.reset_start,
					onChange: set( 'reset_start' ),
					ref: fields.reset_start,
					inputMode: 'numeric',
					help: __(
						'Used at the next reset. Changing it does not change the next number now.',
						'performant-sequential-order-numbers'
					),
					__nextHasNoMarginBottom: true,
					__next40pxDefaultSize: true,
				} ),
				fieldError( 'reset_start' ),
				el( 'br' ),
				previewLines( loaded, unsaved ),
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
