/**
 * The lists of councils, lodges and camps, checked from the outside the way a visitor who is
 * not signed in walks them:
 *
 *   the list's first page (states only) -> one state -> "show the ones with nothing saved
 *   too" and back -> a search from the first page -> a council -> "Part of this council"
 *   -> a lodge and a camp of that council
 *
 * plus the list that has both settings switched off (one long list, as before), and the
 * addresses that must answer "not found".
 *
 * Every number a page shows is compared with a number counted on its own, straight from the
 * index (tests/index-facts.php, handed over by tests/fixtures.php). It only reads pages and
 * never logs in.
 *
 * Run it (PowerShell, from this plugin's folder), against the test site on this PC:
 *
 *   $env:NODE_TLS_REJECT_UNAUTHORIZED = '0'; node --test tests/states.test.mjs
 *
 * or run everything at once: node tests/run-all.mjs
 */

import { test, before, after } from 'node:test';
import assert from 'node:assert/strict';
import { page, text, main, tabTitle, links, fixtures } from './support.mjs';

const TYPES = [ 'council', 'lodge', 'camp' ];
const ON_A_PAGE = 48;

let made;
let done = () => {};

/** 1234 as a page writes it: 1,234. */
const written = ( number ) => number.toLocaleString( 'en-US' );

/** "30 councils" or "1 council". */
const counted = ( number, list ) => written( number ) + ' ' + ( 1 === number ? list.one : list.many );

/** The first letter as a capital. */
const capital = ( words ) => words.charAt( 0 ).toUpperCase() + words.slice( 1 );

/** The links of a page that lead to a lodge, camp or council. */
const records = ( html, type ) => links( html ).filter( ( link ) => new RegExp( '/entity/' + type + '/\\d+/$' ).test( link.href ) );

/** The link whose words are exactly one of the given. */
const linkOf = ( html, ...words ) => links( html ).find( ( link ) => words.includes( link.says ) );

before( () => {
	const set = fixtures();
	made = set.made;
	done = set.done;
} );

after( () => done() );

