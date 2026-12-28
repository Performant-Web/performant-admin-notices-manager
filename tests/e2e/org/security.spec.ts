import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { request as playwrightRequest, type APIRequestContext, type APIResponse } from '@playwright/test';
import { securityProbe, wpCli } from '../utils/debug-log';
import { setPluginStatus } from '../utils/main-flow';

// Org pain suite, security (QUALITY §3, SPEC §13): every entry point of ours refuses anonymous users,
// subscribers and requests without a valid nonce, and nothing changes. The PR that adds an entry
// point (a REST route, an admin-ajax or admin-post action) lists it here and adds its refusals:
// anonymous, a subscriber with their own valid nonce, and the administrator with a missing or wrong
// one. tests/e2e/fixtures/security-probe.php lists our hooks and routes, and gives a user's own nonce
// for an action (`nonce_for`).
//
// The admin-post actions are only hooked on a real admin page request, not on admin-ajax.php
// (Plugin::is_admin_request()), so the probe is asked through admin-post.php for them. Asked through
// admin-ajax.php alone, it lists none: that was the earlier false pass.
const REST: string[] = [];
const AJAX: string[] = [];
const ADMIN_POST = [ 'admin_post_perfnotices_dismiss', 'admin_post_perfnotices_restore', 'admin_post_perfnotices_save_rules' ];
const SETTINGS_PAGE = 'perfnotices';
const SUBSCRIBER = 'perfnotices_e2e_sub';
const SUBSCRIBER_PASS = 'e2e-Subscriber-pass-1';
const HASH = 'a'.repeat( 64 );
const NOTICE_ID = 'a'.repeat( 12 );

type Probe = { ajax: string[]; admin_post: string[]; rest: string[]; nonce: string };

/** What the refusals must leave alone: every list of ours in user meta, and the settings option. */
function stored(): string {
	return wpCli(
		`eval 'global $wpdb; echo wp_json_encode( array( $wpdb->get_results( "SELECT user_id, meta_key, meta_value FROM $wpdb->usermeta WHERE meta_key LIKE \\"%perfnotices%\\" ORDER BY umeta_id" ), get_option( "perfnotices_settings" ) ) );'`
	);
}

async function probe( request: APIRequestContext, url: string ): Promise< Probe > {
	const response = await request.get( url );
	expect( response.status(), 'the security probe answers' ).toBe( 200 );
	return ( await response.json() ) as Probe;
}

async function nonceFor( request: APIRequestContext, action: string ): Promise< string > {
	const found = await probe( request, `/wp-admin/admin-post.php?action=e2e_security_probe&nonce_for=${ action }` );
	expect( found.nonce ).not.toBe( '' );
	return found.nonce;
}

/** A refusal is anything but a success: a 2xx, or a redirect that says it worked. */
function expectRefused( response: APIResponse, what: string ): void {
	const location = response.headers().location ?? '';
	const worked = response.status() < 300 || /perfnotices_done=(dismissed|restored|saved)|settings-updated=true/.test( location );
	expect( worked, `${ what }: ${ response.status() } ${ location }` ).toBe( false );
}

const post = ( request: APIRequestContext, url: string, form: Record< string, string > ) =>
	request.post( url, { form, maxRedirects: 0, failOnStatusCode: false } );

const FORMS: Record< string, Record< string, string > > = {
	perfnotices_dismiss: { id: NOTICE_ID },
	perfnotices_restore: { hash: HASH },
	perfnotices_save_rules: { 'rules[plugin:akismet]': 'hidden' },
};

