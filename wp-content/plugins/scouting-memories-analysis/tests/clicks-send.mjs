/**
 * The sending click-through: everything in the Card Discovery Laboratory that hands
 * something to the historical dictionary (Scouting Memories Taxonomy) or to Scouting
 * Memories Discovery, clicked in a real, signed-in browser.
 *
 * RUN IT ONLY WHEN NOBODY ELSE IS WORKING IN THE HISTORICAL DICTIONARY. It makes real
 * candidate entries, draft rules and one draft collection in the test site's data.
 *
 * One command (the test site on this PC must be running):
 *   node E:/WEB/worktrees/sm-forms/wp-content/plugins/scouting-memories-analysis/tests/clicks-send.mjs --send
 * Without the word --send it only says what it would do and what is there now.
 *
 * What it clicks:
 *   as smtest_admin      a full scan from the Scan tab, so the candidates fit the dictionary
 *                        as it is today
 *   as smtest_historian  a narrower subject before its wider one ("Approve that one first"),
 *                        a rule before its subject, then the wider subject (Approve sends it
 *                        at once), its rule, its card: Approve, "Create draft discovery
 *                        collection", "Open the draft collection"; then "Send to the
 *                        historical dictionary" for the narrower subject and its rule;
 *                        "Take decisions back" for a ticked candidate that was sent on;
 *                        and a candidate that an approved subject already covers, when the
 *                        newest scan has one
 *   as smtest_admin      "Approve all" for two ticked candidates, with the question answered OK
 *
 * What it leaves: nothing, unless asked. At its end it removes what it made, and only that:
 * the candidate entries, their draft rules and the draft collection, through
 * tests/leftovers.php (which says what keeps that narrow), and its own decisions, through
 * tests/clicks-state.php. The scan it ran stays. It prints what it made and what it removed.
 *
 * Options:
 *   --send                 really do it
 *   --keep                 leave what it made in the test site's data, to look at it; the list
 *                          it prints then says exactly what is there
 *   --pictures=E:/a/folder where the pictures go (default: tests/pictures beside this file)
 *
 * The exit code is 0 when every check passed.
 */
import { CHOSEN, LABORATORY, LIST, PANEL, SEARCH, SHOW, check, clean, finishedAfter, heading, labPress, labSettled, labState, numberIn, open, picture, scanState, signedIn, squash, state, suggestion, tally, watchScan, wp } from './clicks-tools.mjs';

const SEND = process.argv.includes('--send');
const KEEP = process.argv.includes('--keep');
const ARCHIVE = '/wp-admin/admin.php?page=sma-archive-analysis';
const LEFTOVERS = 'wp-content/plugins/scouting-memories-analysis/tests/leftovers.php';

const SUBJECT = 'Add it to the historical dictionary';
const NARROWER = 'Add it to the historical dictionary, inside a wider subject';
const RULE = 'A draft rule that finds its memories';
const CARD = 'A discovery card';
const UNCHANGED = 'Nothing was published, and no memory was filed or changed.';
// Said after a draft collection was made: the card text is what visitors read.
const READ_CARD_TEXT = 'Open the draft collection from the card\'s line and write its "Card text" there before you publish it: visitors read that sentence on the card.';
/** What the page says about a collection that is a draft today (asked of Discovery when shown). */
const MADE = (id) => `A discovery collection was made for it. Its collection (number ${id}) is a draft: visitors do not see it until a person publishes it.`;
/** What the page adds when the other plugin does not let this person send. */
const SOMEONE_ELSE = 'It stays approved here. A person who may do that can open this candidate and send it on from this line.';
const SEND_OR_TAKE_BACK = JSON.stringify(['Send to the historical dictionary', 'Take the approval back']);

/** What this run made, as the screens named it. */
const made = { entries: [], rules: [], collections: [] };
const notes = [];
/** What the Laboratory counted before anything was pressed. */
let countsBefore = null;

function note(text) {
	notes.push(text);
	console.log('  note    ' + text);
}

/** What the dictionary and the collections hold of the given keys and numbers; with "yes" they are removed. */
function leftovers(since, keys, collections, remove = false) {
	const out = wp(['eval-file', LEFTOVERS, 'clicks', since.replace(' ', 'T'), keys.length ? keys.join(',') : '-', collections.length ? collections.join(',') : '-', ...(remove ? ['yes'] : [])]);
	const lines = out.trim().split(/\r?\n/).filter((line) => line.trim().startsWith('{'));
	return JSON.parse(lines[lines.length - 1]);
}

/** What the dictionary holds under this key; "there" is false when it holds nothing. */
function held(since, key) {
	return { there: false, why_kept: '', words: 0, rule_keys: [], rule_versions: 0, ...(leftovers(since, [key], []).found.entries[key] ?? {}) };
}

