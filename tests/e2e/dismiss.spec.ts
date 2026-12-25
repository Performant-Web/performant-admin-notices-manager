import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { noticeLab } from './utils/notice-lab';
import { testsCli } from './utils/debug-log';

// F3 (SPEC §8): Dismiss and Restore work with JavaScript off; a changed reprint is held again, an identical one is not.
const ALL = [
	'fixture-notice-info',
	'fixture-notice-warning',
	'fixture-notice-error',
	'fixture-notice-network',
	'fixture-notice-admin-init',
	'fixture-notice-admins-only',
	'fixture-notice-callables',
];

test.describe( 'Dismiss', () => {
	test.use( { javaScriptEnabled: false } );

	test.afterAll( () => {
		noticeLab( 'off' );
	} );

	test( 'Dismiss, identical reprint, changed reprint, Restore', async ( { page } ) => {
		// Not the admin_init fixture: it echoes before headers are sent and would break any redirect, ours included.
		noticeLab( 'on', ALL.filter( ( slug ) => slug !== 'fixture-notice-admin-init' ) );
		// Earlier runs may have left this notice dismissed; start from empty lists.
		testsCli( `wp eval 'foreach ( get_users() as $u ) { foreach ( get_user_meta( $u->ID ) as $k => $v ) { if ( false !== strpos( $k, "perfnotices_" ) ) { delete_user_meta( $u->ID, $k ); } } }'` );
		const wrap = page.locator( '.wrap' );
		const count = ( n: number ) =>
			expect( wrap ).toContainText( n === 0 ? 'Nothing is held.' : new RegExp( `${ n } notices? (is|are) held\\.` ) );
		const open = async () => {
			await page.goto( '/wp-admin/index.php' );
			await page.goto( '/wp-admin/index.php?page=perfnotices' );
		};

		await open();
		// Other fixtures hold notices too; count relative to what is held now.
		const before = await wrap.locator( '.perfnotices-notice' ).count();
		await expect( wrap.locator( '.perfnotices-notice' ).filter( { hasText: 'Fixture info notice' } ) ).toHaveCount( 1 );
		await wrap.locator( '.perfnotices-notice' ).filter( { hasText: 'Fixture info notice' } ).getByRole( 'button', { name: 'Dismiss' } ).click();
		await expect( wrap ).toContainText( 'Notice dismissed.' );
		await count( before - 1 );
		await expect( wrap.locator( '.perfnotices-dismissed' ).filter( { hasText: 'Fixture info notice' } ) ).toHaveCount( 1 );

		await open();
		await open();
		await count( before - 1 );

		testsCli( 'wp option update perfnotices_lab_info_text "Fixture info notice changed"' );
		await open();
		await count( before );
		await expect( wrap.locator( '.perfnotices-notice' ).filter( { hasText: 'Fixture info notice changed' } ) ).toHaveCount( 1 );

		await wrap.locator( '.perfnotices-dismissed' ).filter( { hasText: 'Fixture info notice' } ).getByRole( 'button', { name: 'Restore' } ).click();
		await expect( wrap ).toContainText( 'Notice restored.' );
		await count( before + 1 );
	} );
} );