for ( const type of TYPES ) {
	test( 'The list of ' + type + 's: the first page shows states only, and their numbers add up', async ( t ) => {
		const list = made.lists[ type ];
		if ( ! list ) {
			t.skip( 'The starter list of ' + type + 's is not published on this site.' );
			return;
		}
		const first = await page( list.url );
		assert.equal( first.status, 200 );
		const inner = main( first.html );
		const words = text( inner );

		const line = written( list.memories ) + ' memories from ' + counted( list.with, list ) + ', in ' + list.states + ' states.';
		assert.ok( words.includes( line ), 'the page does not say: ' + line );
		t.diagnostic( list.url + ' says: ' + line );

		// A state with a single name on record has no page of its own: its card leads straight to the name.
		const states = links( inner ).filter( ( link ) => link.href.startsWith( list.url + 'state/' ) || new RegExp( '^' + list.url + 'entity/' + type + '/\\d+/$' ).test( link.href ) );
		assert.equal( states.length, list.states + ( list.none ? 1 : 0 ), 'not one card for each state with memories' );
		let sum = 0;
		for ( const state of states ) {
			const found = state.says.match( new RegExp( ' ([\\d,]+) (' + list.one + '|' + list.many + ') [\\d,]+ memor(y|ies)$' ) );
			assert.ok( found, 'a state card does not say how many it opens: ' + state.says );
			assert.ok( Number( found[ 1 ].replace( /,/g, '' ) ) > 0, 'a state with nothing to show has a card: ' + state.says );
			sum += Number( found[ 1 ].replace( /,/g, '' ) );
		}
		assert.equal( sum, list.with, 'the numbers on the state cards do not add up to the ' + list.many + ' with memories' );
		assert.equal( states[ states.length - 1 ].says.startsWith( 'State not recorded' ), list.none > 0, '"State not recorded" is (or is not) the last card' );
		if ( list.none ) {
			assert.ok( states[ states.length - 1 ].says.includes( ' ' + counted( list.none, list ) + ' ' ) );
		}

		// Organized: not one record, not one "no memories yet", no A to Z row, no "Showing 1 to 48".
		assert.ok( records( inner, type ).length < 12, 'the first page lists ' + list.many );
		assert.ok( ! words.includes( 'No memories yet' ), 'the first page shows something with no memories' );
		assert.ok( ! inner.includes( 'smd_letter=' ), 'the first page has the A to Z row' );
		assert.ok( ! /Showing \d/.test( words ), 'the first page says "Showing ..."' );

		// The search box is there when the collection shows one, and only then.
		assert.equal( inner.includes( 'name="smd_q"' ) && words.includes( 'Name of the ' + list.one ), list.search, list.search ? 'the search box is missing' : 'a search box is shown though the collection shows none' );
		// Words of the machine room stay out of what a visitor reads.
		assert.ok( ! /\b(entity|entities|directory|records?)\b/i.test( words.replace( 'State not recorded', '' ) ), 'the page uses a word a visitor would not: ' + words.match( /\b(entity|entities|directory|records?)\b/i ) );
	} );

	test( 'The list of ' + type + 's: one state lists its ' + type + 's with memories, offers the others, and leads back', async ( t ) => {
		const list = made.lists[ type ];
		if ( ! list || ! list.biggest ) {
			t.skip( 'No published list of ' + type + 's with a state to open.' );
			return;
		}
		const big = list.biggest;
		const address = list.url + 'state/' + big.slug + '/';
		t.diagnostic( address + ': ' + counted( big.with, list ) + ' with memories of ' + written( big.total ) );

		const state = await page( address );
		assert.equal( state.status, 200 );
		const inner = main( state.html );
		const words = text( inner );
		assert.ok( words.startsWith( list.trail + ' › ' + big.name + ' ' + capital( list.many ) + ' in ' + big.name ), 'the trail or the heading is wrong: ' + words.slice( 0, 160 ) );
		assert.ok( links( inner ).some( ( link ) => link.href === list.url && link.says === list.title ), 'the trail does not lead back to the list' );
		assert.ok( tabTitle( state.html ).startsWith( big.name + ' – ' + list.title ), 'the browser tab does not name the state and the collection' );
		assert.ok( state.html.includes( '<link rel="canonical" href="' + address + '"' ), 'the page does not give its own address as the one true address' );

		const shown = records( inner, type );
		assert.equal( shown.length, Math.min( ON_A_PAGE, big.with ) );
		assert.ok( shown.every( ( link ) => /\d memor(y|ies)$/.test( link.says ) ), 'a card does not say its number of memories' );
		assert.ok( ! words.includes( 'No memories yet' ), 'something with no memories is listed without being asked for' );

		// The letter row and the page links only when the list does not fit on one page.
		if ( big.with > ON_A_PAGE ) {
			assert.ok( words.includes( 'Showing 1 to ' + ON_A_PAGE + ' of ' + written( big.with ) + ' ' + list.many + '.' ) );
			assert.ok( inner.includes( 'smd_letter=' ), 'a long list has no A to Z row' );
			const second = await page( address + 'page/2/' );
			assert.equal( second.status, 200 );
			assert.equal( records( main( second.html ), type ).length, Math.min( ON_A_PAGE, big.with - ON_A_PAGE ) );
			assert.ok( links( inner ).some( ( link ) => link.href === address + 'page/2/' ), 'a long list has no link to its second page' );
		} else {
			assert.ok( words.includes( counted( big.with, list ) + '.' ) );
			assert.ok( ! inner.includes( 'smd_letter=' ), 'a list that fits on one page has the A to Z row' );
			assert.ok( ! inner.includes( '/page/2/' ), 'a list that fits on one page has page links' );
		}

		// The ones with nothing saved yet: counted in one line, shown on request, and a way back.
		const rest = big.total - big.with;
		if ( rest > 0 ) {
			const line = written( rest ) + ' more ' + ( 1 === rest ? list.one : list.many ) + ' in ' + big.name + ( 1 === rest ? ' has' : ' have' ) + ' nothing saved yet.';
			assert.ok( words.includes( line ), 'the page does not say: ' + line );
			const more = linkOf( inner, 'Show them too', 'Show it too' );
			assert.ok( more, 'there is no link to show them too' );
			assert.equal( more.href, address + '?smd_all=1' );

			const all = await page( more.href );
			assert.equal( all.status, 200 );
			const allInner = main( all.html );
			const allWords = text( allInner );
			assert.ok( big.total > ON_A_PAGE ? allWords.includes( 'of ' + written( big.total ) + ' ' + list.many + '.' ) : allWords.includes( counted( big.total, list ) + '.' ), 'shown too, the list does not hold all ' + big.total );
			assert.ok( allWords.includes( written( rest ) + ' ' + ( 1 === rest ? list.one : list.many ) + ' in ' + big.name + ( 1 === rest ? ' has nothing saved yet and is shown too.' : ' have nothing saved yet and are shown too.' ) ) );
			assert.ok( allInner.includes( 'name="smd_all" value="1"' ), 'a search from here would forget that they are shown too' );
			const back = linkOf( allInner, 'Leave them out', 'Leave it out' );
			assert.ok( back, 'there is no link back' );
			assert.equal( back.href, address );
		} else {
			assert.ok( ! linkOf( inner, 'Show them too', 'Show it too' ), 'the page offers to show more, but the state has no more' );
		}
	} );

	test( 'The list of ' + type + 's: a search from the first page looks in every state and names each one\'s state', async ( t ) => {
		const list = made.lists[ type ];
		if ( ! list || ! list.sample ) {
			t.skip( 'No published list of ' + type + 's to search.' );
			return;
		}
		const typed = list.sample.name.split( '(' )[ 0 ].trim();
		const found = await page( list.url + '?smd_q=' + encodeURIComponent( typed ) );
		assert.equal( found.status, 200 );
		const inner = main( found.html );
		const words = text( inner );
		assert.ok( words.startsWith( list.trail + ' › Search ' + list.title ), 'the trail is not Explore › the collection › Search: ' + words.slice( 0, 120 ) );
		assert.ok( links( inner ).some( ( link ) => link.href === list.url && link.says === list.title ), 'the trail does not lead back to the states' );

		const hit = links( inner ).find( ( link ) => link.href === list.url + 'entity/' + type + '/' + list.sample.id + '/' );
		assert.ok( hit, typed + ' was not found' );
		assert.ok( hit.says.includes( list.biggest.name ), 'the card does not name its state (' + list.biggest.name + '): ' + hit.says );
		assert.ok( records( inner, type ).every( ( link ) => /\d memor(y|ies)$/.test( link.says ) ), 'a match with no memories is listed without being asked for' );
		assert.equal( links( inner ).filter( ( link ) => link.href.includes( '/state/' ) ).length, 0, 'the results still show the state cards' );

		// A name that has nothing saved yet is found only on request, and a link leads back.
		const bare = list.bare.name.split( '(' )[ 0 ].trim();
		const none = await page( list.url + '?smd_q=' + encodeURIComponent( bare ) );
		const bareAddress = list.url + 'entity/' + type + '/' + list.bare.id + '/';
		assert.ok( ! links( main( none.html ) ).some( ( link ) => link.href === bareAddress ), bare + ' has no memories, yet it is listed' );
		assert.match( text( main( none.html ) ), / nothing saved yet\./ );
		const more = linkOf( main( none.html ), 'Show them too', 'Show it too', 'Show them', 'Show it' );
		assert.ok( more && more.href.includes( 'smd_all=1' ) && more.href.includes( 'smd_q=' ), 'there is no link to show the ones with nothing saved yet' );
		// The name may be one of many that match: it is looked for on every page of the results.
		let seen = null;
		for ( let number = 1; number <= 30 && ! seen; number++ ) {
			const shown = await page( 1 === number ? more.href : more.href.replace( '?', 'page/' + number + '/?' ) );
			if ( 200 !== shown.status ) {
				break;
			}
			seen = links( main( shown.html ) ).find( ( link ) => link.href === bareAddress ) || null;
			if ( 1 === number ) {
				const back = linkOf( main( shown.html ), 'Leave them out', 'Leave it out' );
				assert.ok( back && ! back.href.includes( 'smd_all' ) && back.href.includes( 'smd_q=' ), 'there is no link back that keeps the search' );
			}
		}
		assert.ok( seen && seen.says.endsWith( 'No memories yet' ), bare + ' is not listed when asked for' );
	} );
}

