import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { noticeLab } from './utils/notice-lab';
import { testsCli } from './utils/debug-log';

// F2 (SPEC §8): the held notices are on Dashboard → Notices, under their plugin names; errors stay on the page.
test.describe( 'Panel', () => {
	test.afterAll( () => {
		noticeLab( 'off' );
	} );

	// Writes the defaults back; never deletes the option, since a missing option turns capture off (SPEC §8 F5).
	test.afterAll( () => {
		testsCli( `wp option update perfnotices_settings '{"show_all":false,"keep_errors":true,"keep_data":false}' --format=json` );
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

	// Runs last: it turns "Keep error notices" off, which would hold errors in the test above.
	// F4/F5 (SPEC §8, §9 components 9 and 12): the Settings form saves and shows the stored values.
	test( 'the Settings form saves the three checkboxes and shows them after a reload', async ( { page } ) => {
		// The lab's admin_init fixture echoes before headers are sent, so options.php cannot redirect back while it is on.
		noticeLab( 'off' );
		await page.goto( '/wp-admin/index.php?page=perfnotices' );
		await page.getByLabel( /Show everything/ ).uncheck();
		await page.getByLabel( /Keep error notices/ ).uncheck();
		await page.getByLabel( /Keep data on uninstall/ ).check();
		await page.getByRole( 'button', { name: 'Save Changes' } ).click();

		await page.waitForURL( /index\.php\?page=perfnotices.*settings-updated=true/ );
		await expect( page.getByText( 'Settings saved.', { exact: true } ) ).toHaveCount( 1 );
		expect( JSON.parse( testsCli( 'wp option get perfnotices_settings --format=json' ) ) ).toEqual( {
			show_all: false,
			keep_errors: false,
			keep_data: true,
		} );

		await page.reload();
		await expect( page.getByLabel( /Show everything/ ) ).not.toBeChecked();
		await expect( page.getByLabel( /Keep error notices/ ) ).not.toBeChecked();
		await expect( page.getByLabel( /Keep data on uninstall/ ) ).toBeChecked();
	} );
} );
