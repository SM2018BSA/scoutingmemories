/**
 * The seven ways of showing a collection, in a real browser.
 *
 *   - every way of showing, on test collections made by tests/fixtures.php, on a phone (390)
 *     and on a desktop screen (1280), as a visitor who is not signed in: the page answers, no
 *     accessibility fault (axe), no sideways scroll, nothing cut off, the Tab key walks the
 *     page in reading order and what it stands on is marked;
 *   - a group's own page, hide and show while empty, the single-child rule, and a number on
 *     a card against the memories its pages really list;
 *   - the General Index's complete lists;
 *   - the edit screen as a test administrator: each setting is changed, saved, and the public
 *     page is opened to see it; an A to Z list is not offered to a collection with no parent,
 *     and a forced save of one is refused in plain words;
 *   - the preview of a tree that is not published yet: its drafts show with real numbers to
 *     an administrator, and nothing of it shows to a visitor;
 *   - a picture of every new kind of page at 1440 and 390 pixels wide, and of the edit screen,
 *     in tests/shots/ (their names begin with "modes-").
 *
 * It signs in without a password (tests/session.php, the test user smtest_admin), changes
 * only test collections made by tests/fixtures.php, and goes to no other host than the test
 * site on this PC. Chrome through Playwright, and axe, are borrowed from the theme worktree
 * as in tests/browser.test.mjs; when they are not found every check is skipped with a line
 * that says so.
 *
 * Run it (PowerShell, from this plugin's folder), against the test site on this PC:
 *
 *   node --test tests/modes.test.mjs
 *
 * or with the other quick checks: node tests/run-all.mjs --quick
 */

import { test, before, after } from 'node:test';
import assert from 'node:assert/strict';
import { createRequire } from 'node:module';
import { mkdirSync } from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { BASE, SITE_FOLDER, fixtures, session } from './support.mjs';

const HERE = path.dirname( fileURLToPath( import.meta.url ) );
const SHOTS = path.join( HERE, 'shots' );
const TOOLS_FROM = process.env.SMD_PLAYWRIGHT_FROM || path.resolve( SITE_FOLDER, '../sm-tailwind/wp-content/themes/Scouting-Memories-2026' );

const SCREENS = [
	{ name: 'phone', width: 390, height: 844 },
	{ name: 'desktop', width: 1280, height: 900 },
];
const PICTURES = [ 1440, 390 ];

let chromium;
let AxeBuilder;
let missing = '';
try {
	const need = createRequire( path.join( TOOLS_FROM, 'package.json' ) );
	( { chromium } = need( 'playwright' ) );
	AxeBuilder = need( '@axe-core/playwright' ).default;
} catch ( error ) {
	missing = 'Playwright and axe were not found in ' + TOOLS_FROM + ' (set SMD_PLAYWRIGHT_FROM). Nothing was checked in a browser.';
}

const HOST = new URL( BASE ).hostname;
const ADMIN = BASE + '/wp-admin/';
/** The site's own main menu is the theme's: its faults are reported, not counted (see browser.test.mjs). */
const THEME_MENU = '#primary-menu';

let browser;
let made;
let removeFixtures = () => {};
let signedIn;
let admin;
let adminPage;
let visitor;
let visitorPage;

/** axe's findings on a page, without the theme's menu, as short lines a person can read. */
async function faults( page, without = THEME_MENU ) {
	let axe = new AxeBuilder( { page } );
	if ( without && ( await page.locator( without ).count() ) > 0 ) {
		axe = axe.exclude( without );
	}
	const found = await axe.analyze();
	return found.violations.map( ( fault ) => fault.id + ': ' + fault.help + ' (' + fault.nodes.map( ( node ) => node.target.join( ' ' ) ).slice( 0, 3 ).join( ' | ' ) + ')' );
}

/** How many pixels a page is wider than its window (0 = no sideways scroll). */
const overflow = ( page ) => page.evaluate( () => Math.max( 0, document.documentElement.scrollWidth - document.documentElement.clientWidth ) );

/** The words inside <main>, with every run of spaces as one space. */
const words = async ( page ) => ( await page.locator( 'main' ).first().innerText() ).replace( /\s+/g, ' ' ).trim();

/** The links inside <main>: where each leads and what it says. */
const links = ( page ) => page.$$eval( 'main a[href]', ( all ) => all.map( ( link ) => ( { href: link.href, says: link.innerText.replace( /\s+/g, ' ' ).trim() } ) ) );

/** The first number written in some words: "1,454 memories" gives 1454. */
const number = ( text ) => Number( ( text.match( /[\d,]+/ ) || [ '0' ] )[ 0 ].replace( /,/g, '' ) );

