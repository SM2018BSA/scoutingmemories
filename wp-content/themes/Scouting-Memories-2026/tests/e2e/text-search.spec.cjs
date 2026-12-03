// The text search box above the search forms: it is there at every screen size, it suggests
// memories while a visitor types (each with a small picture), and it finds posts through their
// titles, the text inside their PDFs and their indexing names. The tick box above the field
// (unticked at first) adds the indexing picked in the search form, shown as a cloud of tags.
// Read-only.
//
// The words below are from the site's real data (the OCR'd PDF text is copied in, see the
// guide "Text search"):
//   shawondossee     only inside PDF text (no title, no indexing)
//   Talequah         only in the indexing (a Ten Mile River camp), in no title or PDF
//   camp             with California picked in the search form and the box ticked: only
//                    California's memories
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
const indexingBox = (page) => box(page).getByRole('checkbox', { name: /Add the picked indexing to this search/ });
// The line that names the indexing picked in the search form: "Added to this search: State: California".
const pickedLine = (page) => box(page).locator('[data-picked-line]');
// The "and/or" line between the text search and the search form.
const separator = (page) => page.locator('form[role="search"] + [data-search-separator]');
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
async function type(page, words) {
	const view = new BasePage(page);
	await view.open('/info-page/');
	await field(page).click();
	await field(page).pressSequentially(words, { delay: 30 });
	return view;
}