test.describe( 'Org pain suite: our entry points', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		securityProbe( 'on' );
		wpCli( `user delete ${ SUBSCRIBER } --yes` );
		wpCli( `user create ${ SUBSCRIBER } ${ SUBSCRIBER }@example.com --role=subscriber --user_pass=${ SUBSCRIBER_PASS }` );
	} );

	test.afterAll( () => {
		wpCli( `user delete ${ SUBSCRIBER } --yes` );
		securityProbe( 'off' );
	} );

	test( 'are the ones this spec checks', async ( { page } ) => {
		const viaAjax = await probe( page.request, '/wp-admin/admin-ajax.php?action=e2e_security_probe' );
		const viaPost = await probe( page.request, '/wp-admin/admin-post.php?action=e2e_security_probe' );
		expect( viaAjax.rest, 'REST routes of ours (add them to this spec)' ).toEqual( REST );
		expect( viaAjax.ajax, 'admin-ajax actions of ours (add them to this spec)' ).toEqual( AJAX );
		expect( viaPost.admin_post, 'admin-post actions of ours (add them to this spec)' ).toEqual( ADMIN_POST );
	} );

	for ( const action of Object.keys( FORMS ) ) {
		test( `${ action } refuses strangers and bad nonces`, async ( { page, baseURL } ) => {
			const url = `/wp-admin/admin-post.php`;
			const form = { action, ...FORMS[ action ] };
			const before = stored();

			const anonymous = await playwrightRequest.newContext( { baseURL, storageState: { cookies: [], origins: [] } } );
			expectRefused( await post( anonymous, url, form ), 'anonymous' );
			await anonymous.dispose();

			expectRefused( await post( page.request, url, form ), 'administrator, no nonce' );
			expectRefused( await post( page.request, url, { ...form, _wpnonce: 'badnonce00' } ), 'administrator, wrong nonce' );
			expect( stored(), 'nothing changed' ).toBe( before );

			// A subscriber with their own valid nonce: dismiss and restore act on their own lists only.
			const sub = await playwrightRequest.newContext( { baseURL, storageState: { cookies: [], origins: [] } } );
			await sub.post( '/wp-login.php', {
				form: { log: SUBSCRIBER, pwd: SUBSCRIBER_PASS, 'wp-submit': 'Log In', testcookie: '1' },
				headers: { Cookie: 'wordpress_test_cookie=WP%20Cookie%20check' },
				maxRedirects: 0,
				failOnStatusCode: false,
			} );
			const nonce = await nonceFor( sub, action );
			const own = await post( sub, url, { ...form, _wpnonce: nonce } );
			await sub.dispose();
			if ( action === 'perfnotices_save_rules' ) {
				expectRefused( own, 'subscriber, own nonce' );
			}
			const admin = JSON.parse( before )[ 0 ].filter( ( row: { user_id: string } ) => row.user_id !== undefined );
			const after = JSON.parse( stored() );
			expect( after[ 0 ].filter( ( row: { user_id: string } ) => admin.some( ( a: { user_id: string } ) => a.user_id === row.user_id ) ), "everyone else's lists" ).toEqual( admin );
			expect( after[ 1 ], 'settings' ).toEqual( JSON.parse( before )[ 1 ] );
		} );
	}

	test( 'the Settings form refuses a subscriber and a wrong nonce', async ( { page, baseURL } ) => {
		const form = { option_page: SETTINGS_PAGE, action: 'update', 'perfnotices_settings[keep_errors]': '0', 'perfnotices_settings[keep_data]': '1' };
		const before = stored();

		expectRefused( await post( page.request, '/wp-admin/options.php', { ...form, _wpnonce: 'badnonce00' } ), 'administrator, wrong nonce' );

		const sub = await playwrightRequest.newContext( { baseURL, storageState: { cookies: [], origins: [] } } );
		await sub.post( '/wp-login.php', {
			form: { log: SUBSCRIBER, pwd: SUBSCRIBER_PASS, 'wp-submit': 'Log In', testcookie: '1' },
			headers: { Cookie: 'wordpress_test_cookie=WP%20Cookie%20check' },
			maxRedirects: 0,
			failOnStatusCode: false,
		} );
		const nonce = await nonceFor( sub, `${ SETTINGS_PAGE }-options` );
		const response = await post( sub, '/wp-admin/options.php', { ...form, _wpnonce: nonce } );
		await sub.dispose();
		expect( [ 403 ], 'core refuses a subscriber' ).toContain( response.status() );
		expect( stored(), 'nothing changed' ).toBe( before );
	} );
} );