test( '"Part of this council": its lodges and camps with memories, each leading to its own page', async ( t ) => {
	const { council, lodge, camp } = made.lists;
	const parts = made.council;
	if ( ! council || ! lodge || ! camp || ! parts.with ) {
		t.skip( 'The three lists are not all published, or no council has both a lodge and a camp with memories.' );
		return;
	}
	const address = council.url + 'entity/council/' + parts.with.id + '/';
	const own = await page( address );
	assert.equal( own.status, 200 );
	const inner = main( own.html );
	const words = text( inner );
	assert.match( words, new RegExp( '^' + council.trail.replace( /[.*+?^${}()|[\]\\]/g, '\\$&' ) + ' › .+ › ' ), 'the trail does not go through the council\'s state' );
	assert.ok( words.includes( 'Part of this council' ), 'the section is missing on ' + address );
	assert.ok( words.indexOf( 'Part of this council' ) > words.indexOf( 'Browse by category' ), 'the section does not come after the six categories' );
	const section = words.slice( words.indexOf( 'Part of this council' ) );
	assert.ok( section.indexOf( ' Lodges ' ) > 0 && section.indexOf( ' Lodges ' ) < section.indexOf( ' Camps ' ), 'the lodges do not come before the camps' );

	for ( const [ kind, list, names ] of [ [ 'lodge', lodge, parts.with.lodges ], [ 'camp', camp, parts.with.camps ] ] ) {
		assert.equal( records( inner, kind ).length, Object.keys( names ).length, 'not exactly the ' + kind + 's with memories are shown' );
		for ( const [ id, name ] of Object.entries( names ) ) {
			const card = links( inner ).find( ( link ) => link.href === list.url + 'entity/' + kind + '/' + id + '/' );
			assert.ok( card, name + ' is not shown, or does not lead to its page in "' + list.title + '"' );
			assert.ok( card.says.startsWith( name ) && /\d memor(y|ies)$/.test( card.says ), 'the card is not the name with its number of memories: ' + card.says );
			const opened = await page( card.href );
			assert.equal( opened.status, 200, card.href );
			assert.ok( text( main( opened.html ) ).includes( name ), 'the opened page is not ' + name );
		}
	}

	if ( parts.without ) {
		const plain = await page( council.url + 'entity/council/' + parts.without + '/' );
		assert.equal( plain.status, 200 );
		assert.ok( ! text( main( plain.html ) ).includes( 'Part of this council' ), 'a council with no lodge or camp with memories shows the section' );
	}
	// Not on a lodge's page, and not on one of the council's categories.
	assert.ok( ! text( main( ( await page( lodge.url + 'entity/lodge/' + Object.keys( parts.with.lodges )[ 0 ] + '/' ) ).html ) ).includes( 'Part of this council' ) );
	assert.ok( ! text( main( ( await page( address + 'category/history/' ) ).html ) ).includes( 'Part of this council' ) );
} );