/** True when the dictionary holds no entry with this key. */
function free(since, key) {
	return held(since, key).there === false;
}

/**
 * A send the other plugin does not allow this person answers 403. That is the page
 * working, so those answers are taken off the list of problems, and counted.
 */
function refusedSends(s) {
	const is = (one) => one.kind === 'http 403' && /\/recommendations\/\d+\/send$/.test(one.detail);
	const found = s.problems.filter(is).length;
	for (let at = s.problems.length - 1; at >= 0; at--) {
		if (is(s.problems[at])) {
			s.problems.splice(at, 1);
		}
	}
	return found;
}

/** One of the Laboratory's own reading addresses, asked from the page as the page asks. */
function read(page, address) {
	return page.evaluate(async (path) => {
		const root = window.smaLaboratory.root.replace(/\/$/, '');
		const answer = await fetch(root + path, { credentials: 'same-origin', headers: { 'X-WP-Nonce': window.smaLaboratory.nonce, Accept: 'application/json' } });
		return answer.json();
	}, address);
}

/** Every candidate of the newest finished scan, whatever was decided about it. */
async function allCandidates(page) {
	const rows = [];
	for (let number = 1; number <= 10; number++) {
		const answer = await read(page, `/candidates?show=all&per_page=100&page=${number}`);
		rows.push(...answer.rows);
		if (rows.length >= answer.total || answer.rows.length === 0) {
			break;
		}
	}
	return rows;
}

const untouched = (row, types) => row.suggestions.length === types.length && types.every((type, index) => row.suggestions[index].type === type && row.suggestions[index].status === 'new') && !row.everyday;

/** Finds the candidate by its name with the search box and opens it. */
async function choose(page, title) {
	await page.selectOption(SHOW, 'all');
	await page.fill(SEARCH, title);
	await page.waitForTimeout(600);
	await labSettled(page);
	await page.locator(`${LIST} li`).filter({ has: page.locator(`.font-semibold:text-is("${title.replace(/"/g, '\\"')}")`) }).locator('.sma-row').click();
	await page.waitForFunction((wanted) => document.querySelector('section[aria-label="The chosen candidate"] h2')?.textContent.trim() === wanted, title);
	await page.waitForTimeout(300);
}

/**
 * A narrower candidate whose wider subject is a candidate too, both with nothing decided,
 * not covered by an approved subject and not in the dictionary.
 */
async function pickPair(page, since, rows) {
	for (const row of rows.filter((one) => one.inside !== '' && untouched(one, ['taxonomy_term', 'classification_rule', 'discovery_card'])).slice(0, 30)) {
		const narrow = (await read(page, `/candidates/${row.recommendation_id}`)).candidate;
		const above = rows.find((one) => one.recommendation_id === narrow.inside_id);
		if (!above || above.inside !== '' || !untouched(above, ['subject', 'classification_rule', 'discovery_card'])) {
			continue;
		}
		const wide = (await read(page, `/candidates/${above.recommendation_id}`)).candidate;
		if (narrow.approved_subject === '' && wide.approved_subject === '' && free(since, narrow.suggestions[0].proposal.entry_key) && free(since, wide.suggestions[0].proposal.entry_key)) {
			return { narrow, wide };
		}
	}
	return { narrow: null, wide: null };
}

/**
 * Two main candidates of the first page of "Not decided yet": not inside another, nothing
 * decided, not covered by an approved subject and not in the dictionary.
 */
async function pickTwo(page, since, notThese) {
	const two = [];
	for (const row of (await read(page, '/candidates?show=open&per_page=25&page=1')).rows.filter((one) => one.inside === '' && !notThese.includes(one.title) && untouched(one, ['subject', 'classification_rule', 'discovery_card']))) {
		const detail = (await read(page, `/candidates/${row.recommendation_id}`)).candidate;
		if (detail.approved_subject === '' && free(since, detail.suggestions[0].proposal.entry_key)) {
			two.push({ title: row.title, key: detail.suggestions[0].proposal.entry_key });
		}
		if (two.length === 2) {
			break;
		}
	}
	return two;
}

const line = (now, label) => now.suggestions.find((one) => one.label === label) ?? { chip: '', buttons: [] };
const lineText = async (page, label) => squash(await suggestion(page, label).textContent());

// ---------------------------------------------------------------------------------------

