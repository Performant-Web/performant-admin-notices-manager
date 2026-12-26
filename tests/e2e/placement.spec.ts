import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { noticeLab } from './utils/notice-lab';
import { testsCli } from './utils/debug-log';

// F12 (SPEC §8): the Notices screen can live under Tools; old Dashboard links still open it.

// update_option() rather than `wp option patch`: patch insert fails when the key is already stored and
// patch update fails when it is not, so a re-run on the same site would throw.
function setSetting( key: string, value: string ): void {
	testsCli(
		`wp eval '$o = get_option( "perfnotices_settings", array() ); if ( ! is_array( $o ) ) { $o = array(); } $o["${ key }"] = "${ value }"; update_option( "perfnotices_settings", $o );'`
	);
}

// Three held notices for user `admin` from two sources, first seen 30, 20 and 10 seconds ago. Seeded
// directly (no notice lab), so nothing else is held and the newest-first order is known in advance.
const HELD = [
	{ id: 'ord-old', slug: 'plugin-a', age: 30 },
	{ id: 'ord-mid', slug: 'plugin-b', age: 20 },
	{ id: 'ord-new', slug: 'plugin-a', age: 10 },
];

const SEED_HELD = `wp eval 'global $wpdb; $u = get_user_by( "login", "admin" ); $list = array(); ${ HELD.map(
	( n ) =>
		`$list["${ n.id }"] = array( "id" => "${ n.id }", "hash" => hash( "sha256", "${ n.id }" ), "source" => array( "kind" => "plugin", "slug" => "${ n.slug }" ), "type" => "info", "markup" => "<div><p>${ n.id }</p></div>", "url" => "index.php", "first_seen" => time() - ${ n.age }, "truncated" => false );`
).join( ' ' ) } update_user_meta( $u->ID, $wpdb->get_blog_prefix() . "perfnotices_held", array( "notices" => $list, "dropped" => 0, "archive" => array(), "seen" => array() ) ); echo count( $list );'`;
const FORGET_HELD = `wp eval 'global $wpdb; delete_user_meta( get_user_by( "login", "admin" )->ID, $wpdb->get_blog_prefix() . "perfnotices_held" );'`;

test.describe( 'Placement', () => {
	test.afterAll( () => {
		setSetting( 'menu_parent', 'index.php' );
		setSetting( 'order', 'source' );
		testsCli( FORGET_HELD );
		noticeLab( 'off' );
	} );

	test( 'Tools → Notices opens the screen and the old Dashboard link lands on it', async ( { page } ) => {
		noticeLab( 'on' );
		setSetting( 'menu_parent', 'tools.php' );
		await page.goto( '/wp-admin/index.php' );

		const menu = page.locator( '#adminmenu' );
		await expect( menu.locator( '#menu-dashboard a[href*="page=perfnotices"]' ) ).toHaveCount( 0 );
		const item = menu.locator( '#menu-tools a[href*="page=perfnotices"]' );
		await expect( item ).toHaveCount( 1 );
		await expect( item.locator( '.perfnotices-bubble' ) ).toHaveCount( 1 );

		await item.evaluate( ( el ) => ( el as HTMLElement ).click() );
		await expect( page.getByRole( 'heading', { level: 1, name: 'Notices' } ) ).toBeVisible();

		// The lab's admin_init fixture echoes before headers are sent, so no redirect can happen while it is on.
		noticeLab( 'off' );
		await page.goto( '/wp-admin/index.php?page=perfnotices' );
		await expect( page ).toHaveURL( /tools\.php\?page=perfnotices/ );
		await expect( page.getByRole( 'heading', { level: 1, name: 'Notices' } ) ).toBeVisible();
	} );

	test( 'order newest: notices print by first seen, newest first, with no source headings', async ( { page } ) => {
		expect( testsCli( SEED_HELD ).trim(), 'held notices seeded' ).toBe( String( HELD.length ) );
		const idsOnScreen = async () =>
			page.locator( '.perfnotices-notice' ).evaluateAll( ( els ) => els.map( ( el ) => el.id.replace( /^perfnotices-/, '' ) ) );

		// Source order first: two group headings, so the setting (not the test) is what changes the list.
		setSetting( 'order', 'source' );
		await page.goto( '/wp-admin/index.php?page=perfnotices' );
		await expect( page.locator( '.perfnotices-notice' ) ).toHaveCount( HELD.length );
		await expect( page.locator( '#wpbody-content h2', { hasText: /\(\d+\)$/ } ) ).toHaveCount( 2 );

		setSetting( 'order', 'newest' );
		await page.goto( '/wp-admin/index.php?page=perfnotices' );
		await expect( page.locator( '.perfnotices-notice' ) ).toHaveCount( HELD.length );
		await expect( page.locator( '#wpbody-content h2', { hasText: /\(\d+\)$/ } ) ).toHaveCount( 0 );
		expect( await idsOnScreen() ).toEqual( [ 'ord-new', 'ord-mid', 'ord-old' ] );
	} );
} );
