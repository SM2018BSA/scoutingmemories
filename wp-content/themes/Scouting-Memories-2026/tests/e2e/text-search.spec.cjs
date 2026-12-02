// The text search box above the search forms: it is there at every screen size, it suggests
// memories while a visitor types (each with a small picture), and it finds posts through their
// titles, the text inside their PDFs and their indexing. The tick box above the field starts
// ticked; unticked, the indexing is left out. Read-only.
//
// The words below are from the site's real data (the OCR'd PDF text is copied in, see the
// guide "Text search"):
//   shawondossee     only inside PDF text (no title, no indexing)
//   Talequah         only in the indexing (a Ten Mile River camp), in no title or PDF:
//                    not found once "Add the indexing to this search" is unticked
//   camp             with California picked in the search form: only California's memories
//   Wabaningo Story  a post's title
//   Camp Ed Murphy   a memory whose PDF has a cover picture
//   brooklyn         memories that are pictures (patches)
const { test, expect } = require('@playwright/test');
const { BasePage } = require('./pages/BasePage.cjs');
const { VIEWPORTS } = require('./support/Viewports.cjs');

const PLACES = [
	{
		name: 'front page',
		path: '/',
		// The search form is the middle pane of the front page: open it.
		reveal: (page) => page.locator('label[for="front-search"]').click(),
	},
	{ name: 'info page', path: '/info-page/', reveal: async () => {} },
];

const box = (page) => page.locator('form[role="search"]');
// The field a visitor types in (the suggestions box puts its own in front of the form's field).
const field = (page) => box(page).locator('input[inputmode="search"]');
const rows = (page) => box(page).locator('[data-selectable]');
const cards = (page) => page.locator('main article');
const pdfLines = (page) => page.locator('[data-pdf-search-hit]');

// The "Add the indexing to this search (state, council, lodge, camp)" tick box.
const indexingBox = (page) => box(page).getByRole('checkbox', { name: /Add the indexing to this search/ });
// The line that names the indexing picked in the search form: "Added to this search: State: California".
const pickedLine = (page) => box(page).locator('[data-picked-line]');
// The line with a dot between the text search and the search form.
const separator = (page) => page.locator('form[role="search"] + [role="separator"]');
// How many memories the search page says it found.
const foundCount = async (page) => Number((await page.locator('main').getByText(/memor(y|ies) found/).innerText()).replace(/[^\d]/g, ''));

/** Picks a state in the search form's State list (a Tom Select box). */
async function pickState(page, code) {
	const stateBox = page.locator('#select_state-ts-control');
	await stateBox.waitFor({ state: 'visible', timeout: 60000 });
	await stateBox.click();
	await page.locator(`#select_state-ts-dropdown [data-value="${code}"]`).click();
	await page.locator(`[data-ts-item][data-value="${code}"]`).waitFor({ state: 'visible', timeout: 60000 });
}

/** Opens the Info Page and types the words into the box, as a visitor would. */
async function type(page, words, { indexing = true } = {}) {
	const view = new BasePage(page);
	await view.open('/info-page/');
	// The box starts ticked.
	if (!indexing) await indexingBox(page).uncheck();
	await field(page).click();
	await field(page).pressSequentially(words, { delay: 30 });
	return view;
}

/** Types the words and presses the Search button: the results page. */
async function search(page, words, options) {
	const view = await type(page, words, options);
	await Promise.all([page.waitForURL(/[?&]s=/), box(page).getByRole('button', { name: 'Search', exact: true }).click()]);
	return view;
}

