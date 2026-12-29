import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { RequestUtils } from '@wordpress/e2e-test-utils-playwright';

// SPEC §12 `settings`: the screen's main flow, WooCommerce → Order Numbers (F1).
const SCREEN = '/wp-admin/admin.php?page=perfson-order-numbers';
const ROUTE = '/performant-sequential-order-numbers/v1/settings';

type Settings = {
	prefix: string;
	next_number: number;
	min_digits: number;
	suffix: string;
	date_format: string;
	date_separator: string;
	increment: number;
	last_number: number;
	highest_order_id: number | null;
};

const settings = ( requestUtils: RequestUtils ) => requestUtils.rest< Settings >( { path: ROUTE } );
const saveSettings = ( requestUtils: RequestUtils, data: Record< string, unknown > ) =>
	requestUtils.rest< Settings >( { method: 'POST', path: ROUTE, data } );

// The counter only goes up (SPEC §7), so the tests run in order and later ones allow for an earlier run.
test.describe.configure( { mode: 'serial' } );

test.describe( 'Settings screen', () => {
	let orderId: number;

	test.beforeAll( async ( { requestUtils } ) => {
		// A pending order: it has an id for the hint but is never numbered (SPEC §7).
		const order = await requestUtils.rest< { id: number } >( {
			method: 'POST',
			path: '/wc/v3/orders',
			data: { status: 'pending' },
		} );
		orderId = order.id;
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await saveSettings( requestUtils, { prefix: '', min_digits: 1 } );
		// Reset the v0.2 fields here, not at the end of their test, so a failure there cannot leak state to later specs.
		await saveSettings( requestUtils, { suffix: '', date_format: 'none', date_separator: '', increment: 1, reset: 'none', reset_start: 1 } );
		await requestUtils.rest( { method: 'DELETE', path: `/wc/v3/orders/${ orderId }`, params: { force: true } } );
	} );

	test( 'shows the stored settings and the hint', async ( { page, requestUtils } ) => {
		// Read the stored values rather than assume defaults: the counter is never lowered (SPEC §7), so an
		// earlier run may have raised it. The defaults are proved by RoutesTest on a new site.
		const stored = await settings( requestUtils );

		await page.goto( SCREEN );
		await expect( page.getByRole( 'heading', { name: 'Order Numbers', level: 1 } ) ).toBeVisible();
		await expect( page.getByLabel( 'Prefix' ) ).toHaveValue( stored.prefix );
		await expect( page.getByLabel( 'Next number' ) ).toHaveValue( String( stored.next_number ) );
		await expect( page.getByLabel( 'Minimum digits' ) ).toHaveValue( String( stored.min_digits ) );
		await expect( page.locator( '#perfson-settings' ).getByText( `The highest WooCommerce order id on this site is ${ stored.highest_order_id }.` ) ).toBeVisible();
	} );

	test( 'saves prefix, next number and minimum digits', async ( { page, requestUtils } ) => {
		const next = String( Math.max( 1001, ( await settings( requestUtils ) ).next_number ) );

		await page.goto( SCREEN );
		await page.getByLabel( 'Prefix' ).fill( 'WEB-' );
		await page.getByLabel( 'Next number' ).fill( next );
		await page.getByLabel( 'Minimum digits' ).fill( '1' );
		await page.getByRole( 'button', { name: 'Save' } ).click();
		await expect( page.locator( '#perfson-settings' ).getByText( 'Settings saved.' ) ).toBeVisible();

		await page.reload();
		await expect( page.getByLabel( 'Prefix' ) ).toHaveValue( 'WEB-' );
		await expect( page.getByLabel( 'Next number' ) ).toHaveValue( next );
		await expect( page.getByLabel( 'Minimum digits' ) ).toHaveValue( '1' );
	} );

	test( 'refuses a number already given and keeps what was typed', async ( { page, requestUtils } ) => {
		if ( ( await settings( requestUtils ) ).last_number < 1050 ) {
			await saveSettings( requestUtils, { next_number: 1051 } );
		}
		const { next_number: next } = await settings( requestUtils );

		await page.goto( SCREEN );
		const field = page.getByLabel( 'Next number' );
		await field.fill( '1040' );
		await page.getByRole( 'button', { name: 'Save' } ).click();
		await expect( page.locator( '#perfson-settings' ).getByText( `1040 or a higher number was already given. Enter ${ next } or more.` ) ).toBeVisible();
		await expect( field ).toHaveValue( '1040' );
		await expect( field ).toBeFocused();
	} );

	test( 'saves suffix, date, separator and increment, and refuses a bad suffix', async ( { page, requestUtils } ) => {
		const screen = page.locator( '#perfson-settings' );
		// Read the stored values before any edit: the suite is serial and shares state, so no factory defaults are assumed.
		const stored = await settings( requestUtils );

		await page.goto( SCREEN );
		const separator = page.getByLabel( 'Separator' );
		await expect( page.getByLabel( 'Suffix' ) ).toHaveValue( stored.suffix );
		await expect( page.getByLabel( 'Date' ) ).toHaveValue( stored.date_format );
		await expect( separator ).toHaveValue( stored.date_separator );
		await expect( page.getByLabel( 'Increment' ) ).toHaveValue( String( stored.increment ) );
		// Separator does nothing without a date (SPEC F12), so it is disabled while Date is None.
		if ( stored.date_format === 'none' ) {
			await expect( separator ).toBeDisabled();
		} else {
			await expect( separator ).toBeEnabled();
		}

		await page.getByLabel( 'Date' ).selectOption( 'none' );
		await expect( separator ).toBeDisabled();

		await page.getByLabel( 'Suffix' ).fill( '-W' );
		await page.getByLabel( 'Date' ).selectOption( { label: 'YYYYMM' } );
		await separator.selectOption( { label: '-' } );
		await page.getByLabel( 'Increment' ).fill( '10' );
		await page.getByRole( 'button', { name: 'Save' } ).click();
		await expect( screen.getByText( 'Settings saved.' ) ).toBeVisible();

		await page.reload();
		await expect( page.getByLabel( 'Suffix' ) ).toHaveValue( '-W' );
		await expect( page.getByLabel( 'Date' ) ).toHaveValue( 'Ym' );
		await expect( separator ).toHaveValue( '-' );
		await expect( page.getByLabel( 'Increment' ) ).toHaveValue( '10' );

		await page.getByLabel( 'Suffix' ).fill( 'W<' );
		await page.getByRole( 'button', { name: 'Save' } ).click();
		await expect( screen.getByText( 'The suffix can only use letters, digits, spaces and - _ / . #' ) ).toBeVisible();
		await expect( page.getByLabel( 'Suffix' ) ).toBeFocused();
	} );

	test( 'saves a monthly reset and refuses a daily one without the day', async ( { page, requestUtils } ) => {
		const screen = page.locator( '#perfson-settings' );

		await page.goto( SCREEN );
		await page.getByLabel( 'Date' ).selectOption( { label: 'YYYYMM' } );
		await page.getByLabel( 'Separator' ).selectOption( { label: '-' } );
		await page.getByLabel( 'Reset' ).selectOption( 'monthly' );
		// Not the default 1: a Start field that is never saved would still pass with the default.
		await page.getByLabel( 'Start', { exact: true } ).fill( '5' );
		await page.getByRole( 'button', { name: 'Save' } ).click();
		await expect( screen.getByText( 'Settings saved.' ) ).toBeVisible();

		await page.reload();
		await expect( page.getByLabel( 'Date' ) ).toHaveValue( 'Ym' );
		await expect( page.getByLabel( 'Separator' ) ).toHaveValue( '-' );
		await expect( page.getByLabel( 'Reset' ) ).toHaveValue( 'monthly' );
		await expect( page.getByLabel( 'Start', { exact: true } ) ).toHaveValue( '5' );

		const before = await requestUtils.rest< Record< string, unknown > >( { path: ROUTE } );
		await page.getByLabel( 'Reset' ).selectOption( 'daily' );
		await page.getByRole( 'button', { name: 'Save' } ).click();
		await expect( screen.locator( '.perfson-field-error' ).getByText( 'A daily reset needs the day in the date.' ) ).toBeVisible();
		await expect( page.getByLabel( 'Reset' ) ).toBeFocused();
		const after = await requestUtils.rest< Record< string, unknown > >( { path: ROUTE } );
		expect( after.reset ).toBe( before.reset );
		expect( after.date_format ).toBe( before.date_format );
	} );
} );
