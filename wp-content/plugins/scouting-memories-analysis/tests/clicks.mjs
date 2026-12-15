/**
 * Clicks through every screen of Scouting Memories Analysis in a real, signed-in browser.
 *
 * One command (the test site on this PC must be running):
 *   node E:/WEB/worktrees/sm-forms/wp-content/plugins/scouting-memories-analysis/tests/clicks.mjs
 *
 * It signs in as the test users smtest_subscriber, smtest_admin and smtest_historian (no
 * password: a one-hour session through WP-CLI, see the helper named below), opens Edge, and
 * clicks what a person would click:
 *   rights      a subscriber is refused everywhere
 *   scan        a quick scan and a full scan from the Scan tab, to the end, on the screen;
 *               Stop for now, Go on with this scan, Cancel this scan
 *   reports     every report: each choice of the drop-down list, the search box, First,
 *               Previous, the page box, Next, Last, Save as CSV (the file is read and compared
 *               with the screen), and every link of a row
 *   details     the page of one phrase and of one candidate collection
 *   settings    the two numbers saved and read back, wrong numbers refused, the checks, and
 *               this plugin's sections of the shared Settings, Diagnostics and Dashboard pages
 *   laboratory  the Card Discovery Laboratory: lists, search, choices, pages, a candidate's
 *               three tabs, Approve (a card only), Reject, Take back, the tick boxes and
 *               "With the ticked", the everyday words
 *
 * WHAT IT NEVER DOES: it never sends anything to the historical dictionary or to Discovery.
 * "Approve" is pressed on a card line only (that only marks it); every request that would
 * send (a Send button, "Approve all" for the ticked) is stopped before it leaves the
 * browser, and the test fails if one was tried. The sending click-through is the separate
 * file tests/clicks-send.mjs.
 *
 * What it leaves: the scans it ran (a full scan is the newest). Decisions, everyday words
 * and the two settings are put back as they were; the test checks that at its end.
 * One memory's edit screen is opened per signed-in user (WordPress then marks that memory
 * as "being edited" for a few minutes, as it does for any person who opens it).
 *
 * Options:
 *   --only=scan,reports    run only these parts (names as in the list above)
 *   --pictures=E:/a/folder where the pictures go (default: tests/pictures beside this file)
 *
 * Every screen is photographed at 1440 and at 1024 wide into the pictures folder.
 * The exit code is 0 when every check passed.
 */
import { readFileSync } from 'node:fs';
import path from 'node:path';

import { CHOSEN, LABORATORY, LIST, MESSAGE, PANEL, PICTURES, SEARCH, SHOW, WHERE, arrived, check, clean, heading, labPress, labSettled, labState, numberIn, open, option, picture, signedIn, squash, state, stays, suggestion, tally, wp } from './clicks-tools.mjs';
import { finished, finishedAfter, percentOf, scanState, watchScan } from './clicks-tools.mjs';

const ONLY = option('only', '').split(',').filter(Boolean);
const ADMIN = '/wp-admin/admin.php?page=';
const ARCHIVE = ADMIN + 'sma-archive-analysis';

function part(name) {
	return ONLY.length === 0 || ONLY.includes(name);
}

/** A CSV file as rows of cells (quotes, commas and line breaks inside quotes understood). */
function csvRows(text) {
	const rows = [];
	let row = [];
	let cell = '';
	let quoted = false;
	const body = text.replace(/^\uFEFF/, '');
	for (let i = 0; i < body.length; i++) {
		const c = body[i];
		if (quoted) {
			if (c === '"' && body[i + 1] === '"') {
				cell += '"';
				i++;
			} else if (c === '"') {
				quoted = false;
			} else {
				cell += c;
			}
		} else if (c === '"') {
			quoted = true;
		} else if (c === ',') {
			row.push(cell);
			cell = '';
		} else if (c === '\n' || c === '\r') {
			if (c === '\r' && body[i + 1] === '\n') {
				i++;
			}
			row.push(cell);
			rows.push(row);
			row = [];
			cell = '';
		} else {
			cell += c;
		}
	}
	if (cell !== '' || row.length) {
		row.push(cell);
		rows.push(row);
	}
	return rows;
}

/** The title WordPress has for a memory, as this plugin shows it. */
function titleOfMemory(postId) {
	return squash(wp(['post', 'get', String(postId), '--field=post_title']).replace(/<[^>]*>/g, ''));
}

/**
 * A link to a memory: it must name the memory whose title it shows. When asked, it is also
 * opened in a second tab, as a person would.
 */
async function memoryLink(s, link, where, openIt) {
	const id = Number((link.href.match(/[?&]post=(\d+)/) ?? [])[1] ?? 0);
	if (id > 0) {
		check(`${where}: the link "${link.text.slice(0, 50)}" names memory ${id}, which has that title`, titleOfMemory(id) === squash(link.text), `the memory's title is "${titleOfMemory(id)}"`);
	}
	if (!openIt) {
		return;
	}
	const tab = await s.context.newPage();
	// Only the page itself is asked for: what it would load after that (the editor's or the
	// theme's own files, by the hundred) is not this plugin's and is not waited for.
	await tab.route('**/*', (route) => (route.request().resourceType() === 'document' ? route.fallback() : route.abort()));
	const answer = await tab.goto(link.href, { waitUntil: 'domcontentloaded' });
	await s.settle(tab);
	const shown = await tab.evaluate(() => (document.querySelector('#title')?.value ?? '') + ' ' + document.title + ' ' + (document.querySelector('h1')?.textContent ?? ''));
	const refused = await tab.evaluate(() => /not allowed to (edit|access)/i.test(document.body.innerText));
	check(`${where}: the link opens the memory "${link.text.slice(0, 50)}"`, answer.status() === 200 && !refused && squash(shown).includes(squash(link.text).slice(0, 40)), `status ${answer.status()}, shown: ${squash(shown).slice(0, 200)}`);
	await tab.close();
	// The memory's own page loads what its own plugins and theme ask for; that is not this plugin's.
	s.problems.splice(0);
}

// ---------------------------------------------------------------------------------------
// rights: a subscriber
// ---------------------------------------------------------------------------------------

async function rights() {
	heading('A subscriber (smtest_subscriber) is refused everywhere');
	const s = await signedIn('smtest_subscriber');
	try {
		for (const [name, address] of [['Archive Analysis', ARCHIVE], ['Card Discovery Laboratory', LABORATORY], ['one report', ARCHIVE + '&report=subjects'], ['Settings and checks', ARCHIVE + '&report=settings']]) {
			await open(s, address);
			const seen = await s.page.evaluate(() => ({ text: document.body.innerText.slice(0, 600), mine: !!document.querySelector('.sma, #sma-laboratory, #sma-scan') }));
			check(`${name}: refused, nothing of the page is shown`, !seen.mine && !/Archive Analysis\s*\n\s*This page reads/.test(seen.text), seen.text.replace(/\s+/g, ' ').slice(0, 200));
		}
		await open(s, '/wp-admin/index.php');
		const links = await s.page.evaluate(() => [...document.querySelectorAll('a[href*="sma-archive-analysis"], a[href*="sma-laboratory"]')].length);
		check('the dashboard menu shows no link to Archive Analysis or the Laboratory', links === 0, `${links} links`);
		const answers = await s.page.evaluate(async () => {
			const out = {};
			for (const address of ['laboratory', 'candidates', 'scan', 'everyday-words']) {
				out[address] = (await fetch('/wp-json/sm-analysis/v1/' + address, { credentials: 'same-origin' })).status;
			}
			out['csv'] = (await fetch('/wp-admin/admin-post.php?action=sma_export_report&report=subjects', { credentials: 'same-origin' })).status;
			return out;
		});
		check('the addresses the pages call, and the CSV address, refuse a subscriber', Object.values(answers).every((status) => status === 401 || status === 403), JSON.stringify(answers));
	} finally {
		await s.stop();
	}
}

// ---------------------------------------------------------------------------------------
// scan
// ---------------------------------------------------------------------------------------