for (const place of PLACES) {
	test(`${place.name}: the text search box sits above the indexing form at every screen size`, async ({ page }) => {
		const view = new BasePage(page);
		await page.setViewportSize({ width: VIEWPORTS[0].width, height: VIEWPORTS[0].height });
		await view.open(place.path);
		await place.reveal(page);

		const oldForm = page.locator('form[x-data="memorySearch"]');

		for (const viewport of VIEWPORTS) {
			await view.resize(viewport);
			const at = `${place.name} at ${viewport.name}`;

			await expect.soft(page.getByText('Search by text', { exact: true }), at).toBeVisible();
			await expect.soft(field(page), at).toBeVisible();
			await expect.soft(box(page).locator('svg').first(), `${at}: icon`).toBeVisible();
			await expect.soft(box(page).getByRole('button', { name: 'Search', exact: true }), at).toBeVisible();
			await expect.soft(indexingBox(page), `${at}: tick box`).toBeVisible();
			await expect.soft(indexingBox(page), `${at}: tick box starts ticked`).toBeChecked();
			// A dot between the two parts, not the word "or": they work together.
			await expect.soft(separator(page), `${at}: separator`).toBeVisible();
			await expect.soft(page.getByText('or', { exact: true }), `${at}: no "or"`).toHaveCount(0);
			// Nothing is picked in the search form yet, so nothing is named as added.
			await expect.soft(pickedLine(page), `${at}: nothing added yet`).toBeHidden();
			await expect.soft(oldForm.getByText('Select the following optional fields to search memories.'), at).toBeVisible();

			// Above the old form, and inside the screen.
			const [boxAt, formAt] = [await box(page).boundingBox(), await oldForm.boundingBox()];
			expect.soft(boxAt.y + boxAt.height, `${at}: box is above the indexing form`).toBeLessThanOrEqual(formAt.y);
			expect.soft(boxAt.x, `${at}: box starts inside the screen`).toBeGreaterThanOrEqual(0);
			expect.soft(boxAt.x + boxAt.width, `${at}: box ends inside the screen`).toBeLessThanOrEqual(viewport.width + 1);

			expect.soft(await view.problems(viewport), at).toEqual([]);
		}

		// Two separate forms: the text box is not inside the indexing form, which still posts to WordPress as before.
		await expect(oldForm.locator('form[role="search"]')).toHaveCount(0);
		await expect(oldForm).toHaveAttribute('action', /admin-post\.php$/);
		await expect(oldForm.locator('input[name="action"]')).toHaveValue('search_form');
		await expect(oldForm.locator('#select_state')).toHaveCount(1);
		await expect(oldForm.getByRole('button', { name: 'Submit' })).toBeVisible();
	});
}

