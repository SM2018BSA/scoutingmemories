/**
 * The checks that need a real browser:
 *
 *   - every new public page, on a phone and on a desktop screen, as a visitor who is not
 *     signed in: no accessibility fault (axe), no sideways scroll, nothing cut off. The lists
 *     of councils, lodges and camps by state are among them;
 *   - the dashboard as a test administrator: the Scouting Memories menu and its order, the
 *     Dashboard, Diagnostics and Settings parts, the old Status address, the Collection
 *     Preview, the General Index screen, the Collection Tree (a move is saved and then put
 *     back, on the test collections only), and the search-as-you-type pickers.
 *
 * It signs in without a password: tests/session.php opens a one-hour session for the test
 * user smtest_admin and this file ends it when it is done. The cookies are never printed.
 * It presses no button that changes anything except Save the tree, and that only after
 * moving one test collection made by tests/fixtures.php.
 *
 * It uses Google Chrome through Playwright, and axe. Both are borrowed from the theme
 * worktree (sm-tailwind), where they are already installed; nothing is installed here.
 * When they are not found, every check is skipped with a line that says so. Another place:
 * set SMD_PLAYWRIGHT_FROM to a folder whose node_modules holds playwright and
 * @axe-core/playwright.
 *
 * Run it (PowerShell, from this plugin's folder), against the test site on this PC:
 *
 *   node --test tests/browser.test.mjs
 *
 * or run everything at once: node tests/run-all.mjs
 */

import { test, before, after } from 'node:test';
import assert from 'node:assert/strict';
import { createRequire } from 'node:module';
import path from 'node:path';
import { BASE, SITE_FOLDER, fixtures, session } from './support.mjs';

const TOOLS_FROM = process.env.SMD_PLAYWRIGHT_FROM || path.resolve( SITE_FOLDER, '../sm-tailwind/wp-content/themes/Scouting-Memories-2026' );

const SCREENS = [
	{ name: 'phone', width: 390, height: 844 },
	{ name: 'desktop', width: 1280, height: 900 },
];

/** The two pickers that search as you type on a collection's edit screen, by their field keys. */
const PICKERS = [ 'field_smd_source_terms', 'field_smd_parent_term' ];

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

let browser;
let made;
let removeFixtures = () => {};
let signedIn;
let admin;
let adminPage;

/**
 * The site's own main menu, drawn by the theme on every page of the site. Its grey-green
 * words on green are fainter than axe allows, on the home page as much as here. That is the
 * theme's to settle, not this plugin's, so it is told apart: reported, not counted.
 */
const THEME_MENU = '#primary-menu';

/** axe's findings on a page (or one part of it, or all but one part), as short lines a person can read. */
async function faults( page, part = '', without = '' ) {
	let axe = new AxeBuilder( { page } );
	if ( part ) {
		axe = axe.include( part );
	}
	if ( without ) {
		axe = axe.exclude( without );
	}
	const found = await axe.analyze();
	return found.violations.map( ( fault ) => fault.id + ': ' + fault.help + ' (' + fault.nodes.map( ( node ) => node.target.join( ' ' ) ).slice( 0, 3 ).join( ' | ' ) + ')' );
}

/** How many pixels a page is wider than its window (0 = no sideways scroll). */
function overflow( page ) {
	return page.evaluate( () => Math.max( 0, document.documentElement.scrollWidth - document.documentElement.clientWidth ) );
}

/** The collections on the tree screen, top to bottom: number and the number it sits under. */
function treeNow( page ) {
	return page.evaluate( () =>
		[ ...document.querySelectorAll( '#smd-tree-app [data-smd-id]' ) ].map( ( row ) => {
			const above = row.parentElement.closest( '[data-smd-id]' );
			return row.getAttribute( 'data-smd-id' ) + '<' + ( above ? above.getAttribute( 'data-smd-id' ) : '0' );
		} )
	);
}

async function openTree( page ) {
	await page.goto( ADMIN + 'admin.php?page=smd-tree', { waitUntil: 'load' } );
	await page.waitForSelector( '#smd-tree-app [data-smd-id]' );
}