/** A picture of the whole page, for a person to look at. */
async function picture( page, name ) {
	mkdirSync( SHOTS, { recursive: true } );
	await page.evaluate( () => window.scrollTo( 0, 0 ) );
	await page.screenshot( { path: path.join( SHOTS, 'modes-' + name + '.png' ), fullPage: true } );
}

/**
 * Walks the first links and boxes of <main> with the Tab key. Gives the faults found: a
 * step out of reading order, or a place the Tab key stands on that is not marked.
 */
async function tabWalk( page, steps = 8 ) {
	return page.evaluate( async ( most ) => {
		const seen = [ ...document.querySelectorAll( 'main a[href], main input:not([type="hidden"]), main select, main button' ) ].filter( ( part ) => null !== part.offsetParent );
		const wrong = [];
		if ( ! seen.length ) {
			return wrong;
		}
		seen[ 0 ].focus( { focusVisible: true } );
		for ( let step = 0; step < Math.min( most, seen.length ); step++ ) {
			const here = document.activeElement;
			if ( here !== seen[ step ] ) {
				wrong.push( 'step ' + ( step + 1 ) + ' of the Tab key is not the next thing in reading order' );
				break;
			}
			const style = getComputedStyle( here );
			const marked = ( 'none' !== style.outlineStyle && parseFloat( style.outlineWidth ) > 0 ) || 'none' !== style.boxShadow;
			if ( step > 0 && ! marked ) {
				wrong.push( 'the Tab key stands on "' + ( here.innerText || here.name || here.tagName ).trim().slice( 0, 40 ) + '" and nothing marks it' );
			}
			// The next stop, as the browser itself would choose it.
			const next = seen[ step + 1 ];
			if ( ! next ) {
				break;
			}
			next.focus( { focusVisible: true } );
		}
		return wrong;
	}, steps );
}

/** Chooses in one of the plain lists of the edit screen by the words a person reads. */
const choose = ( key, label ) => adminPage.selectOption( '#acf-' + key, { label } );

/** Flips one of the Yes/No switches to what is asked, by clicking it as a person does. */
async function flip( key, on ) {
	const box = adminPage.locator( '.acf-field[data-key="' + key + '"]' );
	if ( ( await box.locator( 'input[type="checkbox"]' ).isChecked() ) !== on ) {
		await box.locator( '.acf-switch' ).click();
	}
	assert.equal( await box.locator( 'input[type="checkbox"]' ).isChecked(), on, 'the switch ' + key + ' did not turn' );
}

/** Types into a search-as-you-type picker and clicks the name it then offers. */
async function pick( key, typed, name ) {
	const box = adminPage.locator( '.acf-field[data-key="' + key + '"]' );
	await box.locator( '.select2-selection' ).click();
	await adminPage.locator( '.select2-container--open .select2-search__field' ).last().pressSequentially( typed, { delay: 40 } );
	const offered = adminPage.locator( '.select2-results__option[role="option"], .select2-results__option[role="treeitem"]' ).filter( { hasText: name } ).first();
	await offered.waitFor( { timeout: 15000 } );
	await offered.click();
}

/** The settings a person can see on the edit screen right now, by their names. */
const shownSettings = () => adminPage.$$eval( '.acf-field[data-name]', ( fields ) => fields.filter( ( field ) => null !== field.offsetParent ).map( ( field ) => field.dataset.name ) );

const openEditor = async ( id ) => {
	await adminPage.goto( ADMIN + 'post.php?post=' + id + '&action=edit', { waitUntil: 'load' } );
	await adminPage.waitForSelector( '#acf-field_smd_presentation' );
};

/** Presses Update and waits for WordPress's answer page. */
async function update() {
	await Promise.all( [ adminPage.waitForURL( /[?&]message=\d+/, { timeout: 60000 } ), adminPage.locator( '#publish' ).click() ] );
	await adminPage.waitForSelector( '#acf-field_smd_presentation' );
}

/** A public page as the visitor sees it: the status, then the page left open for reading. */
async function visit( address ) {
	const answer = await visitorPage.goto( address, { waitUntil: 'load' } );
	return answer.status();
}

before( async () => {
	if ( missing ) {
		return;
	}
	const set = fixtures();
	made = set.made;
	removeFixtures = set.done;
	signedIn = session( 'smtest_admin' );

	browser = await chromium.launch( { channel: 'chrome', headless: true } );
	admin = await browser.newContext( { ignoreHTTPSErrors: true, viewport: { width: 1440, height: 900 } } );
	await admin.addCookies( signedIn.cookies.map( ( cookie ) => ( { name: cookie.name, value: cookie.value, domain: HOST, path: '/', secure: true, httpOnly: true } ) ) );
	adminPage = await admin.newPage();
	// Leaving an edit screen with something unsaved asks "are you sure": the answer is yes.
	adminPage.on( 'dialog', ( dialog ) => dialog.accept().catch( () => {} ) );
	visitor = await browser.newContext( { ignoreHTTPSErrors: true, viewport: { width: 1280, height: 900 } } );
	visitorPage = await visitor.newPage();
} );