async function freshScan() {
	heading('A full scan as smtest_admin, so the candidates fit the dictionary as it is today');
	const s = await signedIn('smtest_admin');
	try {
		await open(s, ARCHIVE);
		const atRest = await scanState(s.page);
		if (!check('no scan is waiting part-way', !/waiting part-way/.test(atRest.status), atRest.status)) {
			return false;
		}
		await s.page.click('[data-sma-start="full"]');
		const watched = await watchScan(s.page, finishedAfter(numberIn(atRest.status)), 600);
		await s.page.waitForLoadState('load');
		await s.settle();
		return check('the full scan ran to its end on the screen', watched.now !== null, watched.seen.slice(-2).join(' | '));
	} finally {
		await s.stop();
	}
}

async function historian(since) {
	heading('Sending, one line at a time, as smtest_historian');
	const s = await signedIn('smtest_historian');
	const page = s.page;
	page.on('dialog', (dialog) => dialog.dismiss());
	let pair = null;
	try {
		await open(s, LABORATORY);
		await page.waitForSelector(`${LIST} .sma-row`);
		await labSettled(page);
		const top = squash(await page.textContent('.sma-lab .sma-panel'));
		if (!check('the page says Taxonomy and Discovery are both switched on and ready', top.includes('Scouting Memories Taxonomy is switched on. Approving a subject or a rule sends it there') && top.includes('Scouting Memories Discovery is switched on. An approved card can be made into a draft collection there.'), top)) {
			return;
		}
		const countsAtStart = (await labState(page)).counts;
		countsBefore = countsAtStart;

		const rows = await allCandidates(page);
		const { narrow, wide } = await pickPair(page, since, rows);
		if (!check('the newest scan has a narrower candidate inside a wider one, both not decided and not in the dictionary', narrow !== null, 'none among the first thirty')) {
			return;
		}
		const narrowKey = narrow.suggestions[0].proposal.entry_key;
		const wideKey = wide.suggestions[0].proposal.entry_key;
		console.log(`  note    wider subject "${wide.title}" (key ${wideKey}), narrower subject "${narrow.title}" (key ${narrowKey})`);

		// The narrower subject before its wider one.
		await choose(page, narrow.title);
		let seen = await labPress(page, suggestion(page, NARROWER).locator('button:has-text("Approve")'));
		let now = await labState(page);
		check(`Approve on the narrower subject "${narrow.title}" first: approved, but not sent, and the page says which subject to approve first`, seen[0] === 'Approving. Please wait…' && now.message === `Approved, but not sent on yet: The wider subject "${narrow.inside}" is not in the historical dictionary yet. Approve that one first, then send this one.` && now.messageKind === 'wait', JSON.stringify([seen, now.message]));
		check('its line reads "Approved" and offers "Send to the historical dictionary" and "Take the approval back"', line(now, NARROWER).chip === 'Approved' && JSON.stringify(line(now, NARROWER).buttons) === JSON.stringify(['Send to the historical dictionary', 'Take the approval back']), JSON.stringify(line(now, NARROWER)));
		check('nothing reached the dictionary', free(since, narrowKey));

		// Its rule before its subject is there.
		seen = await labPress(page, suggestion(page, RULE).locator('button:has-text("Approve")'));
		now = await labState(page);
		check('Approve on its rule before the subject is in the dictionary: approved, but not sent, with the reason', now.message === `Approved, but not sent on yet: The subject "${narrow.title}" is not in the historical dictionary yet. Approve the subject first, then send this rule.` && line(now, RULE).chip === 'Approved', now.message);
		await picture(s, 'send-approved-not-sent');

		// The wider subject: Approve sends it at once.
		await page.click(`${CHOSEN} header p a`);
		await page.waitForFunction((wanted) => document.querySelector('section[aria-label="The chosen candidate"] h2')?.textContent.trim() === wanted, wide.title);
		await page.waitForTimeout(300);
		seen = await labPress(page, suggestion(page, SUBJECT).locator('button:has-text("Approve")'));
		now = await labState(page);
		made.entries.push(wideKey);
		check(`Approve on the wider subject "${wide.title}": approved and sent on at once, and the page says where it went`, now.message === `Approved and sent on. In the historical dictionary as the entry "${wideKey}". It is a candidate entry, not approved yet. ${UNCHANGED}` && now.messageKind === 'done', JSON.stringify([seen, now.message]));
		const sentLine = await lineText(page, SUBJECT);
		check('its line reads "Sent on", names where it went, has no button and says where to change it', line(now, SUBJECT).chip === 'Sent on' && line(now, SUBJECT).buttons.length === 0 && sentLine.includes(`Where it went: In the historical dictionary as the entry "${wideKey}". It is a candidate entry, not approved yet.`) && sentLine.includes('It was sent on, so it can no longer be changed here. Change it where it went.'), sentLine);
		let there = held(since, wideKey);
		if (!check('the dictionary holds it as a candidate entry made by this test user', there.there && there.why_kept === '' && there.words >= 1, JSON.stringify(there))) {
			// Everything below needs the wider subject in the dictionary.
			check('the lines that follow the wider subject were clicked', false, `not clicked, because "${wide.title}" did not reach the dictionary; the page said: ${now.message}`);
			await picture(s, 'send-refused');
			return;
		}

		// Its rule: the dictionary takes a rule only from a person who may change rules.
		seen = await labPress(page, suggestion(page, RULE).locator('button:has-text("Approve")'));
		now = await labState(page);
		check('Approve on its rule as a Historian: approved, not sent, and the page says the dictionary does not let this person, that it stays approved and who can send it on', now.message === `Approved, but not sent on yet: You may not change classification rules. ${SOMEONE_ELSE}` && now.messageKind === 'wait' && line(now, RULE).chip === 'Approved' && JSON.stringify(line(now, RULE).buttons) === SEND_OR_TAKE_BACK, JSON.stringify([now.message, now.messageKind, line(now, RULE)]));
		check('no rule reached the dictionary', held(since, wideKey).rule_versions === 0, JSON.stringify(held(since, wideKey)));

		// Its card: Approve only marks it; Discovery makes a draft only for a person who may make collections.
		seen = await labPress(page, suggestion(page, CARD).locator('button:has-text("Approve")'));
		now = await labState(page);
		check('Approve on its card only marks it, and offers "Create draft discovery collection"', now.message === 'Approved. Nothing is made from a card until you press "Create draft discovery collection".' && JSON.stringify(line(now, CARD).buttons) === JSON.stringify(['Create draft discovery collection', 'Take the approval back']), JSON.stringify([now.message, line(now, CARD)]));
		seen = await labPress(page, suggestion(page, CARD).locator('button:has-text("Create draft discovery collection")'));
		now = await labState(page);
		check('"Create draft discovery collection" as a Historian: the page says it is sending, then that Discovery does not let this person; the card stays "Approved" with its buttons', seen[0] === 'Sending. Please wait…' && now.message === `Not sent: You may not make discovery collections. ${SOMEONE_ELSE}` && line(now, CARD).chip === 'Approved' && JSON.stringify(line(now, CARD).buttons) === JSON.stringify(['Create draft discovery collection', 'Take the approval back']), JSON.stringify([seen, now.message, line(now, CARD)]));
		await picture(s, 'send-historian-may-not');

		// Back to the narrower subject: Send now goes through.
		await choose(page, narrow.title);
		seen = await labPress(page, suggestion(page, NARROWER).locator('button:has-text("Send to the historical dictionary")'));
		now = await labState(page);
		made.entries.push(narrowKey);
		check(`"Send to the historical dictionary" for the narrower subject "${narrow.title}", now that the wider one is there: sent on`, seen[0] === 'Sending. Please wait…' && now.message === `Sent on. In the historical dictionary as the entry "${narrowKey}". It is a candidate entry, not approved yet. ${UNCHANGED}` && line(now, NARROWER).chip === 'Sent on', JSON.stringify([seen, now.message]));
		seen = await labPress(page, suggestion(page, RULE).locator('button:has-text("Send to the historical dictionary")'));
		now = await labState(page);
		check('"Send to the historical dictionary" for its rule as a Historian: not sent, with the same words, and the line stays "Approved"', now.message === `Not sent: You may not change classification rules. ${SOMEONE_ELSE}` && line(now, RULE).chip === 'Approved' && JSON.stringify(line(now, RULE).buttons) === SEND_OR_TAKE_BACK, JSON.stringify([now.message, line(now, RULE)]));
		const both = { [wideKey]: held(since, wideKey), [narrowKey]: held(since, narrowKey) };
		check('the dictionary holds both subjects as candidate entries of this test user, and no rule', both[wideKey].there && both[narrowKey].there && both[narrowKey].why_kept === '' && both[wideKey].rule_versions === 0 && both[narrowKey].rule_versions === 0, JSON.stringify(both));
		await picture(s, 'send-narrower-sent');
		// The wider one has all three lines decided. The narrower one still has its card to decide, so it stays under "Not decided yet" too.
		check('Show "Approved or sent on" counts the two candidates, and "Not decided yet" one fewer', now.counts.approved === countsAtStart.approved + 2 && now.counts.open === countsAtStart.open - 1, JSON.stringify([countsAtStart, now.counts]));
		const refused = refusedSends(s);
		check('the two presses of a send button that the other plugins did not allow a Historian answered 403', refused === 2, String(refused));
		pair = { wide, narrow, wideKey, narrowKey };

		// A candidate that an approved subject of the dictionary already covers.
		const covered = state().covered;
		if (covered.length === 0) {
			note('NOT CLICKED: no candidate of the newest scan is covered by an approved subject of the historical dictionary today. tests/laboratory.php checks that case with a stand-in dictionary.');
		} else {
			await choose(page, covered[0]);
			now = await labState(page);
			const detail = (await read(page, `/candidates/${rows.find((one) => one.title === covered[0])?.recommendation_id ?? 0}`)).candidate;
			const key = detail?.approved_subject ?? '';
			const overlaps = squash(await page.textContent(PANEL));
			const first = now.suggestions[0];
			const firstText = squash(await page.locator(`${CHOSEN} section[aria-label="What is suggested"] li >> nth=0`).textContent());
			check(`"${covered[0]}" is covered by an approved subject: "What it overlaps with" says so, and its first line says approving adds nothing`, overlaps.includes(`It is an approved subject of the historical dictionary already (key ${key}).`) && /^(Add it to the historical dictionary)/.test(first.label) && new RegExp(`The approved subject ".+" \\(key ${key}\\) already covers this phrase\\. Approving adds nothing to the historical dictionary; it only settles this line\\.`).test(firstText), JSON.stringify([overlaps.slice(0, 200), firstText]));
			if (first.chip === 'Not decided') {
				const before = leftovers(since, [key], []).found.entries[key];
				seen = await labPress(page, page.locator(`${CHOSEN} section[aria-label="What is suggested"] li >> nth=0`).locator('button:has-text("Approve")'));
				now = await labState(page);
				const after = leftovers(since, [key], []).found.entries[key];
				check('Approve on that line: "Approved. It is there already, so nothing was added.", naming the approved subject, and the dictionary is as it was', new RegExp(`^Approved\\. It is there already, so nothing was added\\. The historical dictionary already holds it as the approved subject ".+" \\(key ${key}\\)\\.$`).test(now.message) && JSON.stringify(before) === JSON.stringify(after) && after.there && /no longer a candidate/.test(after.why_kept), JSON.stringify([now.message, before, after]));
				await picture(s, 'send-covered');
			} else {
				note(`the first line of "${covered[0]}" was decided before (${first.chip}), so Approve was not pressed on it`);
			}
		}
		await clean(s, 'Laboratory, sending as a historian');
	} finally {
		await s.stop();
	}
	return pair;
}

