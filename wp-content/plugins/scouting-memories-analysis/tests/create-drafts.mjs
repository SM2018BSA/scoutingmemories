/**
 * Presses "Create the draft collections" FOR REAL, by clicking, as smtest_admin (--as=another
 * test login shows what that person sees; without the right there is no button to press). It is not
 * a test: the drafts stay. Run it only when the master architect says so.
 *   node E:/WEB/worktrees/sm-forms/wp-content/plugins/scouting-memories-analysis/tests/create-drafts.mjs
 * It prints the question the button asks and the answer of the screen, and takes pictures of
 * the answer and of the tab afterwards (tests/pictures, hierarchy-drafts-made and -after).
 */
import { LABORATORY, heading, open, option, picture, signedIn, squash } from './clicks-tools.mjs';

const TAB = '[data-sma="hierarchy"]';
const MESSAGE = '[data-sma="hierarchy-message"]';
const WHO = option('as', 'smtest_admin'); // An administrator makes the draft collections; a historian sees one line in place of the button.
const s = await signedIn(WHO);
const page = s.page;
const questions = [];
page.on('dialog', (dialog) => {
	questions.push(dialog.message());
	void dialog.accept();
});
try {
	await open(s, LABORATORY);
	await page.getByRole('tab', { name: 'Recommended hierarchy' }).click();
	await page.waitForSelector(TAB, { timeout: 60000 });
	heading('Before: ' + squash(await page.locator('[data-sma="hierarchy-counts"]').innerText()));
	if ((await page.locator('[data-sma="create-drafts"]').count()) === 0) {
		console.log('NO BUTTON for ' + WHO + '. In its place: ' + squash(await page.locator('[data-sma="drafts-wait"]').innerText().catch(() => '(nothing)')));
		await picture(s, 'hierarchy-drafts-wait');
		await s.stop();
		process.exit(0);
	}
	await page.locator('[data-sma="create-drafts"]').click();
	await page.waitForFunction((message) => {
		const now = document.querySelector(message)?.textContent ?? '';
		return now !== '' && !/Please wait/.test(now);
	}, MESSAGE, { timeout: 300000 });
	await page.waitForTimeout(500);
	console.log('ASKED ' + JSON.stringify(questions));
	console.log('SAID ' + squash(await page.locator(MESSAGE).innerText()));
	await picture(s, 'hierarchy-drafts-made');
	await page.reload();
	await page.getByRole('tab', { name: 'Recommended hierarchy' }).click();
	await page.waitForSelector(TAB, { timeout: 60000 });
	await page.waitForTimeout(1500);
	heading('After: ' + squash(await page.locator('[data-sma="hierarchy-counts"]').innerText()));
	await picture(s, 'hierarchy-drafts-after');
} finally {
	await s.stop();
}
