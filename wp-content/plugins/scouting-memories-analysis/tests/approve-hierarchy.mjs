/**
 * Approves the recommended hierarchy FOR REAL, by clicking, as the test user smtest_historian
 * (no password is typed, read or stored: Session 0's helper opens a one-hour session and ends
 * it again). It is not a test: it leaves every approval in place.
 *
 * Run it only when the master architect says so, and when nobody else is working in the
 * historical dictionary:
 *   node E:/WEB/worktrees/sm-forms/wp-content/plugins/scouting-memories-analysis/tests/approve-hierarchy.mjs
 *
 * What it clicks: the tab "Recommended hierarchy"; then every line of the tree, top to bottom;
 * on each line that shows "Approve" it presses it and writes down what the screen answered.
 * A line that needs a new subject proposes that subject and its rule to the real historical
 * dictionary. It never presses "Create the draft collections".
 *
 * It prints one line of JSON per pressed line and takes one picture of the tab, 1440 wide
 * (tests/pictures/smtest_historian-hierarchy-all-approved-1440.png).
 */
import { LABORATORY, heading, open, picture, signedIn, squash } from './clicks-tools.mjs';

const TAB = '[data-sma="hierarchy"]';
const MESSAGE = '[data-sma="hierarchy-message"]';
const DETAIL = 'section[aria-label="The chosen line"]';
const text = async (page, selector) => squash(await page.locator(selector).first().innerText().catch(() => ''));

const s = await signedIn('smtest_historian');
const page = s.page;
const questions = [];
page.on('dialog', (dialog) => {
	questions.push(dialog.message());
	void dialog.accept();
});

let pressed = 0;
let failed = 0;
try {
	await open(s, LABORATORY);
	await page.getByRole('tab', { name: 'Recommended hierarchy' }).click();
	await page.waitForSelector(TAB, { timeout: 60000 });
	heading('Before: ' + (await text(page, '[data-sma="hierarchy-counts"]')));
	const keys = await page.locator(`${TAB} [data-sma="tree"] button.sma-row`).evaluateAll((rows) => rows.map((row) => row.getAttribute('data-key')));
	for (const key of keys) {
		await page.locator(`${TAB} [data-sma="tree"] button.sma-row[data-key="${key}"]`).first().click();
		await page.waitForFunction(([tab, wanted]) => document.querySelector(`${tab} button.sma-row[data-key="${wanted}"]`)?.getAttribute('aria-current') === 'true', [TAB, key], { timeout: 30000 });
		await page.waitForTimeout(700);
		const title = await text(page, `${DETAIL} [data-sma="line-title"]`);
		if ((await page.locator(`${DETAIL} [data-sma="approve"]`).count()) === 0) {
			console.log(JSON.stringify({ key, title, pressed: false }));
			continue;
		}
		const was = questions.length;
		const earlier = await text(page, MESSAGE);
		await page.locator(`${DETAIL} [data-sma="approve"]`).first().click();
		await page.waitForFunction(([message, name, old]) => {
			const now = (document.querySelector(message)?.textContent ?? '').replace(/\s+/g, ' ').trim();
			return now !== '' && !/Please wait/.test(now) && (now.includes(name) || now !== old);
		}, [MESSAGE, title, earlier], { timeout: 120000 }).catch(() => {});
		await page.waitForTimeout(300);
		const said = await text(page, MESSAGE);
		const ok = said.startsWith('Approved');
		pressed += 1;
		failed += ok ? 0 : 1;
		console.log(JSON.stringify({ key, title, pressed: true, ok, said, asked: questions.slice(was) }));
	}
	heading('After: ' + (await text(page, '[data-sma="hierarchy-counts"]')));
	await page.setViewportSize({ width: 1440, height: 900 });
	await page.locator(`${TAB} [data-sma="tree"] button.sma-row`).first().click();
	await page.waitForTimeout(800);
	await picture(s, 'hierarchy-all-approved');
} finally {
	await s.stop();
}
console.log(`\n${pressed} lines pressed, ${failed} did not answer "Approved".`);
process.exit(failed ? 1 : 0);
