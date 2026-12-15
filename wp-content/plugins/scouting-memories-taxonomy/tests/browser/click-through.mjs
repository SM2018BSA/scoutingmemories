/**
 * Clicks through every screen of Scouting Memories Taxonomy in a real, signed-in browser
 * (Edge), the way a person does, on the local test website, and says what it saw.
 *
 * It signs in two test users with no password (see the header of signed-in.mjs, which
 * Session 0 keeps): smtest_historian and smtest_admin. Everything is done with the buttons
 * of the pages. Only looking at the database, making the test's own draft memories, and
 * removing the test's things at the end go through WP-CLI (tests/browser/helper.php).
 *
 * It works BESIDE whatever the site holds (real subjects, rules, filed memories, results that
 * wait for a historian) and leaves all of that exactly as it was. What it saves while it runs
 * is its own: entries whose names begin "SMT test click", rules for them, draft memories
 * named after them, jobs, results, subjects, links, batches, and one memory sent through the
 * "Add a Post" form. It never approves, rejects, files or undoes anything it did not make:
 * before every such press it looks that only its own results or batches are concerned, and
 * stops if not. A job that files reads its own memories only; jobs over every memory are dry
 * runs. At the end it removes its things and proves the rest is as it found it.
 *
 * Run (about fifteen minutes):
 *   node wp-content/plugins/scouting-memories-taxonomy/tests/browser/click-through.mjs
 * One part only, leaving what it made (for working on the test itself):
 *   node .../click-through.mjs --only=dictionary --keep
 * Parts: dictionary, rules, queue, review, filing, pages, form.
 *
 * Pictures of every screen at 1440 and 1024 pixels wide go to tests/browser/shots/.
 */
