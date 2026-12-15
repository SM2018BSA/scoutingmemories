/**
 * The public pages added after the first working path, checked from the outside the way a
 * visitor walks them:
 *
 *   Explore -> a list of subjects -> one subject -> six categories -> one category
 *           -> a memory -> the memory opens
 *
 * plus a group of cards with a draft inside it, the general index, the card preview a
 * visitor must not see, and the addresses that must answer "not found".
 *
 * It only reads pages and never logs in. The test collections it walks are made before and
 * removed after by tests/fixtures.php. The list of subjects is a list of real historical
 * subjects (sm_subject) as soon as one subject has a public memory filed under it; until
 * then it is a list of the site's categories, which are terms too and take the same path.
 * The first line of the output says which of the two was walked.
 *
 * Run it (PowerShell, from this plugin's folder), against the test site on this PC:
 *
 *   $env:NODE_TLS_REJECT_UNAUTHORIZED = '0'; node --test tests/pages.test.mjs
 *
 * or run everything at once: node tests/run-all.mjs
 */

import { test, before, after } from 'node:test';
import assert from 'node:assert/strict';
import { BASE, page, text, main, tabTitle, links, linkSaying, fixtures } from './support.mjs';

const CATEGORIES = [ 'History', 'Photographs', 'Video', 'Oral History', 'Memorabilia', 'Scout Museums' ];

let made;
let done = () => {};
let term;
let category;

/** Links in a piece of HTML that say a number of memories, so are known to lead somewhere. */
function withMemories( html, pattern ) {
	return links( html ).filter( ( link ) => pattern.test( link.href ) && /\d memor(y|ies)/.test( link.says ) );
}

before( () => {
	const set = fixtures();
	made = set.made;
	done = set.done;
} );

after( () => done() );

test( 'Explore shows the new collections, says "Explore" in the browser tab, and links to the general index', async ( t ) => {
	t.diagnostic( made.term_list.subjects ? 'The list walked is a list of historical subjects (sm_subject).' : 'No subject has a public memory yet: the list walked is a list of categories.' );

	const explore = await page( '/explore/' );
	assert.equal( explore.status, 200 );
	assert.match( tabTitle( explore.html ), /^Explore – / );

	const card = linkSaying( main( explore.html ), 'SMD Test Term List' );
	assert.ok( card, 'no card says "SMD Test Term List"' );
	assert.equal( card.href, made.term_list.url );
	assert.match( card.says, /\d (subject|categor|[a-z]+)/, 'the card does not say how many it lists' );

	const index = linkSaying( main( explore.html ), 'General index' );
	assert.ok( index, 'Explore has no link to the general index' );
	assert.match( index.href, /\/explore\/index\/$/ );
} );

test( 'The list of subjects shows each one with its number of memories', async () => {
	const list = await page( made.term_list.url );
	assert.equal( list.status, 200 );
	const words = text( main( list.html ) );
	assert.match( words, /Explore › SMD Test Term List/ );
	assert.match( words, /Showing 1 to \d+ of [\d,]+ /, 'the list does not say how many it shows' );

	const terms = withMemories( main( list.html ), /\/explore\/smd-test-term-list\/term\/[a-z0-9-]+\/$/ );
	assert.ok( terms.length > 0, 'no subject with memories is listed' );
	term = terms[ 0 ];
	term.name = term.says.replace( /\s*[\d,]+ memor(y|ies).*$/, '' );
} );

test( 'A subject shows the six categories, and the ones with memories are links', async () => {
	const termPage = await page( term.href );
	assert.equal( termPage.status, 200 );
	const words = text( main( termPage.html ) );
	assert.ok( words.includes( 'Explore › SMD Test Term List › ' + term.name ), 'the path at the top is not Explore › collection › subject' );
	assert.match( words, /Browse by category/ );
	for ( const name of CATEGORIES ) {
		assert.ok( words.includes( name ), 'category missing: ' + name );
	}
	assert.ok( ! /\bMovies\b/.test( words.replace( term.name, '' ) ), '"Movies" should read "Video"' );
	assert.ok( tabTitle( termPage.html ).startsWith( term.name + ' – SMD Test Term List' ), 'the browser tab does not name the subject and its collection' );

	const filled = withMemories( main( termPage.html ), /\/term\/[a-z0-9-]+\/category\/[a-z0-9-]+\/$/ );
	assert.ok( filled.length > 0, 'no category of this subject is a link' );
	category = filled[ 0 ];
} );

