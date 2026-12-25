import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { noticeLab } from './utils/notice-lab';

// F2 (SPEC §8): the held notices are on Dashboard → Notices, under their plugin names; errors stay on the page.
test.describe( 'Panel', () => {
	test.afterAll( () => {
		noticeLab( 'off' );
	} );

	test( 'Dashboard → Notices lists the held info and warning notices', async ( { page } ) => {
		noticeLab( 'on' );
		await page.goto( '/wp-admin/index.php' );
		await page.goto( '/wp-admin/index.php?page=perfnotices' );

		// The lab also holds notices from other fixtures, so check the two named ones, not the total.
		const wrap = page.locator( '.wrap' );
		await expect( wrap ).toContainText( / notices are held\./ );
		await expect( wrap.getByRole( 'heading', { level: 2, name: /Fixture notice info/ } ) ).toBeVisible();
		await expect( wrap.getByRole( 'heading', { level: 2, name: /Fixture notice warning/ } ) ).toBeVisible();
		const held = wrap.locator( '.perfnotices-notice' );
		await expect( held.filter( { hasText: 'Fixture info notice' } ) ).toHaveCount( 1 );
		await expect( held.filter( { hasText: 'Fixture warning notice' } ) ).toHaveCount( 1 );
		await expect( held.filter( { hasText: 'Fixture error notice' } ) ).toHaveCount( 0 );
	} );
} );
