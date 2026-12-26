import { test, expect } from '@wordpress/e2e-test-utils-playwright';

// SPEC §12 `status-block`: the status block on WooCommerce → Order Numbers (F9).
const SCREEN = '/wp-admin/admin.php?page=perfson-order-numbers';
const ROUTE = '/performant-sequential-order-numbers/v1/settings';

test.describe( 'Status block', () => {
	test.afterAll( async ( { requestUtils } ) => {
		await requestUtils.rest( { method: 'POST', path: ROUTE, data: { prefix: '' } } );
	} );

	test( 'shows the empty-prefix warning, and it goes when a prefix is saved', async ( { page, requestUtils } ) => {
		await requestUtils.rest( { method: 'POST', path: ROUTE, data: { prefix: '' } } );
		const { next_number: next } = await requestUtils.rest< { next_number: number } >( { path: ROUTE } );

		await page.goto( SCREEN );
		const screen = page.locator( '#perfson-settings' );
		await expect( screen.getByText( `Next number: ${ next }`, { exact: true } ) ).toBeVisible();
		await expect( screen.getByText( 'Storage engine: InnoDB' ) ).toBeVisible();
		await expect( screen.getByText( 'A prefix keeps them apart.' ) ).toBeVisible();
		await expect( screen.getByRole( 'link', { name: 'Learn more' } ) ).toBeVisible();

		await page.getByLabel( 'Prefix' ).fill( 'WEB-' );
		await page.getByRole( 'button', { name: 'Save' } ).click();
		await expect( screen.getByText( 'Settings saved.' ) ).toBeVisible();
		await expect( screen.getByText( 'A prefix keeps them apart.' ) ).toHaveCount( 0 );
		await expect( screen.getByText( 'No problems found.' ) ).toBeVisible();
	} );
} );