import { signedIn, wp } from 'file:///E:/WEB/docs/historical-discovery-system/tests/browser/signed-in.mjs';
import { mkdirSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const HERE = dirname(fileURLToPath(import.meta.url));
const SHOTS = join(HERE, 'shots');
const PLUGIN = 'wp-content/plugins/scouting-memories-taxonomy/';
const only = (process.argv.find((a) => a.startsWith('--only=')) || '').replace('--only=', '').split(',').filter(Boolean);
const keep = process.argv.includes('--keep');
const wants = (part) => only.length === 0 || only.includes(part);
mkdirSync(SHOTS, { recursive: true });

let pass = 0;
let fail = 0;
const failed = [];
function check(what, ok, shown) {
	if (ok) {
		pass++;
		console.log('PASS  ' + what);
	} else {
		fail++;
		failed.push(what);
		console.log('FAIL  ' + what + (shown === undefined ? '' : '  => ' + JSON.stringify(shown).slice(0, 900)));
	}
	return ok;
}
const note = (text) => console.log('NOTE  ' + text);

// The browser driver (Playwright) sometimes trips over its own bookkeeping when it uses a
// connection again that the website has just closed: it reads the certificate of a closed
// connection. The request itself goes on. Without this the whole run would stop there.
let driverTrips = 0;
process.on('uncaughtException', (error) => {
	if (error instanceof TypeError && /valid_from/.test(String(error.message))) {
		driverTrips++;
		return;
	}
	console.error(error);
	process.exit(1);
});
const sleep = (ms) => new Promise((done) => setTimeout(done, ms));

function helper(...args) {
	const lines = wp(['--user=smtest_admin', 'eval-file', PLUGIN + 'tests/browser/helper.php', ...args.map(String)]).trim().split(/\r?\n/).filter((l) => l.trim().startsWith('{'));
	return JSON.parse(lines[lines.length - 1]);
}

const ENTRY = 'SMT test click entry, please ignore';
const KEY = 'smt-test-click-entry-please-ignore';
const DUPLICATE = 'SMT test click duplicate, please ignore';
const DUPLICATE_KEY = 'smt-test-click-duplicate-please-ignore';
const CHILD = 'SMT test click child, please ignore';
const CHILD_KEY = 'smt-test-click-child-please-ignore';
const TWIN = 'SMT test click twin, please ignore';
const TWIN_KEY = 'smt-test-click-twin-please-ignore';
const OWN = /^smt-test-click/;

/** Where the site stood when the test began, and the memory the form part made. */
let base = {};
let sentMemory = 0;

// ---------------------------------------------------------------- what every part uses

/** Opens one of the dashboard pages and waits until it stands still. */
async function open(s, slug, query = '') {
	const answer = await s.page.goto(s.base + '/wp-admin/admin.php?page=' + slug + query, { waitUntil: 'load' });
	await s.page.waitForLoadState('networkidle', { timeout: 15000 }).catch(() => {});
	return answer.status();
}

/** Forgets the problems a step was meant to cause (a refused page, say), and gives them back. */
function expected(s, kind) {
	const found = s.problems.filter((p) => kind.test(p.kind + ' ' + p.detail));
	for (const one of found) {
		s.problems.splice(s.problems.indexOf(one), 1);
	}
	return found;
}

/** The page is clean: no PHP warning in it, no script error, no failed request. */
async function clean(s, what) {
	let php = await s.phpErrors();
	// A request that was dropped on its way (the page moved on to the next one, or the connection
	// was cut) is not a fault of the page. But a script that did not arrive makes the scripts
	// that need it complain. So when a request was dropped and something else is wrong too, the
	// page is loaded once more and judged as it then stands.
	const dropped = (p) => p.kind === 'failed' && /socket hang up|ECONNRESET|has been closed|disposed/.test(p.detail);
	let all = s.problems.splice(0);
	let problems = all.filter((p) => !dropped(p));
	if (problems.length && all.some(dropped)) {
		note(what + ': a request was dropped on its way (' + all.filter(dropped).map((p) => p.detail.slice(0, 90)).join('; ') + '), so the page was loaded once more before judging it.');
		await s.page.reload({ waitUntil: 'load' });
		await s.settle();
		await s.page.waitForLoadState('networkidle', { timeout: 15000 }).catch(() => {});
		php = await s.phpErrors();
		problems = s.problems.splice(0).filter((p) => !dropped(p));
	}
	return check(what + ': no PHP warning, no script error, no failed request', php.length === 0 && problems.length === 0, { php, problems });
}

/** A picture at each width, and a check that nothing runs off the side of the page. */
async function picture(s, name) {
	const page = s.page;
	const out = {};
	for (const width of [1440, 1024]) {
		await page.setViewportSize({ width, height: 900 });
		await sleep(150);
		out[width] = await page.evaluate(() => {
			const body = document.querySelector('#wpbody-content') || document.body;
			const wide = [];
			for (const el of body.querySelectorAll('table, button, .button, .smt-btn, input, select, textarea, article, section, h1, h2, p')) {
				const box = el.getBoundingClientRect();
				if (box.width > 0 && box.right > window.innerWidth + 1) {
					wide.push(el.tagName.toLowerCase() + ' ' + (el.textContent || '').trim().slice(0, 40));
				}
			}
			return { sideways: document.documentElement.scrollWidth - document.documentElement.clientWidth, wide: wide.slice(0, 5) };
		});
		await page.screenshot({ path: join(SHOTS, name + '-' + s.login.replace('smtest_', '') + '-' + width + '.png'), fullPage: true });
	}
	await page.setViewportSize({ width: 1440, height: 900 });
	return check('picture "' + name + '" at 1440 and 1024: nothing runs off the side', out[1440].sideways <= 0 && out[1024].sideways <= 0 && out[1440].wide.length === 0 && out[1024].wide.length === 0, out);
}

/** What a built screen says when its request got no answer at all. */
const NO_ANSWER = 'The website did not answer.';
let lostSends = 0;

/**
 * The test's road to the site (signed-in.mjs) keeps connections open, and the web server now
 * and then closes one it was keeping. The helper asks again for a request that only reads; one
 * that sends something is never repeated, so a button's own request can be lost: the screen
 * then says "The website did not answer. Check your connection and try again." A browser on
 * the real address repeats such a request by itself; a person does not meet this.
 * So before every send the waiting connections are used once by requests that only read: a
 * closed one is found and replaced there, not under the button.
 */
async function wake(page) {
	await page.evaluate(async () => {
		for (let round = 0; round < 2; round++) {
			await Promise.allSettled(Array.from({ length: 16 }, (_, i) => fetch('/wp-includes/images/blank.gif?smt-wake=' + Date.now() + '-' + round + '-' + i, { cache: 'no-store', credentials: 'omit' })));
		}
	}).catch(() => {});
}

/** What the plain page says after a button (the line at the top). */
async function said(page) {
	return (await page.locator('#wpbody-content .smt-note p').first().textContent({ timeout: 10000 }).catch(() => '')) || '';
}

/**
 * Presses a button of a plain page (a form that is sent) and waits for the page to come back.
 * The button's request is the real one. Its answer is "go back to the page", which the
 * signed-in browser follows by itself (see the header of signed-in.mjs).
 */
async function press(page, button) {
	for (let again = 0; ; again++) {
		await wake(page);
		await page.evaluate(() => { window.smtOldPage = true; });
		await button.click();
		// The send can be lost on the way (see wake). The browser then shows its own "this site
		// cannot be reached" page: a person goes back and presses the button again, and so does this.
		let lost = false;
		for (let waited = 0; waited < 60000 && !lost; waited += 200) {
			await sleep(200);
			if (page.url().startsWith('chrome-error:')) {
				lost = true;
			} else if (await page.evaluate(() => !window.smtOldPage && /admin\.php\?page=/.test(location.href) && document.readyState === 'complete').catch(() => false)) {
				break;
			}
		}
		if (!lost || again >= 2) {
			break;
		}
		lostSends++;
		note('A sent form got no answer (the connection was dropped on the way), so the test went back and pressed the button again, as a person would.');
		await page.goBack({ waitUntil: 'load' }).catch(() => {});
	}
	// The message is read as the page stands a good second after loading: on this website another
	// plugin takes every WordPress notice off the page a moment after it loads, so a message
	// must still be there then.
	await sleep(1300);
	return said(page);
}

/** The row of the dictionary's list for one key. */
const entryRow = (page, key) => page.locator('table.smt-entries tbody tr').filter({ has: page.locator('td:nth-child(2) > code:nth-of-type(1)', { hasText: new RegExp('^' + key + '$') }) }).first();

/** What a built screen says after a button (the coloured line at the top). */
async function told(page) {
	const line = page.locator('#smt-app div[role="status"]').first();
	await line.waitFor({ timeout: 60000 }).catch(() => {});
	// The screen then fetches its list again: wait until that is done. The line is read a second
	// later, as the page then stands: a message must stay until the person closes it.
	await page.waitForLoadState('networkidle', { timeout: 30000 }).catch(() => {});
	await sleep(1000);
	return ((await line.textContent({ timeout: 2000 }).catch(() => '')) || '').trim();
}

/** Presses a button of a built screen and gives back the line it then shows. */
async function tap(page, button) {
	for (let again = 0; ; again++) {
		await page.locator('#smt-app div[role="status"] button').click({ timeout: 500 }).catch(() => {});
		await wake(page);
		await button.click();
		const line = await told(page);
		if (!line.startsWith(NO_ANSWER) || again >= 2) {
			return line;
		}
		// The screen said so in plain words and left everything as it was (ticks included):
		// a person presses the button again.
		lostSends++;
		note(`The screen said "${line}" (the connection was dropped on the way), so the test pressed the button again, as a person would.`);
	}
}

/** Answers the "are you sure?" box of a built screen. */
async function confirm(page, button, yes) {
	for (let again = 0; ; again++) {
		await page.locator('#smt-app div[role="status"] button').click({ timeout: 500 }).catch(() => {});
		await button.click();
		const box = page.locator('[role="alertdialog"]');
		await box.waitFor({ timeout: 5000 });
		const text = (await box.textContent()) || '';
		await wake(page);
		await box.getByRole('button', { name: yes, exact: true }).click();
		const line = await told(page);
		if (!line.startsWith(NO_ANSWER) || again >= 2) {
			return { text, line };
		}
		lostSends++;
		note(`The screen said "${line}" (the connection was dropped on the way), so the test pressed the button again, as a person would.`);
	}
}

/** Asks one of the plugin's REST routes from inside the page, as the signed-in person. */
async function rest(page, method, path, body) {
	await wake(page);
	return page.evaluate(async ([m, p, b]) => {
		const cfg = window.smtApp || {};
		const base = cfg.rest || (window.wpApiSettings ? window.wpApiSettings.root + 'sm-taxonomy/v1' : '/wp-json/sm-taxonomy/v1');
		const nonce = cfg.nonce || (window.wpApiSettings ? window.wpApiSettings.nonce : '');
		const answer = await fetch(base.replace(/\/$/, '') + p, { method: m, credentials: 'same-origin', headers: { 'X-WP-Nonce': nonce, 'Content-Type': 'application/json' }, body: b ? JSON.stringify(b) : undefined });
		return { status: answer.status, body: await answer.json().catch(() => null) };
	}, [method, path, body || null]);
}

// ---------------------------------------------------------------- the parts

/** 1. Historical Dictionaries, as a historian. */
async function dictionary(h) {
	const page = h.page;
	console.log('\n== Historical Dictionaries (smtest_historian)');
	check('the page opens', 200 === (await open(h, 'smt-dictionaries')));
	const counts = (await page.locator('.smt-page').textContent()) || '';
	check(`it counts what the dictionary holds: ${base.approved} approved, ${base.candidates} candidates`, new RegExp('\\b' + base.approved + '\\s*approved\\s*·\\s*' + base.candidates + '\\s*candidates').test(counts.replace(/\u00a0/g, ' ')), counts.slice(0, 300));
	await clean(h, 'Historical Dictionaries');
	await picture(h, 'dictionary');

	check('a historian is not offered the example button (it adds rules too) and is told who can add it', (await page.getByRole('button', { name: 'Add the National Jamborees example' }).count()) === 0 && /added by a person who may also change classification rules/.test(counts), counts.slice(-300));
	let line = '';

	// Add an entry by hand.
	const add = async (name, more = {}) => {
		// The form that adds an entry: every row of the list has small forms of its own.
		const form = page.locator('form').filter({ has: page.getByRole('button', { name: 'Add as a candidate' }) });
		await form.getByLabel('Name', { exact: true }).fill(name);
		await form.locator('select[name="domain"]').selectOption({ label: 'Memorabilia' });
		await form.locator('input[name="parent_entry_key"]').fill(more.under || '');
		await form.locator('input[name="date_start"]').fill(more.start || '');
		await form.locator('textarea[name="aliases"]').fill(more.names || '');
		await form.locator('textarea[name="source_refs"]').fill(more.sources || '');
		return press(page, form.getByRole('button', { name: 'Add as a candidate' }));
	};
	line = await add(ENTRY, { start: '1950', names: 'SMT test click other name', sources: 'A test source, page 1' });
	check('add an entry by hand', line.trim() === 'The entry was added as a candidate. It is not in use until a historian approves it.', line);
	check('the new entry is in the list, a candidate, not verified, with its key made from the name', /Candidate\s*Not verified/.test((await entryRow(page, KEY).textContent().catch(() => '')) || ''), await entryRow(page, KEY).textContent().catch(() => 'no row'));

	// The duplicate-name refusal: the same name, a name of another entry, another name of another entry.
	line = await add(ENTRY);
	check('the same name again is refused, naming the entry and its key', line.trim() === `Nothing was added: the dictionary already has an entry named "${ENTRY}" (key ${KEY}). Use that entry.`, line);
	check('the refusal is shown as an error', (await page.locator('#wpbody-content .smt-note-error[role="alert"]').count()) === 1);
	line = await add('SMT test click third, please ignore', { names: 'national jamboree' });
	check('another name that an entry already has is refused, naming that entry', line.trim() === 'Nothing was added: "National Jamboree" is already another name of the entry "National Jamborees" (key national-jamborees). Use that entry.', line);
	check('nothing was added by the refused tries', helper('state').click === 1, helper('state'));
	line = await add(DUPLICATE, { names: 'SMT test click second name' });
	check('a second entry is added', /^The entry was added as a candidate/.test(line.trim()), line);

	// Find it.
	await page.locator('.smt-filter input[name="s"]').fill('smt-test-click');
	await Promise.all([page.waitForNavigation({ waitUntil: 'load' }), page.locator('.smt-filter').getByRole('button', { name: 'Show' }).click()]);
	await page.waitForLoadState('networkidle', { timeout: 15000 }).catch(() => {});
	check('"Name or key" and Show narrow the list to the two entries', (await page.locator('table.smt-entries tbody tr').count()) === 2, await page.locator('table.smt-entries tbody tr').count());

	// Mark as verified, add a word.
	line = await press(page, entryRow(page, KEY).getByRole('button', { name: 'Mark as verified' }));
	check('Mark as verified', line.trim() === 'The entry is marked as verified.' && /Candidate\s*Verified/.test((await entryRow(page, KEY).textContent()) || ''), line);
	await entryRow(page, KEY).locator('summary', { hasText: 'Add a name or word' }).click();
	await entryRow(page, KEY).getByLabel('What it is', { exact: true }).selectOption({ label: 'A supporting word (raises the score)' });
	await entryRow(page, KEY).getByLabel('The name or word', { exact: true }).fill('clicktestword');
	line = await press(page, entryRow(page, KEY).getByRole('button', { name: 'Add', exact: true }));
	await clean(h, 'Historical Dictionaries, after add, refuse, find, verify');
	check('Add a name or word', line.trim() === 'The word was added.' && /Supporting words:\s*clicktestword/.test((await entryRow(page, KEY).textContent()) || ''), line);

	// Merge the duplicate (a candidate) into the entry.
	await entryRow(page, DUPLICATE_KEY).locator('summary', { hasText: 'Merge into another entry' }).click();
	await entryRow(page, DUPLICATE_KEY).getByLabel('Key of the entry that stays', { exact: true }).fill(KEY);
	line = await press(page, entryRow(page, DUPLICATE_KEY).getByRole('button', { name: 'Merge', exact: true }));
	check('Merge a candidate duplicate: it says the duplicate was removed with its rules', line.trim() === 'The duplicate was merged. Its names are now other names of the entry that stays. The duplicate was a candidate, so it was removed from the dictionary, and its rules were removed with it (0 rule versions).', line);
	const merged = (await entryRow(page, KEY).textContent()) || '';
	check('the duplicate is gone and its names are other names of the entry that stays', (await entryRow(page, DUPLICATE_KEY).count()) === 0 && merged.includes(DUPLICATE) && merged.includes('SMT test click second name'), merged);

	// Approve, deprecate, return to candidate.
	line = await press(page, entryRow(page, KEY).getByRole('button', { name: 'Approve', exact: true }));
	check('Approve', line.trim() === 'The entry is approved. It is now a subject that memories can be filed under.' && /Approved/.test((await entryRow(page, KEY).textContent()) || ''), line);
	line = await press(page, entryRow(page, KEY).getByRole('button', { name: 'Deprecate' }));
	check('Deprecate', /^The entry is deprecated\./.test(line.trim()) && /Deprecated/.test((await entryRow(page, KEY).textContent()) || ''), line);
	check('a deprecated entry offers the way back: Return to candidate', (await entryRow(page, KEY).getByRole('button', { name: 'Return to candidate' }).count()) === 1);
	line = await press(page, entryRow(page, KEY).getByRole('button', { name: 'Return to candidate' }));
	check('Return to candidate', line.trim() === 'The entry is a candidate again. Its subject term was removed.' && /Candidate/.test((await entryRow(page, KEY).textContent()) || ''), line);
	check('its subject is gone again', helper('state').subjects === base.subjects, helper('state'));

	// Approve the ticked: a wider entry and the entry under it, with one press.
	line = await add(CHILD, { under: KEY });
	check('an entry under the first is added', /^The entry was added as a candidate/.test(line.trim()), line);
	const untickedPress = await press(page, page.getByRole('button', { name: 'Approve the ticked' }));
	check('"Approve the ticked" with nothing ticked says so and approves nothing', untickedPress.trim() === 'Tick at least one entry first.', untickedPress);
	await page.locator('input[data-smt-tick-all="entry"]').check();
	check('"Tick every candidate in this list" ticks both', (await page.locator('input[data-smt-tick="entry"]:checked').count()) === 2);
	await picture(h, 'dictionary-ticked');
	line = await press(page, page.getByRole('button', { name: 'Approve the ticked' }));
	check('"Approve the ticked" approves both, the wider entry first', line.trim() === '2 entries were approved. They are now subjects.', line);
	check('both are subjects now', helper('state').subjects === base.subjects + 2, helper('state'));
	await clean(h, 'Historical Dictionaries, after the buttons');
	check('200 for Taxonomy Manager', 200 === (await open(h, 'smt-taxonomy')));
	const tree = (await page.locator('.smt-tree').first().innerHTML().catch(() => '')) || '';
	check('Taxonomy Manager shows the entry under the wider one, each with its number of memories', new RegExp(KEY + '</code> — 0 memories<ul class="smt-tree"><li><strong>' + CHILD).test(tree), tree.slice(0, 500));
	await clean(h, 'Taxonomy Manager');
	await picture(h, 'taxonomy-manager');

	// The child goes back; the entry stays approved for the rules part.
	await open(h, 'smt-dictionaries', '&s=smt-test-click');
	line = await press(page, entryRow(page, KEY).getByRole('button', { name: 'Return to candidate' }));
	check('Return to candidate is refused while another subject sits under it, in plain words', line.trim() === 'Memories are filed under this subject, or another subject sits under it. Undo those filings on the Rollback page (and return the subjects under it) first.', line);
	line = await press(page, entryRow(page, CHILD_KEY).getByRole('button', { name: 'Return to candidate' }));
	check('the entry under it returns to candidate', /^The entry is a candidate again/.test(line.trim()), line);
	// An entry that stands apart from the two (the review part needs it). It stays a candidate
	// for now: the two candidates of this test are approved with one press in the queue part.
	line = await add(TWIN);
	check('an entry that stands apart is added', /^The entry was added as a candidate/.test(line.trim()), line);
	await picture(h, 'dictionary-found');

	// What a historian must not be able to do.
	const menu = await page.$$eval('#adminmenu a', (links) => links.map((a) => a.textContent.trim()));
	check('a historian\'s menu has no Classification Rules, Processing Queue, Rollback or Settings of Scouting Memories', !menu.includes('Classification Rules') && !menu.includes('Processing Queue') && !menu.includes('Rollback') && menu.includes('Historical Dictionaries') && menu.includes('Historian Review'), menu.filter((m) => /Rules|Queue|Rollback|Diction|Review/.test(m)));
	const refusedPages = [];
	for (const slug of ['smt-rules', 'smt-queue', 'smt-rollback', 'scouting-memories-settings']) {
		refusedPages.push(await open(h, slug));
	}
	expected(h, /403/);
	check('a historian who types the address of those pages is refused (403)', refusedPages.every((status) => status === 403), refusedPages);
	await open(h, 'smt-review');
	const tries = [
		await rest(page, 'GET', '/rules'),
		await rest(page, 'POST', '/rules/validate-batch', { rule_keys: ['national-jamborees/names'] }),
		await rest(page, 'POST', '/jobs', { mode: 'full', dry_run: true }),
		await rest(page, 'POST', '/results/file', {}),
		await rest(page, 'GET', '/batches'),
	];
	expected(h, /403/);
	check('a historian\'s browser is refused the rules, the queue, filing and rollback (403 each)', tries.every((t) => t.status === 403), tries.map((t) => t.status));
}

/** 2. Classification Rules, as an administrator. */
async function rules(a) {
	const page = a.page;
	const app = page.locator('#smt-app');
	console.log('\n== The example button (smtest_admin)');
	await open(a, 'smt-dictionaries');
	const example = await press(page, page.getByRole('button', { name: 'Add the National Jamborees example' }));
	check('"Add the National Jamborees example" when it is already there: says nothing was added', /^Added 0 candidate entries and 0 draft rules\. \d+ were already there\.$/.test(example.trim()), example);
	check('and it changed nothing: the example\'s entries and rules are as they were', helper('state').picture === base.picture, [helper('state').picture, base.picture]);
	await clean(a, 'Historical Dictionaries as an administrator');

	console.log('\n== Classification Rules (smtest_admin)');
	check('the page opens', 200 === (await open(a, 'smt-rules')));
	await app.locator('table tbody tr').first().waitFor({ timeout: 20000 });
	const all = await app.locator('table tbody tr').count();
	check('it lists the example\'s rules', all >= 94, all);
	await clean(a, 'Classification Rules');
	await picture(a, 'rules');

	// Search.
	await page.locator('#smt-rule-filter').fill('national-jamboree-1937');
	const found = await app.locator('table tbody tr').count();
	check('"Show rules whose key has" narrows the list', found > 0 && found < all, found);

	// Open and close without saving.
	await app.locator('table tbody tr').first().getByRole('button', { name: 'Open' }).click();
	check('Open shows the rule with its conditions and its score', /national-jamboree-1937\/.* \(version \d+, (draft|validated)\)/.test((await app.locator('h2').first().textContent()) || '') && (await app.locator('fieldset').count()) === 4, await app.locator('h2').first().textContent());
	await picture(a, 'rule-open');
	await app.getByRole('button', { name: 'Close without saving' }).click();
	check('Close without saving goes back to the list', (await app.locator('table tbody tr').count()) === found);

	// The entry under the first is a candidate. Its usual rules are made with the button in its row.
	await open(a, 'smt-dictionaries', '&s=' + CHILD_KEY);
	let line = await press(page, entryRow(page, CHILD_KEY).getByRole('button', { name: 'Make the usual rules' }));
	check('"Make the usual rules" in a candidate\'s row makes its two draft rules', line.trim().startsWith(`Two draft rules were made for "${CHILD}": one for a memory that names it, and one for a near spelling.`), line);
	await clean(a, 'Historical Dictionaries, after Make the usual rules');
	await open(a, 'smt-rules');
	await app.locator('table tbody tr').first().waitFor({ timeout: 20000 });
	await page.locator('#smt-rule-filter').fill(CHILD_KEY);
	check('the two drafts are in the list', (await app.locator('table tbody tr').count()) === 2, await app.locator('table tbody tr').count());

	// Validating a rule whose subject is a candidate is refused in plain words (one, then the ticked).
	line = await tap(page, app.locator('table tbody tr').first().getByRole('button', { name: 'Validate' }));
	check('Validate is refused while the subject is a candidate', line.includes("Approve the rule's subject in Historical Dictionaries first."), line);
	expected(a, /409/);
	await app.getByRole('button', { name: 'Tick the 2 drafts shown' }).click();
	line = await tap(page, app.getByRole('button', { name: 'Validate the 2 ticked' }));
	check('"Validate the ticked" on rules whose subject is a candidate validates none and says why', new RegExp('^0 rules were validated\\. .*Not validated: 2\\. ' + CHILD_KEY + '/\\S+: Approve the rule\'s subject in Historical Dictionaries first\\.').test(line), line);

	// Write a new rule for the click entry (approved in the dictionary part).
	await page.locator('#smt-rule-filter').fill('');
	const write = async (name, entry = KEY, words = 'Jamboree') => {
		await app.getByRole('button', { name: 'Write a new rule' }).click();
		await page.locator('#smt-rule-entry').selectOption(entry);
		await page.locator('#smt-rule-name').fill(name);
		await page.locator('#smt-type-any-0').selectOption('phrase');
		await page.locator('#smt-value-any-0').fill(words);
		await page.locator('#smt-value-any-0').dispatchEvent('change');
		return tap(page, app.getByRole('button', { name: 'Save as a draft' }));
	};
	line = await write('names');
	check('Write a new rule and Save as a draft', line === 'Saved as a draft: a new version. A draft is used by dry runs only, until it is validated.Close this message' || line.startsWith('Saved as a draft: a new version.'), line);
	await page.locator('#smt-rule-filter').fill('smt-test-click-entry');
	const mine = () => app.locator('table tbody tr').filter({ hasText: KEY + '/names' }).first();
	check('the new rule is in the list: version 1, draft', /1\s*draft/.test(((await mine().textContent()) || '').replace(KEY + '/names', '')), await mine().textContent());

	// Open, edit, try, save: version 2.
	await mine().getByRole('button', { name: 'Open' }).click();
	await app.locator('fieldset').nth(2).getByRole('button', { name: 'Add a condition' }).click();
	await page.locator('#smt-value-none-0').fill('World Jamboree');
	await page.locator('#smt-value-none-0').dispatchEvent('change');
	await page.locator('#smt-memory-search').fill('Jamboree');
	await app.getByRole('button', { name: 'Find', exact: true }).click();
	await app.locator('ul li label').first().waitFor({ timeout: 20000 });
	const listed = await app.locator('ul li label input[type="checkbox"]').count();
	await app.getByRole('button', { name: 'Tick all' }).click();
	await wake(page);
	await app.getByRole('button', { name: new RegExp('^Try on the ' + listed + ' ticked$') }).click();
	await app.locator('p[role="status"]').waitFor({ timeout: 60000 });
	const tried = (await app.locator('p[role="status"]').textContent()) || '';
	const cards = await app.locator('article').count();
	check('Try the rule: it reads the ticked memories and shows what matched, with the matched words marked', new RegExp('^Read ' + listed + ' memories\\. The rule matched ' + cards + '\\.$').test(tried.trim()) && cards > 0 && (await app.locator('article mark').first().textContent()) !== '', { tried, cards, listed });
	await picture(a, 'rule-tried');
	check('trying a rule keeps nothing', helper('state').results === base.results, helper('state'));
	line = await tap(page, app.getByRole('button', { name: 'Save as a draft' }));
	check('edit and save: a new version', line.startsWith('Saved as a draft: a new version.') && /2\s*draft/.test(((await mine().textContent()) || '').replace(KEY + '/names', '')), [line, await mine().textContent().catch(() => '')]);

	// Validate, the file-by-itself switch, Retire.
	line = await tap(page, mine().getByRole('button', { name: 'Validate' }));
	check('Validate', line.startsWith(KEY + '/names is validated. Real jobs use it from now on.') && /validated/.test((await mine().textContent()) || ''), line);
	let asked = await confirm(page, mine().getByRole('button', { name: 'Let it file by itself' }), 'Switch it on');
	check('"Let it file by itself" asks first, in plain words, and switches it on', asked.text.includes('is filed without waiting for a historian') && asked.line.startsWith(KEY + '/names now files its clear matches by itself.') && /files by itself/.test((await mine().textContent()) || ''), asked);
	line = await tap(page, mine().getByRole('button', { name: 'Stop filing by itself' }));
	check('"Stop filing by itself" switches it off', line.startsWith(KEY + '/names no longer files by itself.') && !/files by itself/.test((await mine().textContent()) || ''), line);
	asked = await confirm(page, mine().getByRole('button', { name: 'Retire' }), 'Retire it');
	check('Retire asks first and retires the rule', asked.text.includes('The rule is no longer used.') && asked.line.startsWith(KEY + '/names is retired.') && /retired/.test((await mine().textContent()) || ''), asked);
	check('a retired rule offers Open only', (await mine().getByRole('button').count()) === 1, await mine().textContent());

	// Validate the ticked: two drafts with one press.
	await write('second');
	await write('third');
	await page.locator('#smt-rule-filter').fill('smt-test-click-entry');
	await app.getByRole('button', { name: 'Tick the 2 drafts shown' }).click();
	await picture(a, 'rules-ticked');
	line = await tap(page, app.getByRole('button', { name: 'Validate the 2 ticked' }));
	check('"Validate the ticked" validates both with one press', line.startsWith('2 rules were validated. Real jobs use them from now on.'), line);
	check('both show as validated', (await app.locator('table tbody tr').filter({ hasText: 'validated' }).count()) === 2);
	// The two rules of this test are retired again, so that only the example's rules find memories.
	for (const name of ['second', 'third']) {
		const one = app.locator('table tbody tr').filter({ hasText: KEY + '/' + name }).first();
		asked = await confirm(page, one.getByRole('button', { name: 'Retire' }), 'Retire it');
		check('Retire ' + name, asked.line.startsWith(KEY + '/' + name + ' is retired.'), asked.line);
	}
	// A rule for the entry that stands apart. Its words also fit one memory of the entry under
	// the first, so that memory will wait under "Unclear".
	line = await write('unclear', TWIN_KEY, 'ignore unclear');
	check('a rule for the entry that stands apart, a candidate, is written as a draft', line.startsWith('Saved as a draft: a new version.'), line);
	await clean(a, 'Classification Rules, after the buttons');
}

/** The row of the jobs table for one job. */
const jobRow = (page, id) => page.locator('#smt-app table tbody tr').filter({ has: page.locator('td:first-child', { hasText: new RegExp('^\\s*' + id + '(?!\\d)') }) }).first();
const cell = async (row, n) => (((await row.locator('td').nth(n).textContent().catch(() => '')) || '').replace(/\s+/g, ' ').trim());

/** Watches one job on the screen until its State says what is waited for. Gives back how long it took. */
async function watch(page, id, wanted, seconds) {
	const began = Date.now();
	let state = '';
	while (Date.now() - began < seconds * 1000) {
		state = await cell(jobRow(page, id), 2);
		if (wanted.test(state)) {
			break;
		}
		await sleep(1000);
	}
	return { state, progress: await cell(jobRow(page, id), 3), found: await cell(jobRow(page, id), 4), seconds: Math.round((Date.now() - began) / 1000) };
}

/** Starts a job with the screen's own fields and button. Gives back its number and the line shown. */
async function startJob(page, { mode, numbers, collection, real }) {
	const app = page.locator('#smt-app');
	await page.locator('#smt-mode').selectOption({ label: mode });
	if (collection !== undefined) {
		await page.locator('#smt-collection').fill(String(collection));
	}
	if (numbers !== undefined) {
		await page.locator('#smt-posts').fill(numbers);
	}
	const box = app.getByLabel('Dry run: only report, change nothing');
	if (real) {
		await box.uncheck();
		const asked = await confirm(page, app.getByRole('button', { name: 'Start the real job' }), 'Start it');
		await box.check();
		return { line: asked.line, text: asked.text, id: Number((asked.line.match(/^Job (\d+) was queued/) || [])[1] || 0) };
	}
	await box.check();
	const line = await tap(page, app.getByRole('button', { name: 'Start the dry run' }));
	return { line, id: Number((line.match(/^Job (\d+) was queued/) || [])[1] || 0) };
}

/** 3. Processing Queue, as an administrator: dry runs watched to the end, then a real job. */
async function queue(a, h) {
	const page = a.page;
	const app = page.locator('#smt-app');

	console.log('\n== Processing Queue (smtest_admin): dry runs');
	check('the page opens', 200 === (await open(a, 'smt-queue')));
	await page.locator('#smt-mode').waitFor({ timeout: 20000 });
	const was = helper('state');
	const forget = (id) => check(`the dry run ${id} of this test is taken off again, so that no older report is dropped for it`, helper('forget', id).forgotten === id);
	check('it lists the jobs that ran before', (await app.locator('table tbody tr').count()) > 0, ((await app.textContent()) || '').slice(0, 200));
	await clean(a, 'Processing Queue');
	await picture(a, 'queue');

	// A whole dry run, watched on the screen itself. Nobody runs the queue by hand.
	let job = await startJob(page, { mode: 'Every memory, with its PDF text' });
	check('Start the dry run: the page says the job was queued and starts now', job.id > 0 && /^Job \d+ was queued\. It starts now, and this page shows how far it is\./.test(job.line), job.line);
	const whole = job.id;

	// Pause and Resume, while it works.
	let line = await tap(page, jobRow(page, whole).getByRole('button', { name: 'Pause' }));
	check('Pause', line.startsWith(`Job ${whole} is paused.`) && (await cell(jobRow(page, whole), 2)).startsWith('Paused'), [line, await cell(jobRow(page, whole), 2)]);
	// A step that was under way when Pause was pressed finishes, and may take a few seconds:
	// the number is taken once it has been the same on two looks, three seconds apart.
	await sleep(2500);
	let paused = await cell(jobRow(page, whole), 3);
	for (let i = 0; i < 8; i++) {
		await sleep(3000);
		await app.getByRole('button', { name: 'Refresh' }).click();
		await sleep(1000);
		const now = await cell(jobRow(page, whole), 3);
		if (now === paused) {
			break;
		}
		paused = now;
	}
	await sleep(7000);
	await app.getByRole('button', { name: 'Refresh' }).click();
	await sleep(1500);
	check('a paused job stands still', (await cell(jobRow(page, whole), 3)) === paused, [paused, await cell(jobRow(page, whole), 3)]);
	await picture(a, 'queue-paused');
	line = await tap(page, jobRow(page, whole).getByRole('button', { name: 'Resume' }));
	check('Resume', line.startsWith(`Job ${whole} goes on.`), line);

	let seen = await watch(page, whole, /^Finished/, 1500);
	const total = Number((seen.progress.match(/of (\d+) read/) || [])[1] || 0);
	check('the dry run of every memory moves to its end on the screen, with nobody running the queue by hand', /^Finished/.test(seen.state) && total > 1000 && seen.progress.startsWith(`${total} of ${total} read`), seen);
	note(`The dry run of ${total} memories took ${seen.seconds} seconds with the page open.`);
	await picture(a, 'queue-finished');

	// What it found: the report, with the evidence, page by page.
	await jobRow(page, whole).getByRole('button', { name: 'Show what it found' }).click();
	await app.locator('section article').first().waitFor({ timeout: 30000 });
	const heading = (await app.locator('section h2').last().textContent()) || '';
	const reported = Number((heading.match(/\((\d+) results\)/) || [])[1] || 0);
	check('"Show what it found" lists the dry run\'s results with the matched words marked', heading.startsWith(`What job ${whole} found`) && reported > 20 && (await app.locator('section article').count()) === 20 && ((await app.locator('section article mark').first().textContent()) || '') !== '', heading);
	check('a dry run\'s results offer nothing to decide: no button on any of them', (await app.locator('section article button').count()) === 0, (await app.locator('section article').first().textContent() || '').slice(0, 300));
	await app.getByRole('button', { name: 'Next' }).click();
	await page.waitForLoadState('networkidle').catch(() => {});
	check('the report has pages: Next shows page 2', ((await app.locator('nav[aria-label="Report pages"]').textContent()) || '').includes('Page 2 of ' + Math.ceil(reported / 20)), await app.locator('nav[aria-label="Report pages"]').textContent());
	await picture(a, 'queue-report');
	check('a dry run changed nothing: no subject more, no link more', helper('state').subjects === was.subjects && helper('state').links === was.links, helper('state'));
	forget(whole);

	// Cancel a second job while it works.
	job = await startJob(page, { mode: 'Every memory, without PDF text (title, Subject field, text, terms)' });
	const asked = await confirm(page, jobRow(page, job.id).getByRole('button', { name: 'Cancel' }), 'Cancel the job');
	check('Cancel asks first and stops the job for good', asked.text.includes('The job stops for good.') && asked.line.startsWith(`Job ${job.id} was cancelled.`) && (await cell(jobRow(page, job.id), 2)).startsWith('Cancelled') && (await jobRow(page, job.id).getByRole('button', { name: /Pause|Resume|Cancel|Retry/ }).count()) === 0, [asked, await cell(jobRow(page, job.id), 2)]);
	forget(job.id);

	// A job goes on when the Queue page is left: it is watched on Processing History instead.
	job = await startJob(page, { mode: 'Every memory, without PDF text (title, Subject field, text, terms)' });
	const away = job.id;
	await open(a, 'smt-history');
	const began = Date.now();
	let far = '';
	while (Date.now() - began < 360000) {
		const row = page.locator('table.smt-table tbody tr').filter({ has: page.locator('td:first-child', { hasText: new RegExp('^' + away + '$') }) }).first();
		far = ((await row.textContent().catch(() => '')) || '').replace(/\s+/g, ' ');
		if (/Finished/.test(await row.locator('td').nth(3).textContent().catch(() => ''))) {
			break;
		}
		await sleep(15000);
		await page.reload({ waitUntil: 'load' });
	}
	check('a dry run goes on to its end after the Queue page is left (watched on Processing History)', /Finished/.test(far), far);
	note(`With the Queue page closed, the dry run ended ${Math.round((Date.now() - began) / 1000)} seconds after it was started.`);
	forget(away);
	await open(a, 'smt-queue');
	await page.locator('#smt-mode').waitFor({ timeout: 20000 });

	job = await startJob(page, { mode: 'Chosen memories', numbers: '3497, 3599 6490;6518' });
	seen = await watch(page, job.id, /^Finished/, 120);
	check('Chosen memories: numbers separated by spaces, commas or semicolons are read', /^Finished/.test(seen.state) && seen.progress.startsWith('4 of 4 read'), seen);
	forget(job.id);
	line = (await startJob(page, { mode: 'Chosen memories', numbers: '' })).line;
	check('Chosen memories with no number is refused in plain words', line.startsWith('Choose at least one memory.'), line);
	expected(a, /400/);

	// A memory that cannot be read, and Retry.
	job = await startJob(page, { mode: 'Chosen memories', numbers: '3497 99999999' });
	seen = await watch(page, job.id, /^(Finished|Stopped)/, 120);
	note('A job handed a number that is no memory: ' + JSON.stringify(seen));
	if (/could not be read/.test(seen.progress)) {
		await jobRow(page, job.id).locator('summary', { hasText: 'Which ones' }).click();
		check('a memory that could not be read is listed with the reason', /Memory 99999999: \S+/.test(await cell(jobRow(page, job.id), 3)), await cell(jobRow(page, job.id), 3));
		line = await tap(page, jobRow(page, job.id).getByRole('button', { name: 'Retry' }));
		check('Retry', line.startsWith(`Job ${job.id} tries again.`), line);
		seen = await watch(page, job.id, /^(Finished|Stopped)/, 120);
		check('after Retry the job ends again and still says which memory it could not read', /could not be read/.test(seen.progress), seen);
		await picture(a, 'queue-could-not-read');
	} else {
		check('a number that is no memory is left out, and the job ends', /^Finished/.test(seen.state), seen);
	}
	forget(job.id);

	// The Collection number field.
	await page.locator('#smt-mode').selectOption({ label: 'The memories of one discovery collection' });
	check('"The memories of one discovery collection" shows the field Collection number', (await page.locator('#smt-collection').isVisible()) && (await page.locator('#smt-posts').isVisible()));
	await picture(a, 'queue-collection');
	line = (await startJob(page, { mode: 'The memories of one discovery collection', collection: 99999999, numbers: '' })).line;
	check('a collection number that holds nothing is refused in plain words', line.startsWith('Collection 99999999 holds no memories.') || line.startsWith('Nothing answers which memories that collection holds'), line);
	expected(a, /400/);
	const known = helper('collection');
	if (known.collection) {
		job = await startJob(page, { mode: 'The memories of one discovery collection', collection: known.collection, numbers: '' });
		seen = await watch(page, job.id, /^Finished/, 300);
		check(`a dry run of collection ${known.collection} reads that collection's memories to the end`, job.id > 0 && /^Finished/.test(seen.state) && /^(\d+) of \1 read/.test(seen.progress), [job.line, seen]);
		forget(job.id);
	} else {
		note('No discovery collection with memories is on the test site right now (answered by Discovery: ' + known.answered + '), so only the refusal was clicked.');
	}
	await clean(a, 'Processing Queue, after the dry runs');

	console.log('\n== Approve the ticked (smtest_historian), Validate the ticked (smtest_admin)');
	await open(h, 'smt-dictionaries', '&status=candidate&s=smt-test-click');
	const candidates = await h.page.locator('input[data-smt-tick="entry"]').count();
	if (candidates !== 2 || (await entryRow(h.page, CHILD_KEY).count()) !== 1 || (await entryRow(h.page, TWIN_KEY).count()) !== 1) {
		throw new Error('The list of candidates should hold this test\'s two candidates and nothing else; it holds ' + candidates + '. Nothing was ticked.');
	}
	await h.page.locator('input[data-smt-tick-all="entry"]').check();
	line = await press(h.page, h.page.getByRole('button', { name: 'Approve the ticked' }));
	check('"Approve the ticked" approves the two candidates of this test with one press', line.trim() === '2 entries were approved. They are now subjects.', line);
	await clean(h, 'Historical Dictionaries, after approving the ticked');
	await open(a, 'smt-rules');
	await app.locator('table tbody tr').first().waitFor({ timeout: 20000 });
	await page.locator('#smt-rule-filter').fill('smt-test-click');
	await app.getByRole('button', { name: 'Tick the 3 drafts shown' }).click();
	line = await tap(page, app.getByRole('button', { name: 'Validate the 3 ticked' }));
	check('"Validate the ticked" validates the three drafts of this test with one press', line.startsWith('3 rules were validated. Real jobs use them from now on.'), line);
	await picture(a, 'rules-validated');

	console.log('\n== Processing Queue (smtest_admin): a real job over this test\'s own memories');
	const made = helper('memories', OWN_MEMORIES);
	check(`${OWN_MEMORIES} draft memories named after the entry, and one whose words fit two subjects, were made for this test`, made.clear.length === OWN_MEMORIES && made.clear.every((id) => id > 0) && made.unclear > 0, made);
	await open(a, 'smt-queue');
	await page.locator('#smt-mode').waitFor({ timeout: 20000 });
	job = await startJob(page, { mode: 'Chosen memories', numbers: [...made.clear, made.unclear].join(' '), real: true });
	check('Start the real job asks first, in plain words', job.id > 0 && job.text.includes('Its results go to Historian Review.'), job);
	seen = await watch(page, job.id, /^(Waiting for a historian|Finished|Stopped)/, 900);
	const waiting = Number((seen.state.match(/(\d+) results wait in Historian Review/) || [])[1] || 0);
	check('the real job moves to its end on the screen and says how many results wait in Historian Review', seen.state.startsWith('Waiting for a historian') && waiting === OWN_MEMORIES + 2, seen);
	note(`The real job took ${seen.seconds} seconds and left ${waiting} results for a historian.`);
	check('a real job that waits for a historian filed nothing by itself', helper('own').links === 0 && helper('state').links === base.links, [helper('own').links, helper('state').links]);
	await picture(a, 'queue-real-job');
	await clean(a, 'Processing Queue, after the real job');
	return job.id;
}

/** How many draft memories the test makes for its own subject. */
const OWN_MEMORIES = 170;

/** The cards of Historian Review. */
const cards = (page) => page.locator('#smt-app article');

/**
 * Before anything is approved, rejected, corrected or ticked: every result shown must be one
 * of this test's own. The test's results score highest, so they fill the first pages; if a
 * result of somebody else is shown, the part stops and presses nothing.
 */
async function ownOnly(page) {
	const read = () => page.$$eval('#smt-app article', (list) => list.map((card) => (card.querySelector('p code') || {}).textContent || ''));
	// The list that was open before stays on the screen until the website answers: give the new one time to come.
	let keys = await read();
	for (let i = 0; i < 40 && !(keys.length && keys.every((key) => OWN.test(key.trim()))); i++) {
		await sleep(500);
		keys = await read();
	}
	if (keys.length === 0 || !keys.every((key) => OWN.test(key.trim()))) {
		throw new Error('A result that is not of this test is shown (' + JSON.stringify(keys.slice(0, 6)) + '). Nothing was pressed.');
	}
}

/**
 * One list of Historian Review is answered as if nothing waited in it, for as long as the
 * function it gives back is not called. On a site that holds real results no list is empty,
 * and the test must not decide real results to empty one; what the screen says when a list
 * is empty is still to be seen. Everything else in the answer is as the site gives it.
 */
async function answeredEmpty(page, key) {
	const asked = (url) => /sm-taxonomy(\/|%2F)v1(\/|%2F)results(\?|&|$)/.test(url.href) && url.searchParams.get('queue') === key && url.searchParams.get('review_status') === 'pending';
	await page.route(asked, async (route) => {
		const real = await page.evaluate(async (url) => (await fetch(url.replace(/queue=[a-z_]+/, 'queue=suggested').replace(/per_page=\d+/, 'per_page=1'), { credentials: 'same-origin', headers: { 'X-WP-Nonce': (window.smtApp || {}).nonce || '' } })).json(), route.request().url());
		await route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ ...real, items: [], total: 0, counts: { ...real.counts, [key]: 0 } }) });
	});
	return () => page.unroute(asked).catch(() => {});
}
const tab = (page, name) => page.locator('#smt-app [role="tab"]').filter({ hasText: new RegExp('^\\s*' + name + '\\s*\\d+\\s*$') });
const tabCount = async (page, name) => Number((((await tab(page, name).textContent()) || '').match(/(\d+)\s*$/) || [])[1] || 0);
/** The button that files, whatever number it names. */
const fileButton = (page) => page.locator('#smt-app').getByRole('button', { name: /^File the( \d+)? approved results?$/ });
const fileWords = (count) => (count === 1 ? 'File the 1 approved result' : `File the ${count} approved results`);
const waitWords = (count) => (count === 1 ? '1 approved result waits to be filed' : `${count} approved results wait to be filed`);
const emptyBox = async (page) => ((await page.locator('#smt-app [data-smt="empty-queue"]').textContent({ timeout: 5000 }).catch(() => '')) || '').trim();

