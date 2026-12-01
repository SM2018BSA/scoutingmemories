// The PDF viewer on a memory has its old look on the Tailwind theme. Read-only.
//
// The viewer plugin (Scouting PDF Embedder) prints Bootstrap class names and Bootstrap Icons;
// this theme has neither. The core plugin (Pdf\ViewerMarkup) gives every part of the viewer
// Tailwind classes and draws its pictures as SVGs. Without that the bar of buttons shows as
// bare words ("Previous 1 of 43 Next Zoom out ...").
const { test, expect } = require('@playwright/test');
const { BasePage } = require('./pages/BasePage.cjs');

const MEMORY = '/dudley-castle-history-booklet/';
const GREY = 'rgb(108, 117, 125)';
const SITE_GREEN = 'rgb(2, 86, 0)';
const WHITE = 'rgb(255, 255, 255)';

// Bootstrap names the viewer plugin prints (bg-light is left out: Tailwind has a class of that name here).
const BOOTSTRAP = ['card', 'card-header', 'btn', 'btn-sm', 'btn-outline-secondary', 'd-flex', 'd-inline-flex', 'd-none', 'd-xl-inline', 'align-items-center', 'justify-content-between', 'user-select-none', 'form-control', 'form-control-sm', 'text-muted', 'small', 'bi', 'spinner-border', 'position-relative', 'position-absolute', 'translate-middle'];

const style = (locator, property) => locator.evaluate((el, name) => getComputedStyle(el)[name], property);

test('the viewer is printed without Bootstrap names', async ({ page }) => {
	const html = await (await page.request.get(MEMORY)).text();
	const from = html.indexOf('data-pdf-viewer');
	expect(from, 'the memory has a PDF viewer').toBeGreaterThan(-1);
	// From the viewer's opening tag to the end of its reading area.
	const viewer = html.slice(html.lastIndexOf('<div', from), html.indexOf('data-pdf-role="pages"', from));

	const names = [...viewer.matchAll(/class="([^"]*)"/g)].flatMap((found) => found[1].split(/\s+/));
	expect(names.filter((name) => BOOTSTRAP.includes(name)), 'Bootstrap class names').toEqual([]);
	expect(viewer, 'Bootstrap tooltip marks').not.toContain('data-bs-');
	expect(viewer, 'Bootstrap Icons marks').not.toContain('<i ');
});

test('the bar of buttons looks like the old site', async ({ page }) => {
	await page.setViewportSize({ width: 1280, height: 900 });
	await new BasePage(page).open(MEMORY);
	const viewer = page.locator('[data-pdf-viewer]').first();
	const bar = viewer.locator('[data-pdf-role="toolbar"]');
	const next = bar.locator('[data-pdf-control="next"]');
	const fitWidth = bar.locator('[data-pdf-control="zoom-fit"]');

	// A card: a thin line and round corners around the viewer, a grey bar on top.
	expect(await style(viewer, 'borderTopWidth')).toBe('1px');
	expect(await style(viewer, 'borderTopLeftRadius')).toBe('6px');
	expect(await style(bar, 'display')).toBe('flex');
	expect(await style(bar, 'borderBottomWidth')).toBe('1px');

	// Small outlined grey buttons, each with its picture.
	expect(await style(next, 'borderTopWidth')).toBe('1px');
	expect(await style(next, 'borderTopColor')).toBe(GREY);
	expect(await style(next, 'color')).toBe(GREY);
	expect(await style(next, 'borderTopLeftRadius')).toBe('4px');
	expect(await style(next, 'fontSize')).toBe('14px');
	await expect(bar.locator('button svg')).toHaveCount(8);
	expect((await bar.locator('button svg').first().boundingBox()).width).toBeCloseTo(14, 0);

	// The button that is switched on is the site's green; so is a button under the mouse.
	await expect(fitWidth).toHaveAttribute('aria-pressed', 'true');
	expect(await style(fitWidth, 'backgroundColor')).toBe(SITE_GREEN);
	expect(await style(fitWidth, 'color')).toBe(WHITE);
	await next.hover();
	await expect.poll(() => style(next, 'backgroundColor')).toBe(SITE_GREEN);

	// Every control still says what it does when the mouse rests on it.
	await expect(next).toHaveAttribute('title', /next page/i);
	await expect(bar.locator('[data-pdf-control="page-input"]')).toHaveAttribute('title', /page number/i);

	// Wide screens show each button's word; narrower ones keep the pictures (and "Fit width").
	await expect(next.getByText('Next')).toBeVisible();
	await page.setViewportSize({ width: 1000, height: 900 });
	await expect(next.getByText('Next')).toBeHidden();
	await expect(fitWidth.getByText('Fit width')).toBeVisible();
});

test('the document shows and the buttons work', async ({ page }) => {
	await page.setViewportSize({ width: 1280, height: 900 });
	await new BasePage(page).open(MEMORY);
	const viewer = page.locator('[data-pdf-viewer]').first();

	await expect(viewer).toHaveAttribute('data-pdf-state', 'ready', { timeout: 120_000 });
	await expect(viewer.locator('[data-pdf-page] canvas').first()).toBeVisible();
	await expect(viewer.locator('[data-pdf-role="loading"]')).toBeHidden();
	await expect(viewer.locator('[data-pdf-control="total-pages"]')).not.toHaveText('--');

	const fitPage = viewer.locator('[data-pdf-control="zoom-page"]');
	await fitPage.click();
	await expect(fitPage).toHaveAttribute('aria-pressed', 'true');
	// The colour fades in over a moment.
	await expect.poll(() => style(fitPage, 'backgroundColor')).toBe(SITE_GREEN);
	await page.mouse.move(0, 0);
	await expect.poll(() => style(viewer.locator('[data-pdf-control="zoom-fit"]'), 'backgroundColor')).not.toBe(SITE_GREEN);
});
