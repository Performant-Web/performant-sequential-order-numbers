import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { APIRequestContext, Browser } from '@playwright/test';
import { securityProbe } from '../utils/debug-log';
import { setPluginStatus } from '../utils/main-flow';
import { submitLoginForm } from '../utils/login';

// Org pain suite, security (QUALITY §3, SPEC §13): every entry point of ours refuses anonymous users,
// subscribers and requests without a valid nonce, and nothing changes. An empty plugin has none. The
// PR that adds one (a REST route, an admin-ajax or admin-post action) lists it here and adds its
// refusals: anonymous, a subscriber with their own valid nonce, and the administrator with a missing
// or wrong one. tests/e2e/fixtures/security-probe.php lists our hooks and routes, and gives a user's
// own nonce for an action (`nonce_for`).
const REST: string[] = [ '/performant-sequential-order-numbers/v1/settings' ];
const AJAX: string[] = [];
const ADMIN_POST: string[] = [];

type Probe = { ajax: string[]; admin_post: string[]; rest: string[]; nonce: string };
type Settings = { prefix: string; next_number: number };

// ?rest_route= works with or without pretty permalinks.
const SETTINGS = '/index.php?rest_route=/performant-sequential-order-numbers/v1/settings';
const ATTEMPT = { prefix: 'HACKED-', next_number: 987654, min_digits: 9, keep_data: true };
const REFUSED = [ 401, 403 ];

/** Read the settings and try to change them with this request context; both must be refused. */
async function expectRefused( api: APIRequestContext, headers: Record< string, string >, who: string ): Promise< void > {
	const read = await api.get( SETTINGS, { headers } );
	expect( REFUSED, `${ who } reads the settings` ).toContain( read.status() );
	const write = await api.post( SETTINGS, { headers, data: ATTEMPT } );
	expect( REFUSED, `${ who } saves the settings` ).toContain( write.status() );
}

/** A browser session of a user who is logged in (null: nobody), as a request context. */
async function sessionOf( browser: Browser, user: { login: string; password: string } | null ) {
	const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
	if ( user ) {
		const page = await context.newPage();
		await submitLoginForm( page, user.login, user.password );
	}
	return context;
}

test.describe( 'Org pain suite: our entry points', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		securityProbe( 'on' );
	} );

	test.afterAll( () => securityProbe( 'off' ) );

	test( 'are the ones this spec checks', async ( { page } ) => {
		const response = await page.request.get( '/wp-admin/admin-ajax.php?action=e2e_security_probe' );
		expect( response.status(), 'the security probe answers' ).toBe( 200 );
		const found = ( await response.json() ) as Probe;
		expect( found.rest, 'REST routes of ours (add them to this spec)' ).toEqual( REST );
		expect( found.ajax, 'admin-ajax actions of ours (add them to this spec)' ).toEqual( AJAX );
		expect( found.admin_post, 'admin-post actions of ours (add them to this spec)' ).toEqual( ADMIN_POST );
	} );

	test.describe( 'the settings route', () => {
		const subscriber = { login: 'perfson_e2e_subscriber', password: 'Subscriber-Pass-123!' };
		let userId: number;
		let before: Settings;

		test.beforeAll( async ( { requestUtils } ) => {
			const user = await requestUtils.rest< { id: number } >( {
				method: 'POST',
				path: '/wp/v2/users',
				data: { username: subscriber.login, email: 'perfson-e2e-subscriber@example.com', password: subscriber.password, roles: [ 'subscriber' ] },
			} );
			userId = user.id;
			before = await requestUtils.rest< Settings >( { path: '/performant-sequential-order-numbers/v1/settings' } );
		} );

		test.afterAll( async ( { requestUtils } ) => {
			await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/users/${ userId }`, params: { force: true, reassign: 1 } } );
		} );

		test.afterEach( async ( { requestUtils } ) => {
			const after = await requestUtils.rest< Settings >( { path: '/performant-sequential-order-numbers/v1/settings' } );
			expect( after.prefix, 'the prefix did not change' ).toBe( before.prefix );
			expect( after.next_number, 'the next number did not change' ).toBe( before.next_number );
		} );

		test( 'refuses an anonymous visitor', async ( { browser } ) => {
			const context = await sessionOf( browser, null );
			await expectRefused( context.request, {}, 'a visitor' );
			await context.close();
		} );

		test( 'refuses a subscriber, even with their own valid nonce', async ( { browser } ) => {
			const context = await sessionOf( browser, subscriber );
			const probe = await context.request.get( '/wp-admin/admin-ajax.php?action=e2e_security_probe&nonce_for=wp_rest' );
			const { nonce } = ( await probe.json() ) as Probe;
			expect( nonce, 'the subscriber has a nonce' ).not.toBe( '' );
			await expectRefused( context.request, { 'X-WP-Nonce': nonce }, 'a subscriber' );
			await context.close();
		} );

		test( 'refuses the administrator without a nonce or with a wrong one', async ( { page } ) => {
			await expectRefused( page.request, {}, 'the administrator without a nonce' );
			await expectRefused( page.request, { 'X-WP-Nonce': 'wrong0nonce' }, 'the administrator with a wrong nonce' );
		} );
	} );
} );
