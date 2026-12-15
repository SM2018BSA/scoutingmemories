/**
 * The first working path, checked from the outside the way a visitor walks it:
 *
 *   Explore -> Order of the Arrow (its states) -> find "Mikanakawa" -> Mikanakawa Lodge
 *           -> six categories -> History -> a memory -> the memory opens
 *
 * plus the addresses that must answer "not found".
 *
 * It only reads pages. It never logs in, never sends a form that saves, and changes nothing.
 *
 * Run it (PowerShell, from this plugin's folder), against the test site on this PC:
 *
 *   $env:NODE_TLS_REJECT_UNAUTHORIZED = '0'; node --test tests/slice.test.mjs
 *
 * Another site: set SMD_BASE_URL first, for example https://sm-forms.ddev.site
 * Needs: the plugin switched on, and the "Order of the Arrow" collection published
 * (Scouting Memories > Settings > Add the starter collections).
 */

import { test } from 'node:test';
import assert from 'node:assert/strict';

const BASE = ( process.env.SMD_BASE_URL || 'https://sm-forms.ddev.site' ).replace( /\/+$/, '' );

const CATEGORIES = [ 'History', 'Photographs', 'Video', 'Oral History', 'Memorabilia', 'Scout Museums' ];

/** One page: its status and its HTML. Redirects are followed. */
async function page( address ) {
	const url = address.startsWith( 'http' ) ? address : BASE + address;
	const answer = await fetch( url, { redirect: 'follow' } );
	return { status: answer.status, html: await answer.text(), url: answer.url };
}

/** Plain text of a piece of HTML. */
function text( html ) {
	return html
		.replace( /<[^>]+>/g, ' ' )
		.replace( /&#0?39;|&#8217;/g, "'" )
		.replace( /&amp;/g, '&' )
		.replace( /\s+/g, ' ' )
		.trim();
}

/** The part of a page inside <main>. */
function main( html ) {
	const found = html.match( /<main\b[\s\S]*?<\/main>/ );
	return found ? found[ 0 ] : '';
}

/** Every link in a piece of HTML: where it goes and what it says. */
function links( html ) {
	const out = [];
	const pattern = /<a\b[^>]*\bhref="([^"]+)"[^>]*>([\s\S]*?)<\/a>/g;
	let found;
	while ( ( found = pattern.exec( html ) ) ) {
		out.push( { href: found[ 1 ].replace( /&amp;/g, '&' ).replace( /&#038;/g, '&' ), says: text( found[ 2 ] ) } );
	}
	return out;
}

/** The first link whose words contain the given words. */
function linkSaying( html, words ) {
	return links( html ).find( ( link ) => link.says.includes( words ) );
}

let orderOfTheArrow;
let lodge;
let history;

test( 'Explore shows the Order of the Arrow card', async () => {
	const explore = await page( '/explore/' );
	assert.equal( explore.status, 200 );
	assert.match( text( main( explore.html ) ), /Explore/ );
	orderOfTheArrow = linkSaying( main( explore.html ), 'Order of the Arrow' );
	assert.ok( orderOfTheArrow, 'no card says "Order of the Arrow"' );
	assert.match( orderOfTheArrow.href, /\/explore\/order-of-the-arrow\/$/ );
} );

test( 'Order of the Arrow shows its collections, Lodge Memories opens by state and finds Mikanakawa', async () => {
	// Since the hierarchy was published, Order of the Arrow is a page of cards; its list of
	// lodges is the card "Lodge Memories". From here on the list is that collection.
	const cards = await page( orderOfTheArrow.href );
	assert.equal( cards.status, 200 );
	const lodges = links( main( cards.html ) ).find( ( link ) => link.says.includes( 'Lodge Memories' ) && ! link.href.includes( '/entity/' ) );
	assert.ok( lodges, 'Order of the Arrow has no card "Lodge Memories"' );
	orderOfTheArrow = lodges;
	const list = await page( orderOfTheArrow.href );
	assert.equal( list.status, 200 );
	assert.match( text( main( list.html ) ), /Find a lodge/ );
	assert.match( text( main( list.html ) ), /[\d,]+ memories from [\d,]+ lodges, in \d+ states\./ );
	assert.ok( links( main( list.html ) ).filter( ( link ) => link.href.includes( '/state/' ) ).length > 10, 'the first page does not show the states' );

	const found = await page( orderOfTheArrow.href + '?smd_q=Mikanakawa' );
	assert.equal( found.status, 200 );
	lodge = linkSaying( main( found.html ), 'Mikanakawa Lodge' );
	assert.ok( lodge, 'the search did not find Mikanakawa Lodge' );
	assert.match( lodge.href, /\/explore\/order-of-the-arrow\/.+\/entity\/lodge\/\d+\/$/ );
} );

test( 'Mikanakawa Lodge shows the six categories, History with memories', async () => {
	const lodgePage = await page( lodge.href );
	assert.equal( lodgePage.status, 200 );
	const words = text( main( lodgePage.html ) );
	assert.match( words, /Mikanakawa Lodge/ );
	assert.match( words, /Browse by category/ );
	for ( const category of CATEGORIES ) {
		assert.ok( words.includes( category ), 'category missing: ' + category );
	}
	// The old names must not show: they are relabelled, not renamed.
	assert.ok( ! /\bMovies\b/.test( words ), '"Movies" should read "Video"' );

	history = linkSaying( main( lodgePage.html ), 'History' );
	assert.ok( history, 'History is not a link (no memories?)' );
	assert.match( history.href, /\/category\/history\/$/ );
} );

test( 'History lists published memories, and one opens', async () => {
	const listing = await page( history.href );
	assert.equal( listing.status, 200 );
	assert.match( text( main( listing.html ) ), /History: Mikanakawa Lodge/ );
	assert.match( text( main( listing.html ) ), /\d+ memor(y|ies)/ );

	const memories = links( main( listing.html ) ).filter(
		( link ) => link.href.startsWith( BASE ) && ! link.href.includes( '/explore/' ) && link.says !== '' && ! /^\w+ \d{1,2}, \d{4}$/.test( link.says )
	);
	assert.ok( memories.length > 0, 'no memory is listed' );

	const memory = await page( memories[ 0 ].href );
	assert.equal( memory.status, 200, 'the memory did not open: ' + memories[ 0 ].href );
	assert.ok( text( memory.html ).includes( memories[ 0 ].says ), 'the opened page is not that memory' );
} );

test( 'Addresses that lead nowhere answer "not found"', async () => {
	const nowhere = [
		'/explore/no-such-collection/',
		orderOfTheArrow.href + 'entity/lodge/999999999/',
		lodge.href.replace( '/entity/lodge/', '/entity/camp/' ),
		orderOfTheArrow.href + 'category/history/',
		orderOfTheArrow.href + 'state/no-such-state/',
		lodge.href + 'category/no-such-category/',
		lodge.href + 'category/uncategorized/',
	];
	for ( const address of nowhere ) {
		const answer = await page( address );
		assert.equal( answer.status, 404, 'expected "not found": ' + address );
	}
} );

test( 'What a visitor types is never printed back as code', async () => {
	const answer = await page( orderOfTheArrow.href + '?smd_q=' + encodeURIComponent( '<script>alert(1)</script>' ) );
	assert.equal( answer.status, 200 );
	assert.ok( ! answer.html.includes( '<script>alert(1)</script>' ) );
} );

test( 'The pages the site already had still answer', async () => {
	for ( const address of [ '/', '/category/history/', '/?s=camp' ] ) {
		const answer = await page( address );
		assert.equal( answer.status, 200, address );
	}
} );