async function showTab(page, name) {
	await tab(page, name).click();
	await page.waitForLoadState('networkidle', { timeout: 30000 }).catch(() => {});
	// The list is drawn a moment after the answer came: wait until it holds as many results as
	// the number on the tab says (20 on a page at most), so nothing is judged half drawn.
	const awaited = Math.min(await tabCount(page, name), 20);
	for (let i = 0; i < 40 && (await cards(page).count()) !== awaited; i++) await sleep(150);
	await sleep(300);
}

/** 4. Historian Review, as a historian. */
async function review(h) {
	const page = h.page;
	const app = page.locator('#smt-app');
	console.log('\n== Historian Review (smtest_historian)');
	check('the page opens', 200 === (await open(h, 'smt-review')));
	await cards(page).first().waitFor({ timeout: 30000 });
	const names = await page.$$eval('#smt-app [role="tab"]', (tabs) => tabs.map((t) => t.textContent.replace(/\s+/g, ' ').trim().replace(/ \d+$/, '')));
	check('the seven lists are there', JSON.stringify(names) === JSON.stringify(['Suggested', 'Unknown year', 'Unclear', 'Date conflicts', 'Near-spelling', 'Passing mentions', 'Approved, not filed']), names);
	const suggested = await tabCount(page, 'Suggested');
	check('Suggested shows 20 on a page and says how many pages and results there are', suggested > 120 && (await cards(page).count()) === 20 && ((await app.locator('nav[aria-label="Pages"]').textContent()) || '').includes(`Page 1 of ${Math.ceil(suggested / 20)} (${suggested} results)`), [suggested, await app.locator('nav[aria-label="Pages"]').textContent()]);
	const first = (await cards(page).first().textContent()) || '';
	check('a card shows the memory, the subject, the score, how much it is about it, the rule, and the matched words marked', /Subject: .+ smt-test-click-child/.test(first) && /\d+ \/ 100/.test(first) && /(Mainly|Partly) about this subject/.test(first) && /Rule smt-test-click-child\S+ version \d+/.test(first) && ((await cards(page).first().locator('mark').first().textContent()) || '') !== '', first.slice(0, 400));
	check('the memory\'s title is a link that opens the memory in a new tab', /post\.php\?post=\d+&action=edit|\?p=\d+/.test((await cards(page).first().locator('h3 a').getAttribute('href')) || '') && (await cards(page).first().locator('h3 a').getAttribute('target')) === '_blank', await cards(page).first().locator('h3 a').getAttribute('href'));
	await clean(h, 'Historian Review');
	await picture(h, 'review');

	// Every list opens and explains itself.
	for (const name of ['Unknown year', 'Unclear', 'Date conflicts', 'Near-spelling', 'Passing mentions']) {
		await showTab(page, name);
		const shown = await cards(page).count();
		const count = await tabCount(page, name);
		check(`the list "${name}" opens: ${count} waiting`, shown === Math.min(20, count) && (count > 0 || ((await app.textContent()) || '').includes('Nothing waits in this queue.')), [shown, count]);
	}
	await showTab(page, 'Unclear');
	const unclear = cards(page).filter({ has: page.locator('p code', { hasText: OWN }) });
	check('the memory whose words fit two subjects waits under "Unclear", once for each subject', (await unclear.count()) === 2, await unclear.count());
	if ((await unclear.count()) > 0) {
		const line = await tap(page, unclear.first().getByRole('button', { name: 'Approve' }));
		check('an unclear match cannot be approved until it is corrected, and the page says so', line.startsWith('First say whether the memory is mainly about this subject or partly about it.'), line);
		expected(h, /409/);
		await picture(h, 'review-unclear');
	}
	await showTab(page, 'Suggested');
	await ownOnly(page);

	// Approve, Reject, Take back.
	let title = ((await cards(page).first().locator('h3 a').textContent()) || '').trim();
	let line = await tap(page, cards(page).first().getByRole('button', { name: 'Approve' }));
	check('Approve: says what was approved and that nothing is filed yet', line.startsWith(`Approved: "${title}" under `) && line.includes('Nothing is filed yet.'), line);
	check('the result moved to "Approved, not filed"', (await tabCount(page, 'Suggested')) === suggested - 1 && (await tabCount(page, 'Approved, not filed')) === 1, [await tabCount(page, 'Suggested'), await tabCount(page, 'Approved, not filed')]);
	title = ((await cards(page).first().locator('h3 a').textContent()) || '').trim();
	line = await tap(page, cards(page).first().getByRole('button', { name: 'Reject' }));
	check('Reject', line.startsWith(`Rejected: "${title}" is not about `) && (await tabCount(page, 'Suggested')) === suggested - 2, line);
	await showTab(page, 'Approved, not filed');
	check('"Approved, not filed" shows the approved result; a historian is offered no filing button and no Rollback', (await cards(page).count()) === 1 && (await fileButton(page).count()) === 0 && (await app.getByRole('link', { name: 'Rollback' }).count()) === 0);
	await picture(h, 'review-approved');
	line = await tap(page, cards(page).first().getByRole('button', { name: 'Take back' }));
	check('Take back', line.startsWith('The decision was taken back. The result waits for review again.') && (await tabCount(page, 'Approved, not filed')) === 0, line);
	await showTab(page, 'Suggested');
	check('the result that was taken back waits in Suggested again', (await tabCount(page, 'Suggested')) === suggested - 1, await tabCount(page, 'Suggested'));

	// Correct.
	await page.locator('#smt-app div[role="status"] button').click({ timeout: 500 }).catch(() => {}); // close the line of the step before
	await cards(page).first().getByRole('button', { name: 'Correct' }).click();
	const box = page.locator('[role="dialog"]');
	await box.waitFor({ timeout: 5000 });
	check('Correct opens a box with the subject and the three choices', ((await box.textContent()) || '').includes('Correct this result') && (await box.locator('input[type="radio"]').count()) === 3 && (await box.locator('select option').count()) >= 24, (await box.textContent() || '').slice(0, 200));
	await picture(h, 'review-correct');
	await box.getByLabel('Partly about this subject').check();
	await wake(page);
	await box.getByRole('button', { name: 'Save the correction' }).click();
	line = await told(page);
	check('Save the correction', line.startsWith('The result was corrected. It still waits for Approve or Reject.'), line);
	check('the corrected result says "Partly about this subject" and "Corrected by a historian"', (await cards(page).filter({ hasText: 'Corrected by a historian' }).filter({ hasText: 'Partly about this subject' }).count()) >= 1);

	// Add another name: open the box and close it again.
	await cards(page).first().getByRole('button', { name: 'Add another name' }).click();
	await box.waitFor({ timeout: 5000 });
	check('"Add another name" opens a box with what the word is and the word', ((await box.textContent()) || '').includes('Add a name or word to ') && (await box.locator('select option').count()) === 4);
	check('its Add button waits until a word is typed', await box.getByRole('button', { name: 'Add', exact: true }).isDisabled());
	await box.getByRole('button', { name: 'Cancel' }).click();
	check('a historian is not offered "Read this memory again" (that needs the right to run the queue)', (await app.getByRole('button', { name: 'Read this memory again' }).count()) === 0);

	// Approve the ticked, and the pages.
	await ownOnly(page);
	await app.getByRole('button', { name: 'Tick all on this page' }).click();
	check('"Tick all on this page" ticks the 20 shown', (await app.locator('article input[type="checkbox"]:checked').count()) === 20 && (await app.getByRole('button', { name: 'Approve the 20 ticked' }).count()) === 1);
	await picture(h, 'review-ticked');
	line = await tap(page, app.getByRole('button', { name: 'Approve the 20 ticked' }));
	check('"Approve the ticked" approves the 20 with one press', line.startsWith('Approved 20.') && (await tabCount(page, 'Approved, not filed')) === 20, [line, await tabCount(page, 'Approved, not filed')]);
	await app.getByRole('button', { name: 'Next' }).click();
	await page.waitForLoadState('networkidle').catch(() => {});
	await sleep(300);
	check('Next shows page 2', ((await app.locator('nav[aria-label="Pages"]').textContent()) || '').includes('Page 2 of '), await app.locator('nav[aria-label="Pages"]').textContent());
	await app.getByRole('button', { name: 'Previous' }).click();
	await page.waitForLoadState('networkidle').catch(() => {});
	await sleep(300);
	check('Previous goes back to page 1', ((await app.locator('nav[aria-label="Pages"]').textContent()) || '').includes('Page 1 of '), await app.locator('nav[aria-label="Pages"]').textContent());
	await clean(h, 'Historian Review, after the buttons');

	// A queue with nothing left in it, while approved results wait: the box says what happens next.
	await showTab(page, 'Suggested');
	await ownOnly(page);
	await tap(page, cards(page).first().getByRole('button', { name: 'Approve' }));
	const short = 'Unknown year';
	const asUsual = await answeredEmpty(page, 'unknown');
	await showTab(page, short);
	const waits = await tabCount(page, 'Approved, not filed');
	const emptied = await emptyBox(page);
	check(`a queue with nothing left ("${short}", answered as empty for this check) tells a historian that ${waits} approved results wait and that an administrator or a manager files them; no filing button is offered on any queue`, waits > 0 && (await cards(page).count()) === 0 && emptied === `Nothing waits in this queue. ${waitWords(waits)}. An administrator or a manager files them: there is nothing more for you to do with them here.` && (await fileButton(page).count()) === 0, [waits, emptied]);
	await picture(h, 'review-empty-queue');
	await asUsual();
	await showTab(page, 'Suggested');
	check('a historian is offered no filing button on "Suggested" either', (await fileButton(page).count()) === 0);
	await clean(h, 'Historian Review, with a queue emptied');
}

