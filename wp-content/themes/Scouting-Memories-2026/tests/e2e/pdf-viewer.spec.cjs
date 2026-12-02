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

test('the viewer loads no stylesheet of its own, and its layout holds', async ({ page }) => {
	await page.setViewportSize({ width: 1280, height: 900 });
	await new BasePage(page).open(MEMORY);
	const viewer = page.locator('[data-pdf-viewer]').first();
	const reading = viewer.locator('[data-pdf-role="viewport"]');
	const sheet = viewer.locator('[data-pdf-page]').first();
	await viewer.scrollIntoViewIfNeeded();

	// The plugin's scouting-pdf-viewer.css is left out: the theme's one stylesheet does it all.
	await expect(page.locator('link[href*="scouting-pdf-viewer"]')).toHaveCount(0);

	// The reading area: room around the pages, no taller than most of the screen, an open hand.
	await expect(viewer).toHaveAttribute('data-pdf-state', 'ready', { timeout: 120_000 });
	expect(await style(reading, 'paddingTop')).toBe('24px');
	expect(await style(reading, 'maxHeight')).toBe(`${Math.round(900 * 0.85)}px`);
	expect(await style(reading, 'cursor')).toBe('grab');

	// Each page is a white sheet with a shadow, and its picture fills it.
	expect(await style(sheet, 'position')).toBe('relative');
	expect(await style(sheet, 'backgroundColor')).toBe(WHITE);
	expect(await style(sheet, 'boxShadow')).toContain('24px -8px');
	const [sheetBox, pictureBox] = [await sheet.boundingBox(), await sheet.locator('canvas').boundingBox()];
	expect(Math.abs(sheetBox.width - pictureBox.width)).toBeLessThan(1);
	expect(Math.abs(sheetBox.height - pictureBox.height)).toBeLessThan(1);

	// While a page is dragged: a closed hand.
	await reading.evaluate((el) => el.classList.add('is-panning'));
	expect(await style(reading, 'cursor')).toBe('grabbing');
	await reading.evaluate((el) => el.classList.remove('is-panning'));

	// Full screen through the button: the viewer is the whole screen and the reading area fills it.
	await viewer.locator('[data-pdf-control="fullscreen"]').click();
	await expect.poll(async () => Math.round((await viewer.boundingBox()).width)).toBe(1280);
	expect(Math.round((await viewer.boundingBox()).height)).toBe(900);
	expect(await style(viewer, 'borderTopWidth')).toBe('0px');
	expect(await style(reading, 'maxHeight')).toBe('none');
	const bar = await viewer.locator('[data-pdf-role="toolbar"]').boundingBox();
	expect(Math.round(bar.height + (await reading.boundingBox()).height)).toBe(900);
});

test('on a phone the viewer runs from edge to edge', async ({ page }) => {
	await page.setViewportSize({ width: 390, height: 800 });
	await new BasePage(page).open(MEMORY);
	const viewer = page.locator('[data-pdf-viewer]').first();
	const reading = viewer.locator('[data-pdf-role="viewport"]');

	const box = await viewer.boundingBox();
	expect(Math.round(box.x)).toBe(0);
	expect(Math.round(box.width)).toBe(await page.evaluate(() => window.innerWidth));
	expect(await style(viewer, 'borderLeftWidth')).toBe('0px');
	expect(await style(viewer.locator('[data-pdf-role="toolbar"]'), 'justifyContent')).toBe('center');
	await expect(viewer.locator('[data-pdf-control="zoom-level"]')).toBeHidden();
	expect(await style(reading, 'paddingTop')).toBe('8px');
	expect(await style(viewer.locator('[data-pdf-control="page-input"]'), 'fontSize')).toBe('16px');

	// The viewer's own full screen (iPhone Safari has none for a part of a page): pinned over the
	// page, and the page behind it does not scroll.
	await page.evaluate(() => {
		document.querySelector('[data-pdf-viewer]').classList.add('is-expanded');
		document.body.classList.add('scouting-pdf-lock');
	});
	expect(await style(viewer, 'position')).toBe('fixed');
	expect(await style(viewer, 'zIndex')).toBe('100000');
	expect(Math.round((await viewer.boundingBox()).height)).toBe(800);
	expect(await style(reading, 'maxHeight')).toBe('none');
	expect(await style(page.locator('body'), 'overflowY')).toBe('hidden');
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
