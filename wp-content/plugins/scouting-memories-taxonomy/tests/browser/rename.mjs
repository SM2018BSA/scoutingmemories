/**
 * Clicks "Rename" on Historical Dictionaries, as a historian and as an administrator, on
 * throwaway entries of its own (one approved with a filed memory, one candidate), and removes
 * them again. Pictures go to tests/browser/shots/, names beginning "rename-".
 *
 *   node wp-content/plugins/scouting-memories-taxonomy/tests/browser/rename.mjs
 */
import { signedIn, wp } from 'file:///E:/WEB/docs/historical-discovery-system/tests/browser/signed-in.mjs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const SHOTS = join(dirname(fileURLToPath(import.meta.url)), 'shots');
const APPROVED = 'smt-test-r-approved';
const CANDIDATE = 'smt-test-r-candidate';
const sleep = (ms) => new Promise((done) => setTimeout(done, ms));
let pass = 0;
let fail = 0;
function check(what, ok, shown) {
	ok ? pass++ : fail++;
	console.log((ok ? 'PASS  ' : 'FAIL  ') + what + (ok || shown === undefined ? '' : '  => ' + JSON.stringify(shown).slice(0, 900)));
}
// The browser driver sometimes trips over a connection the website has just closed; the request itself goes on.
process.on('uncaughtException', (error) => {
	if (error instanceof TypeError && /valid_from/.test(String(error.message))) return;
	console.error(error);
	process.exit(1);
});
function helper(command) {
	const lines = wp(['--user=smtest_admin', 'eval-file', 'wp-content/plugins/scouting-memories-taxonomy/tests/browser/rename-helper.php', command]).trim().split(/\r?\n/).filter((l) => l.startsWith('{'));
	return JSON.parse(lines.pop());
}
const row = (page, key) => page.locator('table.smt-entries tbody tr').filter({ has: page.locator('td:nth-child(2) > code:nth-of-type(1)', { hasText: new RegExp('^' + key + '$') }) }).first();
async function open(s, slug, query = '') {
	await s.page.goto(s.base + '/wp-admin/admin.php?page=' + slug + query, { waitUntil: 'load' });
	await s.settle();
	await s.page.waitForLoadState('networkidle', { timeout: 15000 }).catch(() => {});
}
/** Opens the line "Rename" in a row and gives back its form. */
async function box(s, key) {
	await open(s, 'smt-dictionaries', '&s=smt-test-r-');
	await row(s.page, key).locator('summary', { hasText: /^Rename$/ }).click();
	return row(s.page, key).locator('details').filter({ has: s.page.locator('summary', { hasText: /^Rename$/ }) });
}
async function rename(s, key, name, keep = true) {
	const form = await box(s, key);
	await form.getByLabel('The name of this entry').fill(name);
	if (!keep) await form.getByLabel('Keep the old name as another name').uncheck();
	await s.press(form.getByRole('button', { name: 'Save', exact: true }));
	await s.page.waitForLoadState('networkidle', { timeout: 15000 }).catch(() => {});
	await sleep(1000);
	return ((await s.page.locator('#wpbody-content .smt-note p').first().textContent().catch(() => '')) || '').trim();
}
async function shot(s, name) {
	for (const width of [1440, 1024]) {
		await s.page.setViewportSize({ width, height: 900 });
		await sleep(250);
		await s.page.screenshot({ path: join(SHOTS, `rename-${name}-${width}.png`), fullPage: true });
		const over = await s.page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
		check(`picture "rename-${name}" at ${width}: nothing runs off the side`, over <= 0, over);
		const out = await s.page.evaluate(() => [...document.querySelectorAll('td.smt-buttons .button')].filter((b) => b.offsetParent && b.getBoundingClientRect().right > b.closest('td').getBoundingClientRect().right + 0.5).map((b) => b.textContent));
		check(`picture "rename-${name}" at ${width}: every button stays inside its column`, out.length === 0, out);
	}
	await s.page.setViewportSize({ width: 1440, height: 900 });
}
async function clean(s, who) {
	const php = await s.phpErrors();
	check(who + ': no PHP warning, no script error, no failed request', php.length === 0 && s.problems.length === 0, { php, problems: s.problems });
}