/** 5. Filing 100 at a press, Taxonomy Manager with numbers, and Rollback, as an administrator. */
async function filing(a) {
	const page = a.page;
	const app = page.locator('#smt-app');
	console.log('\n== Historian Review (smtest_admin): File the approved results');
	await open(a, 'smt-review');
	await cards(page).first().waitFor({ timeout: 30000 });
	let rounds = 0;
	const short = 'Unknown year';
	await showTab(page, 'Suggested');
	await ownOnly(page);
	// A send that gets no answer, made on purpose twice: the request of "Approve the ticked" is
	// cut before it leaves the browser. What a person then has in front of them is looked at,
	// and then the button is pressed again.
	const batch = '**/sm-taxonomy/v1/results/approve-batch';
	await page.route(batch, (route) => route.abort('connectionreset'), { times: 2 });
	const approvedBefore = await tabCount(page, 'Approved, not filed');
	await app.getByRole('button', { name: 'Tick all on this page' }).click();
	await app.getByRole('button', { name: /^Approve the \d+ ticked$/ }).click();
	const unanswered = await told(page);
	const still = {
		line: unanswered,
		ticks: await app.locator('article input[type="checkbox"]:checked').count(),
		shown: await cards(page).count(),
		untick: await app.getByRole('button', { name: 'Untick all' }).count(),
		approve: await app.getByRole('button', { name: /^Approve the \d+ ticked$/ }).isEnabled(),
		approved: await tabCount(page, 'Approved, not filed'),
	};
	check('a send that gets no answer: the screen says so in plain words, keeps every tick and leaves "Approve the ticked" to press again', unanswered === 'The website did not answer. Check your connection and try again.' && still.ticks === still.shown && still.shown > 0 && still.untick === 1 && still.approve && still.approved === approvedBefore, still);
	const lostBefore = lostSends;
	const pressedAgain = await tap(page, app.getByRole('button', { name: /^Approve the \d+ ticked$/ }));
	check('pressing it again (the first press is lost once more, the next is answered) approves the ticked', lostSends === lostBefore + 1 && pressedAgain.startsWith('Approved ' + still.shown + '.') && (await tabCount(page, 'Approved, not filed')) === approvedBefore + still.shown, { pressedAgain, lostSends, approved: await tabCount(page, 'Approved, not filed') });
	await page.unroute(batch).catch(() => {});
	expected(a, /approve-batch|ERR_CONNECTION|Failed to load resource/);

	// Page after page, taking the screen as it is found: when every result shown is ticked
	// already the button reads "Untick all", and then only Approve is pressed.
	while ((await tabCount(page, 'Approved, not filed')) < 120 && (await cards(page).count()) > 0 && rounds++ < 12) {
		await ownOnly(page);
		const tickAll = app.getByRole('button', { name: 'Tick all on this page' });
		if ((await tickAll.count()) > 0) {
			await tickAll.click();
		}
		const shown = await cards(page).count();
		const ticks = await app.locator('article input[type="checkbox"]:checked').count();
		if (ticks !== shown) {
			check('every result on the page is ticked before Approve is pressed', false, { shown, ticks });
			break;
		}
		const line = await tap(page, app.getByRole('button', { name: /^Approve the \d+ ticked$/ }));
		if (!line.startsWith('Approved ')) {
			check('"Approve the ticked" answers, page after page', false, line);
			break;
		}
	}
	const approved = await tabCount(page, 'Approved, not filed');
	check(`more than 100 results are approved (${approved}), page after page, with "Tick all on this page" and "Approve the ticked"`, approved > 100, approved);
	check('approving filed nothing', helper('own').links === 0, helper('own').links);
	// Filing files every approved result that waits. Only this test's own may wait now.
	if (helper('own').others_to_file !== 0) {
		throw new Error('Approved results that are not of this test wait to be filed (' + helper('own').others_to_file + '). The filing button was not pressed.');
	}
	// The page as a person finds it: it opens on "Suggested", and no queue is clicked before filing.
	await open(a, 'smt-review');
	await cards(page).first().waitFor({ timeout: 30000 });
	check(`as the page opens, on "Suggested", the filing button is there and says how many wait: "${fileWords(approved)}"`, (await tab(page, 'Suggested').getAttribute('data-state')) === 'active' && (await fileButton(page).count()) === 1 && ((await fileButton(page).textContent()) || '').trim() === fileWords(approved) && (await fileButton(page).isEnabled()), [await fileButton(page).allTextContents(), approved]);
	await picture(a, 'review-as-it-opens');
	let asked = await confirm(page, fileButton(page), 'File them');
	let said1 = asked.line.match(/^Filed (\d+) results?: (\d+) new links?, (\d+) (?:was|were) already there\. (\d+) more waits?\. To undo this, open Rollback\./) || [];
	check('File the approved results asks first, files 100, and says how many more wait', asked.text.includes('files up to 100 approved results at a time') && Number(said1[1]) === 100 && Number(said1[4]) === approved - 100, asked);
	check('the list shows the ones that still wait', (await tabCount(page, 'Approved, not filed')) === approved - 100, await tabCount(page, 'Approved, not filed'));
	check('100 links were filed, all on memories of this test', helper('own').links === Number(said1[2]) && Number(said1[2]) === 100 && helper('state').links === base.links + 100, [helper('own').links, helper('state').links]);
	await picture(a, 'review-filed-100');
	check(`the button now names the ${approved - 100} that still wait`, ((await fileButton(page).textContent()) || '').trim() === fileWords(approved - 100), await fileButton(page).allTextContents());
	// The queue with nothing left in it says what to do next, and the button is there too.
	const asUsual = await answeredEmpty(page, 'unknown');
	await showTab(page, short);
	let box = await emptyBox(page);
	check(`a queue with nothing left ("${short}", answered as empty for this check) tells an administrator that ${approved - 100} approved results wait and which button files them`, (await cards(page).count()) === 0 && box === `Nothing waits in this queue. ${waitWords(approved - 100)}. To file them, click "${fileWords(approved - 100)}" above.`, box);
	await picture(a, 'review-empty-queue');
	asked = await confirm(page, fileButton(page), 'File them');
	said1 = asked.line.match(/^Filed (\d+) results?: (\d+) new links?, (\d+) (?:was|were) already there\. (\d+) more waits?\./) || [];
	check('the second press, from that queue, files the rest and says none wait', asked.text.includes('files up to 100 approved results at a time') && Number(said1[1]) === approved - 100 && Number(said1[4]) === 0 && (await tabCount(page, 'Approved, not filed')) === 0, asked.line);
	box = await emptyBox(page);
	const why = ((await app.locator('[data-smt="nothing-to-file"]').textContent({ timeout: 5000 }).catch(() => '')) || '').trim();
	check('with nothing approved the filing button reads "File the approved results", cannot be pressed, and the page says why', ((await fileButton(page).textContent()) || '').trim() === 'File the approved results' && (await fileButton(page).isDisabled()) && why === 'No approved result waits, so there is nothing to file.' && box === 'Nothing waits in this queue.', [await fileButton(page).allTextContents(), why, box]);
	await picture(a, 'review-nothing-to-file');
	await asUsual();
	check('an administrator is offered "Read this memory again" and Rollback', (await app.getByRole('link', { name: 'Rollback' }).count()) === 1);
	await clean(a, 'Historian Review as an administrator');

	// One more page approved, filed from the Rollback page's own button.
	await showTab(page, 'Suggested');
	await ownOnly(page);
	await app.getByRole('button', { name: 'Tick all on this page' }).click();
	await tap(page, app.getByRole('button', { name: /^Approve the \d+ ticked$/ }));
	const more = await tabCount(page, 'Approved, not filed');

	console.log('\n== Taxonomy Manager and Rollback (smtest_admin)');
	await open(a, 'smt-taxonomy');
	const numbers = await page.$$eval('.smt-tree li', (items) => items.map((li) => Number((li.firstChild.parentElement.innerHTML.match(/— (\d+) memor(?:y|ies)/) || [])[1] || 0)));
	check('Taxonomy Manager shows the subjects as a tree with how many memories are filed under each', numbers.length >= 24 && numbers.reduce((sum, n) => sum + n, 0) === helper('state').links, [numbers.length, numbers.reduce((sum, n) => sum + n, 0), helper('state').links]);
	await clean(a, 'Taxonomy Manager');
	await picture(a, 'taxonomy-manager-filed');

	check('Rollback opens', 200 === (await open(a, 'smt-rollback')));
	check(`it says how many approved results wait (${more}) and offers to file them`, ((await page.locator('.smt-page').textContent()) || '').includes(`Approved results waiting to be filed: ${more}`) && more > 0);
	let line = await press(page, page.getByRole('button', { name: 'File the approved results' }));
	check('File the approved results on the Rollback page', new RegExp(`^Filed ${more} approved results?: \\d+ new links?, \\d+ (?:was|were) already there\\. 0 more wait\\.$`).test(line.trim()), line);
	const rows = page.locator('table.smt-table tbody tr');
	// Only the batches of this test are undone: each is found by its own number.
	const mine = helper('own').batches;
	const batchRow = (where, id) => where.locator('table.smt-table tbody tr').filter({ hasText: id }).first();
	const undoBefore = await page.getByRole('button', { name: 'Undo this batch' }).count();
	const top = [];
	for (let i = 0; i < 3; i++) {
		top.push((((await rows.nth(i).locator('td').first().textContent()) || '').replace(/\s+/g, '')));
	}
	check('the three new batches are at the top of the list, each with its button Undo this batch', mine.length === 3 && JSON.stringify(top) === JSON.stringify(mine) && (await batchRow(page, mine[0]).getByRole('button', { name: 'Undo this batch' }).count()) === 1 && (await batchRow(page, mine[2]).getByRole('button', { name: 'Undo this batch' }).count()) === 1, [top, mine]);
	if (mine.length !== 3 || JSON.stringify(top) !== JSON.stringify(mine)) {
		throw new Error('The batches of this test could not be told from the others. No batch was undone.');
	}
	await clean(a, 'Rollback');
	await picture(a, 'rollback');

	// The same batch undone twice: a second window that still shows the button.
	const second = await a.context.newPage();
	await second.goto(a.base + '/wp-admin/admin.php?page=smt-rollback', { waitUntil: 'load' });
	const linksBefore = helper('state').links;
	line = await press(page, batchRow(page, mine[0]).getByRole('button', { name: 'Undo this batch' }));
	const undone = line.match(/^The batch was undone: (\d+) links? removed, (\d+) left alone because (?:it was|they were) there before the batch\.$/) || [];
	check('Undo this batch: says how many links were removed', undone.length === 3 && helper('state').links === linksBefore - Number(undone[1]), line);
	check('the undone batch says so and has no button any more', /Undone \d{4}-\d\d-\d\d.*\(\d+ links? removed\)/.test((await batchRow(page, mine[0]).textContent()) || '') && (await batchRow(page, mine[0]).getByRole('button').count()) === 0, await batchRow(page, mine[0]).textContent());
	const again = await press(second, batchRow(second, mine[0]).getByRole('button', { name: 'Undo this batch' }));
	check('undoing the same batch a second time (from a window that still showed the button) is refused in plain words', again.trim() === 'This batch was already undone.' && helper('state').links === linksBefore - Number(undone[1]), again);
	await second.close();
	await open(a, 'smt-rollback');
	for (const id of mine.slice(1)) {
		line = await press(page, batchRow(page, id).getByRole('button', { name: 'Undo this batch' }));
	}
	check('the other two batches of this test are undone: none of its links is left, and every other batch still has its button', helper('own').links === 0 && helper('state').links === base.links && (await page.getByRole('button', { name: 'Undo this batch' }).count()) === undoBefore - 3, [line, helper('own').links, helper('state').links, undoBefore]);
	await picture(a, 'rollback-undone');
	await clean(a, 'Rollback, after the buttons');
}

