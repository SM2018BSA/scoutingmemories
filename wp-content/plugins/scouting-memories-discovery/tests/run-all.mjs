/**
 * Every test of this plugin, one after the other, against the test site on this PC.
 *
 * Run it (PowerShell, from this plugin's folder):
 *
 *   node tests/run-all.mjs
 *
 * What it does, in order:
 *
 *   1. makes the test collections (tests/fixtures.php make);
 *   2. the checks inside WordPress (tests/inside.test.php);
 *   3. the class check, the first working path, the new public pages, the lists by state, and
 *      the browser checks (tests/classes.test.mjs, slice.test.mjs, pages.test.mjs,
 *      states.test.mjs, browser.test.mjs);
 *   4. removes the test collections again (tests/fixtures.php remove), also when a check failed;
 *   5. the click-through (tests/clicks.test.mjs): every dashboard screen of this plugin used
 *      in a real signed-in browser, with a picture of each in tests/shots/. It makes its own
 *      collections (titles beginning "SMD Click") and removes them, also when a check failed.
 *
 * It ends with one line that says whether everything passed. Needs: DDEV started for this
 * site, and the plugin switched on. It writes nothing but the test collections, which it
 * removes, and short sessions of the test users smtest_admin and smtest_historian, which it
 * ends.
 */

import { spawnSync } from 'node:child_process';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { SITE_FOLDER, onSite } from './support.mjs';

const PLUGIN_FOLDER = path.resolve( path.dirname( fileURLToPath( import.meta.url ) ), '..' );

let failed = 0;

function say( line ) {
	process.stdout.write( '\n=== ' + line + '\n' );
}

// Files changed on this PC reach the test site through DDEV's copy; wait until they have.
spawnSync( 'ddev', [ 'mutagen', 'sync' ], { cwd: SITE_FOLDER, stdio: 'ignore', windowsHide: true } );

say( 'Making the test collections' );
const made = onSite( 'fixtures.php', 'make' ).trim().split( /\r?\n/ ).pop();
JSON.parse( made );

try {
	say( 'Checks inside WordPress (tests/inside.test.php)' );
	const inside = spawnSync( 'ddev', [ 'wp', 'eval-file', 'wp-content/plugins/scouting-memories-discovery/tests/inside.test.php' ], {
		cwd: SITE_FOLDER,
		encoding: 'utf8',
		windowsHide: true,
	} );
	const lines = ( inside.stdout || '' ).split( /\r?\n/ );
	// Passed checks are counted, not listed; a failed one is shown in full.
	process.stdout.write( lines.filter( ( line ) => ! line.startsWith( 'ok ' ) ).join( '\n' ).trim() + '\n' );
	process.stdout.write( lines.filter( ( line ) => line.startsWith( 'ok ' ) ).length + ' checks passed inside WordPress.\n' );
	if ( 0 !== inside.status || ! /All checks passed\./.test( inside.stdout || '' ) ) {
		++failed;
		process.stdout.write( inside.stderr || '' );
	}

	say( 'Classes, pages and browser (tests/*.test.mjs)' );
	const outside = spawnSync( process.execPath, [ '--test', 'tests/classes.test.mjs', 'tests/slice.test.mjs', 'tests/pages.test.mjs', 'tests/states.test.mjs', 'tests/browser.test.mjs', 'tests/modes.test.mjs' ], {
		cwd: PLUGIN_FOLDER,
		stdio: 'inherit',
		windowsHide: true,
		// The test site's certificate is DDEV's own, which Node does not know.
		env: { ...process.env, SMD_FIXTURES: made, NODE_TLS_REJECT_UNAUTHORIZED: '0', NODE_NO_WARNINGS: '1' },
	} );
	if ( 0 !== outside.status ) {
		++failed;
	}
} finally {
	say( 'Removing the test collections' );
	process.stdout.write( onSite( 'fixtures.php', 'remove' ).trim() + '\n' );
}

// "node tests/run-all.mjs --quick" stops here: everything but the long click-through.
if ( process.argv.includes( '--quick' ) ) {
	say( failed ? 'FAILED: see above.' : 'The quick checks passed (the click-through was not run).' );
	process.exit( failed ? 1 : 0 );
}

say( 'The click-through in a signed-in browser (tests/clicks.test.mjs)' );
const clicks = spawnSync( process.execPath, [ '--test', 'tests/clicks.test.mjs' ], {
	cwd: PLUGIN_FOLDER,
	stdio: 'inherit',
	windowsHide: true,
	env: { ...process.env, NODE_NO_WARNINGS: '1' },
} );
if ( 0 !== clicks.status ) {
	++failed;
}

say( failed ? 'FAILED: see above.' : 'Everything passed.' );
process.exit( failed ? 1 : 0 );
