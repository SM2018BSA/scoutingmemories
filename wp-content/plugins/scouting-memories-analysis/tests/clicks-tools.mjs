/**
 * The tools the two click-throughs share: tests/clicks.mjs (nothing is sent on) and
 * tests/clicks-send.mjs (the sending).
 *
 * One job: sign in through Session 0's helper, count the checks, read this plugin's own
 * data, take the pictures, watch a scan on the Scan tab, and read and press the Card Discovery
 * Laboratory.
 *
 * It is not run by itself.
 */
import { mkdirSync } from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const helper = await import('file:///E:/WEB/docs/historical-discovery-system/tests/browser/signed-in.mjs');
export const wp = helper.wp;

/** The signed-in browser a page belongs to, so a page alone is enough to wait for it. */
const sessions = new WeakMap();

export async function signedIn(...how) {
	const s = await helper.signedIn(...how);
	sessions.set(s.page, s);
	return s;
}

/**
 * Waits until the page has arrived where WordPress sent it. After a sent form WordPress
 * answers "go there instead", which reaches this browser as a tiny page that moves on by
 * itself; the helper's settle() waits for the page after it.
 */
export async function arrived(page) {
	await sessions.get(page).settle(page);
}

const HERE = path.dirname(fileURLToPath(import.meta.url));
export const option = (name, fallback) => (process.argv.find((a) => a.startsWith(`--${name}=`)) ?? `--${name}=${fallback}`).split('=').slice(1).join('=');
export const PICTURES = option('pictures', path.join(HERE, 'pictures'));
mkdirSync(PICTURES, { recursive: true });

export const LABORATORY = '/wp-admin/admin.php?page=sma-laboratory';
const STATE_FILE = 'wp-content/plugins/scouting-memories-analysis/tests/clicks-state.php';

// ---------------------------------------------------------------------------------------
// Small tools
// ---------------------------------------------------------------------------------------

let checks = 0;
const failed = [];

export function check(what, is, detail = '') {
	checks++;
	console.log((is ? '  ok      ' : '  FAILED  ') + what + (!is && detail !== '' ? '\n          ' + String(detail).slice(0, 700) : ''));
	if (!is) {
		failed.push(what);
	}
	return is;
}

export function heading(text) {
	console.log('\n' + text);
}

/** This plugin's own data, as tests/clicks-state.php reports it. */
export function state(ask = 'show', ...more) {
	const lines = wp(['eval-file', STATE_FILE, ask, ...more]).trim().split(/\r?\n/).filter((line) => line.trim().startsWith('{'));
	return JSON.parse(lines[lines.length - 1]);
}

export const squash = (text) => String(text ?? '').replace(/\s+/g, ' ').trim();
export const numberIn = (text) => Number((String(text ?? '').match(/[\d,]+/) ?? ['0'])[0].replace(/,/g, ''));

// The helper fetches every file of a page through node, a hundred at a time, and now and then
// the web server drops one of those connections ("socket hang up"). A person's browser does not
// load pages that way. So when a file that is not this plugin's was dropped, the page is loaded
// again and looked at again; what this plugin serves itself is never excused.
let droppedConnections = 0;
const OWN = /scouting-memories-analysis|sm-analysis/;
const dropped = (problem) => problem.kind === 'failed' && /socket hang up|ECONNRESET/.test(problem.detail) && !OWN.test(problem.detail);

/** Loads the page again while another plugin's or WordPress's file was dropped on the way. */
async function loadedWhole(s) {
	for (let again = 0; again < 3 && s.problems.some(dropped); again++) {
		droppedConnections += s.problems.filter(dropped).length;
		s.problems.splice(0);
		await s.page.reload({ waitUntil: 'load' });
		await s.settle();
	}
}

export async function open(s, address) {
	await s.open(address);
	await loadedWhole(s);
}

/**
 * A message a person must see is still in the page, and can be seen, a good second after
 * the page loaded. (On this site another plugin takes every WordPress notice out of the page
 * a moment after loading; this plugin's own boxes must stay where they are.) Answers its text.
 */
