import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { noticeLab } from './utils/notice-lab';
import { testsCli } from './utils/debug-log';

// F9 (SPEC §8): `wp admin-notices` lists, dismisses and switches show-all; bad input exits non-zero.
const run = ( args: string ) => testsCli( `wp admin-notices ${ args }` );

test.describe( 'WP-CLI', () => {
	test.afterAll( () => {
		noticeLab( 'off' );
	} );

	test( 'list, dismiss, show-all', async ( { page } ) => {
		noticeLab( 'on', [ 'fixture-notice-info', 'fixture-notice-warning' ] );
		testsCli( `wp eval 'foreach ( get_users() as $u ) { foreach ( get_user_meta( $u->ID ) as $k => $v ) { if ( false !== strpos( $k, "perfnotices_" ) ) { delete_user_meta( $u->ID, $k ); } } }'` );
		await page.goto( '/wp-admin/index.php' );

		const rows = JSON.parse( run( 'list --user=admin --format=json' ) );
		const text = rows.map( ( r: { text: string } ) => r.text ).join( '\n' );
		expect( text ).toContain( 'Fixture info notice' );
		expect( text ).toContain( 'Fixture warning notice' );

		const before = Number( run( 'list --user=admin --format=count' ) );
		run( `dismiss ${ rows[ 0 ].id } --user=admin` );
		expect( Number( run( 'list --user=admin --format=count' ) ) ).toBe( before - 1 );

		// testsCli swallows stderr and throws on a non-zero exit.
		expect( () => run( 'dismiss nope --user=admin' ) ).toThrow();
		expect( () => run( 'list' ) ).toThrow();

		run( 'show-all on' );
		run( 'show-all off' );
	} );
	test( 'rule and roles', async () => {
		noticeLab( 'on', [ 'fixture-notice-info' ] );
		run( 'rule set plugin:fixture-notice-info keep' );
		const rules = JSON.parse( run( 'rule list --format=json' ) );
		expect( rules.map( ( r: { source: string } ) => r.source ) ).toContain( 'plugin:fixture-notice-info' );
		run( 'rule set plugin:fixture-notice-info collect' );
		expect( run( 'rule list --format=json' ) ).not.toContain( 'fixture-notice-info' );

		expect( () => run( 'rule set core:x keep' ) ).toThrow();
		expect( () => run( 'rule set plugin:not-installed keep' ) ).toThrow();
		expect( () => run( 'rule set plugin:fixture-notice-info hide' ) ).toThrow();

		run( 'roles set editor,author' );
		expect( () => run( 'roles set editor,ghost' ) ).toThrow();
		testsCli( `wp eval 'update_option( "perfnotices_settings", array_diff_key( get_option( "perfnotices_settings" ), array( "capture_roles" => 1 ) ) );'` );
	} );
} );