after( async () => {
	if ( browser ) {
		await browser.close();
	}
	if ( signedIn ) {
		signedIn.stop();
	}
	removeFixtures();
} );

/** One example of every new kind of page, by a short name (also the name of its picture). */
function examples() {
	const m = made.modes;
	const pages = {
		'cards-for-collections': made.flat_list.parent_url,
		'names-in-groups-by-decade': m.grouped_period.url,
		'one-decade': m.grouped_period.url + 'group/1950s/',
		'names-in-groups-active-or-not': m.grouped_active.url,
		'one-group-no-longer-active': m.grouped_active.url + 'group/former/',
		'a-to-z-list': m.alphabetical.url,
		'one-subjects-own-page': m.historical_entity.url,
		'cards-and-memories-together': m.mixed.url,
		'list-of-memories': m.mixed_child.url,
		'shown-while-empty': m.empty_shown.url,
		'editions-of-an-event': made.term_list.url,
		'general-index': BASE + '/explore/index/',
		'general-index-councils': BASE + '/explore/index/?smd_kind=council',
		'general-index-search': BASE + '/explore/index/?smd_q=camp&smd_kind=camp',
	};
	if ( made.lists.council ) {
		pages[ 'names-in-groups-by-state' ] = made.lists.council.url;
		pages[ 'one-state' ] = made.lists.council.url + 'state/' + made.lists.council.biggest.slug + '/';
		pages[ 'a-names-own-page' ] = made.lists.council.url + 'entity/council/' + made.lists.council.sample.id + '/';
	}
	return pages;
}

for ( const screen of SCREENS ) {
	test( 'Every way of showing on a ' + screen.name + ' screen (' + screen.width + ' wide): answers, no accessibility fault, no sideways scroll, the Tab key in order', { skip: missing || false }, async ( t ) => {
		const context = await browser.newContext( { ignoreHTTPSErrors: true, viewport: { width: screen.width, height: screen.height } } );
		const page = await context.newPage();
		const wrong = [];
		try {
			for ( const [ name, address ] of Object.entries( examples() ) ) {
				const answer = await page.goto( address, { waitUntil: 'load' } );
				if ( 200 !== answer.status() ) {
					wrong.push( name + ' — answered ' + answer.status() + ': ' + address );
					continue;
				}
				for ( const fault of await faults( page ) ) {
					wrong.push( name + ' — ' + fault );
				}
				const wider = await overflow( page );
				if ( wider > 0 ) {
					wrong.push( name + ' — scrolls sideways by ' + wider + ' pixels' );
				}
				const cut = await page.evaluate( () => {
					const space = document.querySelector( 'main' ).getBoundingClientRect();
					return [ ...document.querySelectorAll( 'main a, main li, main form, main p' ) ].filter( ( part ) => part.getBoundingClientRect().right > space.right + 1 || part.scrollWidth > part.clientWidth + 1 ).length;
				} );
				if ( cut > 0 ) {
					wrong.push( name + ' — ' + cut + ' part(s) run past the edge or are cut off' );
				}
				for ( const fault of await tabWalk( page ) ) {
					wrong.push( name + ' — ' + fault );
				}
				// Words of the machine room stay out of what a visitor reads.
				const said = ( await words( page ) ).replace( /State not recorded|Years not recorded|Not recorded/g, '' );
				const slipped = said.match( /\b(entity|entities|taxonomy|taxonomies|slug|grouped_directory|navigation_grid)\b/i );
				if ( slipped ) {
					wrong.push( name + ' — uses a word a visitor would not: ' + slipped[ 0 ] );
				}
			}
			t.diagnostic( Object.keys( examples() ).length + ' pages opened at ' + screen.width + ' wide' );
			assert.deepEqual( wrong, [] );
		} finally {
			await context.close();
		}
	} );
}

