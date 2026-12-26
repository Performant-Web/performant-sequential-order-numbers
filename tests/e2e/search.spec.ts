import { test, expect } from '@wordpress/e2e-test-utils-playwright';

// SPEC §12 `search`: the orders-list search finds an order by its label (F5).
test.describe( 'Orders list search', () => {
	const ids: number[] = [];

	test.beforeAll( async ( { requestUtils } ) => {
		// Pending orders are never numbered (SPEC §7), so the labels set here stay as written.
		for ( const label of [ 'WEB-1041', 'WEB-1042' ] ) {
			const order = await requestUtils.rest< { id: number } >( {
				method: 'POST',
				path: '/wc/v3/orders',
				data: { status: 'pending', meta_data: [ { key: '_perfson_label', value: label } ] },
			} );
			ids.push( order.id );
		}
	} );

	test.afterAll( async ( { requestUtils } ) => {
		for ( const id of ids ) {
			await requestUtils.rest( { method: 'DELETE', path: `/wc/v3/orders/${ id }`, params: { force: true } } );
		}
	} );

	test( 'typing a label shows only that order', async ( { page } ) => {
		// WooCommerce sends this URL to the posts list when HPOS is off, so it works on both storages.
		await page.goto( '/wp-admin/admin.php?page=wc-orders' );
		await page.getByRole( 'searchbox', { name: /Search/ } ).fill( 'WEB-1042' );
		await page.keyboard.press( 'Enter' );
		await page.waitForURL( /[?&]s=WEB-1042/ );

		const rows = page.locator( '#the-list tr' ).filter( { hasNot: page.locator( '.no-items' ) } );
		await expect( rows ).toHaveCount( 1 );
		await expect( rows.first() ).toContainText( 'WEB-1042' );
	} );
} );
