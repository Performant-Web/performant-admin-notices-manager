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
// The administrator the spec logs in as (playwright.config.ts sets WP_USERNAME from wp-stack's accounts).
const ADMIN = process.env.WP_USERNAME ?? 'admin';
const HASH = 'a'.repeat( 64 );
const NOTICE_ID = 'a'.repeat( 12 );
// Store::HELD and Store::DISMISSED; Store adds the site prefix to them.
const HELD_META = 'perfnotices_held';
const DISMISSED_META = 'perfnotices_dismissed';

type Probe = { ajax: string[]; admin_post: string[]; rest: string[]; nonce: string };
type Row = { user_id: string; meta_key: string; meta_value: string };

let adminId = '';
let subscriberId = '';

/** What the refusals must leave alone: every list of ours in user meta, and the settings option. */
function stored(): string {
	return wpCli(
		`eval 'global $wpdb; echo wp_json_encode( array( $wpdb->get_results( "SELECT user_id, meta_key, meta_value FROM $wpdb->usermeta WHERE meta_key LIKE \\"%perfnotices%\\" ORDER BY umeta_id" ), get_option( "perfnotices_settings" ) ) );'`
	);
}

/** The meta key Store reads for this site: the table prefix plus the option name. */
function metaKey( name: string ): string {
	return wpCli( `eval 'echo $GLOBALS["wpdb"]->get_blog_prefix();'` ).trim() + name;
}

/** A held entry in the shape Store::entry() writes; `id` is the first 12 characters of `hash`, as Store does. */
function heldEntry( hash: string, id: string ): Record< string, unknown > {
	return { id, hash, source: { kind: '', slug: '' }, type: 'warning', markup: '<p>Seeded</p>', url: '/wp-admin/', first_seen: 1700000000, truncated: false };
}

/**
 * Give the administrator something of their own to protect: a held notice, and an archived one with its
 * dismissal. The subscriber's own-nonce dismiss and restore must leave both as they are.
 */
function seedAdmin(): void {
	const held = {
		// The notice id is what the dismiss form posts; its hash differs so the dismissal is a new entry.
		notices: { [ NOTICE_ID ]: heldEntry( 'b'.repeat( 64 ), NOTICE_ID ) },
		dropped: 0,
		archive: { [ HASH ]: heldEntry( HASH, NOTICE_ID ) },
		seen: [],
	};
	wpCli( `user meta update ${ adminId } ${ metaKey( HELD_META ) } '${ JSON.stringify( held ) }' --format=json` );
	wpCli( `user meta update ${ adminId } ${ metaKey( DISMISSED_META ) } '${ JSON.stringify( { [ HASH ]: 1700000000 } ) }' --format=json` );
}

function unseedAdmin(): void {
	wpCli( `user meta delete ${ adminId } ${ metaKey( HELD_META ) }` );
	wpCli( `user meta delete ${ adminId } ${ metaKey( DISMISSED_META ) }` );
}

/** The rows of everyone but the subscriber. */
const others = ( rows: Row[] ): Row[] => rows.filter( ( row ) => row.user_id !== subscriberId );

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
		subscriberId = wpCli( `user get ${ SUBSCRIBER } --field=ID` ).trim();
		adminId = wpCli( `user get ${ ADMIN } --field=ID` ).trim();
		expect( subscriberId, 'the subscriber exists' ).toMatch( /^\d+$/ );
		expect( adminId, 'the administrator exists' ).toMatch( /^\d+$/ );
	} );

	test.beforeEach( () => {
		seedAdmin();
	} );

	test.afterEach( () => {
		unseedAdmin();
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

			// A subscriber with their own valid nonce may change only their own lists; the administrator's
			// lists and the settings stay as they were.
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
			const [ beforeRows, beforeSettings ] = JSON.parse( before ) as [ Row[], unknown ];
			const [ afterRows, afterSettings ] = JSON.parse( stored() ) as [ Row[], unknown ];
			expect( others( beforeRows ).some( ( row ) => row.user_id === adminId && row.meta_key.endsWith( DISMISSED_META ) ), 'the seeded administrator row is there to protect' ).toBe( true );
			expect( others( afterRows ), "everyone but the subscriber's lists" ).toEqual( others( beforeRows ) );
			expect( afterSettings, 'settings' ).toEqual( beforeSettings );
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
