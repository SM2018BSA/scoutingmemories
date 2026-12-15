/**
 * Clicks the parts that are new for topical subjects (a subject with no year) in a real,
 * signed-in browser (Edge) on the local test website, takes pictures at 1440 and 1024 pixels
 * wide, and says what it saw:
 *
 *   1. Historical Dictionaries: "No rule yet:" in an entry's row, as a historian sees it and
 *      as an administrator sees it; "Make the usual rules" for one entry and for the rest of
 *      the list; "Sit under another entry" with a circle refused in plain words.
 *   2. Historian Review: a memory whose PDF is plainly about a subject waits as "Partly about
 *      this subject" with "Found in the text only" and the counts; a plural found for a
 *      singular name says so; one mention waits under "Passing mentions".
 *   3. Approve, file, and undo on Rollback: the links come and go.
 *   4. The form "Add a Post": Suggested subjects offers a topical subject.
 *
 * It works beside whatever the test site holds and resets nothing. Its own entries (keys
 * beginning smt-test-b-), draft memories and job are made and removed by topical-helper.php;
 * the form is filled in but never sent. It files only when nothing of anybody else's waits to
 * be filed, and says so when it left that step out.
 *
 * Run (two minutes):
 *   node wp-content/plugins/scouting-memories-taxonomy/tests/browser/topical.mjs
 *
 * Pictures go to tests/browser/shots/, names beginning "topical-".
 */