async function adminSends(since, pair) {
	heading('What a Historian may not send, sent as smtest_admin');
	const { wide, narrow, wideKey, narrowKey } = pair;
	const s = await signedIn('smtest_admin');
	const page = s.page;
	page.on('dialog', (dialog) => dialog.dismiss());
	try {
		await open(s, LABORATORY);
		await page.waitForSelector(`${LIST} .sma-row`);
		await labSettled(page);

		// The wider subject: its rule and its card were approved by the Historian.
		await choose(page, wide.title);
		let now = await labState(page);
		check('the Administrator finds the Historian\'s approvals: the subject "Sent on", the rule and the card "Approved" with their buttons', line(now, SUBJECT).chip === 'Sent on' && line(now, RULE).chip === 'Approved' && JSON.stringify(line(now, RULE).buttons) === SEND_OR_TAKE_BACK && line(now, CARD).chip === 'Approved' && line(now, CARD).buttons.includes('Create draft discovery collection'), JSON.stringify(now.suggestions));
		let seen = await labPress(page, suggestion(page, RULE).locator('button:has-text("Send to the historical dictionary")'));
		now = await labState(page);
		const wideRule = (now.message.match(/as the rule "([^"]+)", as a draft/) ?? [])[1] ?? '';
		made.rules.push(wideRule);
		check('"Send to the historical dictionary" for the rule of the wider subject: sent on as a draft rule', seen[0] === 'Sending. Please wait…' && now.message === `Sent on. It was sent to the classification rules as the rule "${wideRule}", as a draft. What the rule is today is shown on the page Classification Rules. ${UNCHANGED}` && wideRule !== '' && line(now, RULE).chip === 'Sent on', JSON.stringify([seen, now.message]));
		let there = held(since, wideKey);
		check('the dictionary holds that rule as a draft of this entry', wideRule !== '' && there.rule_keys.includes(wideRule) && there.rule_versions === 1, JSON.stringify(there));

		seen = await labPress(page, suggestion(page, CARD).locator('button:has-text("Create draft discovery collection")'));
		now = await labState(page);
		const collection = Number((now.message.match(/Its collection \(number (\d+)\) is a draft/) ?? [])[1] ?? 0);
		if (collection > 0) {
			made.collections.push(collection);
		}
		check('"Create draft discovery collection": the page says it is sending, then names the draft collection it made', seen[0] === 'Sending. Please wait…' && now.message.startsWith(`Sent on. ${MADE(collection)} ${UNCHANGED}`) && collection > 0, JSON.stringify([seen, now.message]));
		check('the message tells the person to open the draft and write its card text before publishing', now.message.startsWith(`Sent on. ${MADE(collection)} ${UNCHANGED} ${READ_CARD_TEXT}`), now.message);
		const cardLine = await lineText(page, CARD);
		check('the card line gives the finding as the reason ("Why it is suggested"), and beside the link says to write "Card text" before publishing', /Why it is suggested: [\d,]+ public memor(y names|ies name) ".+" in the title or the Subject field\. [\d,]+ more repeats? it in their description or PDF text\./.test(cardLine) && /Open the draft collection\s*and write its “Card text” there before you publish it\./.test(cardLine), cardLine);
		const stillToDo = now.message.includes('The draft collection was made without');
		if (stillToDo) {
			note('the draft collection was made without its subject (the subject is only a candidate in the dictionary), and the page says so under "Still to do"');
			check('what is still to do is said on the card line too', (await lineText(page, CARD)).includes('Still to do: The draft collection was made without'), await lineText(page, CARD));
		}
		check('the card line reads "Sent on" and has the link "Open the draft collection"', line(now, CARD).chip === 'Sent on' && (await suggestion(page, CARD).locator('a:has-text("Open the draft collection")').count()) === 1, JSON.stringify(line(now, CARD)));
		await picture(s, 'send-admin-wider-sent');
		if (collection > 0) {
			const facts = wp(['post', 'get', String(collection), '--fields=post_type,post_status,post_title', '--format=json']);
			const post = JSON.parse(facts.trim().split(/\r?\n/).filter((one) => one.startsWith('{')).pop());
			check(`collection ${collection} is a draft collection with the card's name; nothing is published`, post.post_type === 'sm_collection' && post.post_status === 'draft' && squash(post.post_title) === wide.title, JSON.stringify(post));
			const href = await suggestion(page, CARD).locator('a:has-text("Open the draft collection")').getAttribute('href');
			const tab = await s.context.newPage();
			// Only the page itself is asked for, not the editor's own files.
			await tab.route('**/*', (route) => (route.request().resourceType() === 'document' ? route.fallback() : route.abort()));
			const answer = await tab.goto(href, { waitUntil: 'domcontentloaded' });
			await s.settle(tab);
			const shown = await tab.evaluate(() => ({ title: document.querySelector('#title, [name="post_title"]')?.value ?? document.querySelector('h1')?.textContent ?? '', refused: /not allowed to (edit|access)|Sorry, you are not allowed/i.test(document.body.innerText) }));
			check('"Open the draft collection" opens that draft for an Administrator', answer.status() === 200 && !shown.refused && squash(shown.title).includes(wide.title), JSON.stringify({ status: answer.status(), shown }));
			await tab.close();
			s.problems.splice(0); // The collection's own screen belongs to Discovery.
		}

		// The narrower subject's rule.
		await choose(page, narrow.title);
		seen = await labPress(page, suggestion(page, RULE).locator('button:has-text("Send to the historical dictionary")'));
		now = await labState(page);
		const narrowRule = (now.message.match(/as the rule "([^"]+)", as a draft/) ?? [])[1] ?? '';
		made.rules.push(narrowRule);
		check('"Send to the historical dictionary" for the rule of the narrower subject: sent on as a draft rule', now.message === `Sent on. It was sent to the classification rules as the rule "${narrowRule}", as a draft. What the rule is today is shown on the page Classification Rules. ${UNCHANGED}` && narrowRule !== '' && line(now, RULE).chip === 'Sent on', now.message);
		const both = { [wideKey]: held(since, wideKey), [narrowKey]: held(since, narrowKey) };
		check('the dictionary holds both entries as candidates, each with its one draft rule', both[narrowKey].there && narrowRule !== '' && both[narrowKey].rule_keys.includes(narrowRule) && both[narrowKey].rule_versions === 1 && both[wideKey].rule_versions === 1, JSON.stringify(both));
		await picture(s, 'send-admin-narrower-sent');

		// A candidate that was sent on, ticked: its decisions cannot be taken back.
		await choose(page, wide.title);
		await page.locator(`${LIST} li`).filter({ has: page.locator(`.font-semibold:text-is("${wide.title.replace(/"/g, '\\"')}")`) }).locator('input[type="checkbox"]').check();
		seen = await labPress(page, `${LIST} .sma-ticked button:has-text("Take decisions back")`);
		now = await labState(page);
		check('"Take decisions back" for the ticked wider subject: nothing is taken back, and the page says its three suggestions were sent on already', now.message === 'Took back 0 decisions of 1 candidate. They are not decided again. 3 suggestions were sent on already and stay as they are.', now.message);
		await clean(s, 'Laboratory, sending as an Administrator');
	} finally {
		await s.stop();
	}
}

