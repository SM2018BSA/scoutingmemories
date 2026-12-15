/**
 * The short click-through of the tab "Recommended hierarchy" in the Card Discovery
 * Laboratory, in a real, signed-in browser, as the test user smtest_historian (no password
 * is typed, read or stored: Session 0's helper opens a one-hour session and ends it again).
 *
 * One command (the test site on this PC must be running, and a scan must have finished):
 *   node E:/WEB/worktrees/sm-forms/wp-content/plugins/scouting-memories-analysis/tests/clicks-hierarchy.mjs
 *
 * What it clicks: the tab; "How a recommendation is reached"; a line and what it shows; a
 * line that needs a fact of the index of names; "Add a recommendation of my own" (first with
 * no title, then filled in); on that line "Approve", "Take the approval back", "Not now" and
 * "Take “Not now” back"; "Remove my recommendation".
 *
 * Every decision is made on the line the run adds itself ("SMA test: ..."), which needs no
 * new subject, so the run works beside whatever is approved, sent on or published on the
 * site and changes none of it; nothing is proposed to the historical dictionary. A historian
 * is not offered "Create the draft collections": the run checks the line shown in its place.
 * (The real press is in tests/discovery-tree-handoff.php, with drafts that are removed again.)
 *
 * What it leaves: nothing. The decision is taken back and the line is removed by clicking;
 * the end compares this plugin's own data with what was there at the start.
 * Pictures at 1440 and 1024 wide go to tests/pictures (or --pictures=E:/a/folder).
 *
 * The exit code is 0 when every check passed.
 */
import { LABORATORY, check, clean, heading, numberIn, open, picture, signedIn, squash, state, tally, wp } from './clicks-tools.mjs';

const TAB = '[data-sma="hierarchy"]';
const MESSAGE = '[data-sma="hierarchy-message"]';
const DETAIL = 'section[aria-label="The chosen line"]';
const OWN = 'SMA test: photographs of the largest lodge';

const text = async (page, selector) => squash(await page.locator(selector).first().innerText().catch(() => ''));

/** Presses something on the tab and waits for the answer that replaces "Please wait". */
async function press(page, selector) {
	await page.locator(selector).first().click();
	await page.waitForFunction((message) => {
		const now = document.querySelector(message)?.textContent ?? '';
		return now !== '' && !/Please wait/.test(now);
	}, MESSAGE, { timeout: 60000 });
	await page.waitForTimeout(200);
	return text(page, MESSAGE);
}

async function choose(page, key) {
	await page.locator(`${TAB} button.sma-row[data-key="${key}"]`).first().click();
	await page.waitForFunction(([detail, title]) => (document.querySelector(detail + ' [data-sma="line-title"]')?.textContent ?? '') !== title, [DETAIL, ''], { timeout: 30000 });
	await page.waitForTimeout(400);
}

const chips = (page, key) => page.locator(`${TAB} button.sma-row[data-key="${key}"] .sma-chip`).allInnerTexts();
const counts = async (page) => {
	const line = await text(page, '[data-sma="hierarchy-counts"]');
	const of = (words) => numberIn((line.match(new RegExp('([\\d,]+) ' + words)) ?? ['', '0'])[1]);
	return { line, recommended: of('recommended'), approved: of('approved'), made: (line.match(/([\d,]+) collections? made: [^·]*\./) ?? ['No collection made from here yet.'])[0], waits: of('waiting for the list of names') };
};

const before = state();
const discovery = wp(['eval', 'echo \\ScoutingMemories\\Analysis\\Plugin::services()->discovery_api()->reported_version();']).trim().split(/\r?\n/).pop();
const s = await signedIn('smtest_historian');
const page = s.page;
const questions = [];
page.on('dialog', (dialog) => {
	questions.push(dialog.message());
	void dialog.accept();
});

