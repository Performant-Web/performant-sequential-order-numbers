import { test, expect } from '@wordpress/e2e-test-utils-playwright';

// SPEC §12 `preview`: the next label on the settings screen (F14).
const SCREEN = '/wp-admin/admin.php?page=perfson-order-numbers';
const ROUTE = '/performant-sequential-order-numbers/v1/settings';

// Matches the route with pretty permalinks (/wp-json/...) or without (?rest_route=%2F...).
const SETTINGS_URL = /performant-sequential-order-numbers(%2F|\/)v1(%2F|\/)settings/;

test.describe( 'Preview', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await requestUtils.rest( { method: 'POST', path: ROUTE, data: { prefix: 'WEB-', suffix: '', date_format: 'none', date_separator: '', min_digits: 4, increment: 1 } } );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await requestUtils.rest( { method: 'POST', path: ROUTE, data: { prefix: '', suffix: '', min_digits: 1 } } );
	} );

	test( 'shows the saved and the unsaved next number, and the errors', async ( { page, requestUtils } ) => {
		const stored = await requestUtils.rest< { preview: string } >( { path: ROUTE } );
		const root = page.locator( '#perfson-settings' );

		await page.goto( SCREEN );
		await expect( root.getByText( `The next order will be numbered ${ stored.preview }.` ) ).toBeVisible();

		await page.getByLabel( 'Suffix' ).fill( '-W' );
		await expect( root.getByText( `After you save, the next order will be numbered ${ stored.preview }-W.` ) ).toBeVisible();

		await page.getByLabel( 'Suffix' ).fill( 'W<' );
		await expect( root.getByText( /After you save/ ) ).toHaveCount( 0 );
		await expect( root.getByText( 'The suffix can only use letters, digits, spaces and - _ / . #' ) ).toBeVisible();
	} );

	test( 'a failed read shows the error and Retry', async ( { page } ) => {
		const root = page.locator( '#perfson-settings' );
		await page.route( SETTINGS_URL, ( route ) => route.fulfill( { status: 500, contentType: 'application/json', body: JSON.stringify( { code: 'x', message: 'Broken.' } ) } ) );

		await page.goto( SCREEN );
		await expect( root.getByText( 'Broken.' ) ).toBeVisible();

		await page.unroute( SETTINGS_URL );
		await root.getByRole( 'button', { name: 'Retry' } ).click();
		await expect( root.getByText( /The next order will be numbered/ ) ).toBeVisible();
	} );
} );