async function admin(since) {
	heading('"Approve all" for the ticked, as smtest_admin');
	const s = await signedIn('smtest_admin');
	const page = s.page;
	const dialogs = [];
	page.on('dialog', async (dialog) => {
		dialogs.push(dialog.message());
		await dialog.accept();
	});
	try {
		await open(s, LABORATORY);
		await page.waitForSelector(`${LIST} .sma-row`);
		await labSettled(page);
		const start = await labState(page);
		const two = await pickTwo(page, since, []);
		if (!check('the first page has two candidates with nothing decided that are not in the dictionary', two.length === 2, JSON.stringify(two))) {
			return;
		}
		console.log(`  note    ticked: "${two[0].title}" (key ${two[0].key}) and "${two[1].title}" (key ${two[1].key})`);
		for (const one of two) {
			await page.locator(`${LIST} li`).filter({ has: page.locator(`.font-semibold:text-is("${one.title.replace(/"/g, '\\"')}")`) }).locator('input[type="checkbox"]').check();
		}
		const seen = await labPress(page, `${LIST} .sma-ticked button:has-text("Approve all")`);
		const now = await labState(page);
		made.entries.push(two[0].key, two[1].key);
		check('"Approve all" asks first, saying what is sent and that it cannot be taken back here', /^Approve everything suggested for the 2 ticked candidates\? Each subject is sent to the historical dictionary as a candidate entry and each rule as a draft rule, and that cannot be taken back here\. Nothing is published and no memory is filed\.$/.test(dialogs[0] ?? ''), JSON.stringify(dialogs));
		check('answered OK: the page says it is working, then what it approved, sent on and marked', seen[0] === 'Working on the 2 ticked candidates. Please wait…' && now.message === `Approved 6 suggestions of 2 candidates: 4 sent on to the historical dictionary, 2 cards marked as approved. ${UNCHANGED}` && now.messageKind === 'done', JSON.stringify([seen, now.message]));
		check('the two leave "Not decided yet", "Approved or sent on" counts two more, and nothing is ticked any more', two.every((one) => !now.rows.some((row) => row.title === one.title)) && now.counts.approved === start.counts.approved + 2 && now.counts.open === start.counts.open - 2 && now.ticked === 0, JSON.stringify([start.counts, now.counts]));
		const found = { [two[0].key]: held(since, two[0].key), [two[1].key]: held(since, two[1].key) };
		for (const one of two) {
			made.rules.push(...found[one.key].rule_keys);
		}
		check('the dictionary holds both as candidate entries, each with one draft rule', two.every((one) => found[one.key].there && found[one.key].why_kept === '' && found[one.key].rule_versions === 1), JSON.stringify(found));
		await page.selectOption(SHOW, 'approved');
		await labSettled(page);
		const listed = (await labState(page)).rows.filter((row) => two.some((one) => one.title === row.title));
		check('Show "Approved or sent on" lists the two, each with its subject and rule "Sent on" and its card "Approved"', listed.length === 2 && listed.every((row) => row.chips.filter((chip) => chip.endsWith(': Sent on')).length === 2 && row.chips.includes('Card: Approved')), JSON.stringify(listed.map((row) => row.chips)));
		await picture(s, 'send-approve-all');
		await clean(s, 'Laboratory, "Approve all"');
	} finally {
		await s.stop();
	}
}