test( 'Names in groups: a card for each group with its memories and its names, and each group has a page of its own', { skip: missing || false }, async () => {
	const m = made.modes;
	assert.equal( await visit( m.grouped_active.url ), 200 );
	const cards = ( await links( visitorPage ) ).filter( ( link ) => link.href.includes( '/group/' ) );
	assert.deepEqual( cards.map( ( card ) => card.says.replace( / [\d,]+ councils? [\d,]+ memor(y|ies)$/, '' ) ).slice( 0, 2 ), [ 'Active today', 'No longer active' ] );
	for ( const card of cards.slice( 0, 2 ) ) {
		assert.match( card.says, / [\d,]+ councils? [\d,]+ memor(y|ies)$/, 'a group card does not say its names and its memories: ' + card.says );
	}
	const first = await words( visitorPage );
	assert.ok( ! /Showing \d/.test( first ), 'the first page lists names, not only groups' );

	// One group's page: the trail leads back, the line counts what the card promised, Back works.
	const former = cards.find( ( card ) => card.says.startsWith( 'No longer active' ) );
	assert.equal( await visit( former.href ), 200 );
	const inside = await words( visitorPage );
	assert.ok( inside.includes( 'Councils that are no longer active' ), 'the heading of the group is wrong: ' + inside.slice( 0, 160 ) );
	assert.ok( inside.includes( 'SMD Test Councils Active or Not › No longer active' ), 'the trail does not name the collection and the group: ' + inside.slice( 0, 160 ) );
	const promised = former.says.match( /([\d,]+) councils? ([\d,]+) memor/ );
	assert.ok( inside.includes( promised[ 2 ] + ' memories from ' + promised[ 1 ] + ' councils' ), 'the group page does not count what its card promised (' + promised[ 2 ] + ' from ' + promised[ 1 ] + '): ' + inside.slice( 0, 260 ) );
	assert.ok( ! inside.includes( 'No memories yet' ), 'a council with no memory is listed without being asked for' );
	await visitorPage.goBack( { waitUntil: 'load' } );
	assert.equal( visitorPage.url(), m.grouped_active.url, 'the Back button does not lead back to the groups' );

	// By decade: the cards run from the earliest decade on.
	assert.equal( await visit( m.grouped_period.url ), 200 );
	const decades = ( await links( visitorPage ) ).map( ( link ) => ( link.says.match( /^(\d{4})s / ) || [] )[ 1 ] ).filter( Boolean ).map( Number );
	assert.ok( decades.length > 3, 'fewer than four decades are shown' );
	assert.deepEqual( decades, [ ...decades ].sort( ( a, b ) => a - b ), 'the decades are not in order' );
	assert.equal( await visit( m.grouped_period.url + 'group/1790s/' ), 404, 'a decade with nothing answers' );
} );

test( 'A number on a card is the number of memories its pages list, each once', { skip: missing || false }, async () => {
	// The smallest state of the A to Z list of states: its card, then every memory under it.
	assert.equal( await visit( made.modes.alphabetical.url ), 200 );
	const names = ( await links( visitorPage ) ).filter( ( link ) => /\/entity\/state\/\d+\/$/.test( link.href ) && /[\d,]+ memor(y|ies)$/.test( link.says ) );
	assert.ok( names.length > 5, 'the A to Z list shows no names with memories' );
	const small = names.map( ( link ) => ( { ...link, count: number( link.says.match( /([\d,]+) memor(y|ies)$/ )[ 0 ] ) } ) ).filter( ( link ) => link.count >= 2 && link.count <= 10 ).sort( ( a, b ) => a.count - b.count )[ 0 ];
	assert.ok( small, 'no state with two to ten memories to count by hand' );

	assert.equal( await visit( small.href ), 200 );
	const categories = ( await links( visitorPage ) ).filter( ( link ) => link.href.includes( '/category/' ) );
	assert.ok( categories.length > 0, 'the name\'s page links to no category' );
	const memories = new Set();
	let added = 0;
	for ( const category of categories ) {
		added += number( category.says.match( /([\d,]+) memor(y|ies)/ )?.[ 0 ] || '0' );
		assert.equal( await visit( category.href ), 200 );
		for ( const link of await links( visitorPage ) ) {
			if ( link.href.startsWith( BASE ) && ! link.href.includes( '/explore/' ) && link.says !== '' ) {
				memories.add( link.href.split( '#' )[ 0 ] );
			}
		}
	}
	assert.equal( memories.size, small.count, small.says + ': its pages list ' + memories.size + ' different memories (its category cards add up to ' + added + ')' );
} );