/** Presses one of a collection's own buttons on the tree screen, then Save the tree. */
async function moveAndSave( page, id, act ) {
	await page.click( '#smd-tree-app [data-smd-id="' + id + '"] > .smd-row [data-smd-act="' + act + '"]' );
	await Promise.all( [ page.waitForURL( /smd_tree_(saved|error)=/ ), page.click( '#smd-tree-app button[type="submit"]' ) ] );
	await page.waitForSelector( '#smd-tree-app [data-smd-id]' );
	// The message must be on the page itself, where it can be read, not tucked away in a panel.
	const message = page.locator( '.wrap > .smd-result' );
	assert.equal( await message.isVisible(), true, 'the message about the save is not shown on the page' );
	return ( await message.textContent() ).trim();
}

before( async () => {
	if ( missing ) {
		return;
	}
	const set = fixtures();
	made = set.made;
	removeFixtures = set.done;
	signedIn = session( 'smtest_admin', PICKERS.map( ( key ) => 'acf_field_select_' + key ) );

	browser = await chromium.launch( { channel: 'chrome', headless: true } );
	admin = await browser.newContext( { ignoreHTTPSErrors: true, viewport: { width: 1280, height: 900 } } );
	await admin.addCookies( signedIn.cookies.map( ( cookie ) => ( { name: cookie.name, value: cookie.value, domain: HOST, path: '/', secure: true, httpOnly: true } ) ) );
	adminPage = await admin.newPage();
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

for ( const screen of SCREENS ) {
	test( 'Public pages on a ' + screen.name + ' screen: no accessibility fault, no sideways scroll', { skip: missing || false }, async ( t ) => {
		const visitor = await browser.newContext( { ignoreHTTPSErrors: true, viewport: { width: screen.width, height: screen.height } } );
		const page = await visitor.newPage();
		try {
			// The walk a visitor makes, so the addresses checked are the ones the pages really link to.
			await page.goto( made.term_list.url, { waitUntil: 'load' } );
			const term = await page.getAttribute( 'main a[href*="/smd-test-term-list/term/"]', 'href' );
			await page.goto( term, { waitUntil: 'load' } );
			const category = await page.getAttribute( 'main a[href*="/category/"]', 'href' );

			const addresses = {
				'Explore': BASE + '/explore/',
				'a list of subjects': made.term_list.url,
				'a subject': term,
				'a category of a subject': category,
				'a group of cards': made.group.url,
				'the general index': BASE + '/explore/index/',
				'one long list of lodges (both settings off)': made.flat_list.url,
			};
			// The lists by state: the first page, one state, the same state with the ones that have
			// nothing saved yet, a search from the first page, and a council with "Part of this council".
			for ( const [ type, list ] of Object.entries( made.lists ) ) {
				if ( ! list.biggest ) {
					continue;
				}
				const state = list.url + 'state/' + list.biggest.slug + '/';
				addresses[ 'the ' + list.many + ' by state' ] = list.url;
				addresses[ 'the ' + list.many + ' of one state' ] = state;
				addresses[ 'the ' + list.many + ' of one state, all of them' ] = state + '?smd_all=1';
				addresses[ 'a search for a ' + type ] = list.url + '?smd_q=' + encodeURIComponent( list.sample.name.split( '(' )[ 0 ].trim() );
			}
			if ( made.lists.council && made.council.with ) {
				addresses[ 'a council with lodges and camps' ] = made.lists.council.url + 'entity/council/' + made.council.with.id + '/';
			}
			const wrong = [];
			const themes = new Set();
			for ( const [ name, address ] of Object.entries( addresses ) ) {
				const answer = await page.goto( address, { waitUntil: 'load' } );
				assert.equal( answer.status(), 200, name );
				for ( const fault of await faults( page, '', THEME_MENU ) ) {
					wrong.push( name + ' — ' + fault );
				}
				if ( ( await page.locator( THEME_MENU ).count() ) > 0 ) {
					for ( const fault of await faults( page, THEME_MENU ) ) {
						themes.add( fault.split( ' (' )[ 0 ] );
					}
				}
				const wider = await overflow( page );
				if ( wider > 0 ) {
					wrong.push( name + ' — scrolls sideways by ' + wider + ' pixels' );
				}
				// No state's name is broken in the middle of a word: a name of one word stays on one line.
				const broken = await page.evaluate( () =>
					[ ...document.querySelectorAll( 'main a[href*="/state/"] > span > span:first-child' ) ]
						.filter( ( title ) => ! /\s/.test( title.textContent.trim() ) && title.getBoundingClientRect().height > 1.5 * parseFloat( getComputedStyle( title ).lineHeight ) )
						.map( ( title ) => title.textContent.trim() )
				);
				if ( broken.length ) {
					wrong.push( name + ' — broken in the middle of the word: ' + broken.join( ', ' ) );
				}
				// No card is cut off: nothing inside the page's own part is wider than that part.
				const cut = await page.evaluate( () => {
					const space = document.querySelector( 'main' ).getBoundingClientRect();
					return [ ...document.querySelectorAll( 'main a, main li, main form, main p' ) ].filter( ( part ) => part.getBoundingClientRect().right > space.right + 1 || part.scrollWidth > part.clientWidth + 1 ).length;
				} );
				if ( cut > 0 ) {
					wrong.push( name + ' — ' + cut + ' part(s) run past the edge or are cut off' );
				}
			}
			for ( const fault of themes ) {
				t.diagnostic( 'Not counted (the main menu the theme draws on every page of the site): ' + fault );
			}
			assert.deepEqual( wrong, [] );
		} finally {
			await visitor.close();
		}
	} );
}

test( 'The Scouting Memories menu holds this plugin\'s screens, in order, between Dashboard and Diagnostics', { skip: missing || false }, async () => {
	await adminPage.goto( ADMIN + 'admin.php?page=scouting-memories', { waitUntil: 'load' } );
	const entries = await adminPage.evaluate( () => [ ...document.querySelectorAll( '#toplevel_page_scouting-memories .wp-submenu li a' ) ].map( ( link ) => link.textContent.trim() ) );
	assert.deepEqual( entries.slice( 0, 5 ), [ 'Dashboard', 'Discovery Collections', 'Collection Tree', 'Collection Preview', 'General Index' ] );
	assert.deepEqual( entries.slice( -2 ), [ 'Diagnostics', 'Settings' ] );
	assert.equal( new Set( entries ).size, entries.length, 'a menu entry shows twice' );

	const top = await adminPage.evaluate( () => [ ...document.querySelectorAll( '#adminmenu > li.menu-top .wp-menu-name' ) ].map( ( name ) => name.textContent.trim() ) );
	assert.equal( top.filter( ( name ) => name.startsWith( 'Scouting Memories' ) ).length, 1, 'the Scouting Memories menu shows more or less than once' );
	assert.ok( ! top.some( ( name ) => /^(Explore|Discovery)/.test( name ) ), 'the old menu of its own is still there' );
} );

test( 'Dashboard, Diagnostics and Settings each show the Discovery part', { skip: missing || false }, async () => {
	await adminPage.goto( ADMIN + 'admin.php?page=scouting-memories', { waitUntil: 'load' } );
	const card = adminPage.locator( '.wrap .card', { hasText: 'The cards and collections visitors use on the Explore page.' } );
	await card.waitFor();
	assert.match( await card.innerText(), /Published collections: \d+\. Not published yet: \d+\./ );
	for ( const label of [ 'Discovery Collections', 'Collection Tree', 'View the Explore page' ] ) {
		assert.equal( await card.getByRole( 'link', { name: label, exact: true } ).count(), 1, 'button missing on the card: ' + label );
	}

	await adminPage.goto( ADMIN + 'admin.php?page=scouting-memories-diagnostics', { waitUntil: 'load' } );
	const diagnostics = await adminPage.innerText( '.wrap' );
	assert.match( diagnostics, /Scouting Memories Discovery/ );
	assert.match( diagnostics, /Version [\d.]+\. Follows the shared contract version 1\.3\.0\./ );

	await adminPage.goto( ADMIN + 'admin.php?page=scouting-memories-settings', { waitUntil: 'load' } );
	// No button makes a ready set of collections: Archive Analysis proposes them (AD-29).
	assert.equal( await adminPage.getByRole( 'button', { name: 'Add the starter collections', exact: true } ).count(), 0, 'the button Add the starter collections is still there' );
} );

test( 'The old Status address leads to Diagnostics', { skip: missing || false }, async () => {
	await adminPage.goto( ADMIN + 'edit.php?post_type=sm_collection&page=smd-status', { waitUntil: 'load' } );
	assert.match( adminPage.url(), /admin\.php\?page=scouting-memories-diagnostics$/ );
} );

test( 'Collection Preview shows the card of a chosen collection, drafts too', { skip: missing || false }, async () => {
	for ( const [ id, title ] of [ [ made.term_list.id, 'SMD Test Term List' ], [ made.group.draft, 'SMD Test Draft' ] ] ) {
		await adminPage.goto( ADMIN + 'admin.php?page=smd-preview', { waitUntil: 'load' } );
		await adminPage.selectOption( '#smd-preview-choice', String( id ) );
		await Promise.all( [ adminPage.waitForURL( /smd_collection=\d+/ ), adminPage.getByRole( 'button', { name: 'Show the card', exact: true } ).click() ] );

		const frame = adminPage.frameLocator( '.wrap iframe' );
		await frame.locator( '.discovery-grid, main, body' ).first().waitFor();
		const inside = await frame.locator( 'body' ).innerText();
		assert.ok( inside.includes( title ), 'the frame does not show the card of ' + title );
		assert.equal( await frame.locator( '#wpadminbar' ).count(), 0, 'the frame shows the toolbar' );
		assert.equal( await frame.locator( 'header, footer, nav' ).count(), 0, 'the frame shows more of the site than the card' );
	}
	assert.match( await adminPage.innerText( '.wrap' ), /Not published: visitors do not see it yet\./ );

	// The page inside the frame, on its own: a whole page with no accessibility fault.
	await adminPage.goto( BASE + '/explore/?smd_preview=' + made.term_list.id, { waitUntil: 'load' } );
	assert.deepEqual( await faults( adminPage ), [], 'accessibility faults on the card preview' );
	assert.equal( await overflow( adminPage ), 0, 'the card preview scrolls sideways' );
} );

test( 'The General Index screen lists what the public index holds', { skip: missing || false }, async () => {
	await adminPage.goto( ADMIN + 'admin.php?page=smd-index', { waitUntil: 'load' } );
	assert.match( await adminPage.innerText( '.wrap h2' ), /^[\d,]+ names? in the index now$/ );
	assert.ok( ( await adminPage.locator( '.wrap table tbody tr' ).count() ) > 3 );
	assert.equal( await adminPage.getByRole( 'link', { name: 'SMD Test Draft' } ).count(), 0, 'a draft is in the index' );
	assert.equal( await adminPage.getAttribute( '.wrap a.button-primary', 'href' ), BASE + '/explore/index/' );
} );

test( 'Collection Tree: a move is saved, shows on the site, and is put back; no other collection moves', { skip: missing || false }, async () => {
	const problems = [];
	adminPage.on( 'pageerror', ( error ) => problems.push( error.message ) );

	await openTree( adminPage );
	const start = await treeNow( adminPage );
	const inside = String( made.group.inside );
	const draft = String( made.group.draft );
	const group = String( made.group.id );
	assert.ok( start.indexOf( inside + '<' + group ) < start.indexOf( draft + '<' + group ), 'the test collections are not where the test expects them' );
	assert.deepEqual( await faults( adminPage, '#smd-tree-app' ), [], 'accessibility faults on the tree' );
	assert.equal( await adminPage.isDisabled( '#smd-tree-app button[type="submit"]' ), true, 'Save the tree can be pressed before anything moved' );

	// Move the test draft above the test history, inside the test group.
	const saved = await moveAndSave( adminPage, draft, 'up' );
	// The collections after the moved one are numbered afresh, so more than the two may be counted.
	assert.match( saved, /^The tree is saved\. [23] collections changed place\.$/ );
	const moved = await treeNow( adminPage );
	assert.ok( moved.indexOf( draft + '<' + group ) < moved.indexOf( inside + '<' + group ), 'the move did not hold after saving' );
	const others = ( list ) => list.filter( ( row ) => ! [ inside, draft ].includes( row.split( '<' )[ 0 ] ) );
	assert.deepEqual( others( moved ), others( start ), 'a collection that was not moved changed place' );

	// And back again.
	const back = await moveAndSave( adminPage, draft, 'down' );
	assert.match( back, /^The tree is saved\. [23] collections changed place\.$/ );
	assert.deepEqual( await treeNow( adminPage ), start );
	assert.deepEqual( problems, [], 'the tree screen reported a script fault' );
} );

test( 'Collection Tree: dragging places a collection before or inside another, and Put everything back undoes it', { skip: missing || false }, async () => {
	await openTree( adminPage );
	const start = await treeNow( adminPage );
	const row = ( id ) => adminPage.locator( '#smd-tree-app [data-smd-id="' + id + '"] > .smd-row' );
	const list = String( made.term_list.id );
	const group = String( made.group.id );
	const inside = String( made.group.inside );
	const draft = String( made.group.draft );
	const save = '#smd-tree-app button[type="submit"]';

	// Dropped on the top edge of a collection: placed before it.
	await row( draft ).dragTo( row( inside ), { targetPosition: { x: 200, y: 4 } } );
	let now = await treeNow( adminPage );
	assert.ok( now.indexOf( draft + '<' + group ) < now.indexOf( inside + '<' + group ), 'dropping on the top edge did not place it before' );
	assert.equal( await adminPage.isDisabled( save ), false, 'Save the tree cannot be pressed after a move' );

	// Dropped on the middle of a collection: placed inside it.
	await row( list ).dragTo( row( group ), { targetPosition: { x: 200, y: 30 } } );
	now = await treeNow( adminPage );
	assert.ok( now.includes( list + '<' + group ), 'dropping on the middle did not place it inside' );

	// Nothing of this is saved; the button undoes all of it.
	await adminPage.getByRole( 'button', { name: 'Put everything back', exact: true } ).click();
	assert.deepEqual( await treeNow( adminPage ), start );
	assert.equal( await adminPage.isDisabled( save ), true );

	// Leaving the page now must not ask "are you sure": nothing is unsaved.
	await adminPage.goto( ADMIN + 'admin.php?page=smd-index', { waitUntil: 'load' } );
} );

test( 'The pickers answer a signed-in administrator who types, and nobody else', { skip: missing || false }, async () => {
	// The keys a collection's edit screen would hold come from the session itself, so no editor is
	// opened: opening one makes WordPress save records of its own (its "Custom Styles" for the theme).
	const ask = async ( key, typed, nonce, cookie ) => {
		const answer = await fetch( ADMIN + 'admin-ajax.php', {
			method: 'POST',
			headers: { 'content-type': 'application/x-www-form-urlencoded', ...( cookie ? { cookie } : {} ) },
			body: new URLSearchParams( { action: 'acf/fields/select/query', field_key: key, nonce, s: typed, post_id: String( made.term_list.id ) } ),
		} );
		const body = await answer.text();
		try {
			return JSON.parse( body );
		} catch ( error ) {
			return null;
		}
	};
	const names = ( answer ) => ( answer && Array.isArray( answer.results ) ? answer.results.flatMap( ( group ) => ( group.children || [ group ] ).map( ( row ) => row.text ) ) : [] );

	for ( const key of PICKERS ) {
		const nonce = signedIn.keys[ 'acf_field_select_' + key ];
		assert.ok( nonce, 'no key was made for the picker ' + key );

		const all = await ask( key, '', nonce, signedIn.header );
		assert.ok( all && Array.isArray( all.results ) && all.results.length > 0, key + ': nothing is offered before typing' );
		assert.ok( all.results.some( ( group ) => /subject/i.test( group.text || '' ) ), key + ': historical subjects are not offered' );

		const typed = await ask( key, 'photo', nonce, signedIn.header );
		assert.ok( names( typed ).some( ( name ) => /photo/i.test( name ) ), key + ': typing "photo" finds nothing' );
		assert.ok( names( typed ).every( ( name ) => /photo/i.test( name ) || /no .* (yet|found)/i.test( name ) ), key + ': typing "photo" also gives names without it: ' + names( typed ).join( ', ' ) );

		assert.deepEqual( names( await ask( key, 'photo', nonce, '' ) ), [], key + ': a visitor who is not signed in gets names' );
		assert.deepEqual( names( await ask( key, 'photo', 'wrong', signedIn.header ) ), [], key + ': a wrong key still gets names' );
	}
} );