test( 'A category of a subject lists its memories, and one opens', async () => {
	const listing = await page( category.href );
	assert.equal( listing.status, 200 );
	const words = text( main( listing.html ) );
	assert.match( words, /[\d,]+ memor(y|ies)/ );
	assert.ok( linkSaying( main( listing.html ), term.name ), 'the path at the top does not lead back to the subject' );

	const memories = links( main( listing.html ) ).filter(
		( link ) => link.href.startsWith( BASE ) && ! link.href.includes( '/explore/' ) && link.says !== '' && ! /^\w+ \d{1,2}, \d{4}$/.test( link.says )
	);
	assert.ok( memories.length > 0, 'no memory is listed' );

	const memory = await page( memories[ 0 ].href );
	assert.equal( memory.status, 200, 'the memory did not open: ' + memories[ 0 ].href );
	assert.ok( text( memory.html ).includes( memories[ 0 ].says ), 'the opened page is not that memory' );
} );

test( 'Real historical subjects: listed by name, with the subjects under them, and nothing unpublished shows', async ( t ) => {
	if ( ! made.subject_list ) {
		t.skip( 'There is no historical subject on this site yet.' );
		return;
	}
	const list = await page( made.subject_list.url );
	assert.equal( list.status, 200 );
	const words = text( main( list.html ) );
	assert.match( words, /Showing 1 to \d+ of [\d,]+ subjects?\./ );

	for ( const subject of made.subject_list.subjects ) {
		assert.ok( words.includes( subject.name ), 'subject not listed: ' + subject.name );
		const address = made.subject_list.url + 'term/' + subject.slug + '/';
		const card = links( main( list.html ) ).find( ( link ) => link.href === address );
		if ( subject.public > 0 ) {
			assert.ok( card && /\d memor(y|ies)/.test( card.says ), subject.name + ' has public memories but its card is not a link with a number' );
		} else {
			// Memories still waiting for review are not counted and not hinted at.
			assert.ok( ! card, subject.name + ' has no public memory, yet its card is a link' );
			assert.ok( words.includes( subject.name + ' No memories yet' ), subject.name + ' should say "No memories yet"' );
		}

		const own = await page( address );
		assert.equal( own.status, 200, address );
		const inner = text( main( own.html ) );
		assert.ok( inner.includes( 'Explore › SMD Test Subject List › ' + subject.name ), 'the path at the top is wrong for ' + subject.name );
		for ( const under of subject.under ) {
			assert.ok( inner.includes( under ), 'the subject under ' + subject.name + ' is not shown: ' + under );
		}
		for ( const name of CATEGORIES ) {
			assert.ok( inner.includes( name ), 'category missing for ' + subject.name + ': ' + name );
		}
		if ( 0 === subject.public ) {
			assert.ok( ! /\d memor(y|ies)/.test( inner ), subject.name + ' has no public memory, yet a number of memories shows' );
			const empty = await page( address + 'category/history/' );
			assert.equal( empty.status, 200 );
			assert.equal( links( main( empty.html ) ).filter( ( link ) => link.href.startsWith( BASE ) && ! link.href.includes( '/explore/' ) ).length, 0, 'a memory that is not published is listed' );
		}
	}
} );

test( 'A group of cards shows its published collection and hides its draft', async () => {
	const group = await page( made.group.url );
	assert.equal( group.status, 200 );
	const words = text( main( group.html ) );
	assert.match( words, /SMD Test History/ );
	assert.ok( ! words.includes( 'SMD Test Draft' ), 'a draft collection is shown to visitors' );

	const inside = linkSaying( main( group.html ), 'SMD Test History' );
	assert.match( inside.href, /\/explore\/smd-test-group\/smd-test-history\/$/ );
	assert.equal( ( await page( inside.href ) ).status, 200 );
} );

