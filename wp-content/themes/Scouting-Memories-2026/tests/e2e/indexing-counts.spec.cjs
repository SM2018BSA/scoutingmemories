// The search form's lists of states, councils, lodges and camps say how many memories each
// choice holds: "Illinois (42)". Read-only.
//
// The number comes with each line from the core plugin (Search\CountedOptions puts it on the
// line as data-count; Search\IndexingCounts reads WordPress's own count of published memories
// for that indexing name), and the theme's javascript/search.js shows it after the name.
const { test, expect } = require('@playwright/test');
const { BasePage } = require('./pages/BasePage.cjs');
const { VIEWPORTS } = require('./support/Viewports.cjs');

const STATE = 'IL';
const NUMBERED = /^(.+) \((\d+)\)$/;

const box = (page, kind) => page.locator(`#select_${kind}-ts-control`);
const lines = (page, kind) => page.locator(`#select_${kind}-ts-dropdown [role="option"]`);
const texts = (page, kind) => lines(page, kind).evaluateAll((all) => all.map((line) => line.textContent.trim()));

/** Opens the Info Page's search form and waits for the State box. */
async function openForm(page) {
	const view = new BasePage(page);
	await view.open('/info-page/');
	await box(page, 'state').waitFor({ state: 'visible', timeout: 60000 });
	return view;
}

/** Opens one list and waits for its lines. */
async function openList(page, kind) {
	await box(page, kind).waitFor({ state: 'visible', timeout: 60000 });
	await box(page, kind).click();
	await expect(lines(page, kind).first()).toBeVisible({ timeout: 60000 });
}

/** Picks a line by its value and closes the list. */
async function pick(page, kind, value) {
	await page.locator(`#select_${kind}-ts-dropdown [data-value="${value}"]`).click();
	await page.locator(`[data-ts-item][data-value="${value}"]`).first().waitFor({ state: 'visible', timeout: 60000 });
}

/**
 * How many published memories WordPress itself lists for one indexing name: its own posts
 * address, asked for that name only.
 */
async function memoriesIndexedTo(request, kind, name) {
	let term = null;
	for (let page = 1; page <= 10 && !term; page++) {
		const answer = await request.get(`/wp-json/wp/v2/${kind}?per_page=100&page=${page}&_fields=id,name`);
		if (!answer.ok()) break;
		const terms = await answer.json();
		term = terms.find((one) => one.name === name) || null;
		if (terms.length < 100) break;
	}
	if (!term) return 0; // no memory has ever been indexed to this name
	const posts = await request.get(`/wp-json/wp/v2/posts?${kind}=${term.id}&per_page=1&_fields=id`);
	return Number(posts.headers()['x-wp-total'] || 0);
}

test('every line of the State, Council, Lodge and Camp lists ends with its number', async ({ page }) => {
	const view = await openForm(page);

	await openList(page, 'state');
	const states = await texts(page, 'state');
	expect(states.length).toBeGreaterThan(40);
	expect(states.filter((line) => !NUMBERED.test(line)), 'state lines without a number').toEqual([]);
	// The number is quieter than the name, and is not part of what is searched.
	const number = lines(page, 'state').first().locator('span');
	await expect(number).toHaveText(/^\(\d+\)$/);
	await pick(page, 'state', STATE);

	// The picked name in the box has no number.
	await expect(page.locator(`[data-ts-item][data-value="${STATE}"]`).first()).not.toContainText('(');

	await openList(page, 'council');
	const councils = await texts(page, 'council');
	expect(councils.length).toBeGreaterThan(5);
	expect(councils.filter((line) => !NUMBERED.test(line)), 'council lines without a number').toEqual([]);

	// A council with memories brings its lodges and camps.
	const busiest = await lines(page, 'council').evaluateAll((all) => all
		.map((line) => ({ value: line.getAttribute('data-value'), count: Number((line.textContent.match(/\((\d+)\)$/) || [0, 0])[1]) }))
		.sort((a, b) => b.count - a.count)[0].value);
	await pick(page, 'council', busiest);

	for (const kind of ['lodge', 'camp']) {
		await openList(page, kind);
		const names = await texts(page, kind);
		expect(names.length, `${kind} lines`).toBeGreaterThan(0);
		expect(names.filter((line) => !NUMBERED.test(line)), `${kind} lines without a number`).toEqual([]);
		await page.keyboard.press('Escape');
	}
	expect(view.jsErrors).toEqual([]);
});