async function scan() {
	heading('The Scan tab as smtest_admin: scans started, stopped, continued, cancelled and finished on the screen');
	const s = await signedIn('smtest_admin');
	const page = s.page;
	const dialogs = [];
	let answerDialog = 'accept';
	page.on('dialog', async (dialog) => {
		dialogs.push(dialog.message());
		await (answerDialog === 'accept' ? dialog.accept() : dialog.dismiss());
	});
	try {
		await open(s, ARCHIVE);
		let now = await scanState(page);
		check('at rest only the two Start buttons are shown', JSON.stringify(now.buttons) === JSON.stringify(['Start a full scan', 'Start a quick scan']) && now.bar === null, JSON.stringify(now));
		await picture(s, 'scan-at-rest');
		await clean(s, 'Scan tab');

		// A quick scan, to the end.
		let started = Date.now();
		const scanAtRest = numberIn(now.status);
		await page.click('[data-sma-start="metadata"]');
		const atOnce = await scanState(page);
		check('pressing "Start a quick scan" says at once that the scan is starting (or running), and no button can be pressed twice', /^(Starting the scan\.\.\.|Scan \d+ is running)/.test(atOnce.status) && atOnce.buttons.filter((button) => button.startsWith('Start')).every((button) => button.endsWith('(greyed)')), JSON.stringify(atOnce));
		let watched = await watchScan(page, finishedAfter(scanAtRest), 180);
		check('a quick scan started from the screen runs to the end by itself', watched.now !== null, watched.seen.slice(-3).join(' | '));
		check('while it ran, the line said how far it was ("Scan N is running (x%). ...")', watched.seen.some((line) => /^Scan \d+ is running \(\d+%\)\. /.test(line)), watched.seen.slice(0, 3).join(' | '));
		check('when it finished, the page loaded again by itself and names the scan as finished', watched.now !== null && numberIn(watched.now.status) > scanAtRest && /^Scan \d+ finished: [\d,]+ memories read, [\d,]+ of them public\.$/.test(squash(watched.now.status)), watched.seen.slice(-3).join(' | '));
		console.log(`  note    the quick scan took ${Math.round((Date.now() - started) / 1000)} seconds`);
		await page.waitForLoadState('load');
		await arrived(page);
		const quick = numberIn((await scanState(page)).status);
		const newest = squash(await page.textContent('.sma h2:nth-of-type(2) + p.description'));
		check('"The newest finished scan" names the quick scan that just ran', newest.includes(`From scan ${quick},`) && newest.includes('It was a quick scan: no PDF text.'), newest);

		// A full scan: stop for now, leave the page, come back, go on, stop, cancel.
		await page.click('[data-sma-start="full"]');
		watched = await watchScan(page, (state) => percentOf(state.status) >= 18, 180);
		check('a full scan started from the screen is running', watched.now !== null, watched.seen.slice(-2).join(' | '));
		now = await scanState(page);
		check('while a scan runs: the bar is shown, "Stop for now" is the only scan button, the Start buttons are greyed', now.bar !== null && JSON.stringify(now.buttons) === JSON.stringify(['Stop for now', 'Start a full scan (greyed)', 'Start a quick scan (greyed)']), JSON.stringify(now));
		await picture(s, 'scan-running');
		await page.click('[data-sma-pause]');
		const stopping = (await scanState(page)).status;
		watched = await watchScan(page, (state) => /is waiting part-way/.test(state.status), 60);
		check('"Stop for now" says it is stopping, then that the scan is waiting part-way', /Stopping after the step that is running now/.test(stopping + watched.seen.join(' ')) && watched.now !== null, stopping + ' | ' + watched.seen.join(' | '));
		now = await scanState(page);
		const waitingScan = numberIn(now.status);
		check('a waiting scan offers "Go on with this scan", "Cancel this scan" and the two Start buttons', JSON.stringify(now.buttons) === JSON.stringify(['Go on with this scan', 'Cancel this scan', 'Start a full scan', 'Start a quick scan']), JSON.stringify(now.buttons));
		await picture(s, 'scan-waiting');

		await page.click('.nav-tab:text-is("Subject frequency")');
		await page.waitForLoadState('load');
		await arrived(page);
		const told = await stays(page, '.sma-message-warning', 'a report tab while a scan waits');
		check('on a report tab a waiting scan is announced, with what to do', told.includes(`Scan ${waitingScan} has not finished yet`) && told.includes('press "Go on with this scan"'), told);
		const from = squash(await page.textContent('.sma p.description:has-text("From scan")'));
		check('the reports still show the scan that finished before it', from.includes(`From scan ${quick},`), from);
		await picture(s, 'report-while-a-scan-waits');
		await open(s, LABORATORY);
		await page.waitForSelector('.sma-lab .sma-panel');
		const labTold = await stays(page, '.sma-lab .sma-notice[data-kind="wait"]', 'the Laboratory while a scan waits');
		check('the Laboratory announces the waiting scan too', labTold.includes(`Scan ${waitingScan} has not finished yet`), labTold);

		await open(s, ARCHIVE);
		now = await scanState(page);
		check('back on the Scan tab the scan is still waiting where it stopped', now.status.includes(`Scan ${waitingScan} is waiting part-way`) && now.bar !== null, now.status);

		answerDialog = 'dismiss';
		await page.click('[data-sma-start="metadata"]');
		await page.waitForTimeout(800);
		now = await scanState(page);
		check('starting a new scan over a waiting one asks first; answering No changes nothing', /A scan is waiting part-way\. Starting a new scan cancels it/.test(dialogs[dialogs.length - 1] ?? '') && now.status.includes(`Scan ${waitingScan} is waiting part-way`), JSON.stringify([dialogs, now.status]));
		answerDialog = 'accept';

		const before = percentOf(now.status);
		await page.click('[data-sma-continue]');
		const goingOn = await scanState(page);
		check('"Go on with this scan" says at once that it is going on, and greys the Start buttons', /^(Going on with the scan\.\.\.|Scan \d+ is running)/.test(goingOn.status) && goingOn.buttons.filter((button) => button.startsWith('Start')).every((button) => button.endsWith('(greyed)')), JSON.stringify(goingOn));
		watched = await watchScan(page, (state) => /is running/.test(state.status) && percentOf(state.status) >= before + 8, 180);
		check('"Go on with this scan" carries on from where it stopped', watched.now !== null && watched.seen.every((line) => !/is running \(0%\)/.test(line)), watched.seen.slice(0, 3).join(' | '));
		await page.click('[data-sma-pause]');
		await watchScan(page, (state) => /is waiting part-way/.test(state.status), 60);
		await page.click('[data-sma-cancel]');
		watched = await watchScan(page, (state) => /was cancelled/.test(state.status), 30);
		now = await scanState(page);
		check('"Cancel this scan" asks first, then says the scan was cancelled and offers only the Start buttons', /Cancel this scan\? What it has counted so far is thrown away/.test(dialogs[dialogs.length - 1] ?? '') && watched.now !== null && JSON.stringify(now.buttons) === JSON.stringify(['Start a full scan', 'Start a quick scan']), JSON.stringify([dialogs[dialogs.length - 1], now]));
		await page.reload({ waitUntil: 'load' });
		await arrived(page);
		now = await scanState(page);
		check('after loading the page again the cancelled scan is still named, and the reports keep the finished one', /was cancelled\. The reports show the scan that finished before it/.test(now.status) && squash(await page.textContent('.sma h2:nth-of-type(2) + p.description')).includes(`From scan ${quick},`), now.status);
		await picture(s, 'scan-cancelled');

		// A full scan, to the end.
		started = Date.now();
		await page.click('[data-sma-start="full"]');
		watched = await watchScan(page, finishedAfter(quick), 600);
		check('a full scan started from the screen runs to the end by itself', watched.now !== null, watched.seen.slice(-3).join(' | '));
		const stages = ['Reading titles, descriptions, the Subject field and terms', 'Reading PDF text', 'Counting the memories each phrase is in', 'Working out candidate collections'];
		check('it named each stage as it went', stages.every((stage) => watched.seen.some((line) => line.includes(stage))), watched.seen.filter((line, index) => index % 20 === 0).join(' | '));
		console.log(`  note    the full scan took ${Math.round((Date.now() - started) / 1000)} seconds`);
		await page.waitForLoadState('load');
		await arrived(page);
		now = await scanState(page);
		const full = numberIn(now.status);
		const after = squash(await page.textContent('.sma h2:nth-of-type(2) + p.description'));
		check('"The newest finished scan" names the full scan and says it read the PDF text', full > quick && after.includes(`From scan ${full},`) && after.includes('It read the PDF text too.'), after);
		const numbers = await page.$$eval('.sma h2:nth-of-type(2) ~ table.sma-narrow tr', (rows) => rows.map((row) => row.innerText.replace(/\s+/g, ' ').trim()));
		check('its numbers are shown (memories, phrases, candidates, subjects, rules)', numbers.length === 6 && numbers.every((line) => /\d/.test(line)), numbers.join(' | '));
		const listed = await page.$$eval('.sma-reports li a', (links) => links.map((link) => link.textContent.trim()));
		check('"The reports" lists the ten reports as links', listed.length === 10, listed.join(', '));
		await picture(s, 'scan-finished');
		await clean(s, 'Scan tab, after the scans');
	} finally {
		await s.stop();
	}

	heading('The Scan tab as smtest_historian: reading only');
	const h = await signedIn('smtest_historian');
	try {
		await open(h, ARCHIVE);
		const seen = await h.page.evaluate(() => ({ buttons: document.querySelectorAll('#sma-scan button').length, text: document.querySelector('#sma-scan')?.innerText ?? '' }));
		check('a historian sees how far the scan is, no button, and who may start one', seen.buttons === 0 && /^Scan \d+ finished/.test(seen.text.trim()) && seen.text.includes('You may read the reports. Starting a scan needs the role Administrator or Manager.'), JSON.stringify(seen));
		await picture(h, 'scan');
		await clean(h, 'Scan tab');
		const refused = await h.page.evaluate(async () => {
			const out = {};
			for (const [name, address, body] of [['start', '', '{"mode":"metadata"}'], ['step', '/step', ''], ['cancel', '/cancel', '']]) {
				out[name] = (await fetch(window.smaScan.root + address, { method: 'POST', credentials: 'same-origin', headers: { 'X-WP-Nonce': window.smaScan.nonce, 'Content-Type': 'application/json' }, body: body || undefined })).status;
			}
			return out;
		});
		check('the addresses that start, continue and cancel a scan refuse a historian', Object.values(refused).every((status) => status === 403), JSON.stringify(refused));
		h.problems.splice(0);
	} finally {
		await h.stop();
	}
}

// ---------------------------------------------------------------------------------------
// reports and details
// ---------------------------------------------------------------------------------------

const reportState = (page) => page.evaluate(() => {
	const cells = (row) => [...row.children].map((cell) => cell.innerText.replace(/\s+/g, ' ').trim());
	const pages = document.querySelector('.sma-pages');
	return {
		heading: document.querySelector('.sma h2')?.textContent.trim() ?? '',
		count: document.querySelector('.sma-count')?.textContent.trim() ?? '',
		columns: [...document.querySelectorAll('.sma-table-frame thead th')].map((th) => th.textContent.trim()),
		rows: [...document.querySelectorAll('.sma-table-frame tbody tr')].map(cells),
		links: [...document.querySelectorAll('.sma-table-frame tbody tr:first-child a')].map((a) => ({ text: a.innerText.replace(/\s+/g, ' ').trim(), href: a.href })),
		choices: [...document.querySelectorAll('#sma-show option')].map((o) => ({ value: o.value, label: o.textContent.trim() })),
		chosen: document.querySelector('#sma-show')?.value ?? '',
		search: !!document.querySelector('#sma-search'),
		page: pages ? Number(pages.querySelector('input[name="paged"]').value) : 1,
		pages: pages ? Number(pages.querySelector('input[name="paged"]').max) : 1,
		offered: pages ? [...pages.querySelectorAll('a.button')].map((a) => a.textContent.trim()) : [],
		greyed: pages ? [...pages.querySelectorAll('span.button.disabled')].map((a) => a.textContent.trim()) : [],
	};
});

