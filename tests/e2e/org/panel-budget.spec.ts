import { request as playwrightRequest } from '@playwright/test';
import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { perfHarness, perfSamples, testsCli } from '../utils/debug-log';

// SPEC §10 "Our panel": with 50 held notices the panel makes at most five queries of its own, on a
// real request (no warm-up). Only queries with one of our classes in their caller stack count: core's
// menu, theme and plugin loading are not ours (perf-mu-plugin.php records them as `ours`).
const PLUGIN = 'performant-admin-notices-manager/performant-admin-notices-manager';
const PANEL = '/wp-admin/index.php?page=perfnotices';
const BUDGET = 5;
const RUNS = 10;

// 50 held notices for the administrator, 5 sources × 10, in the shape Store keeps (PanelTest::hold()).
const SEED_HELD = `wp eval 'global $wpdb; $u = get_user_by( "login", "admin" ); $list = array(); for ( $i = 0; $i < 50; $i++ ) { $m = "<div><p>Held notice " . $i . "</p></div>"; $h = hash( "sha256", "n" . $i . $m ); $list[ substr( $h, 0, 12 ) ] = array( "id" => substr( $h, 0, 12 ), "hash" => $h, "source" => array( "kind" => "plugin", "slug" => "plugin-" . ( $i % 5 ) ), "type" => "info", "markup" => $m, "url" => "index.php", "first_seen" => time() - 50 + $i, "truncated" => false ); } update_user_meta( $u->ID, $wpdb->get_blog_prefix() . "perfnotices_held", array( "notices" => $list, "dropped" => 0, "archive" => array(), "seen" => array() ) ); echo count( get_user_meta( $u->ID, $wpdb->get_blog_prefix() . "perfnotices_held", true )["notices"] );'`;
const FORGET_HELD = `wp eval 'global $wpdb; delete_user_meta( get_user_by( "login", "admin" )->ID, $wpdb->get_blog_prefix() . "perfnotices_held" );'`;

function median( values: number[] ): number {
	const sorted = [ ...values ].sort( ( a, b ) => a - b );
	const middle = Math.floor( sorted.length / 2 );
	return sorted.length % 2 ? sorted[ middle ] : ( sorted[ middle - 1 ] + sorted[ middle ] ) / 2;
}

test.describe( 'Org pain suite: our panel', () => {
	test( 'with 50 held notices: ≤ 5 queries of ours', async ( { requestUtils, baseURL }, testInfo ) => {
		await requestUtils.rest( { method: 'PUT', path: `/wp/v2/plugins/${ PLUGIN }`, data: { status: 'active' } } );
		expect( testsCli( SEED_HELD ).trim(), 'held notices seeded' ).toBe( '50' );
		const admin = await playwrightRequest.newContext( { baseURL, storageState: process.env.STORAGE_STATE_PATH } );
		try {
			const page = await admin.get( PANEL, { maxRedirects: 0 } );
			expect( page.status(), 'the panel loads, logged in' ).toBe( 200 );
			expect( await page.text(), 'the panel lists the held notices' ).toContain( 'Held notice 49' );

			perfHarness( 'on' );
			perfSamples();
			for ( let i = 0; i < RUNS; i++ ) {
				await admin.get( PANEL, { maxRedirects: 0, headers: { 'X-Perfnotices-Perf': '1' } } );
			}
			const rows = perfSamples()[ PANEL ] ?? [];
			expect( rows.length, `samples for ${ PANEL }` ).toBe( RUNS );
			const ours = median( rows.map( ( row ) => row.ours ) );
			const report = `${ PANEL }, 50 held notices, ${ rows.length } requests: queries of ours ${ ours } (median; budget ${ BUDGET }), all queries ${ median( rows.map( ( row ) => row.queries ) ) }, ${ median( rows.map( ( row ) => row.total_ms ) ).toFixed( 2 ) } ms (median, not gated)`;
			await testInfo.attach( 'panel-budget.txt', { body: report, contentType: 'text/plain' } );
			console.log( report );
			expect( ours, `queries of ours on our panel (SPEC §10)\n${ report }\n` ).toBeLessThanOrEqual( BUDGET );
		} finally {
			await admin.dispose();
			testsCli( FORGET_HELD );
			perfHarness( 'off' );
		}
	} );
} );
