/**
 * The click-through: every dashboard screen of this plugin, used in a real signed-in browser
 * the way a person uses it, and after each save the public page opened to see that it shows
 * what was set.
 *
 *   - Discovery Collections: the list, Add Collection, every field of the edit screen, Save
 *     Draft, Preview, Publish, Update, back to a draft, Move to Trash, Restore;
 *   - a draft made the way the Analysis plugin makes one, opened and published as it is;
 *   - Collection Tree: under another, out again, save, and the message when the tree changed
 *     meanwhile;
 *   - Collection Preview, General Index, Diagnostics, and Settings without a starter button when
 *     they are all there already;
 *   - the same addresses as the test historian: none is shown, each is refused;
 *   - a picture of every screen at 1440 and 1024 pixels wide and of the public pages at 390
 *     (a phone), in tests/shots/, and no sideways scroll on any of them.
 *
 * The browser is Session 0's signed-in browser (Edge through Playwright, no password, only
 * ever this PC's own address of the test site):
 * E:/WEB/docs/historical-discovery-system/tests/browser/signed-in.mjs. Its rules keep every
 * window on this PC; this file adds nothing to them but "one connection for one request"
 * (see oneConnectionEach). When the helper is not there, every check is skipped with a line
 * that says so.
 *
 * It makes collections whose titles begin with "SMD Click" and removes every one of them
 * again, before it starts and when it ends (tests/clicks.php sweep). It files nothing under
 * any term and changes no memory. It uses categories, never historical subjects, for
 * anything it counts.
 *
 * Run it (PowerShell, from this plugin's folder), against the test site on this PC:
 *
 *   node --test tests/clicks.test.mjs
 *
 * or run everything at once: node tests/run-all.mjs
 */

import { test, before, after } from 'node:test';
import assert from 'node:assert/strict';
import { existsSync, mkdirSync } from 'node:fs';
import path from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { onSite } from './support.mjs';

const HERE = path.dirname( fileURLToPath( import.meta.url ) );
const SHOTS = path.join( HERE, 'shots' );
const HELPER = process.env.SMD_SIGNED_IN_BROWSER || 'E:/WEB/docs/historical-discovery-system/tests/browser/signed-in.mjs';

/** The words this test types. Every collection it makes begins with the same two words. */
const CARD = 'SMD Click Card';
const CHILD = 'SMD Click Child';
const RECOMMENDED = 'SMD Click Recommended';
const CARD_TEXT = 'Card text typed by the click-through.';
const PAGE_TEXT = 'Page text typed by the click-through.';
const SUBTITLE = 'Small line typed by the click-through';
const BUTTON = 'Open it';

let signedIn;
let missing = '';
try {
	if ( ! existsSync( HELPER ) ) {
		throw new Error( 'not there' );
	}
	( { signedIn } = await import( pathToFileURL( HELPER ).href ) );
} catch ( error ) {
	missing = 'The signed-in browser was not found at ' + HELPER + ' (set SMD_SIGNED_IN_BROWSER). Nothing was clicked.';
}

const lastJson = ( printed ) => JSON.parse( printed.trim().split( /\r?\n/ ).pop() );
const helper = ( ...words ) => lastJson( onSite( 'clicks.php', ...words ) );

let s; // the administrator's browser
let p; // its page
let visitor; // a second window of the same browser, not signed in
let facts;
let cardId = 0;
let childId = 0;

/**
 * Two things about how a window of the test asks the test site for its files. Everything
 * else about staying on this PC (the site's name, the "now open this other address"
 * answers, no other host) is the signed-in browser's own rule, which is asked right after
 * this one.
 *
 *   - One connection for one request. Playwright 1.64 throws an error of its own, outside
 *     any check, when it reuses a connection that the test site has closed meanwhile.
 *   - Six requests at a time, as a browser does by itself. The signed-in browser fetches
 *     every file through Playwright, which would open a connection for all the files of a
 *     page at once (eighty and more on a dashboard screen); the test site then leaves some
 *     of them unanswered.
 */
function oneConnectionEach( context ) {
	const AT_A_TIME = 6;
	let busy = 0;
	const waiting = [];
	const taken = new WeakSet();
	const release = ( request ) => {
		if ( taken.delete( request ) ) {
			--busy;
			const next = waiting.shift();
			if ( next ) {
				next();
			}
		}
	};
	context.on( 'requestfinished', release );
	context.on( 'requestfailed', release );
	return context.route( '**/*', async ( route ) => {
		const request = route.request();
		if ( busy >= AT_A_TIME ) {
			await new Promise( ( turn ) => waiting.push( turn ) );
		}
		++busy;
		taken.add( request );
		// Never held for good: a request the browser forgot about gives its place back.
		setTimeout( () => release( request ), 30000 ).unref();
		return route.fallback( { headers: { ...request.headers(), connection: 'close' } } );
	} );
}

/** Opens an address in a window, waits until the page has arrived, and gives the first answer. */
async function go( page, address, browser = s ) {
	const answer = await page.goto( address, { waitUntil: 'load' } );
	await browser.settle( page );
	return answer;
}

/** A request the test site did not take a connection for: the site's own hiccup, counted apart. */
const notTaken = ( problem ) => 'failed' === problem.kind && /ETIMEDOUT|ECONNRESET|ECONNREFUSED|socket hang up/.test( problem.detail );

/** What the browser complained about since a mark (the visitor's window too), without what is not this plugin's. */
function complaints( from = 0 ) {
	return s.problems.slice( from ).filter( ( problem ) =>
		! notTaken( problem ) &&
		! /Permissions policy violation: unload/.test( problem.detail ) &&
		! /Failed to load resource/.test( problem.detail ) &&
		// The theme's own page-to-page fade, cut short when the test leaves a public page at once.
		! /ViewTransition|Transition was aborted/.test( problem.detail ) &&
		// "Not found", asked for on purpose: a draft's or a trashed card's address, as a visitor.
		! ( 'http 404' === problem.kind && /[/]explore[/]smd-click-/.test( problem.detail ) ) &&
		! ( 'stopped' === problem.kind && /storage\.scoutingmemories\.org|google-analytics|googletagmanager/.test( problem.detail ) )
	);
}

