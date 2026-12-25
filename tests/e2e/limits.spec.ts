import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { noticeLab } from './utils/notice-lab';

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
} );