try {
	heading('The tab "Recommended hierarchy" as smtest_historian');
	await open(s, LABORATORY);
	await page.getByRole('tab', { name: 'Recommended hierarchy' }).click();
	await page.waitForSelector(TAB, { timeout: 60000 });
	const first = await counts(page);
	check('The tab opens and counts its lines: ' + first.line, first.recommended > 0);
	const mains = await page.locator(`${TAB} [data-sma="tree"] button.sma-row[data-depth="0"] .font-semibold`).allInnerTexts();
	check('The four main cards are at the top of the tree: ' + mains.map(squash).join(', '), ['Council, District and Troop Memories', 'Order of the Arrow', 'Summer Camp Memories', 'National Jamborees'].every((title) => mains.map(squash).includes(title)));
	// "Waits for the list of names" is shown only while Discovery does not give that list.
	for (const [hook, title] of [['not-enough', 'Not enough yet'], ...(first.waits > 0 ? [['waits', 'Waits for the list of names']] : []), ['missing', 'Data that is missing'], ['seen', 'Seen often by the scan, not recommended']]) {
		check(`The list "${title}" is there, with lines`, (await page.locator(`${TAB} [data-sma="${hook}"] button.sma-row`).count()) > 0 && (await page.locator(`${TAB} h3`, { hasText: title }).count()) === 1);
	}
	const account = await text(page, '[data-sma="account"]');
	check('The memories with no council, camp or lodge are accounted for: ' + account.slice(0, 150), /^Memories with no council, camp or lodge/i.test(account) && /carry no council, no camp and no lodge/.test(account) && /under none/.test(account));
	await picture(s, 'hierarchy');

	await page.locator(`${TAB} summary`, { hasText: 'How a recommendation is reached' }).click();
	check('"How a recommendation is reached" opens the rules, in plain words', (await page.locator('[data-sma="rules"] li').count()) >= 8 && (await page.locator('[data-sma="rules"]').isVisible()));
	await picture(s, 'hierarchy-rules');
	await page.locator(`${TAB} summary`, { hasText: 'How a recommendation is reached' }).click();

	heading('A line and what it shows');
	await choose(page, 'lodge-memories');
	const detail = await text(page, DETAIL);
	check('"Lodge Memories" shows its title, how it would be shown and its number of public memories', (await text(page, `${DETAIL} [data-sma="line-title"]`)) === 'Lodge Memories' && numberIn(await text(page, `${DETAIL} [data-sma="line-count"]`)) > 0 && /How it would be shown|shown/i.test(detail), detail.slice(0, 300));
	const memories = await page.locator(`${DETAIL} [data-sma="line-memories"] li`).count();
	check(`It lists the memories that support it, 20 at most (${memories})`, memories > 0 && memories <= 20);
	check('It says what it still needs', (await text(page, `${DETAIL} [data-sma="line-needs"]`)) !== '');
	await picture(s, 'hierarchy-line');

	let said = '';
	heading('A line that needs a fact of the index of names');
	await choose(page, 'active-former-councils');
	const fact = await text(page, DETAIL);
	if (first.waits > 0) {
		check('"Active and Former Councils" cannot be approved, and says what it waits for', (await page.locator(`${DETAIL} [data-sma="approve"]`).count()) === 0 && /It cannot be approved: Scouting Memories Discovery has not given the list of names it needs yet\./.test(fact) && /records for each council whether it is active today/.test(fact), fact.slice(0, 400));
		await picture(s, 'hierarchy-waits');
	} else {
		check('"Active and Former Councils" is examined through Discovery\'s list: both groups with their names and memories, and it is recommended', /Active today: [\d,]+ names, [\d,]+ public memories\. No longer active: [\d,]+ names, [\d,]+ public memories\./.test(fact) && (await page.locator(`${DETAIL} .sma-chip`, { hasText: 'Recommended' }).count()) >= 1, fact.slice(0, 600));
		await picture(s, 'hierarchy-index-fact');
		await choose(page, 'lodge-memories');
		check('"Lodge Memories" says how many lodges are on record, apart from its number', /[\d,]+ lodges are on record; [\d,]+ of them have at least one public memory\./.test(await text(page, DETAIL)));
	}

	heading('Add a recommendation of my own');
	await page.locator('[data-sma="add-own"]').click();
	await page.waitForSelector('[data-sma="manual-form"]');
	said = await press(page, '[data-sma="manual-add"]');
	check('With no title it is refused, and the answer names the box: ' + said, /“Title”|"Title"/.test(said) && (await page.locator(MESSAGE).getAttribute('data-kind')) === 'error' && (await page.locator('[data-sma="manual-form"]').isVisible()));
	await page.fill('[data-sma="manual-title"]', OWN);
	await page.selectOption('[data-sma="manual-parent"]', 'lodge-memories');
	await page.selectOption('[data-sma="manual-mode"]', 'content_listing');
	await page.locator('[data-sma="manual-kind"]').nth(0).selectOption('lodge');
	// The lodge with the most memories: the list is by name, each with its number.
	const lodge = await page.locator('[data-sma="manual-term"]').nth(0).locator('option').evaluateAll((options) => options
		.map((option) => ({ value: option.value, memories: Number((option.textContent.match(/\(([\d,]+)\)\s*$/) ?? [0, '0'])[1].replace(/,/g, '')) }))
		.sort((a, b) => b.memories - a.memories)[0].value);
	await page.locator('[data-sma="manual-term"]').nth(0).selectOption(lodge);
	await page.getByRole('button', { name: 'Add a condition' }).click();
	await page.locator('[data-sma="manual-kind"]').nth(1).selectOption('category');
	await page.locator('[data-sma="manual-term"]').nth(1).selectOption('photographs');
	await picture(s, 'hierarchy-own-form');
	said = await press(page, '[data-sma="manual-add"]');
	const own = await page.locator(`${TAB} [data-sma="tree"] button.sma-row`, { hasText: OWN }).first();
	const ownKey = await own.getAttribute('data-key').catch(() => '');
	check('"Add it": ' + said, said.startsWith(`Added “${OWN}” as a recommendation of your own.`) && /public memories are about it\. It is not approved yet/.test(said) && numberIn(said.split('own.')[1]) > 0);
	check('It is in the tree under "Lodge Memories", marked "added by a historian", and opened', !!ownKey && /added by a historian/.test(squash(await own.innerText())) && (await own.getAttribute('data-depth')) === '2' && (await text(page, `${DETAIL} [data-sma="line-title"]`)) === OWN);
	check('The form is closed again', (await page.locator('[data-sma="manual-form"]').count()) === 0);
	await picture(s, 'hierarchy-own');

	// Every decision of this run is made on the line just added, so the run works beside
	// whatever is approved, sent on or published on the site, and changes none of it.
	heading('Approve, and take it back');
	said = await press(page, `${DETAIL} [data-sma="approve"]`);
	check('"Approve": ' + said, said === `Approved: “${OWN}”. Nothing is made until an administrator presses “Create the draft collections”.`);
	check('The line carries "Approved" in the tree, and the count says one more approved', (await chips(page, ownKey)).map(squash).includes('Approved') && (await counts(page)).approved === first.approved + 1);
	check('The message is on the page, where the person looks', await page.locator(MESSAGE).isVisible());
	await picture(s, 'hierarchy-approved');

	heading('The draft collections are an administrator\'s to make');
	check('A historian is not offered "Create the draft collections"', (await page.locator('[data-sma="create-drafts"]').count()) === 0);
	const waiting = await text(page, '[data-sma="drafts-wait"]');
	check('In its place: ' + waiting, waiting === 'The approved lines wait for an administrator, who makes the draft collections here.');
	await picture(s, 'hierarchy-drafts-wait');

	said = await press(page, `${DETAIL} [data-sma="take-back"]`);
	check('"Take the approval back": ' + said, said === `The decision about “${OWN}” was taken back. It is not decided again.` && (await counts(page)).approved === first.approved);

	heading('Not now, and take it back');
	said = await press(page, `${DETAIL} [data-sma="not-now"]`);
	check('"Not now": ' + said, said === `Not now: “${OWN}”. It stays that way on later scans until you take it back.` && (await chips(page, ownKey)).map(squash).includes('Not now'));
	said = await press(page, `${DETAIL} [data-sma="take-back"]`);
	check('"Take “Not now” back": ' + said, said === `The decision about “${OWN}” was taken back. It is not decided again.` && !(await chips(page, ownKey)).map(squash).includes('Not now'));

	heading('Putting everything back by clicking');
	const asked = questions.length;
	said = await press(page, `${DETAIL} [data-sma="remove"]`);
	check('"Remove my recommendation" asks first, then: ' + said, questions.length === asked + 1 && questions[asked].startsWith(`Remove your recommendation “${OWN}”?`) && said === `Removed your recommendation “${OWN}”. Nothing on the website was changed.` && (await page.locator(`${TAB} button.sma-row`, { hasText: OWN }).count()) === 0);
	const last = await counts(page);
	check('The tab counts its lines as at the start: ' + last.line, last.line === first.line);
	// The refusal above (no title) is an answer, not a fault.
	await clean(s, 'The tab, after everything that was pressed', /http 400 POST .*\/hierarchy\/manual$/);

	heading('At 1024 wide the chosen line is below the tree');
	await page.setViewportSize({ width: 1000, height: 900 });
	await choose(page, 'conclaves');
	check('A link "Back to the hierarchy" is shown above the chosen line', await page.locator(`${DETAIL} a`, { hasText: 'Back to the hierarchy' }).isVisible());
	await page.setViewportSize({ width: 1440, height: 900 });
} catch (error) {
	check('The click-through ran to its end', false, error.stack ?? String(error));
	await s.page.screenshot({ path: 'E:/WEB/worktrees/sm-forms/wp-content/plugins/scouting-memories-analysis/tests/pictures/hierarchy-stopped-here.png', fullPage: true }).catch(() => {});
} finally {
	await s.stop();
}

heading('After the run');
const after = state();
check('This plugin holds the same decisions and hand-written recommendations as before the run', after.decisions === before.decisions && after.manual === before.manual, JSON.stringify({ before: [before.decisions, before.manual], after: [after.decisions, after.manual] }));

const { checks, failed, droppedConnections } = tally();
console.log(droppedConnections ? `\n(The web server dropped ${droppedConnections} connection(s) of other plugins' files; those pages were loaded again.)` : '');
if (failed.length) {
	console.log(`${failed.length} of ${checks} checks FAILED:\n  ` + failed.join('\n  '));
	process.exit(1);
}
console.log(`All ${checks} checks passed.`);
process.exit(0);