/** A title without WordPress's curly quotes and long dashes, for comparing. */
const plain = ( title ) => title.toLowerCase().replace( /[\u2018\u2019\u201c\u201d'"]/g, '' ).replace( /[\u2013\u2014-]/g, '-' ).replace( /\s+/g, ' ' ).trim();

/** How many pixels a page is wider than its window (0 = no sideways scroll). */
const overflow = ( page ) => page.evaluate( () => Math.max( 0, document.documentElement.scrollWidth - document.documentElement.clientWidth ) );

/** A picture of the whole page, for a person to look at. */
async function picture( page, name ) {
	await page.evaluate( () => window.scrollTo( 0, 0 ) );
	await page.screenshot( { path: path.join( SHOTS, name + '.png' ), fullPage: true } );
}

/** A dashboard address. */
const admin = ( rest ) => s.base + '/wp-admin/' + rest;

/** The settings (ACF fields) a person can see on the edit screen right now, by their names. */
const shownSettings = () => p.$$eval( '.acf-field[data-name]', ( fields ) => fields.filter( ( field ) => null !== field.offsetParent ).map( ( field ) => field.dataset.name ) );

/** Chooses in one of the plain lists of the edit screen by the words a person reads. */
const choose = ( key, words ) => p.selectOption( '#acf-' + key, { label: words } );

/** Types into a search-as-you-type picker and clicks the name it then offers. */
async function pick( key, typed, name ) {
	const box = p.locator( '.acf-field[data-key="' + key + '"]' );
	await box.locator( '.select2-selection' ).click();
	await p.locator( '.select2-container--open .select2-search__field' ).last().pressSequentially( typed, { delay: 40 } );
	const offered = p.locator( '.select2-results__option[role="option"], .select2-results__option[role="treeitem"]' ).filter( { hasText: name } ).first();
	await offered.waitFor( { timeout: 15000 } );
	const names = await p.$$eval( '.select2-results__option', ( rows ) => rows.map( ( row ) => row.innerText.trim() ) );
	await offered.click();
	return names;
}

/** Flips one of the Yes/No switches to what is asked, by clicking it as a person does. */
async function flip( key, on ) {
	const box = p.locator( '.acf-field[data-key="' + key + '"]' );
	if ( ( await box.locator( 'input[type="checkbox"]' ).isChecked() ) !== on ) {
		await box.locator( '.acf-switch' ).click();
	}
	assert.equal( await box.locator( 'input[type="checkbox"]' ).isChecked(), on, 'the switch ' + key + ' did not turn' );
}

/** Presses one of the buttons that save, waits for the screen to come back, and gives the answer shown on the page. */
async function press( button ) {
	// Waits for the address that carries WordPress's answer ("message=..."), not for "any
	// change of address": on the Add Collection screen WordPress rewrites the address by itself
	// while the button is being pressed, which is not the answer page.
	await Promise.all( [ p.waitForURL( /[?&]message=\d+/, { timeout: 60000 } ), p.locator( button ).click() ] );
	await s.settle( p );
	const answer = p.locator( '.smd-result' ).first();
	assert.equal( await answer.isVisible(), true, 'no answer is shown on the page after ' + button );
	assert.deepEqual( await s.phpErrors(), [], 'PHP printed a warning after ' + button );
	return ( await answer.innerText() ).trim();
}

/** A public page as the visitor (not signed in) sees it: its status and the words inside <main>. */
async function asVisitor( address ) {
	const answer = await go( visitor, s.base + address );
	return { status: answer.status(), words: ( await visitor.locator( 'main' ).first().innerText().catch( () => '' ) ).replace( /\s+/g, ' ' ) };
}

/** The same page in the administrator's own window. */
async function asAdministrator( address ) {
	const answer = await go( p, s.base + address );
	return { status: answer.status(), words: ( await p.locator( 'main' ).first().innerText().catch( () => '' ) ).replace( /\s+/g, ' ' ) };
}

const openCard = ( id ) => go( p, admin( 'post.php?post=' + id + '&action=edit' ) );

before( async () => {
	if ( missing ) {
		return;
	}
	mkdirSync( SHOTS, { recursive: true } );
	helper( 'sweep' );
	facts = helper( 'facts' );
	s = await signedIn( 'smtest_admin' );
	p = s.page;
	// "Leave this page? Changes you made may not be saved." is answered as a person would: Leave.
	p.on( 'dialog', ( dialog ) => dialog.accept().catch( () => {} ) );
	await oneConnectionEach( s.context );
	visitor = await s.visitor( { viewport: { width: 390, height: 844 } } );
	await oneConnectionEach( visitor.context() );
} );

after( async () => {
	if ( s ) {
		const dropped = s.problems.filter( notTaken ).length;
		if ( dropped ) {
			console.log( 'Note: the test site left ' + dropped + ' file request' + ( 1 === dropped ? '' : 's' ) + ' unanswered (no connection). Every check above was made all the same.' );
		}
		await s.stop();
	}
	if ( ! missing ) {
		helper( 'sweep' );
	}
} );

test( 'Discovery Collections: the list shows the collections and leads to Add Collection', { skip: missing || false }, async () => {
	const mark = s.problems.length;
	await go( p, admin( 'edit.php?post_type=sm_collection' ) );
	assert.equal( ( await p.locator( '.wrap .wp-heading-inline' ).innerText() ).trim(), 'Discovery Collections' );
	assert.ok( ( await p.locator( 'table.wp-list-table tbody tr' ).count() ) >= 6, 'the starter collections are not listed' );
	assert.deepEqual( await s.phpErrors(), [] );
	await picture( p, 'list-1440' );
	// The list is longer than one screen since the hierarchy was published: a collection is found with the list's own search box.
	await go( p, admin( 'edit.php?post_type=sm_collection&s=' + encodeURIComponent( 'Order of the Arrow' ) ) );
	assert.ok( await p.getByRole( 'link', { name: 'Order of the Arrow', exact: true } ).first().isVisible() );
	assert.deepEqual( await s.phpErrors(), [] );

	await Promise.all( [ p.waitForURL( /post-new\.php\?post_type=sm_collection/ ), p.locator( 'a.page-title-action', { hasText: 'Add Collection' } ).click() ] );
	await s.settle( p );
	assert.equal( ( await p.locator( '.wrap h1.wp-heading-inline' ).innerText() ).trim(), 'Add Collection' );
	assert.equal( await p.locator( '.block-editor-page' ).count(), 0, 'the block editor opened: the settings boxes are out of sight there' );
	assert.deepEqual( complaints( mark ), [] );
} );

test( 'Add Collection: every part of the screen is there, in plain words, and only the settings of the chosen kind show', { skip: missing || false }, async () => {
	// Still on the Add Collection screen of the check before.
	assert.equal( ( await p.locator( '#title-prompt-text' ).innerText() ).trim(), 'Card title' );
	const screen = ( await p.locator( '#poststuff' ).innerText() ).replace( /\s+/g, ' ' );
	for ( const words of [ 'Card text', 'Optional. A sentence or two, shown on the card under its title.', 'Text at the top of its page' ] ) {
		assert.ok( screen.includes( words ), 'the screen does not say: ' + words );
	}
	const boxes = await p.$$eval( '.postbox', ( all ) => all.filter( ( box ) => null !== box.offsetParent ).map( ( box ) => ( box.querySelector( 'h2' ) || {} ).innerText || '' ) );
	for ( const title of [ 'Publish', 'Its place among the cards', 'Card picture', 'How it is shown and what is inside', 'On its page and in its grid', 'Only memories that have', 'The card', 'List of memories', 'Card preview' ] ) {
		assert.ok( boxes.includes( title ), 'there is no box "' + title + '" (boxes: ' + boxes.join( ', ' ) + ')' );
	}
	assert.ok( ! boxes.includes( 'Excerpt' ), 'WordPress\'s own "Excerpt" box is still there beside Card text' );
	assert.match( await p.locator( '#smd-card-preview' ).innerText(), /Save the draft first\. The card then shows here\./ );

	// A new collection sits under no other: six ways of showing, and no A to Z list.
	assert.deepEqual(
		await p.$$eval( '#acf-field_smd_presentation option', ( options ) => options.map( ( option ) => option.textContent.trim() ) ),
		[ 'Cards for the collections under it', 'Names in groups', 'One subject\'s own page', 'Editions of an event', 'A list of memories', 'Cards and memories together' ]
	);
	const always = [ 'smd_presentation', 'smd_when_empty', 'smd_featured', 'smd_search_box', 'smd_directory_link', 'smd_condition_1', 'smd_card_subtitle', 'smd_card_button_label', 'smd_show_count', 'smd_home_group', 'smd_posts_per_page', 'smd_listing_order' ];
	const ways = [
		[ 'Cards for the collections under it', [], [ 'smd_group_by', 'smd_source_terms', 'smd_parent_term' ] ],
		[ 'Names in groups', [ 'smd_source', 'smd_group_by', 'smd_group_order' ], [ 'smd_source_terms', 'smd_parent_term' ] ],
		[ 'One subject\'s own page', [ 'smd_source_terms', 'smd_show_categories' ], [ 'smd_group_by', 'smd_parent_term' ] ],
		[ 'Editions of an event', [ 'smd_parent_term' ], [ 'smd_group_by', 'smd_source_terms' ] ],
		[ 'A list of memories', [ 'smd_source_terms', 'smd_match_mode', 'smd_curated_posts', 'smd_show_categories' ], [ 'smd_group_by', 'smd_parent_term' ] ],
		[ 'Cards and memories together', [ 'smd_source_terms', 'smd_show_categories' ], [ 'smd_group_by', 'smd_parent_term' ] ],
	];
	for ( const [ way, shown, hidden ] of ways ) {
		await choose( 'field_smd_presentation', way );
		const seen = await shownSettings();
		for ( const name of [ ...always, ...shown ] ) {
			assert.ok( seen.includes( name ), '"' + way + '": the setting ' + name + ' is not shown' );
		}
		for ( const name of hidden ) {
			assert.ok( ! seen.includes( name ), '"' + way + '": the setting ' + name + ' is shown' );
		}
	}
	const kinds = await p.$$eval( '#acf-field_smd_source option', ( options ) => options.map( ( option ) => option.textContent.trim() ) ).then( ( names ) => names.filter( Boolean ) );
	for ( const kind of [ 'Lodges', 'Camps', 'Councils', 'States' ] ) {
		assert.ok( kinds.includes( kind ), '"Kind of names" does not offer ' + kind + ' (it offers: ' + kinds.join( ', ' ) + ')' );
	}
} );

test( 'A new card: typed, saved as a draft, previewed, given another address word, published, and seen by a visitor', { skip: missing || false }, async () => {
	const mark = s.problems.length;
	await p.locator( '#title' ).fill( CARD );
	await p.locator( '#excerpt' ).fill( CARD_TEXT );
	// The big text box, typed into the way it is showing (Visual or Code): the tab a person
	// left it on is a setting of that person, and the test does not change it.
	if ( await p.locator( '#content' ).isVisible() ) {
		await p.locator( '#content' ).fill( PAGE_TEXT );
	} else {
		await p.frameLocator( '#content_ifr' ).locator( 'body' ).click();
		await p.keyboard.type( PAGE_TEXT );
	}

	await choose( 'field_smd_presentation', 'A list of memories' );
	const offered = await pick( 'field_smd_source_terms', 'hist', 'History' );
	assert.ok( offered.every( ( name ) => /hist/i.test( name ) || /categor|subject|no /i.test( name ) ), 'typing "hist" also offered: ' + offered.join( ', ' ) );
	assert.match( await p.locator( '.acf-field[data-key="field_smd_source_terms"] .select2-selection' ).innerText(), /History/ );
	assert.deepEqual( await p.$$eval( '#acf-field_smd_match_mode option', ( options ) => options.map( ( option ) => option.textContent.trim() ) ), [ 'any one of the chosen categories', 'every one of the chosen categories' ] );

	await p.locator( '#acf-field_smd_card_subtitle' ).fill( SUBTITLE );
	await p.locator( '#acf-field_smd_card_button_label' ).fill( BUTTON );
	await flip( 'field_smd_show_count', false );
	await choose( 'field_smd_home_group', 'Main cards (primary)' );
	await p.locator( '#acf-field_smd_posts_per_page' ).fill( '6' );
	await choose( 'field_smd_listing_order', 'By title, A to Z' );
	await p.locator( '#menu_order' ).fill( '9000' );
	await picture( p, 'edit-new-filled-1440' );

	// Save Draft.
	assert.equal( await press( '#save-post' ), 'The draft is saved. Visitors do not see it. Preview its page' );
	cardId = Number( new URL( p.url() ).searchParams.get( 'post' ) );
	let saved = helper( 'state', String( cardId ) );
	assert.equal( saved.status, 'draft' );
	assert.deepEqual( [ saved.title, saved.excerpt, saved.content.trim(), saved.order, saved.parent ], [ CARD, CARD_TEXT, PAGE_TEXT, 9000, 0 ] );
	assert.deepEqual( saved.meta.smd_source_terms, [ 'category:' + facts.history ] );
	assert.deepEqual(
		[ saved.meta.smd_presentation + ' ' + saved.meta.smd_collection_type, saved.meta.smd_card_subtitle, saved.meta.smd_card_button_label, saved.meta.smd_show_count, saved.meta.smd_home_group, String( saved.meta.smd_posts_per_page ), saved.meta.smd_listing_order ],
		[ 'content_listing taxonomy_collection', SUBTITLE, BUTTON, '0', 'primary', '6', 'alphabetical' ]
	);
	assert.equal( ( await asVisitor( '/explore/smd-click-card/' ) ).status, 404, 'a visitor can open a draft' );
	assert.ok( ! ( await asVisitor( '/explore/' ) ).words.includes( CARD ), 'a draft shows on the Explore page' );

	// The card preview box now shows the card.
	await openCard( cardId );
	// The frame loads when a person scrolls down to the box.
	await p.locator( '#smd-card-preview iframe' ).scrollIntoViewIfNeeded();
	const frame = p.frameLocator( '#smd-card-preview iframe' );
	await frame.locator( 'main' ).first().waitFor();
	const card = ( await frame.locator( 'body' ).innerText() ).replace( /\s+/g, ' ' );
	for ( const words of [ CARD, SUBTITLE, CARD_TEXT, BUTTON ] ) {
		assert.ok( card.includes( words ), 'the card preview does not show: ' + words + ' (it shows: ' + card.slice( 0, 200 ) + ')' );
	}

	// Preview: the button opens the page in a new tab, for the person who is signed in.
	const [ tab ] = await Promise.all( [ s.context.waitForEvent( 'page' ), p.locator( '#post-preview' ).click() ] );
	await s.settle( tab );
	const preview = ( await tab.locator( 'main' ).first().innerText() ).replace( /\s+/g, ' ' );
	assert.ok( preview.includes( CARD ) && preview.includes( PAGE_TEXT ), 'the preview does not show the title and the page text: ' + preview.slice( 0, 200 ) );
	await tab.close();

	// The address word, changed under the title.
	await p.locator( '#edit-slug-buttons button.edit-slug' ).click();
	await p.locator( '#new-post-slug' ).fill( 'smd-click-renamed' );
	await p.locator( '#edit-slug-buttons button.save' ).click();
	await p.locator( '#editable-post-name' ).filter( { hasText: 'smd-click-renamed' } ).waitFor();

	// Publish.
	assert.equal( await press( '#publish' ), 'The collection is published. Visitors can see it now. Open its page' );
	assert.equal( await p.locator( '.smd-result a' ).first().getAttribute( 'href' ), s.base + '/explore/smd-click-renamed/' );
	saved = helper( 'state', String( cardId ) );
	assert.deepEqual( [ saved.status, saved.slug ], [ 'publish', 'smd-click-renamed' ] );
	await picture( p, 'edit-published-1440' );

	// What a visitor now sees: the card on the Explore page...
	const explore = await asVisitor( '/explore/' );
	for ( const words of [ CARD, SUBTITLE, CARD_TEXT, BUTTON ] ) {
		assert.ok( explore.words.includes( words ), 'the Explore page does not show: ' + words );
	}
	const cardWords = ( await visitor.locator( 'main article, main li, main .group' ).filter( { hasText: CARD } ).last().innerText() ).replace( /\s+/g, ' ' );
	assert.ok( ! /\d[\d,]* memor/.test( cardWords ), 'the card shows a number although "Show how many are inside" is off: ' + cardWords );
	// ...and its page: the title, the page text, and the six categories.
	const page = await asVisitor( '/explore/smd-click-renamed/' );
	assert.equal( page.status, 200 );
	for ( const words of [ CARD, PAGE_TEXT, 'Browse by category', 'History', 'Photographs' ] ) {
		assert.ok( page.words.includes( words ), 'the page does not show: ' + words );
	}
	assert.equal( ( await asVisitor( '/explore/smd-click-card/' ) ).status, 404, 'the old address word still answers' );
	// The list inside History: six on a page, by title from A to Z.
	const history = await asVisitor( '/explore/smd-click-renamed/category/history/' );
	assert.equal( history.status, 200 );
	const titles = await visitor.$$eval( 'main article h2, main article h3', ( all ) => all.map( ( one ) => one.innerText.trim() ) );
	assert.equal( titles.length, 6, 'not six memories on a page: ' + titles.join( ' | ' ) );
	assert.deepEqual( titles.map( plain ), facts.first_titles.map( plain ), 'not by title from A to Z' );
	await picture( visitor, 'public-card-page-390' );

	// The same page in the administrator's own window.
	assert.equal( ( await asAdministrator( '/explore/smd-click-renamed/' ) ).status, 200 );
	assert.deepEqual( complaints( mark ), [] );
} );

test( 'Update: each kind of collection, saved from the screen, shows on its page what was set', { skip: missing || false }, async () => {
	const mark = s.problems.length;
	const address = '/explore/smd-click-renamed/';
	await openCard( cardId );

	// The six category cards switched off: the memories are listed on the page itself.
	await flip( 'field_smd_show_categories', false );
	assert.equal( await press( '#publish' ), 'The collection is saved. Open its page' );
	let page = await asVisitor( address );
	assert.ok( ! page.words.includes( 'Browse by category' ), 'the six category cards still show' );
	assert.equal( await visitor.locator( 'main article h2, main article h3' ).count(), 6, 'the memories are not listed on the page itself, six to a page' );

	// Names in groups: lodges, by state.
	await choose( 'field_smd_presentation', 'Names in groups' );
	await choose( 'field_smd_source', 'Lodges' );
	await p.selectOption( '#acf-field_smd_group_by', 'state' );
	assert.equal( await press( '#publish' ), 'The collection is saved. Open its page' );
	page = await asVisitor( address );
	assert.ok( page.words.includes( 'Find a lodge' ), 'the page is not a list of lodges: ' + page.words.slice( 0, 200 ) );
	assert.deepEqual( await shownSettings().then( ( names ) => names.includes( 'smd_source' ) && names.includes( 'smd_group_by' ) && ! names.includes( 'smd_source_terms' ) ), true, 'after the save the screen shows the settings of another way of showing' );

	const written = ( number ) => number.toLocaleString( 'en-US' );
	const lodges = facts.lodges;
	const stateCards = () => visitor.locator( 'main a[href*="/state/"]' ).count();
	let kept = helper( 'state', String( cardId ) );
	assert.deepEqual( [ kept.meta.smd_presentation, kept.meta.smd_source, kept.meta.smd_group_by, kept.meta.smd_when_empty ], [ 'grouped_directory', 'lodge', 'state', 'hide' ] );
	assert.ok( page.words.includes( written( lodges.memories ) + ' memories from ' + written( lodges.with ) + ' lodges, in ' + lodges.states + ' states.' ), 'the page does not open by state: ' + page.words.slice( 0, 200 ) );
	// A state with one lodge on record leads straight to that lodge, so it has no state address.
	const hiding = await stateCards();
	assert.ok( hiding > 10 && hiding <= lodges.states, 'the states are not shown as cards: ' + hiding + ' of ' + lodges.states );
	await picture( p, 'edit-names-in-groups-1440' );
	await picture( visitor, 'public-lodges-by-state-390' );
	// One state, opened by its card, and back by the trail.
	await visitor.locator( 'main a[href*="/state/"]', { hasText: 'Texas' } ).click();
	await s.settle( visitor );
	assert.match( visitor.url(), /\/explore\/smd-click-renamed\/state\/texas\/$/ );
	assert.equal( ( await visitor.locator( 'main h1' ).innerText() ).trim(), 'Lodges in Texas' );
	assert.ok( ! ( await visitor.locator( 'main' ).first().innerText() ).includes( 'No memories yet' ), 'a lodge with no memories is listed' );
	await picture( visitor, 'public-lodges-in-texas-390' );
	await visitor.locator( 'main nav a', { hasText: CARD } ).click();
	await s.settle( visitor );
	assert.equal( await stateCards(), hiding, 'the trail does not lead back to the states' );

	// "Show this even while it is empty": a state's page lists the lodges with nothing saved too.
	await choose( 'field_smd_when_empty', 'Show this even while it is empty' );
	assert.equal( await press( '#publish' ), 'The collection is saved. Open its page' );
	kept = helper( 'state', String( cardId ) );
	assert.equal( kept.meta.smd_when_empty, 'show' );
	page = await asVisitor( address + 'state/texas/' );
	assert.ok( page.words.includes( 'No memories yet' ), 'the lodges with nothing saved are not listed although the collection is set to show them' );
	await picture( visitor, 'public-lodges-shown-while-empty-390' );

	// "Hide it" again, and by decade: one card for each decade, each with a page of its own.
	await choose( 'field_smd_when_empty', 'Hide it' );
	await p.selectOption( '#acf-field_smd_group_by', 'period' );
	assert.equal( await press( '#publish' ), 'The collection is saved. Open its page' );
	kept = helper( 'state', String( cardId ) );
	assert.deepEqual( [ kept.meta.smd_when_empty, kept.meta.smd_group_by ], [ 'hide', 'period' ] );
	assert.equal( await p.locator( '#acf-field_smd_group_by' ).inputValue(), 'period', 'the screen does not show the grouping after the save' );
	page = await asVisitor( address );
	assert.ok( ( await visitor.locator( 'main a[href*="/group/"]' ).count() ) > 3, 'the decades are not shown as cards' );
	assert.equal( await stateCards(), 0, 'the state cards still show' );
	await picture( visitor, 'public-lodges-by-decade-390' );
	assert.equal( ( await asVisitor( address + 'state/texas/' ) ).status, 404, 'a state still has a page although the names are grouped by decade' );

	// Editions of an event: the subjects under a chosen subject. The categories stand in for the subjects.
	await choose( 'field_smd_presentation', 'Editions of an event' );
	const offered = await pick( 'field_smd_parent_term', 'categ', 'All categories (the top level)' );
	assert.ok( offered.some( ( name ) => 'All categories (the top level)' === name ), 'the top level of the categories is not offered: ' + offered.join( ', ' ) );
	await choose( 'field_smd_when_empty', 'Show this even while it is empty' );
	assert.equal( await press( '#publish' ), 'The collection is saved. Open its page' );
	assert.match( await p.locator( '.acf-field[data-key="field_smd_parent_term"] .select2-selection' ).innerText(), /All categories \(the top level\)/, 'the picker does not show what was chosen after the save' );
	let saved = helper( 'state', String( cardId ) );
	assert.deepEqual( [ saved.meta.smd_presentation, saved.meta.smd_collection_type, saved.meta.smd_parent_term ], [ 'event_series', 'taxonomy_term_directory', 'category:0' ] );
	page = await asVisitor( address );
	const all = Object.keys( facts.top_categories );
	const withMemories = all.filter( ( name ) => facts.top_categories[ name ] > 0 );
	for ( const name of all ) {
		assert.ok( page.words.includes( name ), 'the list does not show the category ' + name );
	}
	// Hidden while empty again: only the ones with memories show. (On this site every category
	// has a memory, so the page is the same; the checks inside WordPress cover the leaving out.)
	await choose( 'field_smd_when_empty', 'Hide it' );
	assert.equal( await press( '#publish' ), 'The collection is saved. Open its page' );
	page = await asVisitor( address );
	for ( const name of all ) {
		assert.equal( page.words.includes( name ), withMemories.includes( name ), '"Hide it" is set, and ' + name + ' is ' + ( withMemories.includes( name ) ? 'missing' : 'shown' ) );
	}
	await picture( visitor, 'public-list-of-subjects-390' );

	// Memories picked by hand.
	// "Categories to show" is emptied first: memories picked by hand count only while it is empty.
	await choose( 'field_smd_presentation', 'A list of memories' );
	await p.evaluate( () => window.jQuery( '#acf-field_smd_source_terms' ).val( null ).trigger( 'change' ) );
	const hand = p.locator( '.acf-field[data-key="field_smd_curated_posts"]' );
	for ( const pickOne of facts.picks ) {
		await hand.locator( 'input[data-filter="s"]' ).fill( '' );
		await hand.locator( 'input[data-filter="s"]' ).pressSequentially( pickOne.title, { delay: 15 } );
		const row = hand.locator( '.choices .acf-rel-item[data-id="' + pickOne.id + '"]' );
		await row.waitFor( { timeout: 20000 } );
		await row.click();
	}
	assert.equal( await hand.locator( '.values .acf-rel-item' ).count(), 2, 'the two memories are not in the list of picked ones' );
	await flip( 'field_smd_show_categories', false );
	assert.equal( await press( '#publish' ), 'The collection is saved. Open its page' );
	page = await asVisitor( address );
	const listed = await visitor.$$eval( 'main article h2, main article h3', ( every ) => every.map( ( one ) => one.innerText.trim() ) );
	assert.deepEqual( listed.map( plain ).sort(), facts.picks.map( ( pickOne ) => plain( pickOne.title ) ).sort(), 'the page does not list exactly the two memories picked by hand' );

	assert.deepEqual( complaints( mark ), [] );
} );

test( 'A card placed under another from its own screen; back to a draft; Move to Trash; Restore; deleted for good', { skip: missing || false }, async () => {
	const mark = s.problems.length;

	// The first card becomes a group of cards.
	await openCard( cardId );
	await choose( 'field_smd_presentation', 'Cards for the collections under it' );
	assert.equal( await press( '#publish' ), 'The collection is saved. Open its page' );

	// A second card, placed under it with the box "Its place among the cards".
	await go( p, admin( 'post-new.php?post_type=sm_collection' ) );
	await p.locator( '#title' ).fill( CHILD );
	await choose( 'field_smd_presentation', 'A list of memories' );
	await pick( 'field_smd_source_terms', 'photo', 'Photographs' );
	await flip( 'field_smd_inherit_parent', false );
	assert.ok( await p.locator( '#parent_id option[value="' + cardId + '"]' ).count(), 'the first card is not offered as a parent' );
	await p.selectOption( '#parent_id', String( cardId ) );
	await p.locator( '#menu_order' ).fill( '5' );
	assert.equal( await press( '#publish' ), 'The collection is published. Visitors can see it now. Open its page' );
	childId = Number( new URL( p.url() ).searchParams.get( 'post' ) );
	let saved = helper( 'state', String( childId ) );
	assert.deepEqual( [ saved.status, saved.parent, saved.order, saved.meta.smd_inherit_parent ], [ 'publish', cardId, 5, '0' ] );

	const group = await asVisitor( '/explore/smd-click-renamed/' );
	assert.ok( group.words.includes( CHILD ), 'the group of cards does not show the card placed under it' );
	const child = await asVisitor( '/explore/smd-click-renamed/smd-click-child/' );
	assert.equal( child.status, 200 );
	assert.ok( child.words.includes( CHILD ) && child.words.includes( 'Browse by category' ) );

	// Back to a draft: Status > Edit > Draft > OK, then Update.
	await p.locator( '.edit-post-status' ).click();
	await p.selectOption( '#post_status', 'draft' );
	await p.locator( '.save-post-status' ).click();
	assert.equal( await p.locator( '#publish' ).inputValue(), 'Update' );
	assert.equal( await press( '#publish' ), 'The draft is saved. Visitors do not see it. Preview its page' );
	assert.equal( ( await asVisitor( '/explore/smd-click-renamed/smd-click-child/' ) ).status, 404, 'a visitor can still open the card that is a draft again' );
	assert.ok( ! ( await asVisitor( '/explore/smd-click-renamed/' ) ).words.includes( CHILD ), 'the draft still shows as a card' );

	// Published once more, then Move to Trash.
	assert.equal( await press( '#publish' ), 'The collection is published. Visitors can see it now. Open its page' );
	await Promise.all( [ p.waitForURL( /edit\.php\?.*trashed=1/ ), p.locator( '#delete-action a' ).click() ] );
	await s.settle( p );
	assert.equal( ( await p.locator( '.smd-result' ).first().innerText() ).trim(), '1 collection is in the Trash. Visitors no longer see it.' );
	assert.equal( ( await asVisitor( '/explore/smd-click-renamed/smd-click-child/' ) ).status, 404, 'a visitor can open a card that is in the Trash' );

	// Restore, from the Trash view of the list.
	await go( p, admin( 'edit.php?post_type=sm_collection' ) );
	await Promise.all( [ p.waitForURL( /post_status=trash/ ), p.locator( '.subsubsub .trash a' ).click() ] );
	await s.settle( p );
	const row = p.locator( 'table.wp-list-table tbody tr', { hasText: CHILD } );
	await row.hover();
	await Promise.all( [ p.waitForURL( /untrashed=1/ ), row.locator( '.row-actions .untrash a' ).click() ] );
	await s.settle( p );
	assert.equal( ( await p.locator( '.smd-result' ).first().innerText() ).trim(), '1 collection is back from the Trash, as a draft.' );
	saved = helper( 'state', String( childId ) );
	assert.deepEqual( [ saved.status, saved.parent ], [ 'draft', cardId ] );

	// And into the Trash again from the list, then deleted for good.
	const again = p.locator( 'table.wp-list-table tbody tr', { hasText: CHILD } );
	// The list is longer than one screen: the row is found with the list's own search box.
	await go( p, admin( 'edit.php?post_type=sm_collection&s=' + encodeURIComponent( CHILD ) ) );
	await again.hover();
	await Promise.all( [ p.waitForURL( /trashed=1/ ), again.locator( '.row-actions .trash a' ).click() ] );
	await go( p, admin( 'edit.php?post_type=sm_collection&post_status=trash' ) );
	await again.hover();
	await Promise.all( [ p.waitForURL( /deleted=1/ ), again.locator( '.row-actions .delete a' ).click() ] );
	await s.settle( p );
	assert.equal( ( await p.locator( '.smd-result' ).first().innerText() ).trim(), '1 collection is deleted for good.' );
	assert.equal( helper( 'state', String( childId ) ).found, false );

	assert.deepEqual( complaints( mark ), [] );
} );

test( 'A draft made the way the Analysis plugin makes one opens with its subject chosen, and Publish works with no other change', { skip: missing || false }, async () => {
	const mark = s.problems.length;
	const made = helper( 'draft' );
	assert.equal( made.ok, true, JSON.stringify( made ) );
	assert.deepEqual( made.skipped_terms, [] );

	await go( p, admin( 'edit.php?post_type=sm_collection&s=' + encodeURIComponent( RECOMMENDED ) ) );
	await Promise.all( [ p.waitForURL( /post\.php\?post=\d+&action=edit/ ), p.locator( 'table.wp-list-table a.row-title', { hasText: RECOMMENDED } ).click() ] );
	await s.settle( p );
	assert.equal( Number( new URL( p.url() ).searchParams.get( 'post' ) ), made.collection_id );
	assert.equal( await p.locator( '#acf-field_smd_presentation option:checked' ).innerText(), 'Editions of an event' );
	assert.match( await p.locator( '.acf-field[data-key="field_smd_parent_term"] .select2-selection' ).innerText(), /History/, 'the picker does not show the subject the draft was made for' );
	assert.ok( ( await shownSettings() ).includes( 'smd_parent_term' ) );
	// The card text shows the characters themselves, and a line asks the person to read it.
	assert.equal( await p.locator( '#excerpt' ).inputValue(), 'Made by the click-through test: "safe" to delete & nothing else.' );
	assert.equal( ( await p.locator( '.smd-reminder' ).innerText() ).trim(), 'This draft was made from a recommendation. Read the card title and the card text before you publish it: visitors will read them exactly as they are written here.' );
	await picture( p, 'edit-recommended-draft-1440' );

	assert.equal( await press( '#publish' ), 'The collection is published. Visitors can see it now. Open its page' );
	const saved = helper( 'state', String( made.collection_id ) );
	assert.deepEqual( [ saved.status, saved.meta.smd_collection_type, saved.meta.smd_parent_term, saved.meta.smd_hide_empty_terms ], [ 'publish', 'taxonomy_term_directory', 'category:' + facts.history, '1' ] );

	assert.equal( await p.locator( '.smd-reminder' ).count(), 0, 'the line about reading the card is still shown after Publish' );
	assert.equal( await p.locator( '#excerpt' ).inputValue(), 'Made by the click-through test: "safe" to delete & nothing else.', 'Publish changed the card text' );
	assert.equal( saved.excerpt, 'Made by the click-through test: "safe" to delete & nothing else.', 'the card text is not stored as the characters themselves' );

	const address = await p.locator( '.smd-result a' ).first().getAttribute( 'href' );
	const page = await asVisitor( address.replace( s.base, '' ) );
	assert.equal( page.status, 200 );
	assert.ok( page.words.includes( RECOMMENDED ), 'the published page does not show its title' );
	assert.deepEqual( complaints( mark ), [] );
} );

/** The collections on the tree screen, top to bottom: number and the number it sits under. */
const treeNow = () => p.evaluate( () =>
	[ ...document.querySelectorAll( '#smd-tree-app [data-smd-id]' ) ].map( ( row ) => {
		const above = row.parentElement.closest( '[data-smd-id]' );
		return row.getAttribute( 'data-smd-id' ) + '<' + ( above ? above.getAttribute( 'data-smd-id' ) : '0' );
	} )
);

async function openTree() {
	await go( p, admin( 'admin.php?page=smd-tree' ) );
	await p.waitForSelector( '#smd-tree-app [data-smd-id]' );
}

/** Presses Save the tree and gives the answer shown on the page. */
async function saveTree() {
	await Promise.all( [ p.waitForURL( /smd_tree_(saved|error)=/ ), p.locator( '#smd-tree-app button[type="submit"]' ).click() ] );
	await p.waitForSelector( '#smd-tree-app [data-smd-id]' );
	const answer = p.locator( '.wrap > .smd-result' );
	assert.equal( await answer.isVisible(), true, 'the answer about the save is not shown on the page' );
	return ( await answer.innerText() ).trim();
}

const treeButton = ( id, act ) => p.locator( '#smd-tree-app [data-smd-id="' + id + '"] > .smd-row [data-smd-act="' + act + '"]' );

test( 'Collection Tree: a card is put under another and taken out again, each saved; the message when the tree changed meanwhile', { skip: missing || false }, async () => {
	const mark = s.problems.length;
	// Two published cards of the click-through sit last on the top level: the first card, then the recommended one.
	const first = String( cardId );
	const second = String( helper( 'draft' ).collection_id ); // "conflict": it names the one that is there
	await openTree();
	const start = await treeNow();
	const others = ( list ) => list.filter( ( row ) => ! [ first, second ].includes( row.split( '<' )[ 0 ] ) );
	assert.ok( start.includes( first + '<0' ) && start.includes( second + '<0' ), 'the two cards are not on the top level: ' + start.join( ' ' ) );
	assert.equal( start.indexOf( second + '<0' ), start.indexOf( first + '<0' ) + 1, 'the recommended card is not right after the first card' );
	assert.equal( await p.locator( '#smd-tree-app button[type="submit"]' ).isDisabled(), true, 'Save the tree can be pressed before anything moved' );
	const screen = ( await p.locator( '.wrap' ).innerText() ).replace( /\s+/g, ' ' );
	assert.ok( screen.includes( 'Top level (the Explore page)' ) && screen.includes( 'Nothing is saved until you press Save the tree.' ) );
	await picture( p, 'tree-1440' );

	// Move under the one above, and save.
	await treeButton( second, 'in' ).click();
	assert.ok( ( await p.locator( '#smd-tree-app' ).innerText() ).includes( 'You have moved collections. Press Save the tree to keep the new arrangement.' ) );
	assert.match( await saveTree(), /^The tree is saved\. \d+ collections? changed place\.$/ );
	let now = await treeNow();
	assert.ok( now.includes( second + '<' + first ), 'the card is not under the other after the save' );
	assert.deepEqual( others( now ), others( start ), 'a collection that was not moved changed place' );
	assert.equal( helper( 'state', second ).parent, cardId );
	assert.ok( ( await asVisitor( '/explore/smd-click-renamed/' ) ).words.includes( RECOMMENDED ), 'the card does not show on the page of the collection it was put under' );
	assert.ok( ! ( await asVisitor( '/explore/' ) ).words.includes( RECOMMENDED ), 'the card still shows on the Explore page' );

	// Move out one level, and save.
	await treeButton( second, 'out' ).click();
	assert.match( await saveTree(), /^The tree is saved\. \d+ collections? changed place\.$/ );
	now = await treeNow();
	assert.ok( now.includes( second + '<0' ) );
	assert.deepEqual( others( now ), others( start ), 'a collection that was not moved changed place' );
	assert.ok( ( await asVisitor( '/explore/' ) ).words.includes( RECOMMENDED ), 'the card is not back on the Explore page' );

	// Somebody adds a collection while the tree is open: nothing is saved, and the page says why.
	await treeButton( second, 'up' ).click();
	const late = helper( 'late' );
	assert.equal(
		await saveTree(),
		'Nothing was saved. A collection was added, deleted or put in the Trash while you were arranging. The tree below is as it is now: arrange it again.'
	);
	assert.equal( await p.locator( '.wrap > .smd-result' ).getAttribute( 'role' ), 'alert' );
	now = await treeNow();
	assert.ok( now.includes( late.id + '<0' ), 'the tree does not show the collection that was added meanwhile' );
	assert.ok( now.indexOf( first + '<0' ) < now.indexOf( second + '<0' ), 'the move was kept although nothing was saved' );
	await picture( p, 'tree-nothing-saved-1440' );

	// Save with nothing moved cannot be pressed; a move undone with Put everything back leaves nothing to save.
	await treeButton( second, 'up' ).click();
	await p.getByRole( 'button', { name: 'Put everything back', exact: true } ).click();
	assert.equal( await p.locator( '#smd-tree-app button[type="submit"]' ).isDisabled(), true );
	assert.deepEqual( await s.phpErrors(), [] );
	assert.deepEqual( complaints( mark ), [] );
} );

test( 'Collection Preview, General Index, Diagnostics, the old Status address, and Settings without a starter button', { skip: missing || false }, async () => {
	const mark = s.problems.length;

	// Collection Preview: choose the card, see it, and the two buttons under its name.
	await go( p, admin( 'admin.php?page=smd-preview' ) );
	assert.equal( ( await p.locator( '.wrap h1' ).innerText() ).trim(), 'Collection Preview' );
	await p.selectOption( '#smd-preview-choice', String( cardId ) );
	await Promise.all( [ p.waitForURL( /smd_collection=\d+/ ), p.getByRole( 'button', { name: 'Show the card', exact: true } ).click() ] );
	const frame = p.frameLocator( '.wrap iframe' );
	await frame.locator( 'main' ).first().waitFor();
	assert.ok( ( await frame.locator( 'body' ).innerText() ).includes( CARD ), 'the frame does not show the card' );
	assert.equal( await p.getByRole( 'link', { name: 'Edit this collection', exact: true } ).getAttribute( 'href' ), admin( 'post.php?post=' + cardId + '&action=edit' ) );
	assert.equal( await p.getByRole( 'link', { name: 'Open its page', exact: true } ).getAttribute( 'href' ), s.base + '/explore/smd-click-renamed/' );
	await picture( p, 'preview-1440' );

	// General Index: the published card is in it, and the button leads to the public index.
	await go( p, admin( 'admin.php?page=smd-index' ) );
	assert.match( ( await p.locator( '.wrap h2' ).first().innerText() ).trim(), /^[\d,]+ names? in the index now$/ );
	for ( const list of [ 'Councils', 'Camps', 'Lodges', 'Collections' ] ) {
		assert.ok( await p.locator( '.wrap table tbody tr', { hasText: list } ).count(), 'the screen does not name the complete list of ' + list );
	}
	await picture( p, 'index-1440' );
	await Promise.all( [ p.waitForURL( /\/explore\/index\// ), p.getByRole( 'link', { name: 'View the general index page', exact: true } ).click() ] );
	await s.settle( p );
	assert.ok( ( await asAdministrator( '/explore/index/?smd_kind=collection&smd_q=' + encodeURIComponent( CARD ) ) ).words.includes( CARD ), 'the public general index does not list the published card' );

	// Diagnostics: the Discovery part, every line Ready. The old Status address leads there.
	await go( p, admin( 'edit.php?post_type=sm_collection&page=smd-status' ) );
	assert.match( p.url(), /page=scouting-memories-diagnostics/, "the old Status address does not lead to Diagnostics" );
	const diagnostics = ( await p.locator( '#wpbody-content' ).innerText() ).replace( /[ \t]+/g, ' ' );
	assert.match( diagnostics, /Version [\d.]+\. Follows the shared contract version 1\.3\.0\./ );
	assert.ok( ! /Not available/.test( diagnostics.slice( diagnostics.indexOf( 'Discovery' ) ).split( 'Archive Analysis' )[ 0 ] ), 'a line of the Discovery part says Not available' );
	await picture( p, 'diagnostics-1440' );

	// Settings: no button that makes a ready set of collections (AD-29).
	await go( p, admin( 'admin.php?page=scouting-memories-settings' ) );
	assert.equal( await p.getByRole( 'button', { name: 'Add the starter collections', exact: true } ).count(), 0, 'the starter button is still on the Settings page' );
	assert.ok( ! /starter collections/i.test( await p.locator( '#wpbody-content' ).innerText() ), 'the Settings page still speaks of starter collections' );
	await picture( p, 'settings-1440' );

	assert.deepEqual( await s.phpErrors(), [] );
	assert.deepEqual( complaints( mark ), [] );
} );

test( 'The Dashboard part: its numbers and its three buttons', { skip: missing || false }, async () => {
	const mark = s.problems.length;
	const dashboard = admin( 'admin.php?page=scouting-memories' );
	await go( p, dashboard );
	const card = p.locator( '.card', { hasText: 'The cards and collections visitors use on the Explore page.' } );
	assert.match( ( await card.innerText() ).replace( /\s+/g, ' ' ), /Published collections: \d+\. Not published yet: \d+\./ );
	await picture( p, 'dashboard-1440' );

	await Promise.all( [ p.waitForURL( /edit\.php\?post_type=sm_collection/ ), card.getByRole( 'link', { name: 'Discovery Collections', exact: true } ).click() ] );
	await go( p, dashboard );
	await Promise.all( [ p.waitForURL( /page=smd-tree/ ), card.getByRole( 'link', { name: 'Collection Tree', exact: true } ).click() ] );
	await go( p, dashboard );
	await Promise.all( [ p.waitForURL( /\/explore\/$/ ), card.getByRole( 'link', { name: 'View the Explore page', exact: true } ).click() ] );
	await s.settle( p );
	assert.equal( ( await p.locator( 'main h1' ).first().innerText() ).trim(), 'Explore' );
	assert.deepEqual( complaints( mark ), [] );
} );

test( 'The test historian: none of this plugin\'s screens is shown, and every one of them is refused', { skip: missing || false }, async () => {
	const h = await signedIn( 'smtest_historian' );
	try {
		await oneConnectionEach( h.context );
		const page = h.page;
		await go( page, h.base + '/wp-admin/index.php', h );
		const menu = ( await page.locator( '#adminmenu' ).innerText() ).replace( /\s+/g, ' ' );
		for ( const entry of [ 'Discovery Collections', 'Collection Tree', 'Collection Preview', 'General Index' ] ) {
			assert.ok( ! menu.includes( entry ), 'the historian is shown the menu entry ' + entry );
		}

		const refused = async ( address ) => {
			const answer = await go( page, h.base + address, h );
			const words = ( await page.locator( 'body' ).innerText() ).replace( /\s+/g, ' ' );
			const no = [ 403, 404 ].includes( answer.status() ) || /Sorry, you are not allowed|You need a higher level of permission|You may not manage discovery collections/.test( words );
			assert.ok( no, 'the historian was not refused at ' + address + ' (status ' + answer.status() + '): ' + words.slice( 0, 160 ) );
			assert.ok( ! words.includes( CARD ) || /not allowed/.test( words ), 'the historian sees collections at ' + address );
		};
		for ( const address of [
			'/wp-admin/edit.php?post_type=sm_collection',
			'/wp-admin/post-new.php?post_type=sm_collection',
			'/wp-admin/post.php?post=' + cardId + '&action=edit',
			'/wp-admin/admin.php?page=smd-tree',
			'/wp-admin/admin.php?page=smd-preview',
			'/wp-admin/admin.php?page=smd-index',
			'/explore/?smd_preview=' + cardId,
		] ) {
			await refused( address );
		}

		// The shared pages open for a historian, without this plugin's parts that change something.
		await go( page, h.base + '/wp-admin/admin.php?page=scouting-memories-settings', h );
		assert.equal( await page.getByRole( 'button', { name: 'Add the starter collections', exact: true } ).count(), 0, 'the historian is shown the starter button' );

		// Sent straight to the address the Save the tree button uses: refused, and nothing changes.
		const before = JSON.stringify( helper( 'state', String( cardId ) ) );
		for ( const action of [ 'smd_save_tree' ] ) {
			const status = await page.evaluate( async ( name ) => {
				const answer = await fetch( '/wp-admin/admin-post.php', { method: 'POST', headers: { 'content-type': 'application/x-www-form-urlencoded' }, body: 'action=' + name + '&smd_tree=%5B%5D' } );
				return answer.status;
			}, action );
			assert.equal( status, 403, 'the historian was not refused when sending ' + action );
		}
		assert.equal( JSON.stringify( helper( 'state', String( cardId ) ) ), before );

		// A published collection's public page is for everyone, the historian too.
		const open = await go( page, h.base + '/explore/smd-click-renamed/', h );
		assert.equal( open.status(), 200 );
	} finally {
		await h.stop();
	}
} );

test( 'Pictures: every screen at 1440 and at 1024 wide, the public pages on a phone; nothing runs off the side', { skip: missing || false }, async () => {
	const mark = s.problems.length;
	const screens = [
		[ 'list', 'edit.php?post_type=sm_collection' ],
		[ 'add', 'post-new.php?post_type=sm_collection' ],
		[ 'edit', 'post.php?post=' + cardId + '&action=edit' ],
		[ 'tree', 'admin.php?page=smd-tree' ],
		[ 'preview', 'admin.php?page=smd-preview&smd_collection=' + cardId ],
		[ 'index', 'admin.php?page=smd-index' ],
		[ 'dashboard', 'admin.php?page=scouting-memories' ],
		[ 'diagnostics', 'admin.php?page=scouting-memories-diagnostics' ],
		[ 'settings', 'admin.php?page=scouting-memories-settings' ],
	];
	for ( const width of [ 1440, 1024 ] ) {
		await p.setViewportSize( { width, height: 900 } );
		for ( const [ name, address ] of screens ) {
			await go( p, admin( address ) );
			await p.waitForLoadState( 'networkidle', { timeout: 15000 } ).catch( () => {} );
			assert.deepEqual( await s.phpErrors(), [], 'PHP printed a warning on ' + name );
			await picture( p, 'screen-' + name + '-' + width );
			assert.equal( await overflow( p ), 0, 'the ' + name + ' screen runs off the side at ' + width + ' pixels wide' );
			// Nothing of this plugin's own is wider than the space it sits in.
			const tooWide = await p.evaluate( () => {
				const space = document.querySelector( '#wpbody-content' ).getBoundingClientRect();
				return [ ...document.querySelectorAll( '#smd-tree-app *, .smd-result, #smd-card-preview iframe, .wrap iframe, .acf-field, .wrap table, #excerpt' ) ]
					.filter( ( part ) => null !== part.offsetParent && part.getBoundingClientRect().right > space.right + 1 )
					.map( ( part ) => part.tagName + '.' + part.className ).slice( 0, 5 );
			} );
			assert.deepEqual( tooWide, [], 'on the ' + name + ' screen at ' + width + ' pixels wide these run past the edge' );
		}
	}
	await p.setViewportSize( { width: 1440, height: 900 } );

	// The public pages on a phone (390 pixels wide), as a visitor.
	for ( const [ name, address ] of [
		[ 'explore', '/explore/' ],
		[ 'group-of-cards', '/explore/smd-click-renamed/' ],
		[ 'list-of-lodges', '/explore/order-of-the-arrow/lodge-memories/' ],
		[ 'lodges-of-one-state', '/explore/order-of-the-arrow/lodge-memories/state/pennsylvania/' ],
		[ 'list-of-councils', '/explore/council-district-and-troop-memories/council-memories/councils-by-state/' ],
		[ 'councils-of-one-state', '/explore/council-district-and-troop-memories/council-memories/councils-by-state/state/texas/' ],
		[ 'list-of-camps', '/explore/summer-camp-memories/camps-by-state/' ],
		[ 'general-index', '/explore/index/' ],
	] ) {
		const answer = await go( visitor, s.base + address );
		assert.equal( answer.status(), 200, address );
		await picture( visitor, 'public-' + name + '-390' );
		assert.equal( await overflow( visitor ), 0, address + ' scrolls sideways on a phone' );
	}
	assert.deepEqual( complaints( mark ), [], 'a window met a problem while the pictures were taken' );
} );