export async function stays(page, selector, what) {
	await page.waitForTimeout(1300);
	const seen = await page.evaluate((chosen) => [...document.querySelectorAll(chosen)]
		.filter((box) => box.isConnected && box.getClientRects().length > 0 && getComputedStyle(box).visibility !== 'hidden' && !box.closest('#wpadminbar'))
		.map((box) => box.innerText.replace(/\s+/g, ' ').trim())
		.filter((text) => text !== ''), selector);
	check(`${what}: the message is still on the page, where the person looks, a second after loading`, seen.length > 0, `nothing to see at ${selector}`);
	return seen.join(' | ');
}

/** No PHP error on the page, and no script error or failed request since the last look. */
export async function clean(s, where, allowed = null) {
	// A page that is doing something by itself (the Laboratory, a scan that runs) is not loaded again.
	const busy = await s.page.evaluate(() => !!document.querySelector('.sma-lab') || /is running|Starting|Going on|Stopping|Cancelling/.test(document.querySelector('#sma-scan-status')?.textContent ?? ''));
	if (!busy) {
		await loadedWhole(s);
	}
	const php = await s.phpErrors();
	const problems = s.problems.splice(0).filter((problem) => !(allowed && allowed.test(problem.kind + ' ' + problem.detail)));
	check(`${where}: no PHP error, no script error, no failed request`, php.length === 0 && problems.length === 0, JSON.stringify({ php, problems }));
}

/** A picture at 1440 and at 1024 wide; the page may not be wider than the window. */
export async function picture(s, name, widths = [1440, 1024]) {
	for (const width of widths) {
		await s.page.setViewportSize({ width, height: 900 });
		await s.page.evaluate(() => window.scrollTo(0, 0)); // So the dashboard's own top bar is at the top of the picture.
		await s.page.waitForTimeout(250);
		await s.page.screenshot({ path: path.join(PICTURES, `${s.login}-${name}-${width}.png`), fullPage: true });
		const over = await s.page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
		check(`${name} as ${s.login}, ${width} wide: the page is not wider than the window`, over <= 1, `${over} pixels too wide`);
	}
	await s.page.setViewportSize({ width: 1440, height: 900 });
}

// When the web server drops a connection, the browser driver can also throw from inside itself
// (it reads the certificate of a connection that is gone). That is counted with the dropped
// connections. Anything else thrown there is a failed check, and the run goes on.
process.on('uncaughtException', (error) => {
	if (/captureSecurityDetails/.test(error.stack ?? '')) {
		droppedConnections++;
		return;
	}
	check('nothing broke inside the browser driver', false, error.stack ?? String(error));
});

/** How many checks there were, which failed, and how often the web server dropped a connection. */
export function tally() {
	return { checks, failed, droppedConnections };
}

// ---------------------------------------------------------------------------------------
// The Scan tab
// ---------------------------------------------------------------------------------------

export const scanState = (page) => page.evaluate(() => {
	const shown = (element) => !!element && getComputedStyle(element).display !== 'none';
	const bar = document.querySelector('#sma-scan-bar');
	const error = document.querySelector('#sma-scan-error');
	return {
		status: document.querySelector('#sma-scan-status')?.textContent ?? '',
		bar: shown(bar) ? Number(bar.value) : null,
		error: shown(error) ? error.textContent : '',
		buttons: [...document.querySelectorAll('#sma-scan button')].filter(shown).map((button) => button.textContent.trim() + (button.disabled ? ' (greyed)' : '')),
	};
});

/** Waits until the status line fits; answers every different line it saw on the way. */
export async function watchScan(page, until, seconds) {
	const seen = [];
	const end = Date.now() + seconds * 1000;
	while (Date.now() < end) {
		let now;
		try {
			now = await scanState(page);
		} catch {
			await page.waitForTimeout(300); // The page is loading again.
			continue;
		}
		if (seen[seen.length - 1] !== now.status) {
			seen.push(now.status);
		}
		if (until(now)) {
			return { seen, now };
		}
		await page.waitForTimeout(200);
	}
	return { seen, now: null };
}

export const percentOf = (status) => Number((status.match(/\((\d+)%\)/) ?? [0, -1])[1]);
export const finished = (now) => /^Scan \d+ finished: /.test(now.status) && !/Loading/.test(now.status);
/** A scan newer than scan number "was" has finished and the page has loaded again. */
export const finishedAfter = (was) => (now) => finished(now) && numberIn(now.status) > was;