/** 6. Processing History, Diagnostics, Settings and the Dashboard card. */
async function pages(a, h) {
	const page = a.page;
	console.log('\n== Processing History, Diagnostics, Settings, Dashboard (smtest_admin)');
	check('Processing History opens', 200 === (await open(a, 'smt-history')));
	const jobs = helper('state').jobs;
	check(`it lists the ${jobs} jobs with what each read and found`, jobs > 0 && (await page.locator('table.smt-table tbody tr').count()) === jobs && /Dry run/.test((await page.locator('table.smt-table').textContent()) || ''), await page.locator('table.smt-table tbody tr').count());
	await clean(a, 'Processing History');
	await picture(a, 'history');

	check('Diagnostics opens', 200 === (await open(a, 'scouting-memories-diagnostics')));
	const section = page.locator('.smt-section');
	const text = ((await section.textContent()) || '').replace(/\s+/g, ' ');
	check('this plugin\'s section says which contract it speaks, that the queue is loaded, and how many rows each table holds', text.includes('Contract version this plugin speaks1.3.0') && /Background queue \(Action Scheduler\)loaded, version/.test(text) && (text.match(/Table wp_smt_/g) || []).length === 9 && !/MISSING|NOT LOADED/.test(text), text.slice(0, 600));
	await clean(a, 'Diagnostics');
	await picture(a, 'diagnostics');

	check('Settings opens', 200 === (await open(a, 'scouting-memories-settings')));
	const size = page.locator('.smt-section input[name="batch_size"]');
	const was = await size.inputValue();
	await size.fill('20');
	let line = await press(page, page.getByRole('button', { name: 'Save the queue settings' }));
	check('Save the queue settings: says it saved, and the field shows the new number', line.trim() === 'The queue settings were saved.' && (await size.inputValue()) === '20', [line, await size.inputValue()]);
	await picture(a, 'settings');
	await size.fill(was);
	line = await press(page, page.getByRole('button', { name: 'Save the queue settings' }));
	check(`the number is put back to ${was}`, line.trim() === 'The queue settings were saved.' && (await size.inputValue()) === was, line);
	await clean(a, 'Settings');

	check('the Dashboard opens', 200 === (await open(a, 'scouting-memories')));
	const card = ((await page.locator('.smt-card').filter({ hasText: 'Historical subjects' }).textContent()) || '').replace(/\s+/g, ' ');
	check('the card "Historical subjects" counts subjects, suggestions and jobs, and links to the pages', /\d+ approved subjects?, \d+ candidates? waiting for a historian/.test(card) && /\d+ suggestions waiting for review/.test(card) && card.includes('Processing Queue'), card);
	await clean(a, 'Dashboard');
	await picture(a, 'dashboard');

	console.log('\n== Processing History, Diagnostics, Dashboard (smtest_historian)');
	check('a historian sees Processing History', 200 === (await open(h, 'smt-history')) && (await h.page.locator('table.smt-table tbody tr').count()) === jobs);
	check('a historian sees this plugin\'s section on Diagnostics', 200 === (await open(h, 'scouting-memories-diagnostics')) && (await h.page.locator('.smt-section').count()) === 1);
	await open(h, 'scouting-memories');
	const hers = ((await h.page.locator('.smt-card').filter({ hasText: 'Historical subjects' }).textContent()) || '');
	check('a historian\'s card links to Historian Review and Historical Dictionaries, not to Processing Queue', hers.includes('Historian Review') && hers.includes('Historical Dictionaries') && !hers.includes('Processing Queue'), hers);
	await clean(h, 'the pages a historian sees');
}