import { signedIn, wp } from 'file:///E:/WEB/docs/historical-discovery-system/tests/browser/signed-in.mjs';
import { mkdirSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const HERE = dirname(fileURLToPath(import.meta.url));
const SHOTS = join(HERE, 'shots');
const PLUGIN = 'wp-content/plugins/scouting-memories-taxonomy/';
mkdirSync(SHOTS, { recursive: true });

let pass = 0;
let fail = 0;
function check(what, ok, shown) {
	if (ok) {
		pass++;
		console.log('PASS  ' + what);
	} else {
		fail++;
		console.log('FAIL  ' + what + (shown === undefined ? '' : '  => ' + JSON.stringify(shown).slice(0, 900)));
	}
	return ok;
}
const note = (text) => console.log('NOTE  ' + text);
const sleep = (ms) => new Promise((done) => setTimeout(done, ms));

// The browser driver sometimes trips over a connection the website has just closed; the
// request itself goes on (see click-through.mjs).
process.on('uncaughtException', (error) => {
	if (error instanceof TypeError && /valid_from/.test(String(error.message))) {
		return;
	}
	console.error(error);
	process.exit(1);
});

function helper(...args) {
	const lines = wp(['--user=smtest_admin', 'eval-file', PLUGIN + 'tests/browser/topical-helper.php', ...args.map(String)]).trim().split(/\r?\n/).filter((l) => l.trim().startsWith('{'));
	return JSON.parse(lines[lines.length - 1]);
}

async function open(s, slug, query = '') {
	const answer = await s.page.goto(s.base + '/wp-admin/admin.php?page=' + slug + query, { waitUntil: 'load' });
	await s.settle();
	await s.page.waitForLoadState('networkidle', { timeout: 15000 }).catch(() => {});
	return answer.status();
}

/** Uses the waiting connections once, so a closed one is not found under a button. */
async function wake(page) {
	await page.evaluate(async () => {
		for (let round = 0; round < 2; round++) {
			await Promise.allSettled(Array.from({ length: 16 }, (_, i) => fetch('/wp-includes/images/blank.gif?smt-wake=' + Date.now() + '-' + round + '-' + i, { cache: 'no-store', credentials: 'omit' })));
		}
	}).catch(() => {});
}

async function clean(s, what) {
	const dropped = (p) => p.kind === 'failed' && /socket hang up|ECONNRESET|has been closed|disposed/.test(p.detail);
	const php = await s.phpErrors();
	const problems = s.problems.splice(0).filter((p) => !dropped(p));
	return check(what + ': no PHP warning, no script error, no failed request', php.length === 0 && problems.length === 0, { php, problems });
}

/** A picture at each width, and a check that nothing runs off the side of the page. */
async function picture(s, name) {
	const page = s.page;
	const out = {};
	for (const width of [1440, 1024]) {
		await page.setViewportSize({ width, height: 900 });
		await sleep(200);
		out[width] = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
		await page.screenshot({ path: join(SHOTS, name + '-' + s.login.replace('smtest_', '') + '-' + width + '.png'), fullPage: true });
	}
	await page.setViewportSize({ width: 1440, height: 900 });
	return check('picture "' + name + '-' + s.login.replace('smtest_', '') + '" at 1440 and 1024: nothing runs off the side', out[1440] <= 0 && out[1024] <= 0, out);
}

/** Presses a button of a plain page (a form that is sent) and gives back the line the page then shows. */
async function press(s, button) {
	await wake(s.page);
	await s.press(button);
	await s.page.waitForLoadState('networkidle', { timeout: 15000 }).catch(() => {});
	// Read a good second after loading: another plugin on this site takes WordPress notices off
	// the page a moment after it loads, so a message must still be there then.
	await sleep(1300);
	return ((await s.page.locator('#wpbody-content .smt-note p').first().textContent({ timeout: 10000 }).catch(() => '')) || '').trim();
}

const entryRow = (page, key) => page.locator('table.smt-entries tbody tr').filter({ has: page.locator('td:nth-child(2) > code:nth-of-type(1)', { hasText: new RegExp('^' + key + '$') }) }).first();
const cards = (page) => page.locator('#smt-app article');
const tab = (page, name) => page.locator('#smt-app [role="tab"]').filter({ hasText: new RegExp('^\\s*' + name + '\\s*\\d+\\s*$') });
const tabCount = async (page, name) => Number((((await tab(page, name).textContent()) || '').match(/(\d+)\s*$/) || [])[1] || 0);

async function showTab(page, name) {
	await tab(page, name).click();
	await page.waitForLoadState('networkidle', { timeout: 30000 }).catch(() => {});
	const awaited = Math.min(await tabCount(page, name), 20);
	for (let i = 0; i < 40 && (await cards(page).count()) !== awaited; i++) await sleep(150);
	await sleep(300);
}

/**
 * The card of one memory in the list that is open, looked for page after page. On a site that
 * holds real results a list can be a hundred pages long, and a result with a low score is
 * near its end: every page is turned.
 */
async function cardOf(page, title) {
	for (let turn = 0; turn < 600; turn++) {
		const card = cards(page).filter({ hasText: title }).first();
		if ((await card.count()) > 0) {
			return card;
		}
		const next = page.locator('#smt-app nav[aria-label="Pages"]').getByRole('button', { name: 'Next' });
		if ((await next.count()) === 0 || (await next.isDisabled())) {
			return null;
		}
		await next.click();
		await page.waitForLoadState('networkidle', { timeout: 30000 }).catch(() => {});
		await sleep(600);
	}
	return null;
}

/** Waits for the review list; when it does not come (a lost request), loads the page again once, as a person would. */
async function firstCards(s) {
	try {
		await cards(s.page).first().waitFor({ timeout: 20000 });
	} catch (error) {
		note('The review list did not come; the page was loaded again.');
		s.problems.splice(0);
		await open(s, 'smt-review');
		await cards(s.page).first().waitFor({ timeout: 30000 });
	}
}

async function told(page) {
	const line = page.locator('#smt-app div[role="status"]').first();
	await line.waitFor({ timeout: 60000 }).catch(() => {});
	await page.waitForLoadState('networkidle', { timeout: 30000 }).catch(() => {});
	await sleep(1000);
	return ((await line.textContent({ timeout: 2000 }).catch(() => '')) || '').trim();
}

// ---------------------------------------------------------------- the run

const KEYS = { wide: 'smt-test-b-camp-life', staff: 'smt-test-b-staff', muster: 'smt-test-b-muster' };
const FILTER = '&s=smt-test-b';

const made = helper('setup');
check('three candidate entries of this check\'s own are proposed, with no rule', made.proposed === 3, made);

const h = await signedIn('smtest_historian');
const a = await signedIn('smtest_admin');
let ended = false;
async function end() {
	if (ended) return;
	ended = true;
	await h.stop().catch(() => {});
	await a.stop().catch(() => {});
	const left = helper('clean');
	check('end: everything this check made is removed, and the test site is as it was found', left.as_found === true && left.left === 0, left);
	console.log(`\n${pass} passed, ${fail} failed`);
	console.log(fail ? `\n${fail} CHECKS FAILED` : '\nALL CHECKS PASSED');
}

try {
	// ---- 1. Historical Dictionaries, as a historian.
	console.log('\n== Historical Dictionaries (smtest_historian)');
	check('the page opens', 200 === (await open(h, 'smt-dictionaries', FILTER)));
	let row = ((await entryRow(h.page, KEYS.staff).textContent()) || '').replace(/\s+/g, ' ');
	check('the entry\'s row says "No rule yet: no memory can be found for this subject."', row.includes('No rule yet: no memory can be found for this subject.'), row);
	check('a historian is told who makes the rules and has no button for it', row.includes('An administrator or a manager makes its rules: there is nothing for you to do about that here.') && (await h.page.getByRole('button', { name: /Make the usual rules/ }).count()) === 0, row);
	check('the note is visible in the row', await entryRow(h.page, KEYS.staff).locator('[data-smt="no-rule"]').isVisible());
	await clean(h, 'Historical Dictionaries, historian');
	await picture(h, 'topical-no-rule');

	// A circle of parents: the wider entry cannot sit under the entry that sits under it.
	await entryRow(h.page, KEYS.wide).locator('summary', { hasText: 'Sit under another entry' }).click();
	await entryRow(h.page, KEYS.wide).getByLabel('Key of the entry it sits under (empty: under none)', { exact: true }).fill(KEYS.staff);
	let line = await press(h, entryRow(h.page, KEYS.wide).getByRole('button', { name: 'Move', exact: true }));
	check('a circle is refused in plain words', line === 'Nothing was changed: "Quillbrook Camp Life" cannot sit under "Quillbrook Staff", because "Quillbrook Staff" already sits under "Quillbrook Camp Life" (directly, or through the entries between them). That would be a circle. Choose another entry for it to sit under, or none.', line);
	check('the refusal is shown as an error, and nothing was changed', (await h.page.locator('#wpbody-content .smt-note-error[role="alert"]').count()) === 1 && helper('state').under === '', helper('state'));
	await picture(h, 'topical-circle-refused');
	await open(h, 'smt-dictionaries', FILTER);
	await entryRow(h.page, KEYS.muster).locator('summary', { hasText: 'Sit under another entry' }).click();
	await entryRow(h.page, KEYS.muster).getByLabel('Key of the entry it sits under (empty: under none)', { exact: true }).fill(KEYS.staff);
	line = await press(h, entryRow(h.page, KEYS.muster).getByRole('button', { name: 'Move', exact: true }));
	check('a move that makes no circle is done, and the page says where the entry now sits', line === 'The entry now sits under ' + KEYS.staff + '.', line);
	await open(h, 'smt-dictionaries', FILTER);
	await entryRow(h.page, KEYS.muster).locator('summary', { hasText: 'Sit under another entry' }).click();
	await entryRow(h.page, KEYS.muster).getByLabel('Key of the entry it sits under (empty: under none)', { exact: true }).fill(KEYS.wide);
	line = await press(h, entryRow(h.page, KEYS.muster).getByRole('button', { name: 'Move', exact: true }));
	check('and moved back', line === 'The entry now sits under ' + KEYS.wide + '.', line);

	// ---- The same page as an administrator: the buttons.
	console.log('\n== Historical Dictionaries (smtest_admin)');
	check('the page opens', 200 === (await open(a, 'smt-dictionaries', FILTER)));
	row = ((await entryRow(a.page, KEYS.staff).textContent()) || '').replace(/\s+/g, ' ');
	check('an administrator is told to press "Make the usual rules" in the row, and the button is there', row.includes('No rule yet: no memory can be found for this subject. Press Make the usual rules in this row, or write one on Classification Rules.') && (await entryRow(a.page, KEYS.staff).getByRole('button', { name: 'Make the usual rules', exact: true }).count()) === 1, row);
	check('one button offers the usual rules for the 3 entries in the list that have none', (await a.page.getByRole('button', { name: 'Make the usual rules for the 3 entries in this list that have none' }).count()) === 1, await a.page.getByRole('button', { name: /Make the usual rules for/ }).allTextContents());
	await clean(a, 'Historical Dictionaries, administrator');
	await picture(a, 'topical-no-rule');

	line = await press(a, entryRow(a.page, KEYS.staff).getByRole('button', { name: 'Make the usual rules', exact: true }));
	check('"Make the usual rules" in a row: two drafts, and what happens next', line === 'Two draft rules were made for "Quillbrook Staff": one for a memory that names it, and one for a near spelling. A dry run already uses them. A run that files uses them once the entry is approved and the rules are validated: open Classification Rules, look at them, tick them and press "Validate the ticked".', line);
	await open(a, 'smt-dictionaries', FILTER);
	check('that row no longer says "No rule yet", and has no such button', !((await entryRow(a.page, KEYS.staff).textContent()) || '').includes('No rule yet') && (await entryRow(a.page, KEYS.staff).getByRole('button', { name: 'Make the usual rules', exact: true }).count()) === 0);
	line = await press(a, a.page.getByRole('button', { name: 'Make the usual rules for the 2 entries in this list that have none' }));
	check('the button for the rest of the list: rules for 2 entries, and what happens next', line.startsWith('Draft rules were made for 2 entries (4 rules). A dry run already uses them. A run that files uses them once the entries are approved and the rules are validated') && helper('state').rules === 6, [line, helper('state')]);
	await picture(a, 'topical-usual-rules-made');
	await clean(a, 'Historical Dictionaries, after the buttons');

	// ---- Approved, validated, read (outside the browser: those screens are not new).
	const ran = helper('run');
	check('the three entries are approved, their six rules validated, and one job read this check\'s four draft memories', ran.approved === 3 && ran.validated === 6 && ran.job === 'awaiting_review', ran);
	await open(a, 'smt-dictionaries', FILTER);
	check('an approved entry with validated rules says nothing about rules', (await a.page.locator('[data-smt="no-rule"], [data-smt="draft-rules"]').count()) === 0);

	// ---- 2. Historian Review.
	console.log('\n== Historian Review (smtest_historian)');
	check('the page opens', 200 === (await open(h, 'smt-review')));
	await firstCards(h);
	let card = await cardOf(h.page, ran.titles.about);
	let text = card ? ((await card.textContent()) || '').replace(/\s+/g, ' ') : '';
	check('the memory whose PDF is plainly about the subject waits under "Suggested"', !!card, ran.found);
	check('its card says "Partly about this subject" and "Found in the text only"', text.includes('Partly about this subject') && text.includes('Found in the text only'), text.slice(0, 600));
	check('and shows the counts in a sentence', !!card && ((await card.locator('[data-smt="counts"]').textContent().catch(() => '')) || '').trim() === 'Found 12 times in the text, on 6 of 12 PDF pages, and not in the title or the Subject field.', text.slice(0, 900));
	if (card) {
		await card.scrollIntoViewIfNeeded();
	}
	await clean(h, 'Historian Review');
	await picture(h, 'topical-review-partly-about');

	await open(h, 'smt-review');
	await firstCards(h);
	card = await cardOf(h.page, ran.titles.plural);
	text = card ? ((await card.textContent()) || '').replace(/\s+/g, ' ') : '';
	check('"Quillbrook Musters" in a title is found for the subject "Quillbrook Muster", and the card says "plural or singular of a name"', text.includes('Quillbrook Muster') && text.includes('Mainly about this subject') && text.includes('plural or singular of a name'), text.slice(0, 700));
	await picture(h, 'topical-review-plural');
	check('the memory with "Staff Sergeant" has no card: the ruling-out word stopped it', !ran.found.some((f) => Number(f.post_id) === Number(ran.posts.ruled)), ran.found);

	await showTab(h.page, 'Passing mentions');
	card = await cardOf(h.page, ran.titles.once);
	text = card ? ((await card.textContent()) || '').replace(/\s+/g, ' ') : '';
	check('one mention in the text waits under "Passing mentions", with its count', text.includes('A passing mention') && text.includes('Found once in the text, and not in the title or the Subject field.'), text.slice(0, 700));
	await picture(h, 'topical-review-passing-mention');

	// ---- 3. Approve, file, undo.
	await open(h, 'smt-review');
	await firstCards(h);
	card = await cardOf(h.page, ran.titles.about);
	await wake(h.page);
	await card.getByRole('button', { name: 'Approve' }).click();
	line = await told(h.page);
	check('Approve: the text-only result can be approved by a historian, and nothing is filed yet', line.startsWith(`Approved: "${ran.titles.about}" under `) && line.includes('Nothing is filed yet.') && helper('state').links === 0, line);

	const waiting = helper('state');
	if (waiting.others_to_file > 0) {
		note(`Filing was left out: ${waiting.others_to_file} approved results of somebody else wait to be filed on the test site, and the button would file those too.`);
	} else {
		console.log('\n== Rollback (smtest_admin)');
		check('Rollback opens and says that 1 approved result waits', 200 === (await open(a, 'smt-rollback')) && ((await a.page.locator('.smt-page').textContent()) || '').includes('Approved results waiting to be filed: 1'));
		line = await press(a, a.page.getByRole('button', { name: 'File the approved results' }));
		check('File the approved results: one new link', line === 'Filed 1 approved result: 1 new link, 0 were already there. 0 more wait.' && helper('state').links === 1, [line, helper('state')]);
		await picture(a, 'topical-rollback-filed');
		line = await press(a, a.page.locator('table.smt-table tbody tr').first().getByRole('button', { name: 'Undo this batch' }));
		check('Undo this batch: the link is removed again', line === 'The batch was undone: 1 link removed, 0 left alone because they were there before the batch.' && helper('state').links === 0, [line, helper('state')]);
		await clean(a, 'Rollback');
	}

	// ---- 4. The form.
	console.log('\n== The "Suggested subjects" box on the Add a Post page (smtest_historian)');
	await h.open('/add-a-post/');
	await h.page.waitForLoadState('networkidle', { timeout: 20000 }).catch(() => {});
	const box = h.page.locator('[data-smt-suggestions]');
	check('the form opens with the box hidden while nothing is typed', (await h.page.locator('form[data-sm-form="6"]').count()) === 1 && (await box.count()) === 1 && (await box.isHidden()));
	await wake(h.page);
	await h.page.locator('[data-sm-field="67"] input').click();
	await h.page.keyboard.type('SMT test, not sent: our two Quillbrook Musters', { delay: 10 });
	await box.waitFor({ state: 'visible', timeout: 15000 }).catch(() => {});
	const rows = await h.page.$$eval('[data-smt-suggestions] label', (labels) => labels.map((l) => ({ text: l.textContent.replace(/\s+/g, ' ').trim(), ticked: l.querySelector('input').checked, value: l.querySelector('input').value })));
	const offered = rows.find((r) => r.value === KEYS.muster);
	check('after the title is typed, Suggested subjects offers the topical subject "Quillbrook Muster", ticked, found in the title', (await box.isVisible()) && !!offered && offered.ticked === true && offered.text.startsWith('Quillbrook Muster') && offered.text.includes('in the title'), rows);
	await box.scrollIntoViewIfNeeded();
	await clean(h, 'Add a Post');
	await picture(h, 'topical-form-box');
	note('The form was not sent.');
} catch (error) {
	check('the run went to its end', false, String(error && error.stack ? error.stack : error).slice(0, 900));
} finally {
	await end();
}
process.exit(fail ? 1 : 0);