async function press(page, selector) {
	await Promise.all([page.waitForNavigation({ waitUntil: 'load' }), page.click(selector)]);
	await arrived(page);
}

async function saveCsv(s, where, expected) {
	const [download] = await Promise.all([s.page.waitForEvent('download', { timeout: 120000 }), s.page.click('.sma-filters a:text-is("Save as CSV")')]);
	const file = await download.path();
	const rows = csvRows(readFileSync(file, 'utf8'));
	const name = download.suggestedFilename();
	check(`${where}: "Save as CSV" brings a file named for the report and the scan`, new RegExp(`^archive-analysis-${expected.key}-scan-\\d+\\.csv$`).test(name), name);
	check(`${where}: the file's first line is the table's headings`, JSON.stringify(rows[0]) === JSON.stringify(expected.columns), JSON.stringify(rows[0]));
	check(`${where}: the file holds as many rows as the screen says (${expected.total.toLocaleString('en-US')})`, rows.length - 1 === expected.total, `${rows.length - 1} rows in the file`);
	// A cell that begins like a formula has an apostrophe put in front in the file, never on the screen.
	const same = (inFile, onScreen) => squash(inFile) === squash(onScreen) || squash(inFile) === "'" + squash(onScreen);
	const differ = expected.rows.findIndex((row, index) => !rows[index + 1] || row.some((cell, column) => !same(rows[index + 1][column] ?? '', cell)));
	check(`${where}: the file's first ${expected.rows.length} rows are the rows on the screen, cell for cell`, differ === -1, differ === -1 ? '' : `row ${differ + 1}: screen ${JSON.stringify(expected.rows[differ])} file ${JSON.stringify(rows[differ + 1])}`);
	s.problems.splice(0);
	return rows;
}