test.describe('suggestions while typing', () => {
	test('memories are suggested with a picture, left-justified, in readable words', async ({ page }) => {
		const view = await type(page, 'brooklyn');

		// The typed words themselves come first; then the memories.
		await expect(rows(page).first()).toContainText('Search for “brooklyn”');
		await expect(rows(page).first()).toContainText('See all results');
		await expect(rows(page).nth(1)).toBeVisible();
		expect(await rows(page).count()).toBeLessThanOrEqual(13);

		const memory = rows(page).nth(1);
		await expect(memory).toContainText(/Brooklyn/i);
		// Its own small picture, from the site's storage.
		await expect(memory.locator('img')).toHaveAttribute('src', /^https:\/\/.+\.(jpe?g|png|gif|webp)$/i);
		// Left-justified, and no machine spelling (Camp_Wabaningo_16145) in what a visitor reads.
		expect(await memory.evaluate((el) => getComputedStyle(el).textAlign)).toMatch(/^(left|start)$/);
		expect(await memory.innerText()).not.toMatch(/_/);

		// The list stays inside the screen on a phone.
		await view.resize(VIEWPORTS[0]);
		const listAt = await box(page).locator('[role="listbox"]').boundingBox();
		expect(listAt.x).toBeGreaterThanOrEqual(0);
		expect(listAt.x + listAt.width).toBeLessThanOrEqual(VIEWPORTS[0].width + 1);
		expect(view.jsErrors).toEqual([]);
	});

	test("a memory with a PDF shows the PDF's cover picture", async ({ page }) => {
		await type(page, 'Camp Ed Murphy');

		const memory = rows(page).filter({ hasText: 'Buffalo Trails' }).first();
		await expect(memory.locator('img')).toHaveAttribute('src', /-pdf-\d+x\d+\.jpg$/);
	});

	test('a memory whose PDF has no cover picture shows a page icon', async ({ page }) => {
		await type(page, 'Wabaningo Story');

		const memory = rows(page).filter({ hasText: 'The Wabaningo Story 1921 to 1970' }).first();
		await expect(memory.locator('svg')).toBeVisible();
		await expect(memory.locator('img')).toHaveCount(0);
		await expect(memory).toContainText('Illinois');
	});

	test('clicking a suggestion opens that memory', async ({ page }) => {
		await type(page, 'Wabaningo Story');

		const memory = rows(page).filter({ hasText: 'The Wabaningo Story 1921 to 1970' }).first();
		await Promise.all([page.waitForURL(/\/the-wabaningo-story-1921-to-1970\/$/), memory.click()]);
	});

	test('pressing Enter opens the full results page', async ({ page }) => {
		await type(page, 'Talequah');

		await expect(rows(page).first()).toContainText('Search for “Talequah”');
		await Promise.all([page.waitForURL(/[?&]s=Talequah/), page.keyboard.press('Enter')]);
		await expect(page.locator('h1')).toContainText('Search Results for: Talequah');
	});

	test('a long list scrolls on its own and never runs off the screen', async ({ page }) => {
		const view = new BasePage(page);
		await page.setViewportSize({ width: 1082, height: 800 });
		await view.open('/');
		await page.locator('label[for="front-search"]').click();
		await field(page).click();
		await field(page).pressSequentially('new york', { delay: 30 });
		await expect(rows(page).nth(7)).toBeAttached();

		const list = box(page).locator('[role="listbox"]');
		const seeAll = box(page).getByRole('button', { name: 'See all results on the search page' });
		// More memories than fit: the list scrolls inside itself.
		expect(await list.evaluate((el) => el.scrollHeight > el.clientHeight && getComputedStyle(el).overflowY === 'auto')).toBe(true);
		// The whole list, and the button under it, are on the screen.
		await expect(seeAll).toBeInViewport({ ratio: 1 });
		const listAt = await list.boundingBox();
		expect(listAt.y).toBeGreaterThanOrEqual(0);
		expect(listAt.y + listAt.height).toBeLessThanOrEqual(800);
		// The last memory is reached by scrolling the list, not the page.
		await rows(page).last().scrollIntoViewIfNeeded();
		await expect(rows(page).last()).toBeInViewport();
		await expect(seeAll).toBeInViewport({ ratio: 1 });
	});

	test('unticking the box takes the indexing out of the suggestions', async ({ page }) => {
		await type(page, 'Talequah');

		// Ticked, as it starts: the memories indexed to that camp are suggested.
		await expect(rows(page).first()).toContainText('Search for “Talequah”');
		await expect(rows(page).nth(1)).toBeVisible();
		await expect(rows(page).nth(1)).toContainText(/Talequah/i);

		// Unticked: the word is in no title and no PDF, so only the typed words are offered.
		await indexingBox(page).uncheck();
		await expect(rows(page)).toHaveCount(1);
		await expect(field(page)).toHaveValue('Talequah');

		// Ticked again: they are back, without typing again.
		await indexingBox(page).check();
		await expect(rows(page).nth(1)).toBeVisible();
		await expect(rows(page).nth(1)).toContainText(/Talequah/i);
	});

	test('the button under the list opens the search page with the words in its box', async ({ page }) => {
		const view = await type(page, 'Talequah', { indexing: true });
		await expect(rows(page).nth(1)).toBeVisible();

		await Promise.all([page.waitForURL(/[?&]s=Talequah/), box(page).getByRole('button', { name: 'See all results on the search page' }).click()]);

		// The search page: the box with the words in it, how many were found, and no second form.
		await expect(page.locator('h1')).toContainText('Search Results for: Talequah');
		await expect(field(page)).toHaveValue('Talequah');
		await expect(indexingBox(page)).toBeChecked();
		await expect(page.locator('main')).toContainText(/\d+ memor(y|ies) found/);
		await expect(separator(page)).toHaveCount(0);
		expect(await cards(page).count()).toBeGreaterThan(0);

		// Searching again from the search page.
		await field(page).click();
		await field(page).fill('');
		await field(page).pressSequentially('shawondossee', { delay: 30 });
		await Promise.all([page.waitForURL(/[?&]s=shawondossee/), box(page).getByRole('button', { name: 'Search', exact: true }).click()]);
		await expect(field(page)).toHaveValue('shawondossee');
		await expect(pdfLines(page).first()).toBeVisible();
		expect(view.jsErrors).toEqual([]);
	});

	test.describe('with scripts switched off', () => {
		test.use({ javaScriptEnabled: false });

		test('the box is a plain search field and still searches', async ({ page }) => {
			await page.goto('/info-page/');
			await page.locator('#text_search').fill('Talequah');
			await page.locator('#text_search_indexing').check();
			await Promise.all([page.waitForURL(/[?&]s=Talequah/), box(page).getByRole('button', { name: 'Search', exact: true }).click()]);
			expect(await cards(page).count()).toBeGreaterThan(0);
		});
	});
});