// ---------------------------------------------------------------------------------------

const before = state();
console.log(`Scouting Memories Analysis ${before.version}: the sending click-through.`);
console.log(`Found: ${before.decisions} decisions, ${before.words} everyday words, newest scan ${before.scans[0]?.id ?? 'none'} (${before.scans[0]?.status ?? ''}), candidates covered by an approved subject: ${before.covered.length ? before.covered.join(', ') : 'none'}.`);
if (!SEND) {
	// Only reading: which candidates the run would press on today.
	const s = await signedIn('smtest_historian');
	try {
		await open(s, LABORATORY);
		await s.page.waitForSelector(`${LIST} .sma-row`);
		await labSettled(s.page);
		const { narrow, wide } = await pickPair(s.page, before.now, await allCandidates(s.page));
		const two = await pickTwo(s.page, before.now, wide ? [wide.title] : []);
		console.log(narrow ? `It would send, line by line: the wider subject "${wide.title}" (key ${wide.suggestions[0].proposal.entry_key}), its rule and its card, and the narrower subject "${narrow.title}" (key ${narrow.suggestions[0].proposal.entry_key}) and its rule.` : 'It finds no narrower candidate inside a wider one that it could send today.');
		console.log(two.length === 2 ? `It would "Approve all" for the ticked: "${two[0].title}" (key ${two[0].key}) and "${two[1].title}" (key ${two[1].key}).` : 'It finds no two candidates on the first page for "Approve all" today.');
	} finally {
		await s.stop();
	}
	console.log('\nNothing was clicked. This run makes real candidate entries, draft rules and one draft collection in the test site\'s data (and removes them again at its end, unless --keep is given).\nRun it only when nobody else is working in the historical dictionary, with the word --send:\n  node E:/WEB/worktrees/sm-forms/wp-content/plugins/scouting-memories-analysis/tests/clicks-send.mjs --send');
	process.exit(0);
}

