/**
 * One click as smtest_historian on an approved line whose subject is in the historical
 * dictionary while its rule is not: the line says who makes the rule, shows "Propose its
 * subject and rule to the historical dictionary", and the press answers that the rule was
 * not added. Nothing is added to the dictionary: the subject is there, and a historian may
 * not add rules.
 *   node E:/WEB/worktrees/sm-forms/wp-content/plugins/scouting-memories-analysis/tests/clicks-rule-note.mjs
 */
import { LABORATORY, check, open, option, picture, signedIn, squash, tally } from './clicks-tools.mjs';

const TAB = '[data-sma="hierarchy"]';
const DETAIL = 'section[aria-label="The chosen line"]';
const KEY = option('line', 'conclaves'); // --line=another-key: its subject is then proposed for real.
const FIRST = KEY !== 'conclaves';
const s = await signedIn('smtest_historian');
const page = s.page;
try {
	await open(s, LABORATORY);
	await page.getByRole('tab', { name: 'Recommended hierarchy' }).click();
	await page.waitForSelector(TAB, { timeout: 60000 });
	await page.locator(`${TAB} button.sma-row[data-key="${KEY}"]`).first().click();
	await page.waitForTimeout(1500);
	const detail = squash(await page.locator(DETAIL).innerText());
	const NOTE = 'The rule that finds its memories is not in the historical dictionary yet. An administrator or a manager makes it on Historical Dictionaries.';
	if (/Its subject "[a-z0-9-]+" is approved in the historical dictionary/.test(detail)) {
		// The subject is approved: its rules are the dictionary's own business, and nothing is left to propose.
		check('The subject is approved in the dictionary: the line says so, and no longer says a rule is missing', !detail.includes(NOTE), detail.slice(0, 600));
		check('Nothing is offered to be proposed twice', (await page.locator(`${DETAIL} [data-sma="propose"]`).count()) === 0);
		await picture(s, 'hierarchy-rule-note');
	} else {
		check('The line says the rule is not there yet and who makes it', FIRST || detail.includes(NOTE), detail.slice(0, 600));
		check('The button to propose is there', (await page.locator(`${DETAIL} [data-sma="propose"]`).count()) === 1);
		await picture(s, 'hierarchy-rule-note');
		await page.locator(`${DETAIL} [data-sma="propose"]`).click();
		await page.waitForFunction(() => { const now = document.querySelector('[data-sma="hierarchy-message"]')?.textContent ?? ''; return now !== '' && !/Please wait/.test(now); }, null, { timeout: 60000 });
		const said = squash(await page.locator('[data-sma="hierarchy-message"]').innerText());
		check('The press answers: ' + said, /^Its subject “[a-z0-9-]+” was proposed to the historical dictionary as a candidate entry\./.test(said) && (FIRST || said === `Its subject “${KEY}” was proposed to the historical dictionary as a candidate entry. The rule that finds its memories was not: a historian may add subjects, not rules. An administrator or a manager makes the rule on Historical Dictionaries.`));
		await picture(s, 'hierarchy-rule-refused');
	}
} finally {
	await s.stop();
}
const result = tally();
console.log(result.failed.length ? `${result.failed.length} of ${result.checks} checks FAILED` : `All ${result.checks} checks passed.`);
process.exit(result.failed.length ? 1 : 0);
