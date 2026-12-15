/**
 * Looks at the tab "Candidates" as one test user: the candidate "Conclave", what it shares
 * with the published collections and which of them lists its subject already. A picture at
 * 1440 and 390 wide goes to tests/pictures.
 *   node E:/WEB/worktrees/sm-forms/wp-content/plugins/scouting-memories-analysis/tests/look-candidates.mjs --as=smtest_admin
 * It changes nothing.
 */
import { LABORATORY, check, open, option, picture, signedIn, squash, tally } from './clicks-tools.mjs';

const AS = option('as', 'smtest_historian');
const s = await signedIn(AS);
const page = s.page;
try {
	await open(s, LABORATORY);
	await page.getByLabel('Search the names').fill('conclave');
	await page.keyboard.press('Enter');
	const row = page.locator('button.sma-row').filter({ has: page.getByText('Conclave', { exact: true }) }).first();
	await row.click({ timeout: 30000 });
	await page.waitForSelector('[data-sma="listed-by"]', { timeout: 30000 });
	const said = squash(await page.locator('[data-sma="listed-by"]').innerText());
	check('It says which published collection lists the subject already: ' + said, said === 'A published collection lists this subject already: “Conclaves”.');
	const table = page.locator('table', { hasText: 'Published collection' });
	const rows = Object.fromEntries((await table.locator('tbody tr').all()).length ? await table.locator('tbody tr').evaluateAll((list) => list.map((one) => [...one.cells].map((cell) => cell.textContent.trim()))) : []);
	console.log('  overlap ' + JSON.stringify(rows));
	check('It shares all 47 memories of “Conclaves”, and the collections made of conditions are in the list', rows.Conclaves === '47' && 'Insignia and Memorabilia' in rows && 'Camp Memorabilia' in rows);
	await picture(s, 'candidate-conclave', [1440, 390]);
} finally {
	await s.stop();
}
const result = tally();
console.log(result.failed.length ? `${result.failed.length} of ${result.checks} checks FAILED` : `All ${result.checks} checks passed.`);
process.exit(result.failed.length ? 1 : 0);