/** Types the words and presses the Search button: the results page. */
async function search(page, words) {
	const view = await type(page, words);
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
			await expect.soft(indexingBox(page), `${at}: tick box starts unticked`).not.toBeChecked();
			// "and/or" between the two parts, not "or": they also work together.
			await expect.soft(separator(page), `${at}: separator`).toBeVisible();
			await expect.soft(separator(page), `${at}: separator`).toHaveText('and/or');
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

	test('an answer is worked out once, kept for every visitor, and may be used again for a few minutes', async ({ request }) => {
		const address = (words) => `/wp-json/wp/v2/search?search=${encodeURIComponent(words)}&type=post&subtype=post&per_page=12&sm_suggest=1&_fields=id,title,url,sm_cover,sm_line`;
		const first = await request.get(address('brooklyn'));
		const second = await request.get(address('brooklyn'));

		// The second visitor gets the kept answer, and it is the same answer.
		expect(['fresh', 'saved']).toContain(first.headers()['x-sm-suggestions']);
		expect(second.headers()['x-sm-suggestions']).toBe('saved');
		expect(await second.text()).toBe(await first.text());
		expect(second.headers()['x-wp-total']).toBe(first.headers()['x-wp-total']);
		// Capitals and extra spaces are the same words.
		expect((await request.get(address('  BROOKLYN '))).headers()['x-sm-suggestions']).toBe('saved');

		// A browser, or a cache in front of the site, may use an answer again for five minutes.
		expect(first.headers()['cache-control']).toBe('public, max-age=300');
		expect(second.headers()['cache-control']).toBe('public, max-age=300');

		// Other words have their own answer; a search that is not from the box is left alone.
		expect(await (await request.get(address('lodge'))).text()).not.toBe(await first.text());
		const plain = await request.get('/wp-json/wp/v2/search?search=brooklyn');
		expect(plain.headers()['x-sm-suggestions']).toBeUndefined();
		expect(plain.headers()['cache-control'] || '').not.toContain('public');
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

	test('the button under the list opens the search page with the words in its box', async ({ page }) => {
		const view = await type(page, 'Talequah');
		await expect(rows(page).nth(1)).toBeVisible();

		await Promise.all([page.waitForURL(/[?&]s=Talequah/), box(page).getByRole('button', { name: 'See all results on the search page' }).click()]);

		// The search page: the box with the words in it, how many were found, and no second form.
		await expect(page.locator('h1')).toContainText('Search Results for: Talequah');
		await expect(field(page)).toHaveValue('Talequah');
		// Nothing was picked in the search form, so the search page offers no tick box.
		await expect(indexingBox(page)).toHaveCount(0);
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

	// Typed with the keyboard (not `fill`, which writes into a field that has no cursor): a box
	// holding words while its list is closed could not be clicked into again.
	test('a box that holds words can be clicked into and changed again', async ({ page }) => {
		const view = await type(page, 'camps');

		// Somewhere else on the page (the search form below, for one), then back into the box.
		await separator(page).click();
		await expect(field(page)).toHaveValue('camps');
		await expect(field(page)).not.toBeFocused();
		await field(page).click();
		await expect(field(page)).toBeFocused();
		await page.keyboard.press('End');
		await page.keyboard.press('Backspace');
		await page.keyboard.type(' wabaningo', { delay: 30 });
		await expect(field(page)).toHaveValue('camp wabaningo');

		// The search page arrives with the searched words in the box: they can be changed too.
		await expect(rows(page).first()).toContainText('Search for “camp wabaningo”');
		await Promise.all([page.waitForURL(/[?&]s=/), page.keyboard.press('Enter')]);
		await expect(field(page)).toHaveValue('camp wabaningo');
		await field(page).click();
		await expect(field(page)).toBeFocused();
		await page.keyboard.press('End');
		await page.keyboard.type('x', { delay: 30 });
		await expect(field(page)).toHaveValue('camp wabaningox');
		expect(view.jsErrors).toEqual([]);
	});

	test.describe('with scripts switched off', () => {
		test.use({ javaScriptEnabled: false });

		test('the box is a plain search field and still searches', async ({ page }) => {
			await page.goto('/info-page/');
			await page.locator('#text_search').fill('Talequah');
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

test('a camp name finds the posts indexed to that camp', async ({ page }) => {
	await search(page, 'Talequah');

	// The words are always looked for in the indexing names; the tick box is not needed for that.
	await expect(page).not.toHaveURL(/sm_indexing/);
	expect(await cards(page).count()).toBeGreaterThan(0);
	// Found through the indexing, which each result card prints.
	await expect(cards(page).first()).toContainText(/Talequah/i);
	await expect(pdfLines(page)).toHaveCount(0);
});

test('a state name finds the posts indexed to that state', async ({ page }) => {
	await search(page, 'Alabama');

	expect(await cards(page).count()).toBeGreaterThan(0);
	await expect(page.locator('main')).toContainText('State: AL');
});

test("a word in a title is still found (WordPress's own search)", async ({ page }) => {
	await search(page, 'Wabaningo Story');

	await expect(cards(page).first().locator('h2')).toContainText('The Wabaningo Story 1921 to 1970');
});

test.describe('the indexing picked in the search form is added to the text search when its box is ticked', () => {
	// The keyword cloud: one tag per pick.
	const tags = (page) => pickedLine(page).locator('[data-picked-cloud] li');
	// The words shown in the cloud's place while the box is ticked and nothing is picked.
	const nothingYet = (page) => pickedLine(page).locator('[data-picked-empty]');
	const searchButton = (page) => box(page).getByRole('button', { name: 'Search', exact: true });

	/** The front page with its search pane open; every suggestions request made from then on is noted. */
	async function front(page) {
		const asked = [];
		page.on('request', (request) => {
			if (request.url().includes('/wp/v2/search')) asked.push(request.url());
		});
		const view = new BasePage(page);
		await view.open('/');
		await page.locator('label[for="front-search"]').click();
		return { view, asked };
	}

	async function typeWords(page, words) {
		await field(page).click();
		await field(page).pressSequentially(words, { delay: 30 });
		await expect(rows(page).nth(1)).toBeVisible();
	}

	test('the box starts unticked: picking indexing leaves the text search alone', async ({ page }) => {
		const { asked } = await front(page);
		await expect(indexingBox(page)).not.toBeChecked();

		await pickState(page, 'CA');
		await expect(pickedLine(page)).toBeHidden();
		expect(asked, 'picking a state searches nothing').toEqual([]);

		// Words typed now are searched everywhere, not only in California.
		await typeWords(page, 'camp');
		expect(asked.length).toBeGreaterThan(0);
		expect(asked.some((url) => url.includes('sm_state') || url.includes('sm_indexing'))).toBe(false);

		await Promise.all([page.waitForURL(/[?&]s=camp/), searchButton(page).click()]);
		await expect(page).not.toHaveURL(/sm_state|sm_indexing/);
		expect(await foundCount(page)).toBeGreaterThan(1000);
	});

	test('ticking the box fills the cloud, searches nothing until words are typed, then searches with what is in the cloud', async ({ page }) => {
		const { view, asked } = await front(page);

		// Ticked with nothing picked: the cloud says so.
		await indexingBox(page).check();
		await expect(pickedLine(page)).toBeVisible();
		await expect(pickedLine(page)).toContainText('Added to this search:');
		await expect(nothingYet(page)).toBeVisible();
		await expect(nothingYet(page)).toContainText('nothing yet');
		await expect(tags(page)).toHaveCount(0);

		// Each pick becomes a tag of its own, above the search field.
		await pickState(page, 'CA');
		await expect(tags(page)).toHaveText(['State: California']);
		await expect(nothingYet(page)).toBeHidden();
		await pickState(page, 'NY');
		await expect(tags(page)).toHaveText(['State: California', 'State: New York']);
		const [cloudAt, fieldAt] = [await pickedLine(page).boundingBox(), await field(page).boundingBox()];
		expect(cloudAt.y + cloudAt.height, 'the cloud is above the field').toBeLessThanOrEqual(fieldAt.y);

		// Taking a state out of the search form takes its tag out.
		await page.locator('[data-ts-item][data-value="NY"]').getByTitle('Remove').click();
		await expect(tags(page)).toHaveText(['State: California']);
		// ... and out of what the search form itself sends. (The x on a picked state used to take the
		// FIRST picked state out of the form's value, whichever one was clicked.)
		await expect(page.locator('[data-ts-item]')).toHaveCount(1);
		await expect(page.locator('[data-ts-item][data-value="CA"]')).toBeVisible();
		expect(await page.locator('#select_state').evaluate((list) => [...list.selectedOptions].map((option) => option.value))).toEqual(['CA']);

		// All of that searched nothing.
		expect(asked, 'filling the cloud searches nothing').toEqual([]);
		expect(new URL(page.url()).search).toBe('');

		// Words typed: the search includes what is in the cloud.
		await typeWords(page, 'camp');
		expect(asked.length).toBeGreaterThan(0);
		expect(asked.every((url) => url.includes('sm_state=CA') && url.includes('sm_indexing=1'))).toBe(true);

		// The search page gets it too, shows the same cloud, and lists only California's memories.
		await Promise.all([page.waitForURL(/[?&]sm_state=CA/), searchButton(page).click()]);
		await expect(page).toHaveURL(/[?&]sm_indexing=1/);
		await expect(indexingBox(page)).toBeChecked();
		await expect(tags(page)).toHaveText(['State: California']);
		const withCalifornia = await foundCount(page);
		expect(withCalifornia).toBeGreaterThan(0);
		expect(withCalifornia).toBeLessThan(100);

		// Searching again from the search page keeps it.
		await Promise.all([page.waitForURL(/[?&]sm_state=CA/), searchButton(page).click()]);
		expect(await foundCount(page)).toBe(withCalifornia);

		// "Remove" takes it out of the search: far more memories are found.
		await Promise.all([page.waitForURL((url) => !url.search.includes('sm_state')), pickedLine(page).getByRole('link', { name: 'Remove' }).click()]);
		await expect(pickedLine(page)).toBeHidden();
		expect(await foundCount(page)).toBeGreaterThan(withCalifornia * 5);
		expect(view.jsErrors).toEqual([]);
	});

	test('unticking the box empties the cloud and takes the picks out of the search', async ({ page }) => {
		await front(page);
		await indexingBox(page).check();
		await pickState(page, 'CA');
		await expect(tags(page)).toHaveText(['State: California']);

		await indexingBox(page).uncheck();
		await expect(pickedLine(page)).toBeHidden();
		// The search form below keeps what was picked: only the text search lets go of it.
		await expect(page.locator('[data-ts-item][data-value="CA"]')).toBeVisible();

		await typeWords(page, 'camp');
		await Promise.all([page.waitForURL(/[?&]s=camp/), searchButton(page).click()]);
		await expect(page).not.toHaveURL(/sm_state|sm_indexing/);
	});

	test('a search address is answered whatever picked indexing it carries, and only with the box ticked', async ({ page }) => {
		const view = new BasePage(page);
		for (const [address, tag] of [
			['/?s=camp&sm_indexing=1&sm_state=IL&sm_council=Northeast_Illinois_Council_129', 'Council: Northeast Illinois Council 129'],
			['/?s=camp&sm_indexing=1&sm_camp=Camp_Ma-Ka-Ja-Wen_7099', 'Camp: Camp Ma-Ka-Ja-Wen'],
			['/?s=scout&sm_indexing=1&sm_start_date=1950&sm_end_date=1960', 'Dates: 1950 to 1960'],
		]) {
			await view.open(address);
			expect(view.response.status(), address).toBe(200);
			await expect(tags(page).filter({ hasText: tag }), address).toHaveCount(1);
			expect(await foundCount(page), address).toBeGreaterThan(0);
		}

		// Picks in an address without the tick are not added.
		await view.open('/?s=camp&sm_state=CA');
		await expect(indexingBox(page)).toHaveCount(0);
		await expect(pickedLine(page)).toBeHidden();
		expect(await foundCount(page)).toBeGreaterThan(1000);
	});
});

test('a word found nowhere shows the nothing found page', async ({ page }) => {
	const view = await search(page, 'zzqqxxnothing');

	await expect(cards(page)).toHaveCount(0);
	await expect(page.locator('main')).toContainText('Nothing Found');
	expect(view.response.status()).toBe(200);
});