async function reports(login) {
	heading(`Every report of Archive Analysis as ${login}`);
	const s = await signedIn(login);
	const page = s.page;
	let openedMemory = false;
	try {
		await open(s, ARCHIVE);
		const tabs = await page.$$eval('.nav-tab-wrapper a', (links) => links.map((a) => ({ label: a.textContent.trim(), key: new URL(a.href).searchParams.get('report') ?? '' })));
		const reportTabs = tabs.filter((tab) => tab.key !== '' && tab.key !== 'settings');
		check('the page has twelve tabs: Scan, ten reports, Settings and checks', tabs.length === 12 && tabs[0].label === 'Scan' && tabs[11].label === 'Settings and checks' && reportTabs.length === 10, tabs.map((tab) => tab.label).join(', '));

		for (const tab of reportTabs) {
			const where = tab.label;
			await press(page, `.nav-tab:text-is("${tab.label}")`);
			const first = await reportState(page);
			const total = numberIn(first.count);
			check(`${where}: the tab opens the report, with its scan line and its row count`, first.heading === tab.label && /^[\d,]+ rows$/.test(first.count) && (await page.textContent('.sma p.description:has-text("From scan")')) !== null && (await page.getAttribute('.nav-tab-active', 'aria-current')) === 'page', JSON.stringify([first.heading, first.count]));
			check(`${where}: it shows ${Math.min(50, total)} rows of ${total.toLocaleString('en-US')}, 50 to a page`, first.rows.length === Math.min(50, total) && first.pages === Math.max(1, Math.ceil(total / 50)), `${first.rows.length} rows, ${first.pages} pages`);
			await picture(s, `report-${tab.key}`);
			await clean(s, where);

			// Every choice of the drop-down list.
			let smaller = null;
			for (const choice of first.choices) {
				await page.selectOption('#sma-show', choice.value);
				await press(page, '.sma-filters button:text-is("Show")');
				const now = await reportState(page);
				const count = numberIn(now.count);
				const fits = now.chosen === choice.value && (count === 0 ? squash(now.rows[0]?.join(' ')) === 'Nothing to show.' : now.rows.length === Math.min(50, count));
				check(`${where}: the choice "${choice.label}" shows ${count.toLocaleString('en-US')} rows`, fits, JSON.stringify([now.chosen, now.count, now.rows.length]));
				if (choice.value !== '' && count > 0 && count < total && (smaller === null || count < smaller.count)) {
					smaller = { ...choice, count };
				}
			}
			if (first.choices.length) {
				await clean(s, `${where}, every choice`);
			}

			// The search box.
			let word = '';
			if (first.search) {
				word = (squash(first.rows[0][0]).match(/[A-Za-z]{4,}/g) ?? ['scout']).sort((a, b) => b.length - a.length)[0].toLowerCase();
				await press(page, `.nav-tab:text-is("${tab.label}")`);
				await page.fill('#sma-search', word);
				await press(page, '.sma-filters button:text-is("Show")');
				let now = await reportState(page);
				const found = numberIn(now.count);
				check(`${where}: searching "${word}" finds ${found.toLocaleString('en-US')} rows, each with the word in it`, found >= 1 && found <= total && now.rows.every((row) => row.join(' ').toLowerCase().includes(word)) && (await page.inputValue('#sma-search')) === word, JSON.stringify([now.count, now.rows.find((row) => !row.join(' ').toLowerCase().includes(word))]));
				await page.fill('#sma-search', 'zzqqxxyy');
				await press(page, '.sma-filters button:text-is("Show")');
				now = await reportState(page);
				check(`${where}: a search that finds nothing says "0 rows" and "Nothing to show."`, now.count === '0 rows' && squash(now.rows[0]?.join(' ')) === 'Nothing to show.' && now.pages === 1, JSON.stringify([now.count, now.rows[0]]));
				await clean(s, `${where}, search`);
			}

			// The pages.
			await press(page, `.nav-tab:text-is("${tab.label}")`);
			if (first.pages > 1) {
				const last = first.pages;
				let now = await reportState(page);
				check(`${where}: on page 1 "First" and "Previous" are greyed, "Next" and "Last" are offered`, JSON.stringify(now.greyed) === JSON.stringify(['First', 'Previous']) && JSON.stringify(now.offered) === JSON.stringify(['Next', 'Last']), JSON.stringify([now.greyed, now.offered]));
				await press(page, '.sma-pages a:text-is("Last")');
				now = await reportState(page);
				check(`${where}: "Last" opens page ${last} of ${last} with the rows that are left (${total - 50 * (last - 1)})`, now.page === last && now.rows.length === total - 50 * (last - 1) && JSON.stringify(now.greyed) === JSON.stringify(['Next', 'Last']), JSON.stringify([now.page, now.rows.length, now.greyed]));
				if (tab.key === 'terminology') {
					await picture(s, 'report-last-page');
				}
				await press(page, '.sma-pages a:text-is("Previous")');
				now = await reportState(page);
				check(`${where}: "Previous" goes one page back`, now.page === last - 1 && now.rows.length === 50, `page ${now.page}`);
				await press(page, '.sma-pages a:text-is("First")');
				now = await reportState(page);
				check(`${where}: "First" goes to page 1`, now.page === 1 && JSON.stringify(now.rows[0]) === JSON.stringify(first.rows[0]), `page ${now.page}`);
				await press(page, '.sma-pages a:text-is("Next")');
				now = await reportState(page);
				check(`${where}: "Next" goes to page 2, with other rows`, now.page === 2 && JSON.stringify(now.rows[0]) !== JSON.stringify(first.rows[0]), `page ${now.page}`);
				const target = Math.min(last, 3);
				await page.fill('.sma-pages input[name="paged"]', String(target));
				await press(page, '.sma-pages button:text-is("Go")');
				now = await reportState(page);
				check(`${where}: typing ${target} in the page box and pressing "Go" opens page ${target}`, now.page === target, `page ${now.page}`);
				await page.fill('.sma-pages input[name="paged"]', String(last + 7));
				await page.click('.sma-pages button:text-is("Go")');
				await page.waitForTimeout(400);
				const said = await page.$eval('.sma-pages input[name="paged"]', (input) => ({ valid: input.validity.valid, message: input.validationMessage }));
				check(`${where}: a page number past the end is not accepted by the page box, and the browser says why`, !said.valid && said.message !== '' && (await reportState(page)).page === last + 7 && new URL(page.url()).searchParams.get('paged') === String(target), JSON.stringify(said));
				await open(s, `${ARCHIVE}&report=${tab.key}&paged=99999`);
				now = await reportState(page);
				check(`${where}: an address with a page number past the end shows the last page`, now.page === last && now.rows.length === total - 50 * (last - 1), `page ${now.page}, ${now.rows.length} rows`);
				await clean(s, `${where}, pages`);
			} else {
				check(`${where}: it fits on one page, so no page links are shown`, first.offered.length === 0 && first.greyed.length === 0);
			}

			// Save as CSV: everything, and with a choice and a search.
			await press(page, `.nav-tab:text-is("${tab.label}")`);
			await saveCsv(s, where, { key: tab.key, columns: first.columns, total, rows: first.rows });
			if (smaller) {
				await page.selectOption('#sma-show', smaller.value);
				await press(page, '.sma-filters button:text-is("Show")');
				const now = await reportState(page);
				await saveCsv(s, `${where}, choice "${smaller.label}"`, { key: tab.key, columns: now.columns, total: numberIn(now.count), rows: now.rows });
			}
			if (word !== '') {
				await press(page, `.nav-tab:text-is("${tab.label}")`);
				await page.fill('#sma-search', word);
				await press(page, '.sma-filters button:text-is("Show")');
				const now = await reportState(page);
				await saveCsv(s, `${where}, search "${word}"`, { key: tab.key, columns: now.columns, total: numberIn(now.count), rows: now.rows });
			}

			// Every link of the first row.
			await press(page, `.nav-tab:text-is("${tab.label}")`);
			for (const link of first.links) {
				const view = new URL(link.href).searchParams.get('view');
				if (view === 'phrase' || view === 'candidate') {
					await press(page, `.sma-table-frame tbody tr:first-child a[href="${await page.$eval(`.sma-table-frame tbody tr:first-child a >> text="${link.text.replace(/"/g, '\\"')}"`, (a) => a.getAttribute('href'))}"]`);
					const title = squash(await page.textContent('.sma h2'));
					const wanted = (view === 'phrase' ? 'Phrase: ' : 'Candidate collection: ') + link.text;
					check(`${where}: the link "${link.text.slice(0, 40)}" opens "${wanted.slice(0, 60)}"`, title.toLowerCase() === wanted.toLowerCase(), title);
					await clean(s, `${where}, link`);
					await page.goBack({ waitUntil: 'load' });
					await arrived(page);
				} else {
					await memoryLink(s, link, where, !openedMemory);
					openedMemory = true;
				}
			}
			if (!first.links.length) {
				check(`${where}: its rows have no links (nothing to open)`, true);
			}
		}

		await details(s);
	} finally {
		await s.stop();
	}
}

async function details(s) {
	heading(`One phrase and one candidate collection as ${s.login}`);
	const page = s.page;

	// A phrase.
	await open(s, ARCHIVE + '&report=subjects');
	const phrase = squash(await page.textContent('.sma-table-frame tbody tr:first-child a'));
	await press(page, '.sma-table-frame tbody tr:first-child a');
	let seen = await page.evaluate(() => ({
		heading: document.querySelector('.sma h2')?.textContent.trim(),
		facts: [...document.querySelectorAll('.sma table.sma-narrow:first-of-type tr')].map((row) => row.innerText.replace(/\s+/g, ' ').trim()),
		partners: [...document.querySelectorAll('.sma h3 + p a')].map((a) => a.textContent.trim()),
		rows: document.querySelectorAll('.sma-table-frame tbody tr').length,
		memories: [...document.querySelectorAll('.sma-table-frame tbody tr td:first-child a')].slice(0, 2).map((a) => ({ text: a.innerText.replace(/\s+/g, ' ').trim(), href: a.href })),
		pages: Number(document.querySelector('.sma-pages input[name="paged"]')?.max ?? 1),
	}));
	const about = numberIn((seen.facts.find((line) => line.startsWith('Memories that are about it')) ?? '').replace('Memories that are about it (listed below)', ''));
	check(`the phrase page of "${phrase}" shows its nine facts and lists the memories that are about it`, seen.heading.toLowerCase() === `phrase: ${phrase}`.toLowerCase() && seen.facts.length === 9 && seen.rows === Math.min(50, about) && seen.pages === Math.max(1, Math.ceil(about / 50)), JSON.stringify([seen.heading, seen.facts.length, seen.rows, about, seen.pages]));
	await picture(s, 'phrase');
	await clean(s, 'phrase page');
	for (const memory of seen.memories) {
		await memoryLink(s, memory, 'phrase page', false);
	}
	if (seen.pages > 1) {
		await press(page, '.sma-pages a:text-is("Last")');
		const rows = await page.$$eval('.sma-table-frame tbody tr', (list) => list.length);
		check('the phrase page: "Last" opens the last page of its memories', rows === about - 50 * (seen.pages - 1) && new URL(page.url()).searchParams.get('view') === 'phrase', `${rows} rows`);
		await press(page, '.sma-pages a:text-is("First")');
	}
	if (seen.partners.length) {
		await press(page, '.sma h3 + p a');
		const title = squash(await page.textContent('.sma h2'));
		check(`a phrase under "Often typed in the same memories" ("${seen.partners[0]}") opens that phrase`, title.toLowerCase() === `phrase: ${seen.partners[0]}`.toLowerCase(), title);
	}
	await press(page, '.sma a:has-text("All phrases (Subject frequency)")');
	check('the link "All phrases (Subject frequency)" on a phrase page goes back to that report', squash(await page.textContent('.sma h2')) === 'Subject frequency', squash(await page.textContent('.sma h2')));
	await open(s, ARCHIVE + '&view=phrase&id=999999999');
	check('a phrase the scan did not keep is answered in plain words', (await stays(page, '.sma-message', 'a phrase the scan did not keep')).includes('The newest scan did not keep that phrase.'));
	await clean(s, 'phrase pages');

	// A candidate collection.
	await open(s, ARCHIVE + '&report=candidates');
	const candidate = squash(await page.textContent('.sma-table-frame tbody tr:first-child a'));
	await press(page, '.sma-table-frame tbody tr:first-child a');
	seen = await page.evaluate(() => ({
		heading: document.querySelector('.sma h2')?.textContent.trim(),
		intro: document.querySelector('.sma .sma-intro')?.textContent.trim(),
		parts: [...document.querySelectorAll('.sma h3')].map((h3) => h3.textContent.trim()),
		sample: [...document.querySelectorAll('.sma-sample a')].slice(0, 2).map((a) => ({ text: a.innerText.replace(/\s+/g, ' ').trim(), href: a.href })),
		stored: document.querySelectorAll('.sma-stored').length,
	}));
	const wantedParts = ['How the score was worked out', 'Its memories', 'The phrases behind it', 'A sample of its memories', 'What is stored for it'];
	check(`the candidate page of "${candidate}" shows its score, memories, phrases, a sample and what is stored`, seen.heading === `Candidate collection: ${candidate}` && /^Score \d+ out of 100\. Where it would belong: /.test(seen.intro) && wantedParts.every((one) => seen.parts.includes(one)) && seen.stored >= 1, JSON.stringify(seen));
	await picture(s, 'candidate');
	await clean(s, 'candidate page');
	for (const memory of seen.sample) {
		await memoryLink(s, memory, 'candidate page', false);
	}
	await press(page, '.sma a:has-text("All candidate collections")');
	check('the link "All candidate collections" on a candidate page goes back to that report', squash(await page.textContent('.sma h2')) === 'Candidate collections', squash(await page.textContent('.sma h2')));
	await press(page, '.sma-table-frame tbody tr:first-child a');
	const plain = await page.evaluate(() => ({
		lines: [...document.querySelectorAll('.sma-stored summary')].map((line) => line.textContent.trim()),
		terms: [...document.querySelectorAll('.sma h3')].filter((h3) => h3.textContent.trim() === 'Existing terms that hold some of the same memories').flatMap((h3) => [...h3.nextElementSibling.querySelectorAll('tbody tr')].map((row) => row.children[0].textContent.trim() + ': ' + row.children[1].textContent.trim())),
	}));
	check('what is stored is named in plain words ("...: Not decided (recommendation N)"), the last line the discovery card', plain.lines.length >= 1 && plain.lines.every((line) => /^(Add it to the historical dictionary(, inside a wider subject)?|A draft rule that finds its memories|A discovery card): (Not decided|Approved|Rejected|Sent on) \(recommendation \d+\)$/.test(line)) && plain.lines[plain.lines.length - 1].startsWith('A discovery card: '), plain.lines.join(' | '));
	check('existing terms are named as people know them (no stored name with "_", no bare record number)', plain.terms.every((term) => /^(Category|State|Council|Camp|Lodge|Start year|End year|Subject \(approved terms\)): /.test(term) && !term.includes('_') && !/^(State|Council|Camp|Lodge): \d+$/.test(term)), plain.terms.join(' | '));
	await page.click('.sma-stored summary');
	const stored =await page.$eval('.sma-stored pre', (pre) => (pre.offsetParent !== null ? pre.textContent : ''));
	check('"What is stored for it": a click opens the stored recommendation', stored.includes('"recommendation_id"') && stored.includes('"status"'), stored.slice(0, 120));
	await press(page, '.sma a.button:has-text("See every memory of the phrase")');
	check('"See every memory of the phrase ..." opens the phrase page', /^Phrase: /.test(squash(await page.textContent('.sma h2'))) && new URL(page.url()).searchParams.get('view') === 'phrase');
	await page.goBack({ waitUntil: 'load' });
	await arrived(page);
	await press(page, '.sma a:text-is("Card Discovery Laboratory")');
	check('the link "Card Discovery Laboratory" opens the Laboratory', new URL(page.url()).searchParams.get('page') === 'sma-laboratory' && squash(await page.textContent('h1')) === 'Card Discovery Laboratory');
	await page.goBack({ waitUntil: 'load' });
	await arrived(page);
	await press(page, '.sma a:has-text("All candidate collections")');
	check('"All candidate collections" goes back to the report', new URL(page.url()).searchParams.get('report') === 'candidates' && squash(await page.textContent('.sma h2')) === 'Candidate collections');
	await open(s, ARCHIVE + '&view=candidate&id=999999999');
	check('a candidate the scan does not have is answered in plain words', (await stays(page, '.sma-message', 'a candidate the scan does not have')).includes('The newest scan has no such candidate.'));
	await clean(s, 'candidate pages');
}

// ---------------------------------------------------------------------------------------
// settings and checks
// ---------------------------------------------------------------------------------------

const settingsState = (page) => page.evaluate(() => ({
	batch: document.querySelector('#sma-batch')?.value ?? null,
	time: document.querySelector('#sma-time')?.value ?? null,
	message: [...document.querySelectorAll('.sma-message')].map((m) => m.innerText.replace(/\s+/g, ' ').trim()).join(' | '),
	checks: [...document.querySelectorAll('.sma table.sma-narrow')].map((table) => [...table.querySelectorAll('tbody tr')].map((row) => row.innerText.replace(/\s+/g, ' ').trim())),
}));

async function saveSettings(page, batch, time, { unchecked = false } = {}) {
	await page.fill('#sma-batch', String(batch));
	await page.fill('#sma-time', String(time));
	if (unchecked) {
		// As a browser that does not check the numbers itself would send it.
		await page.$eval('#sma-batch', (input) => {
			input.form.noValidate = true;
		});
	}
	await press(page, '.sma form input[type="submit"][value="Save"]');
}

async function settings() {
	heading('Settings and checks as smtest_admin');
	const found = state();
	const s = await signedIn('smtest_admin');
	const page = s.page;
	try {
		await open(s, ARCHIVE);
		await press(page, '.nav-tab:text-is("Settings and checks")');
		let now = await settingsState(page);
		const batchBefore = now.batch;
		const timeBefore = now.time;
		check('the tab shows the two numbers a scan step works with', /^\d+$/.test(now.batch ?? '') && /^\d+$/.test(now.time ?? ''), JSON.stringify(now));
		await picture(s, 'settings');
		await clean(s, 'Settings and checks');

		await saveSettings(page, 10, 5);
		await stays(page, '.sma-message-done', '"Saved." after Save');
		now = await settingsState(page);
		check('10 and 5 are saved: the page says "Saved." and shows 10 and 5', now.message === 'Saved. The next scan uses the new numbers.' && now.batch === '10' && now.time === '5', JSON.stringify(now));
		const stored = state().settings;
		check('they are what is stored', stored && Number(stored.batch_size) === 10 && Number(stored.time_limit) === 5, JSON.stringify(stored));
		await press(page, '.nav-tab:text-is("Settings and checks")');
		now = await settingsState(page);
		check('opening the tab again reads 10 and 5 back, without the "Saved." line', now.batch === '10' && now.time === '5' && now.message === '', JSON.stringify(now));

		for (const [field, typed, label] of [['#sma-batch', '26', 'Memories read in one step'], ['#sma-batch', '0', 'Memories read in one step'], ['#sma-time', '21', 'Seconds one step may take'], ['#sma-time', '', 'Seconds one step may take'], ['#sma-batch', '2.5', 'Memories read in one step']]) {
			await page.fill('#sma-batch', '10');
			await page.fill('#sma-time', '5');
			await page.fill(field, typed);
			await page.click('.sma form input[type="submit"][value="Save"]');
			await page.waitForTimeout(400);
			const said = await page.$eval(field, (input) => ({ valid: input.validity.valid, message: input.validationMessage }));
			check(`"${label}" = "${typed}": the browser does not send it and says why ("${said.message}")`, !said.valid && said.message !== '' && !/sma_saved|sma_refused/.test(page.url()), JSON.stringify(said));
		}
		check('nothing of that was stored', JSON.stringify(state().settings) === JSON.stringify(stored), JSON.stringify(state().settings));

		for (const [batch, time, wanted] of [
			['99', '5', 'Not saved. "Memories read in one step" must be a whole number from 1 to 25. You typed "99". The numbers below are the ones in use.'],
			['10', '0', 'Not saved. "Seconds one step may take" must be a whole number from 1 to 20. You typed "0". The numbers below are the ones in use.'],
			['', '5', 'Not saved. "Memories read in one step" must be a whole number from 1 to 25. The box was empty. The numbers below are the ones in use.'],
		]) {
			await saveSettings(page, batch, time, { unchecked: true });
			await stays(page, '.sma-message-error', '"Not saved." after Save');
			now = await settingsState(page);
			check(`sent without the browser's own check (${batch || 'empty'} and ${time}): the server refuses it in plain words and keeps 10 and 5`, now.message === wanted && now.batch === '10' && now.time === '5', JSON.stringify(now));
		}
		await picture(s, 'settings-refused');
		check('nothing of that was stored either', JSON.stringify(state().settings) === JSON.stringify(stored), JSON.stringify(state().settings));

		const labels = ['This plugin', 'Its own tables', 'The lodge, camp and council index (Scouting Forms)', 'Approved subjects (Scouting Memories Taxonomy)', 'Discovery collections (Scouting Discovery)', 'Sending approved subjects and rules on (Scouting Memories Taxonomy)', 'Create draft discovery collection (Scouting Memories Discovery)', 'Create the draft collections of the recommended hierarchy (Scouting Memories Discovery)', 'Decisions remembered', 'Everyday words set aside in the Laboratory', 'Memories with PDF text'];
		const rows = now.checks[0] ?? [];
		check('"Checks" lists the eleven checks, each with an answer', rows.length === 11 && labels.every((label, index) => rows[index].startsWith(label) && rows[index].length > label.length + 1), rows.join(' | '));
		check('it names this version and the contract, and says all twelve tables are there', rows[0].includes(`Scouting Memories Analysis ${found.version}, shared contract 1.3.0`) && rows[1].includes('All twelve are there.'), rows.slice(0, 2).join(' | '));
		check('"Decisions remembered" and "Everyday words" are the numbers in the tables', numberIn(rows[8].replace(labels[8], '')) === found.decisions && numberIn(rows[9].replace(labels[9], '')) === found.words, rows.slice(8, 10).join(' | '));
		check('"What this plugin has stored" lists its twelve tables with their rows', (now.checks[1] ?? []).length === 12 && now.checks[1].every((line) => /^wp_sma_\w+ [\d,]+$/.test(line)), (now.checks[1] ?? []).join(' | '));

		// The shared pages.
		await open(s, ADMIN + 'scouting-memories-settings');
		now = await settingsState(page);
		check('the shared Settings page has a section "Archive Analysis" with the same two numbers', (await page.$$eval('.sma h2', (list) => list.map((h2) => h2.textContent.trim()))).includes('Archive Analysis') && now.batch === '10' && now.time === '5', JSON.stringify(now));
		await picture(s, 'shared-settings');
		await saveSettings(page, 7, 9);
		await stays(page, '.sma-message-done', '"Saved." on the shared Settings page');
		now = await settingsState(page);
		check('Save there stays on the shared page, says "Saved." and shows the new numbers', new URL(page.url()).searchParams.get('page') === 'scouting-memories-settings' && now.message === 'Saved. The next scan uses the new numbers.' && now.batch === '7' && now.time === '9', JSON.stringify([page.url(), now]));
		await saveSettings(page, 30, 9, { unchecked: true });
		await stays(page, '.sma-message-error', '"Not saved." on the shared Settings page');
		now = await settingsState(page);
		check('a wrong number there is refused on the shared page, in the same words', new URL(page.url()).searchParams.get('page') === 'scouting-memories-settings' && now.message.startsWith('Not saved. "Memories read in one step" must be a whole number from 1 to 25. You typed "30".') && now.batch === '7', JSON.stringify(now));
		await clean(s, 'shared Settings page');

		await open(s, ADMIN + 'scouting-memories-diagnostics');
		now = await settingsState(page);
		check('the shared Diagnostics page has a section "Archive Analysis" with the checks', (await page.$$eval('.sma h2', (list) => list.map((h2) => h2.textContent.trim()))).includes('Archive Analysis') && (now.checks[0] ?? []).length === 11 && now.batch === null, JSON.stringify(now.checks[0]));
		await picture(s, 'shared-diagnostics');
		await clean(s, 'shared Diagnostics page');

		await open(s, ADMIN + 'scouting-memories');
		const card = await page.evaluate(() => {
			const mine = [...document.querySelectorAll('.card')].find((one) => one.querySelector('h2')?.textContent.trim() === 'Archive Analysis');
			return mine ? { text: mine.innerText.replace(/\s+/g, ' ').trim(), buttons: [...mine.querySelectorAll('a.button')].map((a) => a.textContent.trim()) } : null;
		});
		check('the shared Dashboard page has the card "Archive Analysis" with how far the scan is and two buttons', card !== null && /Scan \d+ finished/.test(card.text) && JSON.stringify(card.buttons) === JSON.stringify(['Open Archive Analysis', 'Open the Card Discovery Laboratory']), JSON.stringify(card));
		await picture(s, 'shared-dashboard');
		await press(page, '.card a.button:text-is("Open Archive Analysis")');
		check('"Open Archive Analysis" opens it', squash(await page.textContent('h1')) === 'Archive Analysis');
		await page.goBack({ waitUntil: 'load' });
		await arrived(page);
		await press(page, '.card a.button:text-is("Open the Card Discovery Laboratory")');
		check('"Open the Card Discovery Laboratory" opens it', squash(await page.textContent('h1')) === 'Card Discovery Laboratory');
		await clean(s, 'shared Dashboard page');

		// Back to the numbers that were there.
		await open(s, ARCHIVE + '&report=settings');
		await saveSettings(page, batchBefore, timeBefore);
		now = await settingsState(page);
		check(`the numbers are put back by the screen (${batchBefore} and ${timeBefore})`, now.batch === batchBefore && now.time === timeBefore && now.message.startsWith('Saved.'), JSON.stringify(now));
		if (found.settings === null) {
			state('forget-settings');
		}
		check('the stored setting is as it was found', JSON.stringify(state().settings) === JSON.stringify(found.settings), JSON.stringify([found.settings, state().settings]));
	} finally {
		await s.stop();
	}

	heading('Settings and checks as smtest_historian: reading only');
	const h = await signedIn('smtest_historian');
	try {
		await open(h, ARCHIVE + '&report=settings');
		const now = await settingsState(h.page);
		const text = squash(await h.page.textContent('.sma'));
		check('a historian sees the three numbers as a sentence, no boxes and no Save, and the checks', now.batch === null && (await h.page.$('.sma form input[type="submit"]')) === null && /One step reads at most \d+ memories and takes at most \d+ seconds\. The smallest sub-collection is \d+ public memories\. Changing this needs the role Administrator or Manager\./.test(text) && (now.checks[0] ?? []).length === 11, text.slice(0, 300));
		await picture(h, 'settings');
		await clean(h, 'Settings and checks');
		const refused = await h.page.evaluate(async () => {
			const answer = await fetch('/wp-admin/admin-post.php', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: 'action=sma_save_settings&batch_size=3&time_limit=3' });
			return { status: answer.status, text: (await answer.text()).replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').slice(-200) };
		});
		check('the address that saves the settings refuses a historian in plain words', refused.status === 403 && refused.text.includes('You may not change these settings.'), JSON.stringify(refused));
		h.problems.splice(0);
		await open(h, ADMIN + 'scouting-memories-diagnostics');
		check('the shared Diagnostics page shows a historian the checks of Archive Analysis', (await h.page.$$eval('.sma h2', (list) => list.map((h2) => h2.textContent.trim()))).includes('Archive Analysis'));
		await clean(h, 'shared Diagnostics page');
		await open(h, ADMIN + 'scouting-memories-settings');
		check('the shared Settings page shows a historian no settings of Archive Analysis', (await h.page.$('#sma-batch')) === null);
		h.problems.splice(0);
		check('the stored setting is still as it was found', JSON.stringify(state().settings) === JSON.stringify(found.settings), JSON.stringify(state().settings));
	} finally {
		await h.stop();
	}
}

