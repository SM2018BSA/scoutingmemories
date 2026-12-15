/**
 * Step C5 of the corrective work, done by clicking in a signed-in browser on the local test
 * website: the nine topical subjects get their names corrected, are approved, get their rules,
 * and the rules are validated. Not a check that cleans up after itself: it is the real work,
 * done once. Each part says what the page answered.
 *
 *   node wp-content/plugins/scouting-memories-taxonomy/tests/browser/c5.mjs names|approve|rules|validate
 */
import { signedIn, wp } from 'file:///E:/WEB/docs/historical-discovery-system/tests/browser/signed-in.mjs';
import { mkdirSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const SHOTS = join(dirname(fileURLToPath(import.meta.url)), 'shots');
mkdirSync(SHOTS, { recursive: true });
const sleep = (ms) => new Promise((done) => setTimeout(done, ms));
const part = process.argv[2];
// The browser driver sometimes trips over a connection the website has just closed; the request itself goes on.
process.on('uncaughtException', (error) => {
	if (error instanceof TypeError && /valid_from/.test(String(error.message))) {
		return;
	}
	console.error(error);
	process.exit(1);
});

export const NINE = ['awards-and-recognition', 'camporees-and-local-events', 'camp-publications', 'camp-staff-memories', 'camp-traditions', 'conclaves', 'national-conferences', 'sections-and-regions', 'troop-and-unit-memories'];

const ROUND = process.argv[3] || '1';
const NAMES = ROUND === '2' ? {
	// After the first dry run: words that found lodge newsletters and council yearbooks as camp publications,
	// and award ceremonies as camp traditions.
	'camp-publications': { away: ['Newsletter', 'Newsletters', 'Yearbook', 'Brochure', 'Brochures'], add: [] },
	'camp-traditions': { away: [], add: [], out: ['Award', 'Awards', 'Recognition', 'Conclave'] },
} : {
	'troop-and-unit-memories': { away: ['Pack', 'Packs', 'Crew', 'Ship', 'Unit'], add: ['Cub Pack', 'Sea Scout Ship', 'Venturing Crew', 'Explorer Posts'] },
	'sections-and-regions': { away: ['Section', 'Region'], add: ['Section Chief', 'Section Officers'] },
	'camp-staff-memories': { away: ['Staff'], add: [] },
	'camp-traditions': { away: ['Ceremony', 'Ceremonies'], add: [] },
	'camp-publications': { away: ['Handbook'], add: [] },
};

// The rules that say what the usual rules cannot: an everyday word counts only with a camp.
const CAMP = { type: 'The memory has this tag', value: 'camp:*' };
const RULES = ROUND === '5' ? [
	// After the real run: lodge newsletters full of the word "ceremony" came up as partly about Camp
	// Traditions. The word now counts only in the title or the Subject field of a memory that has a camp.
	{ entry: 'camp-traditions', name: 'ceremony-at-a-camp', change: true, any: [{ type: 'These exact words', value: 'Ceremony\nCeremonies', where: 'title' }, { type: 'These exact words', value: 'Ceremony\nCeremonies', where: 'subject' }], all: [CAMP] },
] : ROUND === '4' ? [
	// After the second dry run: a camp tag on the memory did not tell a camp's newsletter from a lodge's
	// (most memories have a camp), so the word must stand near the word Camp. And a section's code
	// (NE-7B) is looked for by itself, so that "NE-7B Section Conclave" is not claimed by two subjects.
	{ entry: 'camp-publications', name: 'papers-at-a-camp', retire: true },
	{ entry: 'camp-publications', name: 'handbook-at-a-camp', retire: true },
	{ entry: 'camp-publications', name: 'papers-near-camp', any: [{ type: 'These words near those words', value: 'Newsletter\nNewsletters\nYearbook\nYearbooks\nBrochure\nBrochures\nHandbook\nHandbooks', with: 'Camp\nCamps', distance: 6 }] },
	{ entry: 'sections-and-regions', name: 'numbered', change: true, any: [{ type: 'A pattern', value: '\\bRegion\\s+(?:\\d{1,2}|[IVX]{1,4}|One|Two|Three|Four|Five|Six|Seven|Eight|Nine|Ten|Eleven|Twelve)\\b\n\\bSection\\s+(?:[A-Z]{1,2}-?\\d{1,2}[A-Z]?|[IVX]{1,3}-?[A-Z])\\b\n\\b(?:NE|SR|C|W|E|G)-\\d{1,2}[A-Z]\\b\n\\bArea\\s+[IVX]{1,3}-?[A-Z]\\b' }] },
] : ROUND === '3' ? [
	{ entry: 'camp-publications', name: 'near-spelling', change: true, base: 30, any: [{ type: 'These words, allowing a misspelling', value: 'Camp Publications\nLeaders Guide\nCamp Guide' }] },
] : ROUND === '2' ? [
	{ entry: 'camp-publications', name: 'papers-at-a-camp', all: [{ type: 'These exact words', value: 'Newsletter\nNewsletters\nYearbook\nYearbooks\nBrochure\nBrochures' }, CAMP] },
	{ entry: 'sections-and-regions', name: 'numbered', change: true, any: [{ type: 'A pattern', value: '\\bRegion\\s+(?:\\d{1,2}|[IVX]{1,4}|One|Two|Three|Four|Five|Six|Seven|Eight|Nine|Ten|Eleven|Twelve)\\b\n\\bSection\\s+(?:[A-Z]{1,2}-?\\d{1,2}[A-Z]?|[IVX]{1,3}-?[A-Z])\\b\n\\b[A-Z]{1,2}-\\d{1,2}[A-Z]?\\s+Section\\b\n\\bArea\\s+[IVX]{1,3}-?[A-Z]\\b' }] },
] : [
	{ entry: 'camp-staff-memories', name: 'staff-at-a-camp', all: [{ type: 'These exact words', value: 'Staff' }, CAMP] },
	{ entry: 'camp-staff-memories', name: 'staff-near-camp', any: [{ type: 'These words near those words', value: 'Staff', with: 'Camp\nCamps', distance: 5 }] },
	{ entry: 'camp-traditions', name: 'ceremony-at-a-camp', all: [{ type: 'These exact words', value: 'Ceremony\nCeremonies' }, CAMP] },
	{ entry: 'camp-publications', name: 'handbook-at-a-camp', all: [{ type: 'These exact words', value: 'Handbook\nHandbooks' }, CAMP] },
	{ entry: 'sections-and-regions', name: 'numbered', any: [{ type: 'A pattern', value: '\\bRegion\\s+(?:\\d{1,2}|[IVX]{1,4}|One|Two|Three|Four|Five|Six|Seven|Eight|Nine|Ten|Eleven|Twelve)\\b\n\\bSection\\s+[A-Z]{1,2}-?\\d{1,2}[A-Z]?\\b' }] },
];

async function open(s, slug, query = '') {
	await s.page.goto(s.base + '/wp-admin/admin.php?page=' + slug + query, { waitUntil: 'load' });
	await s.settle();
	await s.page.waitForLoadState('networkidle', { timeout: 15000 }).catch(() => {});
}
async function shot(s, name) {
	for (const width of [1440, 1024]) {
		await s.page.setViewportSize({ width, height: 900 });
		await sleep(200);
		await s.page.screenshot({ path: join(SHOTS, name + '-' + s.login.replace('smtest_', '') + '-' + width + '.png'), fullPage: true });
	}
	await s.page.setViewportSize({ width: 1440, height: 900 });
}
async function press(s, button) {
	await s.press(button);
	await s.page.waitForLoadState('networkidle', { timeout: 20000 }).catch(() => {});
	await sleep(1300);
	return ((await s.page.locator('#wpbody-content .smt-note p').first().textContent({ timeout: 10000 }).catch(() => '')) || '').trim();
}
const row = (page, key) => page.locator('table.smt-entries tbody tr').filter({ has: page.locator('td:nth-child(2) > code:nth-of-type(1)', { hasText: new RegExp('^' + key + '$') }) }).first();
async function told(page) {
	const line = page.locator('#smt-app div[role="status"], #smt-app div[role="alert"]').first();
	await line.waitFor({ timeout: 60000 }).catch(() => {});
	await sleep(800);
	return ((await line.textContent({ timeout: 2000 }).catch(() => '')) || '').trim();
}

if (part === 'names') {
	const s = await signedIn('smtest_historian');
	try {
		for (const [key, change] of Object.entries(NAMES)) {
			for (const word of change.away) {
				await open(s, 'smt-dictionaries', '&s=' + key);
				const r = row(s.page, key);
				await r.locator('summary', { hasText: 'Take a name or word away' }).click();
				await r.getByLabel('The name or word to take away', { exact: true }).selectOption({ label: word });
				console.log(key + ' - ' + word + ': ' + (await press(s, r.getByRole('button', { name: 'Take it away', exact: true }))));
			}
			for (const word of change.add) {
				await open(s, 'smt-dictionaries', '&s=' + key);
				const r = row(s.page, key);
				await r.locator('summary', { hasText: 'Add a name or word' }).click();
				await r.getByLabel('What it is', { exact: true }).selectOption({ label: 'Another name' });
				await r.getByLabel('The name or word', { exact: true }).first().fill(word);
				console.log(key + ' + ' + word + ': ' + (await press(s, r.getByRole('button', { name: 'Add', exact: true }))));
			}
			for (const word of change.out || []) {
				await open(s, 'smt-dictionaries', '&s=' + key);
				const r = row(s.page, key);
				await r.locator('summary', { hasText: 'Add a name or word' }).click();
				await r.getByLabel('What it is', { exact: true }).selectOption('exclusion');
				await r.getByLabel('The name or word', { exact: true }).first().fill(word);
				console.log(key + ' ruling-out ' + word + ': ' + (await press(s, r.getByRole('button', { name: 'Add', exact: true }))));
			}
		}
		await open(s, 'smt-dictionaries', '&status=candidate');
		await shot(s, 'c5-names-corrected');
		console.log('php errors: ' + JSON.stringify(await s.phpErrors()) + ' problems: ' + JSON.stringify(s.problems));
	} finally {
		await s.stop();
	}
}

if (part === 'approve') {
	const s = await signedIn('smtest_historian');
	try {
		await open(s, 'smt-dictionaries', '&status=candidate');
		console.log('candidates in the list: ' + (await s.page.locator('table.smt-entries tbody tr').count()));
		await s.page.getByLabel(/Tick every candidate in this list/).check();
		console.log('Approve the ticked: ' + (await press(s, s.page.getByRole('button', { name: 'Approve the ticked', exact: true }))));
		await open(s, 'smt-dictionaries', '&status=candidate');
		console.log('candidates left: ' + (await s.page.locator('table.smt-entries tbody tr').count()));
		console.log('php errors: ' + JSON.stringify(await s.phpErrors()) + ' problems: ' + JSON.stringify(s.problems));
	} finally {
		await s.stop();
	}
}

if (part === 'rules') {
	const s = await signedIn('smtest_admin');
	const page = s.page;
	try {
		// The usual rules, for every entry of the nine at once: the nine are the only ones without a rule.
		await open(s, 'smt-dictionaries');
		const many = page.getByRole('button', { name: /^Make the usual rules for the \d+ entries in this list that have none$/ });
		if ((await many.count()) === 1) {
			console.log(((await many.textContent()) || '').trim() + ': ' + (await press(s, many)));
		} else {
			console.log('No entry in the list is without a rule.');
		}
		// The rules written by hand, on Classification Rules.
		for (const rule of RULES) {
			await open(s, 'smt-rules');
			if (rule.retire) {
				await page.locator('#smt-rule-filter').fill(rule.entry + '/' + rule.name);
				await page.locator('#smt-app tbody tr').first().getByRole('button', { name: 'Retire' }).click();
				await page.locator('[role="alertdialog"]').getByRole('button', { name: 'Retire it' }).click();
				console.log(rule.entry + '/' + rule.name + ': ' + (await told(page)));
				continue;
			}
			if (rule.change) {
				// An existing rule: open it and take its conditions away, then add what is wanted.
				await page.locator('#smt-rule-filter').fill(rule.entry + '/' + rule.name);
				await page.locator('#smt-app tbody tr').first().getByRole('button', { name: 'Open' }).click();
				while ((await page.getByRole('button', { name: 'Remove this condition' }).count()) > 0) {
					await page.getByRole('button', { name: 'Remove this condition' }).first().click();
				}
			} else {
				await page.getByRole('button', { name: 'Write a new rule' }).click();
				await page.locator('#smt-rule-entry').selectOption(rule.entry);
				await page.locator('#smt-rule-name').fill(rule.name);
				// A new rule opens with one condition under "At least one": take it away, then add what is wanted.
				await page.getByRole('button', { name: 'Remove this condition' }).first().click();
			}
			for (const group of ['any', 'all']) {
				const conditions = rule[group] || [];
				const box = page.locator('fieldset').filter({ has: page.locator('legend', { hasText: group === 'any' ? 'At least one of these must be true' : 'Every one of these must be true' }) });
				for (let i = 0; i < conditions.length; i++) {
					const c = conditions[i];
					await box.getByRole('button', { name: 'Add a condition' }).click();
					const kind = page.locator(`#smt-type-${group}-${i}`);
					const label = (await kind.locator('option').allTextContents()).find((t) => t.startsWith(c.type));
					await kind.selectOption({ label });
					if (c.where) {
						await page.locator(`#smt-field-${group}-${i}`).selectOption(c.where);
					}
					const value = page.locator(`#smt-value-${group}-${i}`);
					await value.fill(c.value);
					await value.dispatchEvent('change');
					if (c.with) {
						const other = page.locator(`#smt-with-${group}-${i}`);
						await other.fill(c.with);
						await other.dispatchEvent('change');
						await page.locator(`#smt-distance-${group}-${i}`).fill(String(c.distance));
					}
				}
			}
			if (rule === RULES[0] && ROUND === '1') await shot(s, 'c5-rule-staff-at-a-camp');
			await page.getByRole('button', { name: 'Save as a draft' }).click();
			console.log(rule.entry + '/' + rule.name + ': ' + (await told(page)));
		}
		console.log('php errors: ' + JSON.stringify(await s.phpErrors()) + ' problems: ' + JSON.stringify(s.problems));
	} finally {
		await s.stop();
	}
}

if (part === 'validate') {
	const s = await signedIn('smtest_admin');
	const page = s.page;
	try {
		await open(s, 'smt-rules');
		const tick = page.getByRole('button', { name: /^Tick the \d+ drafts shown$/ });
		await tick.waitFor({ timeout: 30000 });
		console.log(((await tick.textContent()) || '').trim());
		await tick.click();
		await shot(s, 'c5-rules-ticked');
		const go = page.getByRole('button', { name: /^Validate the \d+ ticked$/ });
		console.log(((await go.textContent()) || '').trim());
		await go.click();
		console.log(await told(page));
		console.log('php errors: ' + JSON.stringify(await s.phpErrors()) + ' problems: ' + JSON.stringify(s.problems));
	} finally {
		await s.stop();
	}
}

if (part === 'dry' || part === 'real') {
	const s = await signedIn('smtest_admin');
	const page = s.page;
	try {
		await open(s, 'smt-queue');
		await page.locator('#smt-mode').selectOption('full');
		const dry = page.getByLabel('Dry run: only report, change nothing');
		if (part === 'dry') {
			await dry.check();
			await page.getByRole('button', { name: 'Start the dry run' }).click();
		} else {
			await dry.uncheck();
			await page.getByRole('button', { name: 'Start the real job' }).click();
			await shot(s, 'c5-real-job-question');
			await page.locator('[role="alertdialog"]').getByRole('button', { name: 'Start it' }).click();
		}
		const line = await told(page);
		console.log(line);
		const id = Number((line.match(/Job (\d+) was queued/) || [])[1] || 0);
		if (!id) throw new Error('No job was queued.');
		// The page keeps the job moving while it is open.
		let state = {};
		for (let i = 0; i < 240; i++) {
			await sleep(5000);
			const out = wp(['eval-file', 'wp-content/plugins/scouting-memories-taxonomy/tests/browser/c5-helper.php', 'job', String(id)]).trim().split(/\r?\n/).filter((l) => l.startsWith('{')).pop();
			state = JSON.parse(out);
			if (['completed', 'awaiting_review', 'failed', 'cancelled'].includes(state.status)) break;
		}
		console.log('job ' + JSON.stringify(state));
		await page.getByRole('button', { name: 'Refresh' }).click();
		await sleep(1500);
		await shot(s, 'c5-queue-after-' + part);
		console.log('php errors: ' + JSON.stringify(await s.phpErrors()) + ' problems: ' + JSON.stringify(s.problems));
	} finally {
		await s.stop();
	}
}

if (part === 'undo') {
	// Rollback, as an administrator: "Undo this batch" on each batch named on the command line.
	// The links that batch added are removed, and its results wait for a historian again.
	const s = await signedIn('smtest_admin');
	s.page.on('dialog', (dialog) => dialog.accept().catch(() => {}));
	try {
		for (const batch of process.argv.slice(3)) {
			await open(s, 'smt-rollback');
			const line = s.page.locator('table.smt-table tbody tr').filter({ has: s.page.locator('td:first-child code', { hasText: batch }) }).first();
			const button = line.getByRole('button', { name: 'Undo this batch' });
			if ((await button.count()) === 0) {
				console.log(batch + ': no "Undo this batch" button (' + ((await line.locator('td:nth-child(7)').textContent().catch(() => 'not on the page')) || '').trim() + ')');
				continue;
			}
			console.log(batch + ': ' + (await press(s, button)));
		}
		await open(s, 'smt-rollback');
		await shot(s, 'corrective-rollback-after-undo');
		console.log('php errors: ' + JSON.stringify(await s.phpErrors()) + ' problems: ' + JSON.stringify(s.problems.slice(0, 5)));
	} finally {
		await s.stop();
	}
}

if (part === 'review') {
	// Historian Review, list "Suggested": tick and approve every result that is "Mainly about this
	// subject" and was not found in the text only, so the subject is in the title or the Subject
	// field. Everything found in the text only is left waiting for a historian, however often the
	// words occur. The list is in order of score, so it ends at the first page under 70.
	// A title given on the command line is left waiting: a person decided against it.
	const leave = process.argv.slice(3);
	const s = await signedIn('smtest_historian');
	const page = s.page;
	const cards = () => page.locator('#smt-app article');
	const approved = {};
	let batches = 0;
	try {
		await open(s, 'smt-review');
		await cards().first().waitFor({ timeout: 30000 });
		for (let turn = 0; turn < 600; turn++) {
			const seen = await cards().evaluateAll((list) => list.map((card) => ({
				key: card.querySelector('p code')?.textContent.trim() || '',
				title: card.querySelector('h3 a')?.textContent.trim() || '',
				score: Number(card.querySelector('[aria-label^="Score"]')?.getAttribute('aria-label').match(/Score (\d+)/)[1] || 0),
				label: card.querySelector('.text-right div:nth-child(2)')?.textContent.trim() || '',
				chips: Array.from(card.querySelectorAll('.smt-chip')).map((c) => c.textContent.trim()),
			})));
			const pick = [];
			seen.forEach((c, i) => {
				if (c.label === 'Mainly about this subject' && !c.chips.some((t) => /text only|spelling/i.test(t)) && !leave.some((t) => c.title.startsWith(t))) {
					console.log('ticked: ' + c.key + ' | ' + c.title);
					pick.push([i, c.key]);
				}
			});
			if (pick.length) {
				for (const [i] of pick) {
					await cards().nth(i).locator('h3 input[type="checkbox"]').check();
				}
				if (batches === 0) await shot(s, 'corrective-review-ticked');
				const go = page.getByRole('button', { name: new RegExp('^Approve the ' + pick.length + ' ticked$') });
				await go.click();
				const line = await told(page);
				if (!new RegExp('^Approved ' + pick.length + '\\b').test(line)) {
					console.log('UNEXPECTED: ' + line);
					break;
				}
				for (const [, key] of pick) approved[key] = (approved[key] || 0) + 1;
				batches++;
				await page.waitForLoadState('networkidle', { timeout: 30000 }).catch(() => {});
				await sleep(700);
				continue;
			}
			if (seen.length && seen.every((c) => c.score < 70)) {
				console.log('The list is under 70 from here on: nothing more to approve.');
				break;
			}
			const next = page.locator('#smt-app nav[aria-label="Pages"]').getByRole('button', { name: 'Next' });
			if ((await next.count()) === 0 || (await next.isDisabled())) break;
			await next.click();
			await page.waitForLoadState('networkidle', { timeout: 30000 }).catch(() => {});
			await sleep(700);
		}
		console.log('approved in ' + batches + ' presses: ' + JSON.stringify(approved));
		console.log('php errors: ' + JSON.stringify(await s.phpErrors()) + ' problems: ' + JSON.stringify(s.problems.slice(0, 5)));
	} finally {
		await s.stop();
	}
}

if (part === 'file') {
	// Rollback, as an administrator: "File the approved results" until none waits (100 at a press, one batch each).
	const s = await signedIn('smtest_admin');
	try {
		for (let i = 0; i < 20; i++) {
			await open(s, 'smt-rollback');
			const waits = (((await s.page.locator('.smt-page').textContent()) || '').match(/Approved results waiting to be filed: (\d+)/) || [])[1];
			console.log('waiting to be filed: ' + waits);
			if (!Number(waits)) break;
			console.log(await press(s, s.page.getByRole('button', { name: 'File the approved results' })));
		}
		await open(s, 'smt-rollback');
		await shot(s, 'c5-rollback-after-filing');
		console.log('php errors: ' + JSON.stringify(await s.phpErrors()) + ' problems: ' + JSON.stringify(s.problems.slice(0, 5)));
	} finally {
		await s.stop();
	}
	const h = await signedIn('smtest_historian');
	try {
		await open(h, 'smt-review');
		await h.page.locator('#smt-app [role="tab"]').first().waitFor({ timeout: 30000 });
		await sleep(1500);
		console.log('tabs: ' + (await h.page.locator('#smt-app [role="tab"]').allTextContents()).map((t) => t.replace(/\s+/g, ' ').trim()).join(' | '));
		await shot(h, 'c5-review-after-filing');
	} finally {
		await h.stop();
	}
}