const since = before.now;
try {
	if (await freshScan()) {
		const pair = await historian(since);
		if (pair) {
			await adminSends(since, pair);
		} else {
			check('what a Historian may not send was sent as an Administrator', false, 'not clicked, because the Historian\'s part stopped early');
		}
		await admin(since);
	}
} catch (error) {
	check('the sending click-through ran to its end', false, error.stack ?? String(error));
}

heading('What this run made');
// made.entries and made.collections hold everything a press asked for; a press that was
// refused made nothing, so what is really there is counted from the dictionary itself.
const entries = [...new Set(made.entries)];
const there = leftovers(since, entries, made.collections).found;
let reallyMade = 0;
for (const key of entries) {
	const one = there.entries[key] ?? { there: false };
	reallyMade += one.there ? 1 : 0;
	console.log(one.there ? `  candidate entry ${key}: ${one.words} names and words, draft rule(s): ${(one.rule_keys ?? []).join(', ') || 'none'}` : `  candidate entry ${key}: asked for, but not in the dictionary (the send was refused)`);
}
for (const number of made.collections) {
	reallyMade += there.collections[number]?.there ? 1 : 0;
	console.log(`  draft collection ${number}${there.collections[number]?.there ? ` "${there.collections[number].title}"` : ': not there'}`);
}
if (reallyMade === 0) {
	console.log('  nothing in the dictionary and nothing in Discovery');
}
const mine = state();
console.log(`  decisions of this plugin: ${mine.decisions - before.decisions} more than before`);