test( 'Hidden while empty, shown when set so, and a step that narrows nothing is passed over', { skip: missing || false }, async () => {
	const m = made.modes;
	assert.equal( await visit( made.flat_list.parent_url ), 200 );
	const cards = await links( visitorPage );
	assert.ok( ! cards.some( ( card ) => card.says.includes( 'SMD Test Empty Hidden' ) ), 'a collection with no memory has a card' );
	const shown = cards.find( ( card ) => card.says.includes( 'SMD Test Empty Shown' ) );
	assert.ok( shown && shown.says.includes( 'No memories yet' ), 'the collection set to show while empty has no card that says "No memories yet"' );
	assert.equal( await visit( m.empty_hidden.url ), 200, 'the address of a hidden collection does not answer' );

	// Every number on the grid is a number of memories, never of names on record.
	for ( const card of cards.filter( ( one ) => one.says.includes( 'SMD Test' ) ) ) {
		assert.ok( /([\d,]+ memor(y|ies)|No memories yet)/.test( card.says ), 'a card does not say its memories: ' + card.says );
		assert.ok( ! / (lodges|camps|councils|states)\b/.test( card.says.replace( /SMD Test [A-Za-z ]+?(?= [\d,]+ memor| No memories)/, '' ) ), 'a card counts names: ' + card.says );
	}

	// One card under it and nothing else: the card on the grid leads straight to that one, and so does the address.
	const step = cards.find( ( card ) => card.says.includes( 'SMD Test Single Step' ) );
	assert.equal( step.href, m.only_child.url, 'the card of a collection with a single card under it does not lead straight to it' );
	assert.equal( await visit( m.only.url ), 200 );
	assert.equal( visitorPage.url(), m.only_child.url, 'the address of a collection with a single card under it does not send the visitor on' );

	// Cards and memories together: one card under it, yet it is a page of its own.
	assert.equal( await visit( m.mixed.url ), 200 );
	assert.equal( visitorPage.url(), m.mixed.url );
	const mixed = await words( visitorPage );
	assert.ok( mixed.includes( 'SMD Test Mixed Child' ), 'the card of the collection under it is missing' );
	assert.match( mixed, /Search for a council/ );
	const all = ( await links( visitorPage ) ).find( ( link ) => 'Browse the complete A to Z list of councils' === link.says );
	assert.ok( all && all.href.includes( '/explore/index/' ) && all.href.includes( 'smd_kind=council' ), 'the link to the complete list is missing or leads elsewhere' );

	// Its search box answers in the General Index, kept to councils.
	await visitorPage.locator( 'main input[name="smd_q"]' ).fill( 'Texas' );
	await Promise.all( [ visitorPage.waitForURL( /\/explore\/index\/\?/ ), visitorPage.locator( 'main form button[type="submit"]' ).first().click() ] );
	assert.match( visitorPage.url(), /smd_kind=council/ );
	assert.match( await words( visitorPage ), /Showing 1 to \d+ of [\d,]+ names\./ );
	const hits = ( await links( visitorPage ) ).filter( ( link ) => /\/entity\/council\/\d+\/$/.test( link.href ) );
	assert.ok( hits.length > 0 && hits.every( ( link ) => /texas/i.test( link.says ) ), 'the answer holds a council whose name does not have the word typed' );
} );

test( 'Pictures of every new kind of page at 1440 and 390 wide', { skip: missing || false }, async ( t ) => {
	for ( const width of PICTURES ) {
		const context = await browser.newContext( { ignoreHTTPSErrors: true, viewport: { width, height: 900 } } );
		const page = await context.newPage();
		try {
			for ( const [ name, address ] of Object.entries( examples() ) ) {
				const answer = await page.goto( address, { waitUntil: 'load' } );
				assert.equal( answer.status(), 200, name );
				await picture( page, name + '-' + width );
			}
		} finally {
			await context.close();
		}
	}
	t.diagnostic( 'Pictures are in ' + SHOTS + ' (modes-*.png)' );
} );

