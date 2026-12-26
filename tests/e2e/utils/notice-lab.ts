import { testsCli } from './debug-log';

const PLUGINS = [
	'fixture-notice-info',
	'fixture-notice-warning',
	'fixture-notice-error',
	'fixture-notice-network',
	'fixture-notice-admin-init',
	'fixture-notice-admins-only',
	'fixture-notice-callables',
	'fixture-notice-exit',
];
const THEME = 'fixture-notice-theme';
const PLUGIN_PATH = 'wp-content/plugins/performant-admin-notices-manager/tests/fixtures';

/**
 * Test-only notice lab (SPEC §8): `on` installs the fixtures into wp-content and activates the plugins,
 * `off` deactivates and deletes them all and clears the core-update override.
 */
export function noticeLab( action: 'on' | 'off', slugs: string[] = PLUGINS ): void {
	if ( action === 'on' ) {
		const all = [ ...slugs, THEME ].map( ( slug ) => `"${ slug }"` ).join( ', ' );
		testsCli( `wp eval 'require "${ PLUGIN_PATH }/notice-lab.php"; perfnotices_lab_install( array( ${ all } ) );'` );
		testsCli( `wp plugin activate ${ slugs.join( ' ' ) }` );
		return;
	}
	testsCli( `wp plugin deactivate ${ PLUGINS.join( ' ' ) } || true` );
	testsCli( `wp eval 'require "${ PLUGIN_PATH }/notice-lab.php"; perfnotices_lab_remove();'` );
}