/** Picks one choice in a "Type to search" field of the Add a Post form, the way a person does. */
async function pick(page, field, typed) {
	const search = page.locator(`[data-sm-field="${field}"] input[role="combobox"]`);
	await search.click();
	await page.keyboard.type(typed, { delay: 30 });
	const option = page.locator(`[data-sm-field="${field}"] [role="listbox"] [role="option"]`).first();
	await option.waitFor({ timeout: 15000 });
	const name = ((await option.textContent()) || '').trim();
	await option.click();
	return name;
}

/** 7. The "Suggested subjects" box on the real Add a Post page, as a historian. */
async function form(h) {
	const page = h.page;
	console.log('\n== The "Suggested subjects" box on the real Add a Post page (smtest_historian)');
	if (helper('state').subjects < 1) {
		check('the form part needs approved subjects with validated rules (the queue part makes them)', false, helper('state'));
		return;
	}
	const mark = helper('mark');
	const TITLE = 'SMT test click memory, please ignore: our troop at the 1937 National Jamboree';
	const TEXT = 'Scouts from the council went to the 1937 National Jamboree in Washington. A test, please ignore.';
	const box = page.locator('[data-smt-suggestions]');
	const rows = () => page.$$eval('[data-smt-suggestions] label', (labels) => labels.map((l) => ({ text: l.textContent.replace(/\s+/g, ' ').trim(), ticked: l.querySelector('input').checked, value: l.querySelector('input').value })));

	await h.open('/add-a-post/');
	await page.waitForLoadState('networkidle', { timeout: 20000 }).catch(() => {});
	check('the real Add a Post page opens for a signed-in historian, with its form', (await page.locator('form[data-sm-form="6"]').count()) === 1 && /Add a Post/.test((await page.locator('h1').first().textContent()) || ''), page.url());
	check('the box is in the form, above the Submit button, and hidden while nothing is typed', (await box.count()) === 1 && (await box.isHidden()) && (await box.evaluate((b) => (b.compareDocumentPosition(b.closest('form').querySelector('[type=submit]')) & Node.DOCUMENT_POSITION_FOLLOWING) > 0)));
	await clean(h, 'Add a Post');

	// Type a title, the way a person does.
	await wake(page);
	await page.locator('[data-sm-field="67"] input').click();
	await page.keyboard.type(TITLE, { delay: 10 });
	await box.waitFor({ state: 'visible', timeout: 15000 }).catch(() => {});
	let list = await rows();
	const row = list.find((r) => r.value === 'national-jamboree-1937');
	check('after the title is typed the box "Suggested subjects" appears with the 1937 National Jamboree, ticked', (await box.isVisible()) && /Suggested subjects/.test((await box.locator('h3').textContent()) || '') && !!row && row.ticked, list);
	check('the row says the subject\'s name and where it was found', !!row && row.text.startsWith('1937 National Jamboree') && row.text.includes('in the title'), row);

	// The rest of the form: category, state, council, years, and the theme's own text editor.
	await page.locator('[data-sm-field="81"]').getByLabel('Memorabilia', { exact: true }).check();
	const state = await pick(page, '288', 'Ala');
	await page.locator('[data-sm-field="70"]').waitFor({ state: 'visible', timeout: 15000 });
	const council = await pick(page, '70', 'a');
	await page.locator('[data-sm-field="76"] input').fill('1937');
	await page.locator('[data-sm-field="77"] input').fill('1937');
	const editor = page.locator('[data-sm-field="79"] [contenteditable="true"]');
	await wake(page);
	await editor.click();
	await page.keyboard.type(TEXT, { delay: 5 });
	await wake(page);
	await page.locator('[data-sm-field="67"] input').click(); // leave the editor, as a person does before pressing the button
	await page.waitForLoadState('networkidle', { timeout: 15000 }).catch(() => {});
	await sleep(1500);
	check('the theme\'s text editor took the text, and the form will send it', ((await editor.textContent()) || '').includes('1937 National Jamboree in Washington') && ((await page.locator('[data-sm-field="79"] textarea').inputValue()) || '').includes('1937 National Jamboree in Washington'), await page.locator('[data-sm-field="79"] textarea').inputValue());
	list = await rows();
	const ticked = list.filter((r) => r.ticked).map((r) => r.value);
	check('after the text, a state and a council are filled in, the 1937 jamboree is still ticked', ticked.includes('national-jamboree-1937'), list);
	note(`Picked state "${state}" and council "${council}". The box lists: ${list.map((r) => r.text + (r.ticked ? ' [ticked]' : ' [not ticked]')).join(' | ')}`);
	// A tick taken off stays off; it is put on again.
	await box.locator('input[value="national-jamboree-1937"]').uncheck();
	await box.locator('input[value="national-jamboree-1937"]').check();
	await clean(h, 'Add a Post, filled in');
	await picture(h, 'form-box');

	// Send it with the page's own button.
	await wake(page);
	await h.press(page.locator('form[data-sm-form="6"] [type=submit]'));
	await page.waitForLoadState('networkidle', { timeout: 30000 }).catch(() => {});
	const after = ((await page.locator('main, body').first().innerText()) || '').replace(/\s+/g, ' ');
	const message = ((await page.locator('.frm_message, [data-sm-form-message], [role="status"]').first().textContent().catch(() => '')) || '').replace(/\s+/g, ' ').trim();
	const sent = helper('sent', mark.entry, mark.term, mark.mail);
	check('Submit: the page shows the form\'s success message', message !== '' && !/error|could not|problem/i.test(message), [message, after.slice(0, 400)]);
	note('The success message reads: ' + message);
	await clean(h, 'Add a Post, after Submit');
	await picture(h, 'form-sent');
	check('one test memory was saved with the title and the text typed in the editor', sent.memory > mark.post && sent.test && sent.title === TITLE && sent.text.includes('1937 National Jamboree in Washington'), sent);
	check('the memory is filed under the subject that was ticked, and under no other', JSON.stringify(sent.subjects.slice().sort()) === JSON.stringify(ticked.slice().sort()) && sent.subjects.includes('national-jamboree-1937'), [sent.subjects, ticked]);

	// Remove what the send made.
	if (sent.memory > mark.post) {
		sentMemory = sent.memory;
		const removed = wp(['--user=smtest_admin', 'eval-file', PLUGIN + 'tests/forms/remove-sent.php', 'entries=' + sent.entry, 'memories=' + sent.memory, ...(sent.terms.length ? ['terms=' + sent.terms.join(',')] : [])]);
		const left = helper('sent', mark.entry, mark.term, mark.mail);
		check('what the send made is removed again: the entry, the memory, and any year or place term it made', left.entry === 0 && left.terms.length === 0 && removed.includes(`memory ${sent.memory}: removed`) && !/REFUSED|COULD NOT/.test(removed), [removed.slice(-500), left]);
	}
}

