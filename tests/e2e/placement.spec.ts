import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { noticeLab } from './utils/notice-lab';
import { testsCli } from './utils/debug-log';

// F12 (SPEC §8): the Notices screen can live under Tools; old Dashboard links still open it.
test.describe( 'Placement', () => {
	test.afterAll( () => {
		testsCli( 'wp option patch update perfnotices_settings menu_parent index.php' );
		noticeLab( 'off' );
	} );

	test( 'Tools → Notices opens the screen and the old Dashboard link lands on it', async ( { page } ) => {
		noticeLab( 'on' );
		testsCli( 'wp option patch insert perfnotices_settings menu_parent tools.php' );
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
} );