test('a word that is only inside a PDF finds the post and names the pages', async ({ page }) => {
	await search(page, 'shawondossee');

	await expect(page.locator('h1')).toContainText('Search Results for: shawondossee');
	expect(await cards(page).count()).toBeGreaterThan(0);

	const line = pdfLines(page).first();
	// The page of the PDF the word is on, and the words around it with the word marked.
	await expect(line).toContainText(/Found in the PDF text, page \d+:/);
	await expect(line.locator('mark').first()).toHaveText(/shawondossee/i);
	// Left-justified.
	expect(await line.evaluate((el) => getComputedStyle(el).textAlign)).toMatch(/^(left|start)$/);
});

test('without the tick, the indexing is not searched', async ({ page }) => {
	await search(page, 'Talequah', { indexing: false });

	await expect(page).toHaveURL(/[?&]sm_indexing=0/);
	await expect(page).not.toHaveURL(/sm_indexing=1/);
	// The search page remembers that the box was unticked.
	await expect(indexingBox(page)).not.toBeChecked();
	await expect(cards(page)).toHaveCount(0);
	await expect(page.locator('main')).toContainText('Nothing Found');
});

test('a search address that says nothing about the tick box searches the indexing', async ({ page }) => {
	await new BasePage(page).open('/?s=Talequah');

	await expect(indexingBox(page)).toBeChecked();
	expect(await cards(page).count()).toBeGreaterThan(0);
});

test('with the tick, a camp name finds the posts indexed to that camp', async ({ page }) => {
	await search(page, 'Talequah');

	await expect(page).toHaveURL(/[?&]sm_indexing=1/);
	// The search page keeps the tick, and so does the link to the next ten.
	await expect(indexingBox(page)).toBeChecked();
	await expect(page.locator('main a[href*="page/2"]').first()).toHaveAttribute('href', /sm_indexing=1/);
	expect(await cards(page).count()).toBeGreaterThan(0);
	// Found through the indexing, which each result card prints.
	await expect(cards(page).first()).toContainText(/Talequah/i);
	await expect(pdfLines(page)).toHaveCount(0);
});

test('with the tick, a state name finds the posts indexed to that state', async ({ page }) => {
	await search(page, 'Alabama');

	expect(await cards(page).count()).toBeGreaterThan(0);
	await expect(page.locator('main')).toContainText('State: AL');
});

test("a word in a title is still found (WordPress's own search)", async ({ page }) => {
	await search(page, 'Wabaningo Story');

	await expect(cards(page).first().locator('h2')).toContainText('The Wabaningo Story 1921 to 1970');
});