test( 'The general index holds the complete lists: kinds, letters, a search, pages, and no draft', async () => {
	const index = await page( '/explore/index/' );
	assert.equal( index.status, 200 );
	assert.match( tabTitle( index.html ), /^General index – / );

	const inner = main( index.html );
	const words = text( inner );
	assert.match( words, /Explore › General index/ );
	assert.match( words, /Showing 1 to 48 of [\d,]+ names\./ );
	assert.ok( inner.includes( 'name="smd_q"' ) && inner.includes( 'name="smd_kind"' ), 'the search box or the choice of kind is missing' );

	// One complete list for each kind of name the site holds, each saying how many names it has.
	for ( const kind of [ 'Councils', 'Camps', 'Lodges', 'States', 'Collections' ] ) {
		const link = links( inner ).find( ( one ) => new RegExp( '^' + kind + ' \\([\\d,]+\\)$' ).test( one.says ) );
		assert.ok( link && link.href.includes( 'smd_kind=' ), 'no list of ' + kind );
	}
	// Kinds the site holds no name of are not offered.
	assert.ok( ! /Awards \(|Historical programs \(/i.test( words ) || /Awards \([1-9]|Historical programs \([1-9]/i.test( words ), 'a list with no names is offered' );

	// The collections: every published one, and no draft.
	const collections = await page( '/explore/index/?smd_kind=collection' );
	assert.equal( collections.status, 200 );
	const listed = main( collections.html );
	for ( const name of [ 'SMD Test Term List', 'SMD Test Group', 'SMD Test History' ] ) {
		assert.ok( linkSaying( listed, name ), 'not in the index: ' + name );
	}
	assert.ok( ! text( listed ).includes( 'SMD Test Draft' ), 'a draft collection is in the index' );

	// Every letter at the top leads to a list of names that start with it.
	const letters = links( listed ).filter( ( link ) => link.href.includes( 'smd_letter=' ) );
	assert.ok( letters.length > 3, 'the row of letters is missing' );
	const s = letters.find( ( letter ) => 'S' === letter.says );
	assert.ok( s, 'no letter S' );
	const underS = await page( s.href.replace( /&amp;|&#038;/g, '&' ) );
	assert.equal( underS.status, 200 );
	assert.ok( linkSaying( main( underS.html ), 'SMD Test Group' ), 'the letter S does not list SMD Test Group' );
	assert.ok( ! linkSaying( main( underS.html ), 'National Jamboree' ), 'the letter S lists a name that starts with N' );

	// A search by name, in every kind at once.
	const found = await page( '/explore/index/?smd_q=' + encodeURIComponent( 'SMD Test Group' ) );
	assert.ok( linkSaying( main( found.html ), 'SMD Test Group' ), 'the search did not find SMD Test Group' );
	const nothing = await page( '/explore/index/?smd_q=zzzzqqqq' );
	assert.equal( nothing.status, 200 );
	assert.match( text( main( nothing.html ) ), /No name matches\./ );

	// The councils: every one on record, with "Nothing saved yet" where so, in pages.
	const councils = await page( '/explore/index/?smd_kind=council' );
	const councilWords = text( main( councils.html ) );
	assert.match( councilWords, /Showing 1 to 48 of [\d,]+ names\./ );
	assert.match( councilWords, /Council · Nothing saved yet/ );
	assert.match( councilWords, /Page 1 of \d+/ );
	const next = links( main( councils.html ) ).find( ( link ) => 'Next page' === link.says );
	assert.ok( next && next.href.includes( 'smd_page=2' ) && next.href.includes( 'smd_kind=council' ), 'no link to the second page that keeps the kind' );
	const second = await page( next.href.replace( /&amp;|&#038;/g, '&' ) );
	assert.match( text( main( second.html ) ), /Showing 49 to 96 of [\d,]+ names\./ );
	assert.ok( links( main( second.html ) ).some( ( link ) => 'Previous page' === link.says ), 'the second page has no way back' );
	// Every name leads to a page of its own.
	const names = links( main( councils.html ) ).filter( ( link ) => /\/entity\/council\/\d+\/$/.test( link.href ) );
	assert.equal( names.length, 48, 'not every council on the page links to its own page' );
	assert.equal( ( await page( names[ 0 ].href ) ).status, 200 );
} );

test( 'A visitor cannot see the card preview of any collection', async () => {
	for ( const id of [ made.term_list.id, made.group.draft ] ) {
		const answer = await page( '/explore/?smd_preview=' + id );
		assert.equal( answer.status, 403, 'the card preview answered a visitor for collection ' + id );
		assert.ok( ! answer.html.includes( 'SMD Test' ), 'the refusal page names the collection' );
	}
} );

test( 'Addresses that lead nowhere answer "not found"', async () => {
	const nowhere = [
		made.term_list.url + 'term/no-such-subject-anywhere/',
		term.href + 'category/no-such-category/',
		term.href + 'category/uncategorized/',
		// A list of subjects has no categories of its own, only its subjects have.
		made.term_list.url + 'category/history/',
		// A subject's address works only on a collection that is a list of subjects.
		BASE + '/explore/order-of-the-arrow/' + term.href.split( '/smd-test-term-list/' )[ 1 ],
		made.group.url + term.href.split( '/smd-test-term-list/' )[ 1 ],
		// A draft has no public page, wherever it sits.
		made.group.url + 'smd-test-draft/',
		BASE + '/explore/index/no-such-thing/',
	];
	for ( const address of nowhere ) {
		const answer = await page( address );
		assert.equal( answer.status, 404, 'expected "not found": ' + address );
	}
} );

test( 'What a visitor types is never printed back as code', async () => {
	const typed = encodeURIComponent( '<script>alert(1)</script>' );
	for ( const address of [ made.term_list.url + '?smd_q=' + typed, term.href + '?smd_q=' + typed, '/explore/index/?smd_q=' + typed, '/explore/?smd_preview=' + typed ] ) {
		const answer = await page( address );
		assert.ok( ! answer.html.includes( '<script>alert(1)</script>' ), 'printed back: ' + address );
	}
} );
