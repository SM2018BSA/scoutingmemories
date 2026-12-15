/**
 * Compares two fingerprints made by data-fingerprint.php and lists every difference.
 *
 *   node tests/compare-fingerprints.mjs before.json after.json
 *
 * Differences that are expected when the plugin is switched on and collections are added:
 *   options > active_plugins          the list of plugins that are on
 *   options > rewrite_rules           WordPress's list of addresses (the /explore/ ones are added)
 *   options > smd_rewrite_version     this plugin's note that the addresses are in place
 *   options > cron                    WordPress's own timetable, which changes by itself
 *   options > sm_core_suggest_stamp   the search box's note that "a post was saved"
 *   options > ud_ping_wpcloudwp-stateless   WP-Stateless's own check-in, on its own timetable
 *   options > aam_cache               Advanced Access Manager's own cache, rewritten whenever a
 *                                     signed-in person opens a dashboard screen
 *
 *   options > recently_activated      WordPress's list of plugins switched off lately
 *   options > smd_…, smt_…, sma_…     the three plugins' own notes
 *   options > sm_subject_children     kept by WordPress for the Taxonomy plugin's subject list
 *   options > action_scheduler_…      Action Scheduler's own notes (the Taxonomy plugin's queue)
 *
 * Anything else, above all posts, post_meta, terms, term_relationships or the frm_ tables,
 * is a fault: the script ends with an error.
 *
 * After the Taxonomy plugin has filed memories under subjects, terms, term_taxonomy and
 * term_relationships differ on purpose. Add --subjects-filed to allow exactly those three.
 */

import { readFileSync } from 'node:fs';

const EXPECTED = new Set( [
	'options > active_plugins',
	'options > aam_cache',
	'options > rewrite_rules',
	'options > smd_rewrite_version',
	'options > cron',
	'options > sm_core_suggest_stamp',
	'options > ud_ping_wpcloudwp-stateless',
	'options > recently_activated',
	'options > sm_subject_children',
] );

function load( file ) {
	const words = readFileSync( file, 'utf8' );
	return JSON.parse( words.slice( words.indexOf( '{' ) ) );
}

function walk( before, after, path, out ) {
	if ( before && after && typeof before === 'object' && typeof after === 'object' ) {
		for ( const key of new Set( [ ...Object.keys( before ), ...Object.keys( after ) ] ) ) {
			walk( before[ key ], after[ key ], path.concat( key ), out );
		}
	} else if ( JSON.stringify( before ) !== JSON.stringify( after ) ) {
		out.push( path.join( ' > ' ) );
	}
	return out;
}

const OWN_OPTIONS = /^options > (smd_|smt_|sma_|action_scheduler_)/;
const SUBJECT_TABLES = new Set( [ 'terms', 'term_taxonomy', 'term_relationships' ] );
const subjectsFiled = process.argv.includes( '--subjects-filed' );
const expected = ( name ) =>
	EXPECTED.has( name ) || OWN_OPTIONS.test( name ) || ( subjectsFiled && SUBJECT_TABLES.has( name ) );

const [ beforeFile, afterFile ] = process.argv.slice( 2 ).filter( ( word ) => ! word.startsWith( '--' ) );
if ( ! beforeFile || ! afterFile ) {
	console.error( 'Give two files: before.json after.json' );
	process.exit( 2 );
}

const differences = walk( load( beforeFile ), load( afterFile ), [], [] );
const faults = differences.filter( ( name ) => ! expected( name ) );

console.log( 'Differences: ' + differences.length );
for ( const name of differences ) {
	console.log( ( expected( name ) ? '  expected  ' : '  FAULT     ' ) + name );
}

if ( faults.length ) {
	console.error( 'Something that already existed has changed.' );
	process.exit( 1 );
}
console.log( 'Nothing that already existed has changed.' );
