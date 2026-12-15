/**
 * Looks at the tab "Recommended hierarchy" as one test user and presses nothing but the tab:
 * the count line, every line of the tree with its marks, and whether "Create the draft
 * collections" is offered. A picture at 1440 and 1024 wide goes to tests/pictures.
 *   node E:/WEB/worktrees/sm-forms/wp-content/plugins/scouting-memories-analysis/tests/look-hierarchy.mjs --as=smtest_admin
 * It changes nothing.
 */
import { LABORATORY, check, open, option, picture, signedIn, squash, tally } from './clicks-tools.mjs';

const TAB = '[data-sma="hierarchy"]';
const AS = option('as', 'smtest_historian');
const s = await signedIn(AS);
const page = s.page;
try {
	await open(s, LABORATORY);
	await page.getByRole('tab', { name: 'Recommended hierarchy' }).click();
	await page.waitForSelector(`${TAB} [data-sma="tree"] button.sma-row`, { timeout: 60000 });
	const counts = squash(await page.locator('[data-sma="hierarchy-counts"]').innerText());
	const rows = (await page.locator(`${TAB} [data-sma="tree"] button.sma-row`).allInnerTexts()).map(squash);
	const marked = (word) => rows.filter((row) => row.includes(word)).length;
	console.log('  counts  ' + counts);
	for (const row of rows) {
		console.log('  line    ' + row);
	}
	const page_text = squash(await page.locator('.sma-lab').innerText());
	check(`${AS}: the count line says what the collections are now: ` + counts.split('·').pop().trim(), /19 collections made: 19 published\.$/.test(counts) && /23 approved/.test(counts) && !/Herkimer|Kamargo|Camp Russell/.test(page_text));
	check(`${rows.length} lines in the tree: 23 are marked "Published" (the 19 made from here and the four main cards), 23 "Approved"; one is not decided yet; no line for a single name`, rows.length === 43 && marked('Published') === 23 && marked('Approved') === 23);
	check('The 19 approved single jamborees say where they are: 6 shown inside “National Jamborees”, 13 not listed there now', marked('shown inside “National Jamborees”, no collection of its own') === 6 && marked('not listed in “National Jamborees” now: it holds no public memory') === 13);
	check('Every published line shows both numbers and which is which', marked('The scan found') === 23 && marked('visitors see') === 23);
	check('20 lines are kept though the newest scan found too little: ' + counts, squash(await page.locator('[data-sma="kept-count"]').innerText()) === '20');
	const stale = ['made as drafts', 'published already', 'Sent on', 'once lines are approved', 'No line is approved', 'Nothing here is on the website'].filter((words) => page_text.includes(words));
	check('No sentence of the old kind is on the tab (what was true when a button was pressed)', stale.length === 0, stale.join(' | '));
	const button = page.locator('[data-sma="create-drafts"]');
	const offered = await button.count();
	const waits = squash(await page.locator(offered ? `${TAB} .sma-panel:has([data-sma="create-drafts"]) .basis-full` : '[data-sma="drafts-wait"]').innerText().catch(() => ''));
	check('Nothing is offered to be made twice: ' + (offered ? 'the button is there and cannot be pressed' : 'no button') + '. Beside it: ' + waits, (offered ? await button.isDisabled() : true) && (await page.locator('[data-sma="make-again"]').count()) === 0 && /No approved line waits for (one|a draft collection) now\./.test(waits));
	await picture(s, 'hierarchy-final', [1440, 1024, 390]);
	// One line of each kind, opened.
	for (const [key, hook, words] of [
		['council-memories', 'line-collection', /^A collection was made for it from here\. Its collection \(number \d+\) is published: visitors see it\. Open the collection\.$/],
		['order-of-the-arrow', 'line-collection', /^A collection with its name exists: “Order of the Arrow”\. Its collection \(number \d+\) is published: visitors see it\. Open the collection\. No second one is made; the collections under this line go inside that one\.$/],
		['edition-national-jamboree-1937', 'line-shown-inside', /^No collection of its own is made for it: the collection “National Jamborees” lists it as one of its editions, with 1 public memory now\.$/],
		['edition-national-jamboree-1935', 'line-shown-inside', /lists each edition that has a public memory\. This one has none now, so visitors do not see it there\.$/],
		['sections-regions', 'line-numbers', /^The numbers: The newest scan found 47 public memories about it\. Its collection shows visitors the same number now: 47\.$/],
		['national-jamborees', 'line-numbers', /Its collection shows visitors 10 now\. .* 1 memory the scan found is not filed under it\.$/],
		['camp-traditions', 'line-kept', /^The newest scan found 4 public memories about it\. That is fewer than 5, the smallest sub-collection, .* Its collection is published and stays published until a person changes it\.$/],
		['council-district-troop', 'line-numbers', /Its card on the website shows visitors a number too/],
	]) {
		const row = page.locator(`${TAB} button.sma-row[data-key="${key}"]`);
		if (!(await row.count())) {
			check(`The line ${key} is in the tree`, false, (await page.locator(`${TAB} [data-sma="tree"] button.sma-row`).evaluateAll((list) => list.map((one) => one.dataset.key))).join(', '));
			continue;
		}
		await row.first().click();
		await page.waitForSelector(`section[aria-label="The chosen line"] [data-sma="${hook}"]`, { timeout: 30000 });
		const said = squash(await page.locator(`section[aria-label="The chosen line"] [data-sma="${hook}"]`).innerText());
		const whole = squash(await page.locator('section[aria-label="The chosen line"]').innerText());
		check(`${key}: ${said}`, words.test(said) && !/draft collection was made|Approving makes nothing yet/.test(whole), whole.slice(0, 500));
		await picture(s, 'hierarchy-final-' + key, [1440, 390]);
	}
} finally {
	await s.stop();
}
const result = tally();
console.log(result.failed.length ? `${result.failed.length} of ${result.checks} checks FAILED` : `All ${result.checks} checks passed.`);
process.exit(result.failed.length ? 1 : 0);