// ---------------------------------------------------------------- the run

if (wants('dictionary') && (helper('state').click || helper('state').own_posts)) {
	console.log('NOTE  A run that broke off left things of this test behind. They are removed before this run begins.');
	helper('clean');
}
const began = helper('begin');
base = helper('state');
if (wants('dictionary') && base.picture !== began.picture) {
	console.log('NOT RUN  The site changed between two looks a moment apart. Is something else working on it?');
	process.exit(2);
}

const h = await signedIn('smtest_historian');
const a = await signedIn('smtest_admin');
const parts = { dictionary: () => dictionary(h), rules: () => rules(a), queue: () => queue(a, h), review: () => review(h), filing: () => filing(a), pages: () => pages(a, h), form: () => form(h) };
try {
	for (const [name, run] of Object.entries(parts)) {
		if (wants(name)) {
			try {
				await run();
			} catch (error) {
				check('the part "' + name + '" ran to its end', false, String(error.stack || error).slice(0, 700));
				await h.page.screenshot({ path: join(SHOTS, 'stopped-' + name + '-historian.png'), fullPage: true }).catch(() => {});
				await a.page.screenshot({ path: join(SHOTS, 'stopped-' + name + '-admin.png'), fullPage: true }).catch(() => {});
			}
		}
	}
} finally {
	await h.stop();
	await a.stop();
}

if (!keep) {
	console.log('\n== Removing what this test made');
	const cleaned = helper('clean', sentMemory);
	check('the entries, rules, memories, jobs, results, links and batches of this test are removed', cleaned.left === 0, cleaned);
	const after = helper('state');
	check('everything else on the site is as it was found: the same subjects, links, entries, rules, results, jobs and batches', cleaned.as_found && after.picture === began.picture && (only.length > 0 || (after.entries === base.entries && after.subjects === base.subjects && after.links === base.links && after.jobs === base.jobs && after.results === base.results && after.rules === base.rules)), { cleaned, picture: [began.picture, after.picture], before: { ...base, problems: undefined }, after: { ...after, problems: undefined } });
}

console.log('\n' + pass + ' pass, ' + fail + ' fail');
for (const what of failed) {
	console.log('  failed: ' + what);
}
process.exitCode = fail ? 1 : 0;
