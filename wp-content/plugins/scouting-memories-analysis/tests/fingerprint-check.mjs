/**
 * Compares two fingerprints made by scouting-memories-discovery/tests/data-fingerprint.php
 * and says whose every difference is.
 *
 *   node tests/fingerprint-check.mjs before.json after.json
 *
 * Scouting Memories Analysis may change exactly two things outside its own tables:
 *   options > active_plugins   the list of plugins that are on
 *   options > sma_...          its own options (sma_db_version, sma_settings)
 *
 * WordPress and other plugins change a few options by themselves, on their own timetable
 * (the same list as in the Discovery plugin's compare-fingerprints.mjs, plus
 * recently_activated, which WordPress writes when a plugin is switched off). The other two
 * plugins of the Historical Discovery System share the test database, so their own options
 * and the terms of their own taxonomy can differ too; those are named, not counted as this
 * plugin's.
 *
 * Anything else is a fault: the script ends with an error.
 */

import { readFileSync } from 'node:fs';

const MINE = [ /^options > active_plugins$/, /^options > sma_/ ];
const HOUSEKEEPING = [
	/^options > rewrite_rules$/,
	/^options > cron$/,
	/^options > sm_core_suggest_stamp$/,
	/^options > ud_ping_wpcloudwp-stateless$/,
	// WordPress's own list of plugins that were switched off lately. WordPress writes it
	// whenever any plugin is switched off (the off-and-on check does that once).
	/^options > recently_activated$/,
];
const OTHER_PLUGINS = [
	/^options > smt_/,
	/^options > smd_/,
	/^options > sm_subject_children$/,
	/^options > action_scheduler_/,
	/^options > schema-ActionScheduler/,
];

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

function whose( name ) {
	if ( MINE.some( ( pattern ) => pattern.test( name ) ) ) {
		return 'this plugin   ';
	}
	if ( HOUSEKEEPING.some( ( pattern ) => pattern.test( name ) ) ) {
		return 'housekeeping  ';
	}
	if ( OTHER_PLUGINS.some( ( pattern ) => pattern.test( name ) ) ) {
		return 'other plugin  ';
	}
	return 'FAULT         ';
}

const [ beforeFile, afterFile ] = process.argv.slice( 2 );
if ( ! beforeFile || ! afterFile ) {
	console.error( 'Give two files: before.json after.json' );
	process.exit( 2 );
}

const differences = walk( load( beforeFile ), load( afterFile ), [], [] );
let faults = 0;

console.log( 'Differences: ' + differences.length );
for ( const name of differences ) {
	const owner = whose( name );
	faults += owner.startsWith( 'FAULT' ) ? 1 : 0;
	console.log( '  ' + owner + name );
}

if ( faults ) {
	console.error( faults + ' difference(s) are not this plugin\'s own, not housekeeping and not another plugin\'s own options. Look at each one.' );
	process.exit( 1 );
}
console.log( 'Nothing that already existed has changed.' );
