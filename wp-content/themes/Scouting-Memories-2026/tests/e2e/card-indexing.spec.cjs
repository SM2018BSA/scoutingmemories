// The State / Council / Lodge / Camps line on a memory's card (category and search pages,
// scouting_memories_2026_entry_terms() in inc/template-tags.php). One name follows its label;
// several names are a bulleted list under the label, one name a line, never joined by commas.
// Read-only.
const { test, expect } = require('@playwright/test');
const { BasePage } = require('./pages/BasePage.cjs');

test('several councils on a card are a bulleted list, one council a line', async ({ page }) => {
	await new BasePage(page).open('/?s=fun+and+service');

	const piece = page.locator('article footer div > div').filter({ hasText: 'Council:' }).filter({ has: page.locator('ul') }).first();
	const names = piece.locator('ul > li');
	expect(await names.count()).toBeGreaterThan(1);

	for (const name of await names.allTextContents()) {
		expect(name.trim()).not.toBe('');
		expect(name, 'one council in each bullet').not.toContain(',');
	}

	// Real bullets, starting at the left, each on a line of its own under the label.
	expect(await piece.locator('ul').evaluate((list) => getComputedStyle(list).listStyleType)).toBe('disc');
	expect(await piece.evaluate((el) => getComputedStyle(el).textAlign)).toMatch(/left|start/);
	const tops = await names.evaluateAll((items) => items.map((item) => Math.round(item.getBoundingClientRect().top)));
	expect(new Set(tops).size).toBe(tops.length);
	const label = await piece.locator('span').first().boundingBox();
	expect(tops[0]).toBeGreaterThanOrEqual(Math.round(label.y + label.height) - 1);
});

test('one council on a card follows its label on the same line, without a bullet', async ({ page }) => {
	await new BasePage(page).open('/category/history/?state=OH');

	const piece = page.locator('article footer div > div').filter({ hasText: 'Council:' }).filter({ hasNot: page.locator('ul') }).first();
	await expect(piece).toHaveText(/^Council:\s+\S.*$/);
	await expect(piece.locator('span').first()).toHaveCSS('font-weight', '700');
});