test( 'The edit screen: seven ways of showing, the settings each one needs, and no A to Z list for a collection with no parent', { skip: missing || false }, async () => {
	// A collection under another: all seven are offered.
	await openEditor( made.modes.empty_shown.id );
	assert.deepEqual(
		await adminPage.$$eval( '#acf-field_smd_presentation option', ( options ) => options.map( ( option ) => option.textContent.trim() ) ),
		[ 'Cards for the collections under it', 'Names in groups', 'One subject\'s own page', 'Editions of an event', 'A list of memories', 'A to Z list', 'Cards and memories together' ]
	);
	assert.equal( ( await adminPage.locator( '.acf-field[data-key="field_smd_presentation"] .acf-label label' ).innerText() ).replace( /\s*\*$/, '' ).trim(), 'How this collection is shown' );

	// Each way shows the settings it needs and no others.
	const needs = {
		'Names in groups': { shown: [ 'smd_source', 'smd_group_by', 'smd_group_order' ], hidden: [ 'smd_source_terms', 'smd_parent_term' ] },
		'A to Z list': { shown: [ 'smd_source' ], hidden: [ 'smd_group_by', 'smd_group_order', 'smd_source_terms' ] },
		'A list of memories': { shown: [ 'smd_source_terms' ], hidden: [ 'smd_group_by', 'smd_group_order', 'smd_parent_term' ] },
		'Editions of an event': { shown: [ 'smd_parent_term' ], hidden: [ 'smd_group_by', 'smd_source_terms' ] },
		'Cards for the collections under it': { shown: [], hidden: [ 'smd_group_by', 'smd_group_order', 'smd_parent_term' ] },
	};
	for ( const [ way, settings ] of Object.entries( needs ) ) {
		await choose( 'field_smd_presentation', way );
		const seen = await shownSettings();
		for ( const name of settings.shown ) {
			assert.ok( seen.includes( name ), way + ': the setting ' + name + ' is not shown' );
		}
		for ( const name of settings.hidden ) {
			assert.ok( ! seen.includes( name ), way + ': the setting ' + name + ' is shown' );
		}
		for ( const name of [ 'smd_presentation', 'smd_when_empty', 'smd_featured', 'smd_search_box', 'smd_directory_link', 'smd_condition_1' ] ) {
			assert.ok( seen.includes( name ), way + ': the setting ' + name + ' is not shown' );
		}
	}
	await choose( 'field_smd_presentation', 'Names in groups' );
	assert.deepEqual(
		( await adminPage.$$eval( '#acf-field_smd_group_by option', ( options ) => options.map( ( option ) => option.textContent.trim() ) ) ).filter( Boolean ).length,
		3,
		'"Group the names by" does not offer exactly the three facts the site holds'
	);
	assert.ok( ! /region|programme|program\b|organisation/i.test( await adminPage.locator( '#acf-field_smd_group_by' ).innerText() ), 'a way of grouping the site does not hold is offered' );
	for ( const width of PICTURES ) {
		await adminPage.setViewportSize( { width, height: 900 } );
		await picture( adminPage, 'edit-screen-' + width );
	}
	await adminPage.setViewportSize( { width: 1440, height: 900 } );

	// A collection with no parent: the A to Z list is not offered.
	await openEditor( made.flat_list.parent_id );
	const offered = await adminPage.$$eval( '#acf-field_smd_presentation option', ( options ) => options.map( ( option ) => option.textContent.trim() ) );
	assert.ok( ! offered.includes( 'A to Z list' ) && 6 === offered.length, 'a collection with no parent is offered: ' + offered.join( ', ' ) );

	// Forced all the same (the choice put back into the list by hand): the save is refused in plain words.
	await adminPage.evaluate( () => {
		const list = document.querySelector( '#acf-field_smd_presentation' );
		list.add( new Option( 'A to Z list', 'alphabetical_directory' ) );
		list.value = 'alphabetical_directory';
		list.dispatchEvent( new Event( 'change', { bubbles: true } ) );
	} );
	await choose( 'field_smd_source', 'Lodges' );
	await adminPage.locator( '#publish' ).click();
	const refusal = adminPage.locator( '.acf-field[data-key="field_smd_presentation"] .acf-notice.-error, .acf-field[data-key="field_smd_presentation"] .acf-error-message' ).first();
	await refusal.waitFor( { timeout: 30000 } );
	assert.match( ( await refusal.innerText() ).replace( /\s+/g, ' ' ), /A collection with no parent \(a card on the Explore page\) cannot be an A to Z list\./ );
	await picture( adminPage, 'edit-screen-refusal-1440' );
	// Nothing was saved: the page is still a grid of cards.
	assert.equal( await visit( made.flat_list.parent_url ), 200 );
	assert.ok( ( await words( visitorPage ) ).includes( 'SMD Test Lodges' ), 'the refused save changed the page' );
} );

