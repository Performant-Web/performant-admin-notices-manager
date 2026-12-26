import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { noticeLab } from './utils/notice-lab';
import { testsCli } from './utils/debug-log';

// F6 (SPEC §8): what we cannot catch is listed plainly, and the admin_init echo still shows on its own screen.
test.describe( 'Limits', () => {
	test.afterAll( () => {
		noticeLab( 'off' );
	} );

	test( 'the admin_init echo stays on the Dashboard and the Notices screen lists the limits', async ( { page } ) => {
		noticeLab( 'on' );
		await page.goto( '/wp-admin/index.php' );
		await expect( page.getByText( 'Fixture admin_init echo' ) ).toBeVisible();

		await page.goto( '/wp-admin/index.php?page=perfnotices' );
		const wrap = page.locator( '.wrap' );
		await expect( wrap.getByRole( 'heading', { level: 2, name: 'What we cannot catch' } ) ).toBeVisible();
		await expect( wrap ).toContainText( 'Notices printed outside the four notice hooks' );
		await expect( wrap ).toContainText( 'Notices added by JavaScript after the page loads.' );
		await expect( wrap.locator( '.perfnotices-notice' ).filter( { hasText: 'Fixture admin_init echo' } ) ).toHaveCount( 0 );
	} );

	// SPEC §6.5, §12: a callback that calls exit prints where it was; nothing is held for it.
	test( 'a callback that calls exit still prints its notice and is not held', async ( { page } ) => {
		noticeLab( 'on' );
		testsCli( `wp eval 'foreach ( get_users() as $u ) { foreach ( get_user_meta( $u->ID ) as $k => $v ) { if ( false !== strpos( $k, "perfnotices_" ) ) { delete_user_meta( $u->ID, $k ); } } }'` );
		const response = await page.request.get( '/wp-admin/index.php?perfnotices_lab_exit=1' );
		expect( await response.text() ).toContain( 'Fixture exit notice' );
		const rows = JSON.parse( testsCli( 'wp admin-notices list --user=admin --format=json' ) );
		const text = rows.map( ( r: { text: string } ) => r.text ).join( '\n' );
		expect( text ).not.toContain( 'Fixture exit notice' );
	} );
} );