if (KEEP) {
	heading('Kept, as asked (--keep): everything above is still in the test site\'s data');
	console.log(`  To remove it later: ddev wp eval-file ${LEFTOVERS} clicks ${since.replace(' ', 'T')} ${entries.join(',') || '-'} ${made.collections.join(',') || '-'} yes`);
	console.log(`  and: ddev wp eval-file wp-content/plugins/scouting-memories-analysis/tests/clicks-state.php forget-since ${since.replace(' ', 'T')}`);
} else {
	heading('Removing what this run made');
	const removed = leftovers(since, entries, made.collections, true);
	for (const what of removed.removed) {
		console.log('  removed ' + what);
	}
	check(`everything this run made in the dictionary and in Discovery (${reallyMade}) was removed, and nothing else`, removed.kept.length === 0 && removed.left.length === 0 && removed.removed.length === reallyMade, JSON.stringify(removed));
	const after = state('forget-since', since.replace(' ', 'T'));
	check('this plugin\'s decisions are as they were before the run', after.decisions === before.decisions && after.words === before.words, `${before.decisions} before, ${after.decisions} now`);
	const s = await signedIn('smtest_historian');
	try {
		await open(s, LABORATORY);
		await s.page.waitForSelector(`${LIST} .sma-row`);
		await labSettled(s.page);
		const now = await labState(s.page);
		check('the Laboratory counts its candidates as it did before anything was pressed', countsBefore !== null && JSON.stringify(now.counts) === JSON.stringify(countsBefore), JSON.stringify([countsBefore, now.counts]));
	} finally {
		await s.stop();
	}
}

const { checks, failed, droppedConnections } = tally();
if (droppedConnections) {
	console.log(`
${droppedConnections} times the web server dropped a connection for a file that is not this plugin's; each such page was loaded again and looked at again.`);
}
console.log(`\n${checks - failed.length} of ${checks} checks passed.`);
for (const text of notes.filter((one) => one.startsWith('NOT CLICKED'))) {
	console.log(text);
}
if (failed.length) {
	console.log('Failed:\n  ' + failed.join('\n  '));
	process.exit(1);
}