test('the number is how many published memories are indexed to that name', async ({ page, request }) => {
	await openForm(page);

	// One state, then the busiest council, lodge and camp it leads to.
	await openList(page, 'state');
	const stateLine = await page.locator(`#select_state-ts-dropdown [data-value="${STATE}"]`).textContent();
	expect(Number(stateLine.trim().match(NUMBERED)[2])).toBe(await memoriesIndexedTo(request, 'state', STATE));
	await pick(page, 'state', STATE);

	const busiestOf = (kind) => lines(page, kind).evaluateAll((all) => all
		.map((line) => ({ value: line.getAttribute('data-value'), count: Number((line.textContent.match(/\((\d+)\)$/) || [0, 0])[1]) }))
		.sort((a, b) => b.count - a.count)[0]);

	await openList(page, 'council');
	const council = await busiestOf('council');
	expect(council.count).toBeGreaterThan(0);
	expect(council.count).toBe(await memoriesIndexedTo(request, 'council', council.value));
	// A line that shows (0) really has none.
	const empty = await lines(page, 'council').evaluateAll((all) => {
		const line = all.find((one) => / \(0\)$/.test(one.textContent.trim()));
		return line ? line.getAttribute('data-value') : null;
	});
	if (empty) expect(await memoriesIndexedTo(request, 'council', empty)).toBe(0);
	await pick(page, 'council', council.value);

	for (const kind of ['lodge', 'camp']) {
		await openList(page, kind);
		const busiest = await busiestOf(kind);
		expect(busiest.count, `${kind} ${busiest.value}`).toBe(await memoriesIndexedTo(request, kind, busiest.value));
		await page.keyboard.press('Escape');
	}
});

test("the tick box Don't show names with no memories takes the (0) names out of every list", async ({ page }) => {
	const view = await openForm(page);
	const tick = page.getByLabel("Don't show names with no memories");
	const empties = async (kind) => (await texts(page, kind)).filter((line) => / \(0\)$/.test(line)).length;
	await expect(tick).not.toBeChecked();

	// Unticked: the State list has names with (0). Ticked: none, and the others are all still there.
	await openList(page, 'state');
	const allStates = await texts(page, 'state');
	expect(allStates.some((line) => / \(0\)$/.test(line)), 'a state with no memories').toBe(true);
	await page.keyboard.press('Escape');
	await tick.check();
	await openList(page, 'state');
	expect(await empties('state')).toBe(0);
	expect(await texts(page, 'state')).toEqual(allStates.filter((line) => !/ \(0\)$/.test(line)));

	// The lists that load later follow the tick too.
	await pick(page, 'state', STATE);
	await openList(page, 'council');
	expect(await empties('council')).toBe(0);
	const shownCouncils = (await texts(page, 'council')).length;
	await page.keyboard.press('Escape');

	// Unticked again, the empty councils come back, in their alphabetical places, and Illinois stays picked.
	await tick.uncheck();
	await openList(page, 'council');
	const everyCouncil = await texts(page, 'council');
	expect(everyCouncil.length).toBeGreaterThan(shownCouncils);
	expect(await empties('council')).toBeGreaterThan(0);
	expect(everyCouncil).toEqual([...everyCouncil].sort((a, b) => (a > b ? 1 : -1)));
	await expect(page.locator(`[data-ts-item][data-value="${STATE}"]`).first()).toBeVisible();

	// A name with no memories that is already picked stays picked when the box is ticked.
	const emptyCouncil = await lines(page, 'council').evaluateAll((all) => all.find((line) => / \(0\)$/.test(line.textContent.trim())).getAttribute('data-value'));
	await pick(page, 'council', emptyCouncil);
	await tick.check();
	await expect(page.locator(`[data-ts-item][data-value="${emptyCouncil}"]`).first()).toBeVisible();
	expect(await page.locator('#select_council').evaluate((list) => [...list.selectedOptions].map((option) => option.value))).toEqual([emptyCouncil]);

	// The tick is kept from page to page, and is not sent with the form.
	await view.open('/info-page/');
	await box(page, 'state').waitFor({ state: 'visible', timeout: 60000 });
	await expect(page.getByLabel("Don't show names with no memories")).toBeChecked();
	await openList(page, 'state');
	expect(await empties('state')).toBe(0);
	expect(await page.locator('#hide_empty').getAttribute('name')).toBeNull();
	await page.keyboard.press('Escape');
	await page.getByLabel("Don't show names with no memories").uncheck();
	expect(view.jsErrors).toEqual([]);
});

test('typing in a list still finds names, not numbers, and the list fits a phone', async ({ page }) => {
	const view = await openForm(page);
	await view.resize(VIEWPORTS[0]);

	await openList(page, 'state');
	await page.keyboard.type('illin');
	await expect(lines(page, 'state')).toHaveCount(1);
	await expect(lines(page, 'state').first()).toHaveText(/^Illinois \(\d+\)$/);

	// A number typed into the box matches no state.
	await page.keyboard.press('Control+A');
	await page.keyboard.type('12');
	await expect(lines(page, 'state')).toHaveCount(0);

	// The open list stays inside the screen.
	await page.keyboard.press('Control+A');
	await page.keyboard.type('new');
	const list = await page.locator('#select_state-ts-dropdown').boundingBox();
	expect(list.x).toBeGreaterThanOrEqual(0);
	expect(list.x + list.width).toBeLessThanOrEqual(VIEWPORTS[0].width + 1);
});
