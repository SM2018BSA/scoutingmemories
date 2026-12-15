/**
 * Every class the public pages use must be in the 2026 theme's one stylesheet.
 *
 * The pages are styled with Tailwind utility classes only. A class that the theme's
 * stylesheet does not hold does nothing in a browser, silently. This reads the class lists
 * the templates share (src/Presentation/Frontend/Ui.php) and the few written straight into
 * a template, and looks each one up in the stylesheet of the theme on this test site.
 *
 * It only reads files. Run it (PowerShell, from this plugin's folder):
 *
 *   node --test tests/classes.test.mjs
 */

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync, readdirSync } from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { SITE_FOLDER } from './support.mjs';

const PLUGIN = path.resolve( path.dirname( fileURLToPath( import.meta.url ) ), '..' );
const STYLESHEET = path.join( SITE_FOLDER, 'wp-content/themes/Scouting-Memories-2026/theme/style.css' );

/** A class name as a stylesheet writes it: every sign that is not a letter, digit, - or _ gets a backslash. */
function asWritten( name ) {
	return '.' + name.replace( /[^a-zA-Z0-9_-]/g, '\\$&' );
}

/** The class lists named in Ui.php: each constant whose value is a string of classes. */
function sharedLists() {
	const source = readFileSync( path.join( PLUGIN, 'src/Presentation/Frontend/Ui.php' ), 'utf8' );
	const lists = {};
	for ( const found of source.matchAll( /public const (\w+)\s*=\s*'([^']*)';/g ) ) {
		lists[ 'Ui::' + found[ 1 ] ] = found[ 2 ];
	}
	return lists;
}

/** Classes written straight into a template: class="..." holding class names only, no PHP. */
function writtenInTemplates() {
	const lists = {};
	for ( const folder of [ 'templates', 'template-parts' ] ) {
		for ( const file of readdirSync( path.join( PLUGIN, folder ) ) ) {
			const source = readFileSync( path.join( PLUGIN, folder, file ), 'utf8' );
			for ( const found of source.matchAll( /class="([a-zA-Z0-9 _:\/[\].-]+)"/g ) ) {
				lists[ folder + '/' + file ] = ( lists[ folder + '/' + file ] || '' ) + ' ' + found[ 1 ];
			}
		}
	}
	return lists;
}

test( 'Every class the public templates use is in the theme\'s stylesheet', () => {
	const stylesheet = readFileSync( STYLESHEET, 'utf8' );
	const lists = { ...sharedLists(), ...writtenInTemplates() };
	assert.ok( Object.keys( lists ).length > 20, 'the class lists were not found' );

	const missing = [];
	for ( const [ where, list ] of Object.entries( lists ) ) {
		for ( const name of list.split( /\s+/ ).filter( Boolean ) ) {
			const written = asWritten( name );
			const at = stylesheet.indexOf( written );
			// Found, and not as the start of a longer name (.grid is not .grid-cols-1).
			const whole = at >= 0 && new RegExp( written.replace( /[.*+?^${}()|[\]\\]/g, '\\$&' ) + '(?![a-zA-Z0-9_\\\\-])' ).test( stylesheet );
			if ( ! whole ) {
				missing.push( where + ': ' + name );
			}
		}
	}
	assert.deepEqual( missing, [] );
} );