test.describe('the indexing picked in the search form is added to the text search', () => {
	/** The front page with its search pane open and California picked in the search form. */
	async function frontWithCalifornia(page) {
		const view = new BasePage(page);
		await view.open('/');
		await page.locator('label[for="front-search"]').click();
		await pickState(page, 'CA');
		return view;
	}

	test('a picked state shows by the text search, narrows the suggestions and travels to the search page', async ({ page }) => {
		const view = await frontWithCalifornia(page);

		// It shows up in the text search at once.
		await expect(pickedLine(page)).toBeVisible();
		await expect(pickedLine(page)).toContainText('Added to this search:');
		await expect(pickedLine(page)).toContainText('State: California');

		// The suggestions are asked for with it.
		const asked = page.waitForRequest((request) => request.url().includes('/wp/v2/search') && request.url().includes('sm_state=CA'));
		await field(page).click();
		await field(page).pressSequentially('camp', { delay: 30 });
		await asked;
		await expect(rows(page).nth(1)).toBeVisible();

		// The search page gets it too, names it, and lists only California's memories.
		await Promise.all([page.waitForURL(/[?&]sm_state=CA/), box(page).getByRole('button', { name: 'Search', exact: true }).click()]);
		await expect(page).toHaveURL(/[?&]s=camp/);
		await expect(pickedLine(page)).toContainText('State: California');
		const withCalifornia = await foundCount(page);
		expect(withCalifornia).toBeGreaterThan(0);

		// Searching again from the search page keeps it.
		await Promise.all([page.waitForURL(/[?&]sm_state=CA/), box(page).getByRole('button', { name: 'Search', exact: true }).click()]);
		expect(await foundCount(page)).toBe(withCalifornia);

		// "Remove" takes it out of the search: far more memories are found.
		await Promise.all([page.waitForURL((url) => !url.search.includes('sm_state')), pickedLine(page).getByRole('link', { name: 'Remove' }).click()]);
		await expect(pickedLine(page)).toBeHidden();
		expect(await foundCount(page)).toBeGreaterThan(withCalifornia * 5);
		expect(view.jsErrors).toEqual([]);
	});

	test('a second picked state is added, and taking a state out takes it out of the text search', async ({ page }) => {
		await frontWithCalifornia(page);
		await pickState(page, 'NY');
		await expect(pickedLine(page)).toContainText('State: California, New York');

		// The x in front of a picked state removes it.
		await page.locator('[data-ts-item][data-value="CA"]').getByTitle('Remove').click();
		await expect(pickedLine(page)).toContainText('State: New York');
		await expect(pickedLine(page)).not.toContainText('California');

		await page.locator('[data-ts-item][data-value="NY"]').getByTitle('Remove').click();
		await expect(pickedLine(page)).toBeHidden();
	});

	test('with the box unticked, what is picked is not added', async ({ page }) => {
		await frontWithCalifornia(page);
		await expect(pickedLine(page)).toBeVisible();

		await indexingBox(page).uncheck();
		await expect(pickedLine(page)).toBeHidden();

		await field(page).click();
		await field(page).pressSequentially('camp', { delay: 30 });
		await Promise.all([page.waitForURL(/[?&]s=camp/), box(page).getByRole('button', { name: 'Search', exact: true }).click()]);
		await expect(page).not.toHaveURL(/sm_state/);
		await expect(pickedLine(page)).toBeHidden();

		// Ticked again on the front page, it is back.
		await frontWithCalifornia(page);
		await indexingBox(page).uncheck();
		await indexingBox(page).check();
		await expect(pickedLine(page)).toContainText('State: California');
	});

	test('a search address that carries picked indexing is answered, whatever kinds it carries', async ({ page }) => {
		const view = new BasePage(page);
		for (const [address, words] of [
			['/?s=camp&sm_state=IL&sm_council=Northeast_Illinois_Council_129', 'Council: Northeast Illinois Council 129'],
			['/?s=camp&sm_camp=Camp_Ma-Ka-Ja-Wen_7099', 'Camp: Camp Ma-Ka-Ja-Wen'],
			['/?s=scout&sm_start_date=1950&sm_end_date=1960', 'Dates: 1950 to 1960'],
		]) {
			await view.open(address);
			expect(view.response.status(), address).toBe(200);
			await expect(pickedLine(page), address).toContainText(words);
			expect(await foundCount(page), address).toBeGreaterThan(0);
		}
	});
});

test('a word found nowhere shows the nothing found page', async ({ page }) => {
	const view = await search(page, 'zzqqxxnothing');

	await expect(cards(page)).toHaveCount(0);
	await expect(page.locator('main')).toContainText('Nothing Found');
	expect(view.response.status()).toBe(200);
});