test( 'Both settings switched off: one long list of every lodge, as before', async ( t ) => {
	const lodge = made.lists.lodge;
	if ( ! lodge ) {
		t.skip( 'The starter list of lodges is not published on this site.' );
		return;
	}
	const flat = await page( made.flat_list.url );
	assert.equal( flat.status, 200 );
	const inner = main( flat.html );
	const words = text( inner );
	assert.ok( words.includes( 'Showing 1 to ' + ON_A_PAGE + ' of ' + written( lodge.total ) + ' lodges.' ), 'the list does not hold every lodge: ' + words.slice( 0, 200 ) );
	assert.equal( records( inner, 'lodge' ).length, ON_A_PAGE );
	assert.ok( inner.includes( 'smd_letter=' ), 'the long list has no A to Z row' );
	assert.equal( links( inner ).filter( ( link ) => link.href.includes( '/state/' ) ).length, 0, 'the list shows state cards although "Open the list by state" is off' );
	assert.ok( ! / nothing saved yet/.test( words ), 'the list offers to show more although every lodge is listed' );
	// Its card, on the page of the group it sits under, says the memories it opens, never the lodges on record.
	const card = links( main( ( await page( made.flat_list.parent_url ) ).html ) ).find( ( link ) => link.href === made.flat_list.url );
	assert.ok( card && card.says.includes( written( lodge.memories ) + ' memories' ) && ! card.says.includes( written( lodge.total ) ), 'its card does not say ' + written( lodge.memories ) + ' memories: ' + ( card && card.says ) );
} );

test( 'State addresses that lead nowhere answer "not found"', async () => {
	const nowhere = [
		// A list that does not open by state has no state pages.
		made.flat_list.url + 'state/texas/',
		// A state is a step of a list of lodges, camps or councils only.
		made.term_list.url + 'state/texas/',
		made.group.url + 'state/texas/',
	];
	for ( const type of TYPES ) {
		const list = made.lists[ type ];
		if ( list && list.biggest ) {
			nowhere.push( list.url + 'state/no-such-state/', list.url + 'state/' + list.biggest.slug + '/category/history/', list.url + 'state/' + list.biggest.slug + '/no-such-step/' );
		}
	}
	for ( const address of nowhere ) {
		const answer = await page( address );
		assert.equal( answer.status, 404, 'expected "not found": ' + address );
	}
} );

test( 'What a visitor types into a list is never printed back as code', async ( t ) => {
	const list = [ made.lists.council, made.lists.lodge, made.lists.camp ].find( ( one ) => one && one.biggest && one.search );
	if ( ! list ) {
		t.skip( 'No published list with a search box.' );
		return;
	}
	const typed = '<script>alert(1)</script>';
	for ( const address of [ list.url, list.url + 'state/' + list.biggest.slug + '/' ] ) {
		for ( const choice of [ '?smd_q=', '?smd_all=1&smd_q=', '?smd_letter=' ] ) {
			const answer = await page( address + choice + encodeURIComponent( typed ) );
			assert.equal( answer.status, 200, address + choice );
			assert.ok( ! answer.html.includes( typed ), 'printed back as code: ' + address + choice );
		}
	}
	// The words typed are shown back as words: a tag is dropped, a quotation mark stays a mark,
	// in the sentence and in the box.
	const none = await page( list.url + '?smd_q=' + encodeURIComponent( 'zz"<b>qq' ) );
	const inner = main( none.html );
	assert.ok( text( inner.replace( /&quot;|&#034;/g, '"' ) ).includes( 'matches “zz"qq”' ), 'the words typed are not shown back as words' );
	assert.ok( /name="smd_q" value="zz(&quot;|&#034;)qq"/.test( inner ), 'the box does not keep the words typed, safely' );
} );