test( 'Each setting changed on the edit screen shows on the public page', { skip: missing || false }, async () => {
	const target = made.modes.empty_shown;

	// Names in groups, lodges, active or not; featured; the search box; the link to the complete list.
	await openEditor( target.id );
	await choose( 'field_smd_presentation', 'Names in groups' );
	await choose( 'field_smd_source', 'Lodges' );
	await adminPage.selectOption( '#acf-field_smd_group_by', 'active_status' );
	await choose( 'field_smd_when_empty', 'Hide it' );
	await flip( 'field_smd_featured', true );
	await flip( 'field_smd_search_box', true );
	await flip( 'field_smd_directory_link', true );
	await update();
	assert.equal( await adminPage.locator( '#acf-field_smd_presentation option:checked' ).innerText(), 'Names in groups', 'the screen does not show what was saved' );
	assert.equal( await adminPage.locator( '#acf-field_smd_group_by' ).inputValue(), 'active_status' );

	assert.equal( await visit( target.url ), 200 );
	let cards = ( await links( visitorPage ) ).filter( ( link ) => link.href.includes( '/group/' ) );
	assert.deepEqual( cards.map( ( card ) => card.says.split( / [\d,]+ lodges? / )[ 0 ] ), [ 'Active today', 'No longer active' ], 'the page does not show the two groups' );
	let said = await words( visitorPage );
	assert.match( said, /Find a lodge/ );
	assert.equal( await visitorPage.locator( 'main input[name="smd_q"]' ).count(), 1, 'the search box is not on the page' );
	assert.ok( ( await links( visitorPage ) ).some( ( link ) => 'Browse the complete A to Z list of lodges' === link.says ), 'the link to the complete list is not on the page' );
	const total = number( said.match( /([\d,]+) memories from/ )[ 0 ] );

	// Featured: first in the grid it sits in.
	assert.equal( await visit( made.flat_list.parent_url ), 200 );
	const grid = ( await links( visitorPage ) ).filter( ( link ) => link.says.includes( 'SMD Test' ) );
	assert.ok( grid[ 0 ].says.includes( 'SMD Test Empty Shown' ), 'the featured card is not first: ' + grid[ 0 ].says );
	assert.ok( grid[ 0 ].says.includes( total.toLocaleString( 'en-US' ) + ' memories' ), 'its card does not say the ' + total + ' memories its page says' );

	// By state, most memories first.
	await openEditor( target.id );
	await adminPage.selectOption( '#acf-field_smd_group_by', 'state' );
	await choose( 'field_smd_group_order', 'Most memories first' );
	await flip( 'field_smd_featured', false );
	await flip( 'field_smd_search_box', false );
	await flip( 'field_smd_directory_link', false );
	await update();
	assert.equal( await visit( target.url ), 200 );
	cards = ( await links( visitorPage ) ).filter( ( link ) => /\/state\/[a-z-]+\/$/.test( link.href ) && ! link.says.startsWith( 'State not recorded' ) );
	const counts = cards.map( ( card ) => number( card.says.match( /([\d,]+) memor(y|ies)$/ )[ 0 ] ) );
	assert.ok( counts.length > 10, 'the states are not shown' );
	assert.deepEqual( counts, [ ...counts ].sort( ( a, b ) => b - a ), 'the states are not in the order "most memories first"' );
	said = await words( visitorPage );
	assert.equal( await visitorPage.locator( 'main input[name="smd_q"]' ).count(), 0, 'the search box is still on the page' );
	assert.ok( ! said.includes( 'Browse the complete A to Z list' ), 'the link to the complete list is still on the page' );
	assert.equal( await visit( made.flat_list.parent_url ), 200 );
	assert.ok( ! ( await links( visitorPage ) ).filter( ( link ) => link.says.includes( 'SMD Test' ) )[ 0 ].says.includes( 'SMD Test Empty Shown' ), 'the card is still first though it is no longer featured' );
	const hiding = cards.length;

	// By hand: Texas, then Alabama.
	await openEditor( target.id );
	await choose( 'field_smd_group_order', 'By hand' );
	await adminPage.locator( '#acf-field_smd_group_manual' ).fill( 'Texas\nAlabama' );
	await update();
	assert.equal( await visit( target.url ), 200 );
	assert.deepEqual( ( await links( visitorPage ) ).filter( ( link ) => link.href.includes( '/state/' ) ).slice( 0, 2 ).map( ( card ) => card.says.split( ' ' )[ 0 ] ), [ 'Texas', 'Alabama' ], 'the order set by hand does not show' );

	// Show while empty: more states than before, some with nothing saved.
	await openEditor( target.id );
	await choose( 'field_smd_group_order', 'A to Z (decades: earliest first)' );
	await choose( 'field_smd_when_empty', 'Show this even while it is empty' );
	await update();
	assert.equal( await visit( target.url ), 200 );
	const showing = ( await links( visitorPage ) ).filter( ( link ) => /\/(state\/[a-z-]+|entity\/lodge\/\d+)\/$/.test( link.href ) && ! link.says.startsWith( 'State not recorded' ) );
	assert.ok( showing.length > hiding, 'no more states show (' + showing.length + ') than while the empty ones were hidden (' + hiding + ')' );
	assert.ok( showing.some( ( card ) => card.says.includes( 'No memories yet' ) ), 'no state with nothing saved shows' );

	// Only memories that have History: fewer memories than all of them.
	await openEditor( target.id );
	await choose( 'field_smd_when_empty', 'Hide it' );
	await pick( 'field_smd_condition_1', 'hist', 'History' );
	await adminPage.selectOption( '#acf-field_smd_condition_1_has', '1' );
	await update();
	assert.match( await adminPage.locator( '.acf-field[data-key="field_smd_condition_1"] .select2-selection' ).innerText(), /History/, 'the picker does not show the condition after the save' );
	assert.equal( await visit( target.url ), 200 );
	const withHistory = number( ( await words( visitorPage ) ).match( /([\d,]+) memor(y|ies) from/ )[ 0 ] );
	assert.ok( withHistory > 0 && withHistory < total, 'the condition "has History" does not narrow the page: ' + withHistory + ' of ' + total );

	// The same, "has not": the rest, and the two add up to all of them.
	await openEditor( target.id );
	await adminPage.selectOption( '#acf-field_smd_condition_1_has', '0' );
	await update();
	assert.equal( await visit( target.url ), 200 );
	const without = number( ( await words( visitorPage ) ).match( /([\d,]+) memor(y|ies) from/ )[ 0 ] );
	assert.equal( withHistory + without, total, '"has History" (' + withHistory + ') and "has not" (' + without + ') do not add up to all ' + total );

	// A list of memories under History: the page lists memories, and its card says how many.
	await openEditor( target.id );
	await adminPage.evaluate( () => {
		// Empties the condition picker the way its own small cross does.
		const picker = window.jQuery( '#acf-field_smd_condition_1' );
		picker.val( null ).trigger( 'change' );
	} );
	await choose( 'field_smd_presentation', 'A list of memories' );
	await pick( 'field_smd_source_terms', 'hist', 'History' );
	await update();
	assert.equal( await visit( target.url ), 200 );
	said = await words( visitorPage );
	assert.match( said, /[\d,]+ memories/ );
	assert.ok( ( await links( visitorPage ) ).filter( ( link ) => link.href.startsWith( BASE ) && ! link.href.includes( '/explore/' ) && link.says !== '' ).length >= 6, 'the page lists no memories' );
	assert.equal( ( await links( visitorPage ) ).filter( ( link ) => link.href.includes( '/state/' ) ).length, 0, 'the page still shows states' );
} );