const set = helper('setup');
check('set up: a throwaway approved entry with one filed memory, a candidate and a third entry', set.memory > 0, set);
const before = helper('state');
check('Discovery counts the one filed memory', before.stays.discovery === 1, before);
let s;
try {
	s = await signedIn('smtest_historian');
	let form = await box(s, CANDIDATE);
	check('Rename shows the present name, and the tick for keeping it is on', (await form.getByLabel('The name of this entry').inputValue()) === 'Quillbrook Canoe Race' && (await form.getByLabel('Keep the old name as another name').isChecked()));
	await shot(s, 'box');
	let line = await rename(s, CANDIDATE, 'Quillbrook Paddle Race');
	check('a historian renames a candidate', line === `The entry is now named "Quillbrook Paddle Race". Its key is still ${CANDIDATE}, and what is filed under it stays filed. "Quillbrook Canoe Race" is kept as another name.`, line);
	const text = ((await row(s.page, CANDIDATE).textContent()) || '');
	check('the row shows the new name, the old one under Other names, and the same key', text.includes('Quillbrook Paddle Race') && /Other names: ?Quillbrook Canoe Race/.test(text) && text.includes(CANDIDATE), text.slice(0, 400));
	await shot(s, 'done');
	line = await rename(s, CANDIDATE, '   ');
	check('a name of spaces only is refused', line === 'The entry needs a name.', line);
	form = await box(s, CANDIDATE);
	await form.getByLabel('The name of this entry').fill('');
	await form.getByRole('button', { name: 'Save', exact: true }).click();
	check('an empty box is not sent', await form.getByLabel('The name of this entry').evaluate((input) => !input.checkValidity()));
	line = await rename(s, CANDIDATE, 'quillbrook bonfire');
	check('a name another entry has is refused and names that entry', line === 'Nothing was changed: the dictionary already has an entry named "Quillbrook Bonfire" (key smt-test-r-other). Use that entry.', line);
	await shot(s, 'refused');
	check('the refusals changed nothing', helper('state').candidate.canonical_name === 'Quillbrook Paddle Race');
	await clean(s, 'the historian');
	await s.stop();

	s = await signedIn('smtest_admin');
	line = await rename(s, APPROVED, "Quillbrook Sailors' & Rowers' Regatta");
	check('an approved entry is renamed, with an apostrophe and an & in the name', line === `The entry is now named "Quillbrook Sailors' & Rowers' Regatta". Its key is still ${APPROVED}, and what is filed under it stays filed. "Quillbrook Regatta" is kept as another name.`, line);
	line = await rename(s, APPROVED, 'Quillbrook Lake Regatta', false);
	check('with the tick taken off, the page says the old name was not kept', line.endsWith(`"Quillbrook Sailors' & Rowers' Regatta" was not kept as another name.`), line);
	const after = helper('state');
	check('the new name is on the entry and on its subject; only the kept name is another name', after.approved.canonical_name === 'Quillbrook Lake Regatta' && after.term_name === 'Quillbrook Lake Regatta' && JSON.stringify(after.approved.aliases) === '["Quillbrook Regatta"]', after);
	check('the subject, the filed memory, its rules and Discovery\'s count are as they were', JSON.stringify(after.stays) === JSON.stringify(before.stays), [before.stays, after.stays]);
	await open(s, 'smt-taxonomy');
	const tree = ((await s.page.locator('#wpbody-content').textContent()) || '').replace(/\s+/g, ' ');
	check('Taxonomy Manager shows the new name with its one memory', /Quillbrook Lake Regatta.{0,60}1 memory/.test(tree), tree.slice(-700));
	await shot(s, 'taxonomy-manager');
	await clean(s, 'the administrator');
} catch (error) {
	check('the test ran to its end', false, String(error.stack || error));
} finally {
	await s?.stop();
	const end = helper('clean');
	check('end: everything of this test is removed, and the real entries are as they were', end.as_found && end.real_entries_same, end);
}
console.log(`\n${pass} passed, ${fail} failed\n\n${fail ? fail + ' CHECKS FAILED' : 'ALL CHECKS PASSED'}`);
process.exit(fail ? 1 : 0);