// ---------------------------------------------------------------------------------------
// The Card Discovery Laboratory
// ---------------------------------------------------------------------------------------

export const LIST = 'section[aria-label="Candidates"]';
export const CHOSEN = 'section[aria-label="The chosen candidate"]';
/** The tab of the chosen candidate that is open now. */
export const PANEL = `${CHOSEN} [role="tabpanel"][data-state="active"]`;
export const SHOW = `${LIST} label:has-text("Show") select`;
export const WHERE = `${LIST} label:has-text("Where it would go") select`;
export const SEARCH = `${LIST} input[type="search"]`;
export const MESSAGE = '.sma-lab p.sma-notice[aria-live="polite"]';

export const labState = (page) => page.evaluate(() => {
	const text = (element) => (element?.innerText ?? '').replace(/\s+/g, ' ').trim();
	const list = document.querySelector('section[aria-label="Candidates"]');
	const chosen = document.querySelector('section[aria-label="The chosen candidate"]');
	const counts = {};
	for (const option of list?.querySelectorAll('label:first-of-type select option') ?? []) {
		counts[option.value] = Number((option.textContent.match(/\(([\d,]+)\)/) ?? [0, '0'])[1].replace(/,/g, ''));
	}
	return {
		counts,
		status: text(list?.querySelector('p[role="status"]')),
		rows: [...(list?.querySelectorAll('.sma-row') ?? [])].map((row) => ({ title: text(row.querySelector('.font-semibold')), line: text(row), chips: [...row.querySelectorAll('.sma-chip')].map(text), current: row.getAttribute('aria-current') === 'true' })),
		ticked: [...(list?.querySelectorAll('input[aria-label^="Tick "]') ?? [])].filter((box) => box.checked).length,
		tickedLine: text(list?.querySelector('.sma-ticked label')),
		message: text(document.querySelector('.sma-lab p.sma-notice[aria-live="polite"]')),
		messageKind: document.querySelector('.sma-lab p.sma-notice[aria-live="polite"]')?.getAttribute('data-kind') ?? '',
		title: text(chosen?.querySelector('h2')),
		chosenText: text(chosen),
		suggestions: [...(chosen?.querySelectorAll('section[aria-label="What is suggested"] li') ?? [])].map((li) => ({ label: text(li.querySelector('strong')), chip: text(li.querySelector('.sma-chip')), buttons: [...li.querySelectorAll('button')].map(text) })),
		wordsTab: text(document.querySelector('[role="tab"]:nth-of-type(2)')),
	};
});

/** Presses something in the Laboratory and waits for the answer that replaces "Please wait". */
export async function labPress(page, locator) {
	await page.evaluate(() => {
		window.smaSeen = [];
		window.smaWatch?.disconnect();
		window.smaWatch = new MutationObserver(() => {
			const now = document.querySelector('.sma-lab p.sma-notice[aria-live="polite"]')?.textContent ?? '';
			if (now && window.smaSeen[window.smaSeen.length - 1] !== now) {
				window.smaSeen.push(now);
			}
		});
		window.smaWatch.observe(document.querySelector('.sma-lab'), { subtree: true, childList: true, characterData: true });
	});
	await (typeof locator === 'string' ? page.click(locator) : locator.click());
	await page.waitForFunction(() => window.smaSeen.length > 0 && !/Please wait/.test(window.smaSeen[window.smaSeen.length - 1]) && !document.querySelector('.sma-lab button.button-primary[disabled], .sma-ticked input[disabled]'), null, { timeout: 60000 });
	await page.waitForTimeout(150);
	return page.evaluate(() => window.smaSeen);
}

export async function labSettled(page) {
	await page.waitForFunction(() => {
		const status = document.querySelector('section[aria-label="Candidates"] p[role="status"]')?.textContent ?? '';
		return status !== '' && !/Reading the candidates/.test(status);
	});
	await page.waitForTimeout(200);
}

export function suggestion(page, label) {
	return page.locator(`${CHOSEN} section[aria-label="What is suggested"] li`).filter({ has: page.locator(`strong:text-is("${label}")`) });
}
