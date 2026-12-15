/**
 * Removes ONE candidate entry on Historical Dictionaries by clicking, signed in as a historian,
 * and takes a picture before and after at 1440 and 1024 wide.
 *   node wp-content/plugins/scouting-memories-taxonomy/tests/browser/remove-candidate.mjs <entry-key>
 */
import { signedIn } from 'file:///E:/WEB/docs/historical-discovery-system/tests/browser/signed-in.mjs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
const SHOTS = join(dirname(fileURLToPath(import.meta.url)), 'shots');
const key = process.argv[2];
if (!/^[a-z0-9-]+$/.test(key || '')) { console.log('Give the key of the entry.'); process.exit(1); }
const s = await signedIn('smtest_historian');
const page = s.page;
const sleep = (ms) => new Promise((d) => setTimeout(d, ms));
const shot = async (name) => { for (const w of [1440, 1024]) { await page.setViewportSize({ width: w, height: 900 }); await sleep(200); await page.screenshot({ path: join(SHOTS, name + '-historian-' + w + '.png'), fullPage: true }); } await page.setViewportSize({ width: 1440, height: 900 }); };
const row = () => page.locator('table.smt-entries tbody tr').filter({ has: page.locator('td:nth-child(2) > code:nth-of-type(1)', { hasText: new RegExp('^' + key + '$') }) }).first();
try {
	await page.goto(s.base + '/wp-admin/admin.php?page=smt-dictionaries&status=candidate', { waitUntil: 'load' });
	await s.settle();
	console.log('rows before: ' + (await page.locator('table.smt-entries tbody tr').count()) + '; the entry is there: ' + ((await row().count()) === 1));
	await row().locator('summary', { hasText: 'Remove this candidate' }).click();
	await shot('remove-candidate-before');
	await s.press(row().getByRole('button', { name: 'Remove it', exact: true }));
	await page.waitForLoadState('networkidle', { timeout: 15000 }).catch(() => {});
	await sleep(1300);
	console.log('message: ' + ((await page.locator('#wpbody-content .smt-note p').first().textContent().catch(() => '')) || '').trim());
	await page.goto(s.base + '/wp-admin/admin.php?page=smt-dictionaries&status=candidate', { waitUntil: 'load' });
	await s.settle();
	console.log('rows after: ' + (await page.locator('table.smt-entries tbody tr').count()) + '; the entry is there: ' + ((await row().count()) === 1));
	await shot('remove-candidate-after');
	console.log('php errors: ' + JSON.stringify(await s.phpErrors()) + ' problems: ' + JSON.stringify(s.problems));
} finally {
	await s.stop();
}
