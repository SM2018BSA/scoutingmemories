/**
 * What the tests in this folder share: reading a page, and running the helper files that
 * make the test collections and a test session on the test site.
 *
 * One job: keep the tests themselves about what is checked, not how a page is fetched.
 * Nothing here is part of the plugin.
 */

import { spawnSync } from 'node:child_process';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const HERE = path.dirname( fileURLToPath( import.meta.url ) );

/** The folder of the test site (where DDEV is run): four levels above this one. */
export const SITE_FOLDER = path.resolve( HERE, '../../../..' );

/** This folder as WordPress on the test site sees it. */
const TESTS_ON_SITE = 'wp-content/plugins/scouting-memories-discovery/tests/';

export const BASE = ( process.env.SMD_BASE_URL || 'https://sm-forms.ddev.site' ).replace( /\/+$/, '' );

/** One page: its status and its HTML. Redirects are followed unless told otherwise. */
export async function page( address, options = {} ) {
	const url = address.startsWith( 'http' ) ? address : BASE + address;
	const answer = await fetch( url, { redirect: 'follow', ...options } );
	return { status: answer.status, html: await answer.text(), url: answer.url, headers: answer.headers };
}

/** Plain text of a piece of HTML. */
export function text( html ) {
	return html
		.replace( /<[^>]+>/g, ' ' )
		.replace( /&#0?39;|&#8217;/g, "'" )
		.replace( /&#8211;/g, '–' )
		.replace( /&rsaquo;/g, '›' )
		.replace( /&amp;/g, '&' )
		.replace( /\s+/g, ' ' )
		.trim();
}

/** The part of a page inside <main>. */
export function main( html ) {
	const found = html.match( /<main\b[\s\S]*?<\/main>/ );
	return found ? found[ 0 ] : '';
}

/** What the browser tab says. */
export function tabTitle( html ) {
	const found = html.match( /<title>([\s\S]*?)<\/title>/ );
	return found ? text( found[ 1 ] ) : '';
}

/** Every link in a piece of HTML: where it goes and what it says. */
export function links( html ) {
	const out = [];
	const pattern = /<a\b[^>]*\bhref="([^"]+)"[^>]*>([\s\S]*?)<\/a>/g;
	let found;
	while ( ( found = pattern.exec( html ) ) ) {
		out.push( { href: found[ 1 ].replace( /&amp;/g, '&' ).replace( /&#038;/g, '&' ), says: text( found[ 2 ] ) } );
	}
	return out;
}

/** The first link whose words contain the given words. */
export function linkSaying( html, words ) {
	return links( html ).find( ( link ) => link.says.includes( words ) );
}

/**
 * Runs one of this folder's PHP helper files on the test site, through DDEV and WP-CLI, and
 * gives back what it printed. Throws, with what was printed, when it fails.
 */
export function onSite( file, ...words ) {
	const ran = spawnSync( 'ddev', [ 'wp', 'eval-file', TESTS_ON_SITE + file, ...words ], {
		cwd: SITE_FOLDER,
		encoding: 'utf8',
		shell: false,
		windowsHide: true,
	} );
	if ( ran.error ) {
		throw new Error( 'DDEV could not be run (is it installed and is the test site started?): ' + ran.error.message );
	}
	if ( 0 !== ran.status ) {
		throw new Error( file + ' ' + words[ 0 ] + ' failed:\n' + ran.stdout + ran.stderr );
	}
	return ran.stdout;
}

/** The last line of what a helper printed, read as JSON. */
function lastJson( printed ) {
	const lines = printed.trim().split( /\r?\n/ );
	return JSON.parse( lines[ lines.length - 1 ] );
}

/**
 * The test collections. When the run-all script already made them it passes them on in
 * SMD_FIXTURES; a test started on its own makes them here and removes them when it is done.
 *
 * @return {{ made: object, done: () => void }}
 */
export function fixtures() {
	if ( process.env.SMD_FIXTURES ) {
		return { made: JSON.parse( process.env.SMD_FIXTURES ), done: () => {} };
	}
	return {
		made: lastJson( onSite( 'fixtures.php', 'make' ) ),
		done: () => {
			onSite( 'fixtures.php', 'remove' );
		},
	};
}

/**
 * A one-hour dashboard session for a test user (smtest_...), made without any password.
 * The cookies are handed to the test and never printed.
 *
 * Name actions to also get the one-time key (nonce) WordPress would give that session for each.
 *
 * @return {{ cookies: {name:string,value:string}[], header: string, keys: Object<string,string>, stop: () => void }}
 */
export function session( login = 'smtest_admin', actions = [] ) {
	const made = lastJson( onSite( 'session.php', 'start', login, ...actions ) );
	return {
		cookies: made.cookies,
		keys: made.keys || {},
		header: made.cookies.map( ( cookie ) => cookie.name + '=' + cookie.value ).join( '; ' ),
		stop: () => {
			onSite( 'session.php', 'stop', login, made.token );
		},
	};
}
