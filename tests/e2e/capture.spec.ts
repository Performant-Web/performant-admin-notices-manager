import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';
import { noticeLab } from './utils/notice-lab';

// F1 on the Dashboard (SPEC §8): with the lab on, the info and warning notices are taken off the screen,
// core's own update notice stays, and the error notice stays (errors are kept by default).
const LAB = 'wp-content/plugins/performant-admin-notices-manager/tests/fixtures/notice-lab.php';

test.describe( 'Capture', () => {
	test.afterAll( () => {
		noticeLab( 'off' );
	} );

	test( 'the Dashboard shows the update and error notices but not the info and warning ones', async ( { page } ) => {
		noticeLab( 'on' );
		testsCli( `wp eval 'require "${ LAB }"; perfnotices_lab_offer_core_update();'` );

		await page.goto( '/wp-admin/index.php' );
		const html = await page.content();
		expect( html ).not.toContain( 'Fixture info notice' );
		expect( html ).not.toContain( 'Fixture warning notice' );
		expect( html ).toContain( 'Fixture error notice' );
		expect( html ).toMatch( /update-nag|WordPress 99\.0/ );
	} );

	// F2 (SPEC §8): the bubble is right on the first load, when notices are held after the menu was built.
	test( 'the menu bubble shows the held count on both Dashboard items, on the first load and after a reload', async ( { page } ) => {
		testsCli( `wp eval 'foreach ( get_users() as $u ) { foreach ( get_user_meta( $u->ID ) as $k => $v ) { if ( false !== strpos( $k, "perfnotices_" ) ) { delete_user_meta( $u->ID, $k ); } } }'` );
		noticeLab( 'on' );

		await page.goto( '/wp-admin/index.php' );
		const count = testsCli( 'wp admin-notices list --user=admin --format=count' ).trim();
		expect( Number( count ) ).toBeGreaterThan( 0 );

		const items = [
			page.locator( '#menu-dashboard .wp-menu-name' ),
			page.locator( '#menu-dashboard a[href*="page=perfnotices"]' ),
		];
		const check = async () => {
			for ( const item of items ) {
				await expect( item.locator( '.perfnotices-bubble' ) ).toHaveCount( 1 );
				await expect( item.locator( '.perfnotices-bubble .pending-count' ) ).toHaveText( count );
			}
		};
		await check();
		await page.reload();
		await check();
	} );
} );