// ---------------------------------------------------------------------------------------
// the Card Discovery Laboratory
// ---------------------------------------------------------------------------------------

async function laboratory(login) {
	heading(`The Card Discovery Laboratory as ${login} (nothing is sent on)`);
	const found = state();
	const s = await signedIn(login);
	const page = s.page;
	const dialogs = [];
	const stopped = [];
	page.on('dialog', async (dialog) => {
		dialogs.push(dialog.message());
		await dialog.dismiss(); // Never "OK": the one question this page asks is before sending.
	});
	// Nothing that would send may leave the browser.
	await page.route(/\/sm-analysis\/v1\/(recommendations\/\d+\/send|candidates\/ticked)/, async (route) => {
		const request = route.request();
		const sends = /\/send(\?|$)/.test(request.url()) || /"action"\s*:\s*"approve"/.test(request.postData() ?? '');
		if (request.method() === 'POST' && sends) {
			stopped.push(request.url());
			return route.abort();
		}
		return route.fallback();
	});
	try {
		await open(s, LABORATORY);
		await page.waitForSelector(`${LIST} .sma-row`);
		await labSettled(page);
		let now = await labState(page);
		const top = squash(await page.textContent('.sma-lab .sma-panel'));
		check('the page opens with the newest finished scan, what Taxonomy and Discovery offer, and the list', /^Newest finished scan: .* public memories\. Run a new scan/.test(top) && top.includes('Scouting Memories Taxonomy is') && top.includes('Scouting Memories Discovery is'), top.slice(0, 300));
		const all = now.counts.all;
		check(`the list shows ${Math.min(25, now.counts.open)} of ${now.counts.open} candidates not decided yet, highest score first, 25 to a page`, now.rows.length === Math.min(25, now.counts.open) && now.status === `${now.counts.open.toLocaleString('en-US')} candidates, highest score first. Page 1 of ${Math.ceil(now.counts.open / 25)}.`, now.status);
		const scores = now.rows.map((row) => numberIn(row.line));
		check('the scores go down the list', scores.every((score, index) => index === 0 || score <= scores[index - 1]), scores.join(' '));
		check('nothing is chosen yet, and the page says what choosing does', now.chosenText.startsWith('Choose a candidate in the list to see'), now.chosenText.slice(0, 100));
		await picture(s, 'laboratory');
		await clean(s, 'Laboratory');
		const countsAtStart = { ...now.counts };

		// Show: every choice.
		for (const [value, label] of [['approved', 'Approved or sent on'], ['rejected', 'Rejected'], ['everyday', 'Set aside as everyday words'], ['all', 'All candidates'], ['open', 'Not decided yet']]) {
			await page.selectOption(SHOW, value);
			await labSettled(page);
			now = await labState(page);
			const count = now.counts[value];
			check(`Show "${label}": ${count} candidates, as its number in the list says`, count === 0 ? now.status === 'No candidate fits what you chose.' && now.rows.length === 0 : now.status.startsWith(`${count.toLocaleString('en-US')} candidate`) && now.rows.length === Math.min(25, count), now.status);
		}

		// Where it would go: every choice.
		const places = await page.$$eval(`${WHERE} option`, (options) => options.map((option) => ({ value: option.value, label: option.textContent.trim() })));
		check('"Where it would go" offers Anywhere and the eight places', places.length === 9 && places[0].label === 'Anywhere', places.map((place) => place.label).join(', '));
		let sum = 0;
		let inside = '';
		for (const place of places.slice(1)) {
			await page.selectOption(WHERE, place.value);
			await labSettled(page);
			now = await labState(page);
			const count = now.rows.length === 0 ? 0 : numberIn(now.status);
			sum += count;
			check(`Where it would go "${place.label}": ${count} candidates, every row says so`, now.rows.every((row) => row.line.includes(place.label)) && now.rows.length === Math.min(25, count), now.status);
			if (place.label === 'Inside another card' && count > 0) {
				inside = place.value;
			}
		}
		check(`the eight places add up to all candidates not decided yet (${countsAtStart.open})`, sum === countsAtStart.open, `${sum}`);
		await page.selectOption(WHERE, '');
		await labSettled(page);

		// Search.
		now = await labState(page);
		const firstTitle = now.rows[0].title;
		const word = firstTitle.split(' ')[0].toLowerCase();
		await page.fill(SEARCH, word);
		await page.waitForTimeout(600);
		await labSettled(page);
		now = await labState(page);
		check(`"Search the names" for "${word}" lists only names with it`, now.rows.length >= 1 && now.rows.every((row) => row.title.toLowerCase().includes(word)), now.rows.map((row) => row.title).join(', '));
		await page.fill(SEARCH, 'zzqqxxyy');
		await page.waitForTimeout(600);
		await labSettled(page);
		now = await labState(page);
		check('a search that finds nothing says "No candidate fits what you chose."', now.status === 'No candidate fits what you chose.' && now.rows.length === 0, now.status);
		await page.fill(SEARCH, '');
		await page.waitForTimeout(600);
		await labSettled(page);

		// Pages of the list.
		const pages = Math.ceil(countsAtStart.open / 25);
		if (pages > 1) {
			const nav = `${LIST} nav[aria-label="Pages of candidates"]`;
			await page.click(`${nav} button:has-text("Last")`);
			await labSettled(page);
			now = await labState(page);
			check(`"Last" opens page ${pages} of ${pages} with the candidates that are left`, now.status.endsWith(`Page ${pages} of ${pages}.`) && now.rows.length === countsAtStart.open - 25 * (pages - 1) && (await page.isDisabled(`${nav} button:has-text("Next")`)), now.status);
			await page.click(`${nav} button:has-text("Previous")`);
			await labSettled(page);
			check('"Previous" goes one page back', (await labState(page)).status.endsWith(`Page ${pages - 1} of ${pages}.`));
			await page.click(`${nav} button:has-text("First")`);
			await labSettled(page);
			now = await labState(page);
			check('"First" goes to page 1, where "First" and "Previous" are greyed', now.status.endsWith(`Page 1 of ${pages}.`) && now.rows[0].title === firstTitle && (await page.isDisabled(`${nav} button:has-text("First")`)) && (await page.isDisabled(`${nav} button:has-text("Previous")`)), now.status);
			await page.click(`${nav} button:has-text("Next")`);
			await labSettled(page);
			check('"Next" goes to page 2', (await labState(page)).status.endsWith(`Page 2 of ${pages}.`));
			await page.click(`${nav} button:has-text("First")`);
			await labSettled(page);
		}

		// One candidate: its three tabs.
		await page.click(`${LIST} .sma-row >> nth=0`);
		await page.waitForSelector(`${CHOSEN} h2`);
		now = await labState(page);
		check(`choosing "${firstTitle}" opens it beside the list and marks its row`, now.title === firstTitle && now.rows[0].current && /public memories: .* name it in the title or the Subject field/.test(now.chosenText), now.chosenText.slice(0, 200));
		const evidence = await page.$$eval(`${PANEL} h3`, (list) => list.map((h3) => h3.textContent.trim()));
		check('"What speaks for it" shows how the score is made up, its phrases and what it overlaps with', evidence.length === 3 && /^How the score of \d+ is made up$/.test(evidence[0]) && evidence[1] === 'Its phrases' && evidence[2] === 'What it overlaps with', evidence.join(' | '));
		const filedUnder = await page.$$eval(`${PANEL} table:has(th:text-is("Its memories are also filed under")) tbody td:first-child`, (cells) => cells.map((cell) => cell.textContent.trim()));
		check('the terms its memories are also filed under are named as people know them (no stored name with "_", no bare record number)', filedUnder.every((term) => /^[A-Z][^:]+: \S/.test(term) && !term.includes('_') && !/^(State|Council|Camp|Lodge): \d+$/.test(term)), filedUnder.join(' | '));
		const points = await page.$$eval(`${PANEL} > div:first-child table td:first-child`, (cells) => cells.map((cell) => Number(cell.textContent.replace('+', ''))));
		check('the points add up to the score (never under 0 or over 100)', Math.max(0, Math.min(100, points.reduce((a, b) => a + b, 0))) === numberIn(evidence[0]), points.join(' + '));
		check('three things are suggested, each "Not decided" with Approve and Reject', now.suggestions.length >= 1 && now.suggestions.every((one) => one.chip === 'Not decided' && JSON.stringify(one.buttons) === JSON.stringify(['Approve', 'Reject'])) && now.suggestions[now.suggestions.length - 1].label === 'A discovery card', JSON.stringify(now.suggestions));
		await picture(s, 'laboratory-candidate');

		await page.click(`${CHOSEN} [role="tab"]:has-text("Its memories")`);
		await page.waitForSelector(`${PANEL} table tbody tr`);
		const memoriesTotal = numberIn(await page.textContent(`${CHOSEN} [role="tab"]:has-text("Its memories")`));
		let memories = await page.$$eval(`${PANEL} table tbody tr`, (rows) => rows.map((row) => ({ text: row.querySelector('a')?.innerText.replace(/\s+/g, ' ').trim() ?? '', href: row.querySelector('a')?.href ?? '', where: row.children[1].textContent.trim() })));
		const memoriesSaid = squash(await page.textContent(`${PANEL} p`));
		check(`"Its memories (${memoriesTotal})" lists the first ${Math.min(20, memoriesTotal)}, each with where it is found, 20 to a page`, memories.length === Math.min(20, memoriesTotal) && memories.every((memory) => memory.text !== '' && memory.where !== '') && memoriesSaid.startsWith(`The ${memoriesTotal.toLocaleString('en-US')} public memories that are about it`), `${memories.length} rows; ${memoriesSaid}`);
		await picture(s, 'laboratory-memories');
		for (const memory of memories.slice(0, 2).filter((one) => one.href !== '')) {
			await memoryLink(s, memory, 'Laboratory, its memories', false);
		}
		const memoryPages = Math.ceil(memoriesTotal / 20);
		if (memoryPages > 1) {
			const nav = `${CHOSEN} nav[aria-label="Pages of memories"]`;
			await page.click(`${nav} button:has-text("Last")`);
			await page.waitForFunction((wanted) => document.querySelector('section[aria-label="The chosen candidate"] nav[aria-label="Pages of memories"]')?.textContent.includes(wanted), `Page ${memoryPages} of ${memoryPages}`);
			await page.waitForTimeout(200);
			memories = await page.$$eval(`${PANEL} table tbody tr`, (rows) => rows.map((row) => row.textContent));
			check(`its memories: "Last" opens page ${memoryPages} of ${memoryPages} with the ${memoriesTotal - 20 * (memoryPages - 1)} that are left`, memories.length === memoriesTotal - 20 * (memoryPages - 1), `${memories.length} rows`);
			await page.click(`${nav} button:has-text("First")`);
			await page.waitForFunction((wanted) => document.querySelector('section[aria-label="The chosen candidate"] nav[aria-label="Pages of memories"]')?.textContent.includes(wanted), `Page 1 of ${memoryPages}`);
		}

		await page.click(`${CHOSEN} [role="tab"]:has-text("Preview of the card")`);
		await page.waitForSelector(`${CHOSEN} .sma-card`);
		const card = squash(await page.textContent(`${CHOSEN} .sma-card`));
		const previewText = squash(await page.textContent(`${PANEL}`));
		check('"Preview of the card" shows the card, the count by kind of memory, and what the public would see today', card.includes(firstTitle) && card.includes('public memories expected') && previewText.includes('Preview count by kind of memory') && /(Listed for the public today under the subject|How many the public would see today cannot be counted)/.test(previewText), previewText.slice(0, 300));
		check('the card in the preview shows no made-up card text and no finding, and says a historian writes the sentence', !card.includes('See what has been saved about') && !/public memor(y|ies) names? "/.test(card) && card.includes('No card text is sent. A historian writes the sentence a visitor reads on the card'), card);
		await picture(s, 'laboratory-preview');
		await page.click(`${CHOSEN} [role="tab"]:has-text("What speaks for it")`);
		await clean(s, 'Laboratory, one candidate');

		// A candidate inside a wider subject: the link opens the wider one.
		if (inside !== '') {
			await page.selectOption(WHERE, inside);
			await labSettled(page);
			const rowsInside = (await labState(page)).rows.length;
			let followed = false;
			for (let index = 0; index < Math.min(rowsInside, 8) && !followed; index++) {
				await page.click(`${LIST} .sma-row >> nth=${index}`);
				await page.waitForFunction((n) => document.querySelectorAll('section[aria-label="Candidates"] .sma-row')[n]?.getAttribute('aria-current') === 'true' && !!document.querySelector('section[aria-label="The chosen candidate"] h2'), index);
				await page.waitForTimeout(300);
				const link = page.locator(`${CHOSEN} header p a`);
				if ((await link.count()) > 0) {
					const wider = squash(await link.textContent()).replace(/[“”]/g, '');
					const narrower = (await labState(page)).title;
					await link.click();
					await page.waitForFunction((was) => (document.querySelector('section[aria-label="The chosen candidate"] h2')?.textContent ?? was) !== was, narrower);
					now = await labState(page);
					check(`"${narrower}" sits inside the wider subject "${wider}": the link opens the wider subject`, now.title.toLowerCase() === wider.toLowerCase() || now.chosenText.toLowerCase().includes(wider.toLowerCase()), now.title);
					followed = true;
				}
			}
			check('a candidate inside a wider subject names it, with a link when the wider one is a candidate too', followed || rowsInside > 0, 'no candidate with a link was among the first eight');
			await page.selectOption(WHERE, '');
			await labSettled(page);
		}

		// Decisions on single lines. Approve is pressed on the card line only: that only marks it.
		await page.selectOption(SHOW, 'open');
		await labSettled(page);
		await page.click(`${LIST} .sma-row >> nth=0`);
		await page.waitForFunction((title) => document.querySelector('section[aria-label="The chosen candidate"] h2')?.textContent.trim() === title, firstTitle);
		const cardLine = suggestion(page, 'A discovery card');
		let seen = await labPress(page, cardLine.locator('button:has-text("Approve")'));
		await stays(page, MESSAGE, 'the Laboratory after a press');
		now = await labState(page);
		check('Approve on the card line: the page says it is working, then "Approved. Nothing is made from a card until you press ..."', seen[0] === 'Approving. Please wait…' && now.message === 'Approved. Nothing is made from a card until you press "Create draft discovery collection".' && now.messageKind === 'done', JSON.stringify([seen, now.message]));
		const cardNow = now.suggestions[now.suggestions.length - 1];
		check('the card line reads "Approved", with when, and offers "Take the approval back"', cardNow.chip === 'Approved' && cardNow.buttons.includes('Take the approval back') && cardNow.buttons.every((button) => ['Create draft discovery collection', 'Take the approval back'].includes(button)), JSON.stringify(cardNow));
		check('its row in the list shows "Card: Approved", and "Approved or sent on" counts one more', now.rows[0].chips.includes('Card: Approved') && now.counts.approved === countsAtStart.approved + 1, JSON.stringify([now.rows[0].chips, now.counts]));
		check('one decision is remembered in the table', state().decisions === found.decisions + 1, `${state().decisions}`);
		await picture(s, 'laboratory-approved');
		await page.selectOption(SHOW, 'approved');
		await labSettled(page);
		check('Show "Approved or sent on" lists it', (await labState(page)).rows.some((row) => row.title === firstTitle));
		seen = await labPress(page, cardLine.locator('button:has-text("Take the approval back")'));
		now = await labState(page);
		check('"Take the approval back": "The decision was taken back. It is not decided again." and the line reads "Not decided"', now.message === 'The decision was taken back. It is not decided again.' && now.suggestions[now.suggestions.length - 1].chip === 'Not decided' && now.counts.approved === countsAtStart.approved, JSON.stringify([seen, now.message, now.counts]));
		await page.selectOption(SHOW, 'open');
		await labSettled(page);

		const firstLine = page.locator(`${CHOSEN} section[aria-label="What is suggested"] li >> nth=0`);
		seen = await labPress(page, firstLine.locator('button:has-text("Reject")'));
		now = await labState(page);
		check('Reject on the first line: "Rejected. It stays rejected on later scans until you take the decision back."', seen[0] === 'Rejecting. Please wait…' && now.message === 'Rejected. It stays rejected on later scans until you take the decision back.' && now.suggestions[0].chip === 'Rejected' && JSON.stringify(now.suggestions[0].buttons) === JSON.stringify(['Take the rejection back']), JSON.stringify([seen, now.message, now.suggestions[0]]));
		check('the row in the list shows the rejection as a chip', now.rows[0].chips.some((chip) => chip.endsWith(': Rejected')), now.rows[0].chips.join(', '));
		seen = await labPress(page, firstLine.locator('button:has-text("Take the rejection back")'));
		now = await labState(page);
		check('"Take the rejection back" sets it back to "Not decided"', now.message === 'The decision was taken back. It is not decided again.' && now.suggestions[0].chip === 'Not decided' && state().decisions === found.decisions, JSON.stringify([now.message, now.suggestions[0]]));

		// An everyday word, one at a time.
		seen = await labPress(page, `${CHOSEN} button:has-text("Set aside as an everyday word")`);
		now = await labState(page);
		check(`"Set aside as an everyday word": "${firstTitle}" leaves the list and is counted as an everyday word`, now.message.startsWith(`"${firstTitle}" is set aside as an everyday word. It has left the list of candidates`) && !now.rows.some((row) => row.title === firstTitle) && now.counts.open === countsAtStart.open - 1 && now.counts.everyday === countsAtStart.everyday + 1 && now.wordsTab === `Everyday words (${found.words + 1})`, JSON.stringify([now.message, now.counts, now.wordsTab]));
		check('the candidate itself now offers to put the word back', now.chosenText.includes(`“${firstTitle}” is set aside as an everyday word. The next scan does not offer it.`), now.chosenText.slice(-300));
		await page.selectOption(SHOW, 'everyday');
		await labSettled(page);
		now = await labState(page);
		check('Show "Set aside as everyday words" lists it, marked "Everyday word"', now.rows.some((row) => row.title === firstTitle && row.chips.includes('Everyday word')), JSON.stringify(now.rows));
		await page.click('.sma-lab [role="tab"]:has-text("Everyday words")');
		await page.waitForSelector('section[aria-label="Everyday words"] table');
		const wordRows = await page.$$eval('section[aria-label="Everyday words"] tbody tr', (rows) => rows.map((row) => row.innerText.replace(/\s+/g, ' ').trim()));
		check('the tab "Everyday words" lists it with when it was set aside', wordRows.some((row) => row.startsWith(firstTitle) && /\d{4}-\d{2}-\d{2} \d{2}:\d{2}/.test(row)), wordRows.join(' | '));
		await picture(s, 'laboratory-everyday-words');
		seen = await labPress(page, page.locator('section[aria-label="Everyday words"] tbody tr').filter({ hasText: firstTitle }).locator('button'));
		now = await labState(page);
		check('"Put ... back" there: the word leaves the list of everyday words', seen[0] === 'Putting the word back. Please wait…' && /was put back\. It is offered as a candidate again from the next scan on\.$/.test(now.message) && now.wordsTab === `Everyday words (${found.words})` && state().words === found.words, JSON.stringify([seen, now.message, now.wordsTab]));
		await page.click('.sma-lab [role="tab"]:has-text("Candidates")');
		await page.selectOption(SHOW, 'open');
		await labSettled(page);
		now = await labState(page);
		check('the candidate is back in the list of candidates not decided yet', now.counts.open === countsAtStart.open && now.rows[0].title === firstTitle, JSON.stringify(now.counts));

		// With the ticked.
		const boxes = page.locator(`${LIST} input[aria-label^="Tick "]`);
		check('every row has a tick box; with none ticked the four buttons are greyed', (await boxes.count()) === now.rows.length && (await page.$$eval(`${LIST} .sma-ticked button`, (buttons) => buttons.map((button) => button.textContent.trim() + (button.disabled ? '' : ' (live)')))).join(', ') === 'Approve all, Reject all, Take decisions back, Set aside as everyday words', await page.textContent(`${LIST} .sma-ticked`));
		for (const index of [1, 2, 3]) {
			await boxes.nth(index).check();
		}
		now = await labState(page);
		const three = now.rows.slice(1, 4).map((row) => row.title);
		check('ticking three candidates says "3 ticked"', now.ticked === 3 && now.tickedLine.endsWith('· 3 ticked'), now.tickedLine);
		await picture(s, 'laboratory-ticked');

		await page.click(`${LIST} .sma-ticked button:has-text("Approve all")`);
		await page.waitForTimeout(600);
		now = await labState(page);
		check('"Approve all" asks first, saying what is sent and that it cannot be taken back here; answering No changes nothing', /^Approve everything suggested for the 3 ticked candidates\? Each subject is sent to the historical dictionary as a candidate entry and each rule as a draft rule, and that cannot be taken back here\./.test(dialogs[dialogs.length - 1] ?? '') && now.ticked === 3 && now.counts.approved === countsAtStart.approved && state().decisions === found.decisions && stopped.length === 0, JSON.stringify([dialogs, now.counts]));

		seen = await labPress(page, `${LIST} .sma-ticked button:has-text("Reject all")`);
		now = await labState(page);
		const rejectedLines = numberIn(now.message.replace('Rejected ', ''));
		check('"Reject all": the page says it is working, then how many suggestions of 3 candidates were rejected', seen[0] === 'Working on the 3 ticked candidates. Please wait…' && /^Rejected \d+ suggestions of 3 candidates\. They stay rejected on later scans until you take the decisions back\.$/.test(now.message) && rejectedLines >= 3 && rejectedLines <= 9, JSON.stringify([seen, now.message]));
		check('the three leave the list, "Rejected" counts three more, and nothing is ticked any more', three.every((title) => !now.rows.some((row) => row.title === title)) && now.counts.rejected === countsAtStart.rejected + 3 && now.counts.open === countsAtStart.open - 3 && now.ticked === 0, JSON.stringify([now.counts, now.ticked]));
		check('the decisions are remembered in the table', state().decisions === found.decisions + rejectedLines, `${state().decisions}`);
		await page.selectOption(SHOW, 'rejected');
		await labSettled(page);
		now = await labState(page);
		check('Show "Rejected" lists the three', three.every((title) => now.rows.some((row) => row.title === title)), now.rows.map((row) => row.title).join(', '));
		await page.check(`${LIST} .sma-ticked label input`);
		now = await labState(page);
		check(`"Tick all ${now.rows.length} on this page" ticks every row`, now.ticked === now.rows.length && now.tickedLine.endsWith(`· ${now.rows.length} ticked`), now.tickedLine);
		await page.uncheck(`${LIST} .sma-ticked label input`);
		check('unticking it unticks every row', (await labState(page)).ticked === 0);
		for (const title of three) {
			await page.locator(`${LIST} li`).filter({ has: page.locator(`.font-semibold:text-is("${title.replace(/"/g, '\\"')}")`) }).locator('input[type="checkbox"]').check();
		}
		seen = await labPress(page, `${LIST} .sma-ticked button:has-text("Take decisions back")`);
		now = await labState(page);
		check('"Take decisions back" for the three: their decisions are taken back and "Rejected" counts as before', now.message === `Took back ${rejectedLines} decisions of 3 candidates. They are not decided again.` && now.counts.rejected === countsAtStart.rejected && now.counts.open === countsAtStart.open && state().decisions === found.decisions, JSON.stringify([seen, now.message, now.counts, state().decisions]));
		await page.selectOption(SHOW, 'open');
		await labSettled(page);

		for (const index of [1, 2]) {
			await boxes.nth(index).check();
		}
		const two = (await labState(page)).rows.slice(1, 3).map((row) => row.title);
		seen = await labPress(page, `${LIST} .sma-ticked button:has-text("Set aside as everyday words")`);
		now = await labState(page);
		check('"Set aside as everyday words" for two ticked: both leave the list and are counted as everyday words', now.message.startsWith('2 candidates were set aside as everyday words. They have left the list of candidates') && two.every((title) => !now.rows.some((row) => row.title === title)) && now.counts.everyday === countsAtStart.everyday + 2 && now.wordsTab === `Everyday words (${found.words + 2})`, JSON.stringify([seen, now.message, now.counts]));
		await page.click('.sma-lab [role="tab"]:has-text("Everyday words")');
		await page.waitForSelector('section[aria-label="Everyday words"] table');
		const wordBoxes = page.locator('section[aria-label="Everyday words"] tbody input[type="checkbox"]');
		for (const title of two) {
			await page.locator('section[aria-label="Everyday words"] tbody tr').filter({ hasText: title }).locator('input[type="checkbox"]').check();
		}
		check('the tab "Everyday words" has a tick box on every word; two are ticked', (await wordBoxes.count()) === found.words + 2 && squash(await page.textContent('section[aria-label="Everyday words"] [role="group"]')).includes('· 2 ticked'), squash(await page.textContent('section[aria-label="Everyday words"] [role="group"]')));
		await picture(s, 'laboratory-everyday-ticked');
		seen = await labPress(page, 'section[aria-label="Everyday words"] button:has-text("Put the ticked back")');
		now = await labState(page);
		check('"Put the ticked back": "2 words were put back. ..." and the list of everyday words is as it was', seen[0] === 'Putting 2 words back. Please wait…' && now.message === '2 words were put back. They are offered as candidates again from the next scan on.' && now.wordsTab === `Everyday words (${found.words})`, JSON.stringify([seen, now.message, now.wordsTab]));
		await page.click('.sma-lab [role="tab"]:has-text("Candidates")');
		await labSettled(page);
		now = await labState(page);
		check('all the counts are as they were when the page was opened', JSON.stringify(now.counts) === JSON.stringify(countsAtStart), JSON.stringify([countsAtStart, now.counts]));
		await clean(s, 'Laboratory, decisions');

		// A narrow window: the candidate opens under the list, and the page goes to it.
		await page.setViewportSize({ width: 900, height: 800 });
		await page.click(`${LIST} .sma-row >> nth=4`);
		await page.waitForTimeout(900);
		const narrow = await page.evaluate(() => {
			const chosen = document.querySelector('section[aria-label="The chosen candidate"]').getBoundingClientRect();
			return { top: Math.round(chosen.top), height: window.innerHeight, back: !!document.querySelector('section[aria-label="The chosen candidate"] a')?.offsetParent };
		});
		check('in a narrow window (900 wide) choosing a candidate moves the page to it, with a link back to the list', narrow.top >= 0 && narrow.top < narrow.height / 2 && narrow.back, JSON.stringify(narrow));
		await page.screenshot({ path: path.join(PICTURES, `${s.login}-laboratory-narrow-900.png`) });
		await page.click(`${CHOSEN} a:has-text("Back to the list of candidates")`);
		await page.waitForTimeout(500);
		const listTop = await page.evaluate(() => Math.round(document.querySelector('section[aria-label="Candidates"]').getBoundingClientRect().top));
		check('"Back to the list of candidates" moves the page back to the list', listTop >= 0 && listTop < 400, `${listTop}`);
		await page.setViewportSize({ width: 1440, height: 900 });

		check('nothing was sent on: no request to send left the browser', stopped.length === 0, stopped.join(', '));
		const end = state();
		check('the decisions and the everyday words are as they were found', end.decisions === found.decisions && end.words === found.words, JSON.stringify([found, end]));
	} finally {
		await s.stop();
	}
}

// ---------------------------------------------------------------------------------------

const before = state();
console.log(`Scouting Memories Analysis ${before.version}: the click-through. Pictures go to ${PICTURES}`);
console.log(`Found: ${before.decisions} decisions, ${before.words} everyday words, settings ${JSON.stringify(before.settings)}, newest scan ${before.scans[0]?.id ?? 'none'} (${before.scans[0]?.status ?? ''}).`);

try {
	if (part('rights')) {
		await rights();
	}
	if (part('scan')) {
		await scan();
	}
	if (part('reports') || part('details')) {
		await reports('smtest_historian');
		await reports('smtest_admin');
	}
	if (part('settings')) {
		await settings();
	}
	if (part('laboratory')) {
		await laboratory('smtest_historian');
		await laboratory('smtest_admin');
	}
} catch (error) {
	check('the click-through ran to its end', false, error.stack ?? String(error));
}

const after = state();
heading('The database at rest');
check('decisions as found', after.decisions === before.decisions, `${before.decisions} before, ${after.decisions} now`);
check('everyday words as found', after.words === before.words, `${before.words} before, ${after.words} now`);
check('settings as found', JSON.stringify(after.settings) === JSON.stringify(before.settings), JSON.stringify([before.settings, after.settings]));
check('no scan is left waiting part-way', !after.scans.some((scan) => scan.status === 'running'), JSON.stringify(after.scans));

const { checks, failed, droppedConnections } = tally();
if (droppedConnections) {
	console.log(`
${droppedConnections} times the web server dropped a connection for a file that is not this plugin's; each such page was loaded again and looked at again.`);
}
console.log(`\n${checks - failed.length} of ${checks} checks passed.`);
if (failed.length) {
	console.log('Failed:\n  ' + failed.join('\n  '));
	process.exit(1);
}