test( 'A tree that is not published yet: its preview shows the drafts under it with real numbers, and a visitor sees none of it', { skip: missing || false }, async () => {
	const tree = made.draft_tree;

	// The card preview of the top draft: the number of memories the tree would open.
	await adminPage.goto( BASE + '/explore/?smd_preview=' + tree.top.id, { waitUntil: 'load' } );
	const card = ( await adminPage.locator( 'main' ).innerText() ).replace( /\s+/g, ' ' );
	assert.ok( card.includes( 'SMD Test Draft Tree' ), 'the card preview does not show the card' );
	assert.match( card, /[\d,]+ memories/, 'the card of a draft tree shows no number: ' + card );
	const promised = number( card.match( /([\d,]+) memories/ )[ 0 ] );
	assert.ok( promised > 0 );

	// The page preview: both drafts under it, each with its number.
	const answer = await adminPage.goto( tree.top.preview, { waitUntil: 'load' } );
	assert.equal( answer.status(), 200 );
	const page = await words( adminPage );
	for ( const name of [ 'SMD Test Draft Memories', 'SMD Test Draft Lodges' ] ) {
		assert.match( page, new RegExp( name + ' .{0,80}?[\\d,]+ memories' ), 'the preview does not show the draft under it with its number: ' + name );
	}
	await picture( adminPage, 'preview-of-a-draft-tree-1440' );

	// One of them, previewed: names in groups, with real states and numbers; a state opens.
	const names = ( await links( adminPage ) ).find( ( link ) => link.says.includes( 'SMD Test Draft Lodges' ) );
	assert.ok( names.href.includes( 'preview=true' ), 'the card of a draft does not lead to its preview' );
	assert.equal( ( await adminPage.goto( names.href, { waitUntil: 'load' } ) ).status(), 200 );
	const states = ( await links( adminPage ) ).filter( ( link ) => /[?&]smd_state=/.test( link.href ) );
	assert.ok( states.length > 10, 'the preview of names in groups shows no states' );
	assert.match( await words( adminPage ), /[\d,]+ memories from [\d,]+ lodges, in \d+ states\./ );
	const texas = states.find( ( link ) => link.says.startsWith( 'Texas' ) );
	assert.equal( ( await adminPage.goto( texas.href, { waitUntil: 'load' } ) ).status(), 200 );
	assert.ok( ( await words( adminPage ) ).includes( 'Lodges in Texas' ), 'a state of the previewed list does not open' );

	// The Collection Preview screen names it and frames its card.
	await adminPage.goto( ADMIN + 'admin.php?page=smd-preview&smd_collection=' + tree.top.id, { waitUntil: 'load' } );
	assert.match( await adminPage.innerText( '.wrap' ), /Not published: visitors do not see it yet\./ );
	const frame = adminPage.frameLocator( '.wrap iframe' );
	await frame.locator( 'main' ).first().waitFor();
	assert.match( ( await frame.locator( 'body' ).innerText() ).replace( /\s+/g, ' ' ), new RegExp( 'SMD Test Draft Tree.*' + promised.toLocaleString( 'en-US' ) + ' memories' ) );

	// A visitor: no preview, no page, no card.
	assert.equal( await visit( tree.top.preview ), 404, 'a visitor can open the preview of a draft' );
	assert.equal( await visit( BASE + '/explore/?smd_preview=' + tree.top.id ), 403 );
	assert.equal( await visit( BASE + '/explore/' ), 200 );
	assert.ok( ! ( await words( visitorPage ) ).includes( 'SMD Test Draft' ), 'a draft shows on the Explore page' );
	assert.equal( await visit( BASE + '/explore/index/?smd_q=' + encodeURIComponent( 'SMD Test Draft' ) ), 200 );
	assert.ok( ! ( await links( visitorPage ) ).some( ( link ) => link.says.includes( 'SMD Test Draft' ) ), 'a draft is in the General Index' );
} );
