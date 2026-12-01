// The numbered page boxes under a list of memories ("1 2 3 ... Next »", inc/pagination.php).
// The search page ends with the same boxes as the category pages, and every box keeps what
// the visitor searched or filtered for. Read-only.
const { test, expect } = require('@playwright/test');
const { BasePage } = require('./pages/BasePage.cjs');

const LISTS = [
	{ name: 'the search page', path: '/?s=camp', keeps: { s: 'camp' } },
	{ name: 'a category page', path: '/category/history/', keeps: {} },
	{ name: 'a month of memories', path: '/2020/03/', keeps: {} },
	{ name: 'a category page with two filters', path: '/category/history/?state=OH&council=', keeps: { state: 'OH' } },
];

for (const list of LISTS) {
	test(`${list.name}: numbered page boxes that keep the search`, async ({ page }) => {
		await new BasePage(page).open(list.path);

		const boxes = page.getByRole('navigation', { name: 'Page navigation' });
		await expect(boxes).toHaveCount(1);
		await expect(boxes.locator('[aria-current="page"]')).toHaveText('1');
		await expect(page.getByText(/Older posts|Newer posts/)).toHaveCount(0);

		const hrefs = await boxes.locator('a').evaluateAll((links) => links.map((link) => link.href));
		expect(hrefs.length).toBeGreaterThan(1);
		for (const href of hrefs) {
			const url = new URL(href);
			expect(url.pathname, href).toMatch(/\/page\/\d+\/$/);
			expect(url.hash, href).toBe('');
			for (const [name, value] of Object.entries(list.keeps)) {
				expect(url.searchParams.get(name), href).toBe(value);
			}
		}

		// The box "2" opens the second page of the same list.
		await boxes.getByRole('link', { name: '2', exact: true }).click();
		await expect(page.getByRole('navigation', { name: 'Page navigation' }).locator('[aria-current="page"]')).toHaveText('2');
	});
}

test('the search page leaves the same room above the footer as a category page', async ({ page }) => {
	const gap = async (path) => {
		await new BasePage(page).open(path);
		return page.evaluate(() => {
			const boxes = document.querySelector('nav[aria-label="Page navigation"] ul').getBoundingClientRect();
			const footer = document.querySelector('#colophon').getBoundingClientRect();
			return Math.round(footer.top - boxes.bottom);
		});
	};
	expect(await gap('/?s=camp')).toBe(await gap('/category/history/'));
});
