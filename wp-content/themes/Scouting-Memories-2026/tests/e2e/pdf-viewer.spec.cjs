// The PDF viewer on a memory has its old look on the Tailwind theme. Read-only.
//
// The viewer plugin (Scouting PDF Embedder) is built from Bootstrap class names and Bootstrap
// Icons; this theme has neither. The core plugin gives every part of the viewer Tailwind classes
// and draws its pictures as SVGs: the parts printed with the page (Pdf\ViewerMarkup) and the
// parts the viewer's script builds, such as the page list and the Cite window (Pdf\ViewerScript).
// Without that the bars of buttons show as bare words ("Pages Adjust Rotate Cite ...").
const { test, expect } = require('@playwright/test');
const { BasePage } = require('./pages/BasePage.cjs');

// A memory whose PDF has been read: it has the Read text button.
const MEMORY = '/dudley-castle-history-booklet/';
const GREY = 'rgb(108, 117, 125)';
const DARK_GREY = 'rgb(70, 70, 70)';
const SITE_GREEN = 'rgb(2, 86, 0)';
const WHITE = 'rgb(255, 255, 255)';

// Bootstrap names the viewer plugin uses that mean nothing in Tailwind.
const BOOTSTRAP = ['card', 'card-header', 'card-footer', 'card-body', 'card-title', 'btn', 'btn-outline-secondary', 'btn-primary', 'btn-link', 'btn-close', 'row', 'g-2', 'col', 'col-auto', 'col-12', 'd-flex', 'd-inline-flex', 'd-block', 'd-none', 'flex-column', 'align-items-center', 'justify-content-center', 'justify-content-end', 'nav', 'nav-tabs', 'nav-link', 'modal', 'modal-dialog', 'modal-content', 'modal-header', 'modal-body', 'toast', 'toast-container', 'form-control', 'form-select', 'form-range', 'form-check-input', 'input-group', 'badge', 'text-muted', 'small', 'bi', 'fs-5', 'spinner-border', 'position-relative', 'position-absolute', 'translate-middle', 'user-select-none', 'border-end', 'bg-body', 'text-nowrap'];

const style = (locator, property) => locator.evaluate((el, name) => getComputedStyle(el)[name], property);

// Every Bootstrap name left on a part inside the given part of the page.
const bootstrapNamesIn = (locator) =>
	locator.evaluate((root, names) => {
		const found = new Set();
		for (const el of [root, ...root.querySelectorAll('*')]) {
			if (el instanceof SVGElement) continue;
			for (const name of String(el.getAttribute('class') || '').split(/\s+/)) {
				if (names.includes(name)) found.add(name);
			}
		}
		return [...found];
	}, BOOTSTRAP);

async function openViewer(page, width = 1280, height = 900) {
	await page.setViewportSize({ width, height });
	await new BasePage(page).open(MEMORY);
	const viewer = page.locator('[data-pdf-viewer]').first();
	await viewer.scrollIntoViewIfNeeded();
	await expect(viewer).toHaveAttribute('data-pdf-state', 'ready', { timeout: 120_000 });
	return viewer;
}

test('the viewer is printed without Bootstrap names', async ({ page }) => {
	const html = await (await page.request.get(MEMORY)).text();
	const from = html.indexOf('data-pdf-viewer');
	expect(from, 'the memory has a PDF viewer').toBeGreaterThan(-1);
	// From the viewer's opening tag to the end of its lower bar of buttons.
	const viewer = html.slice(html.lastIndexOf('<div', from), html.indexOf('data-pdf-control="zoom-page"', from));

	const names = [...viewer.matchAll(/class="([^"]*)"/g)].flatMap((found) => found[1].split(/\s+/));
	expect(names.filter((name) => BOOTSTRAP.includes(name)), 'Bootstrap class names').toEqual([]);
	expect(viewer, 'Bootstrap tooltip marks').not.toContain('data-bs-title');
	expect(viewer, 'Bootstrap Icons marks').not.toContain('<i ');
	// The plugin's scouting-pdf-viewer.css is left out: the theme's one stylesheet does it all.
	expect(html).not.toContain('scouting-pdf-viewer.css');
});

test('the two bars of buttons look like the old site', async ({ page }) => {
	const viewer = await openViewer(page);
	const top = viewer.locator('[data-pdf-role="toolbar"]');
	const bottom = viewer.locator('[data-pdf-role="bottom-toolbar"]');
	const rotate = top.locator('[data-pdf-control="rotate"]');
	const fitPage = bottom.locator('[data-pdf-control="zoom-page"]');

	// A card: a thin line and round corners around the viewer, a grey bar above and below.
	expect(await style(viewer, 'borderTopWidth')).toBe('1px');
	expect(await style(viewer, 'borderTopLeftRadius')).toBe('6px');
	expect(await style(top, 'borderBottomWidth')).toBe('1px');
	expect(await style(bottom, 'borderTopWidth')).toBe('1px');
	expect(await style(top, 'paddingLeft')).toBe('16px');

	// Light buttons with dark grey words and a picture each, the size of the site's other buttons.
	expect(await style(rotate, 'borderTopColor')).toBe(GREY);
	expect(await style(rotate, 'color')).toBe(DARK_GREY);
	expect(await style(rotate, 'borderTopLeftRadius')).toBe('6px');
	expect(await style(rotate, 'fontSize')).toBe('16px');
	expect(await style(rotate, 'paddingLeft')).toBe('16px');
	expect(Math.round((await rotate.boundingBox()).height)).toBe(42);
	expect(await top.locator('button svg').count()).toBeGreaterThanOrEqual(6);
	expect(await bottom.locator('button svg').count()).toBe(6);
	expect(Math.round((await rotate.locator('svg').boundingBox()).width)).toBe(20);

	// The button that is switched on is the site's green; so is a button under the mouse.
	await expect(fitPage).toHaveAttribute('aria-pressed', 'true');
	expect(await style(fitPage, 'backgroundColor')).toBe(SITE_GREEN);
	expect(await style(fitPage, 'color')).toBe(WHITE);
	await rotate.hover();
	await expect.poll(() => style(rotate, 'backgroundColor')).toBe(SITE_GREEN);

	// Every control still says what it does when the mouse rests on it.
	await expect(rotate).toHaveAttribute('title', /quarter turn/i);
	await expect(bottom.locator('[data-pdf-control="page-input"]')).toHaveAttribute('title', /page number/i);

	// The lower bar: zoom at the left, the pages in the middle, the two fits at the right.
	const [zoomOut, next, fit] = await Promise.all(['zoom-out', 'next', 'zoom-page'].map((name) => bottom.locator(`[data-pdf-control="${name}"]`).boundingBox()));
	expect(zoomOut.x).toBeLessThan(next.x);
	expect(next.x).toBeLessThan(fit.x);
});

test('the reading area and the pages keep their layout', async ({ page }) => {
	const viewer = await openViewer(page);
	const reading = viewer.locator('[data-pdf-role="viewport"]');
	const sheet = reading.locator('[data-pdf-role="pages"] > div').first();

	// No taller than the screen, so the bars and the page are in view together.
	expect((await viewer.boundingBox()).height).toBeLessThanOrEqual(900 - 16 + 1);
	expect(await style(reading, 'paddingTop')).toBe('24px');
	expect(await style(reading, 'overflowY')).toBe('auto');

	// Each page is a white sheet with a soft shadow, and its picture fills it.
	expect(await style(sheet, 'position')).toBe('relative');
	expect(await style(sheet, 'backgroundColor')).toBe(WHITE);
	expect(await style(sheet, 'boxShadow')).toContain('2px 4px');
	const [sheetBox, pictureBox] = [await sheet.boundingBox(), await sheet.locator('canvas').first().boundingBox()];
	expect(Math.abs(sheetBox.width - pictureBox.width)).toBeLessThan(1);
	expect(Math.abs(sheetBox.height - pictureBox.height)).toBeLessThan(1);

	// The loading note is gone and the page count is in.
	await expect(viewer.locator('[data-pdf-role="loading"]')).toBeHidden();
	await expect(viewer.locator('[data-pdf-control="total-pages"]')).not.toHaveText('--');

	// Full screen through the button: the viewer is the whole screen.
	await viewer.locator('[data-pdf-control="fullscreen"]').click();
	await expect.poll(async () => Math.round((await viewer.boundingBox()).width)).toBe(1280);
	expect(Math.round((await viewer.boundingBox()).height)).toBe(900);
});

test('the page list, the Adjust bar and the Cite window are dressed too', async ({ page }) => {
	const viewer = await openViewer(page);
	const list = viewer.locator('[data-pdf-role="sidebar"]');
	const pagesButton = viewer.locator('[data-pdf-control="sidebar"]');

	// The page list beside the pages: tabs, and a small picture of each page.
	if (await list.isHidden()) await pagesButton.click();
	await expect(list).toBeVisible();
	const openTab = list.locator('[data-pdf-tab="thumbs"]');
	await expect(openTab).toHaveAttribute('aria-selected', 'true');
	expect(await style(openTab, 'backgroundColor')).toBe(WHITE);
	expect(await style(list.locator('[data-pdf-tab="info"]'), 'color')).toBe(SITE_GREEN);
	const firstPage = list.locator('[data-pdf-panel="thumbs"] button').first();
	await expect(firstPage).toBeVisible();
	expect(await style(firstPage.locator('span').first(), 'borderTopColor')).toBe(SITE_GREEN);
	expect(await style(firstPage.locator('span').first(), 'borderTopWidth')).toBe('2px');
	expect(await bootstrapNamesIn(list), 'Bootstrap names in the page list').toEqual([]);
	// Every tab and the X are whole, on one line, inside the list (also with a Contents tab).
	const tabs = await list.evaluate((el) => {
		const box = el.getBoundingClientRect();
		const parts = [...el.querySelectorAll('[data-pdf-tab], [data-pdf-control="sidebar-close"]')].filter((part) => !part.hidden);
		return { inside: parts.every((part) => { const r = part.getBoundingClientRect(); return r.left >= box.left - 1 && r.right <= box.left + el.clientWidth + 1; }), sideways: el.scrollWidth - el.clientWidth };
	});
	expect(tabs).toEqual({ inside: true, sideways: 0 });
	// A sheet that is not drawn yet shows a pale grey turning circle in its middle.
	const circle = viewer.locator('[data-pdf-page]:not(:has(canvas)) [data-pdf-role="page-loading"] > div').first();
	if (await circle.count()) {
		expect(await style(circle, 'borderTopColor')).not.toBe(SITE_GREEN);
		expect(await style(circle, 'borderTopWidth')).toBe('4px');
		expect(await style(circle, 'animationName')).not.toBe('none');
	}
	await list.locator('[data-pdf-control="sidebar-close"]').click();
	await expect(list).toBeHidden();

	// The Adjust bar: two sliders, two tick boxes, Reset and an X.
	await viewer.locator('[data-pdf-control="adjust"]').click();
	const adjust = viewer.locator('[data-pdf-role="adjustbar"]');
	await expect(adjust).toBeVisible();
	expect(await style(adjust.locator('> div'), 'display')).toBe('flex');
	expect(Math.round((await adjust.locator('[data-pdf-control="grayscale"]').boundingBox()).width)).toBe(28);
	expect(await style(adjust.locator('[data-pdf-control="adjust-reset"]'), 'borderTopColor')).toBe(GREY);
	await adjust.locator('[data-pdf-control="adjust-close"]').click();
	await expect(adjust).toBeHidden();

	// The Cite window opens over the pages, as a white box with a heading and green buttons.
	await viewer.locator('[data-pdf-control="cite"]').click();
	const dialog = viewer.locator('[data-pdf-role="dialog"]');
	await expect(dialog).toBeVisible();
	const box = dialog.locator('[data-pdf-role="dialog-box"] > div');
	expect(await style(box, 'backgroundColor')).toBe(WHITE);
	expect(await style(box, 'borderTopLeftRadius')).toBe('8px');
	expect(await style(dialog.locator('[data-pdf-role="dialog-title"]'), 'fontFamily')).toContain('Roboto Slab');
	const copy = dialog.getByRole('button', { name: 'Copy citation' });
	expect(await style(copy, 'backgroundColor')).toBe(SITE_GREEN);
	await expect(copy.locator('svg')).toHaveCount(1);
	expect(await bootstrapNamesIn(dialog), 'Bootstrap names in the Cite window').toEqual([]);
	await dialog.locator('[data-pdf-control="dialog-close"]').click();
	await expect(dialog).toBeHidden();
});

test('Read text shows the text under the pages, one page at a time', async ({ page }) => {
	const viewer = await openViewer(page);
	const button = viewer.locator('[data-pdf-control="read-text"]');
	const text = page.locator('[data-pdf-text]').first();

	await expect(button, 'this memory keeps the text of its PDF').toBeVisible();
	await expect(text).toBeHidden();
	await button.click();
	await expect(text).toBeVisible();
	await expect(button).toHaveAttribute('aria-pressed', 'true');
	await expect.poll(() => style(button, 'backgroundColor')).toBe(SITE_GREEN);

	// A card with the site's heading font, and the text of one page.
	await expect(text.getByRole('heading', { name: 'Text of this document' })).toBeVisible();
	expect(await style(text.locator('h2'), 'fontFamily')).toContain('Roboto Slab');
	expect(await style(text.locator('section'), 'borderTopWidth')).toBe('1px');
	const piece = text.locator('[data-pdf-text-page]');
	const first = await piece.getAttribute('data-pdf-text-page');
	expect(await bootstrapNamesIn(text), 'Bootstrap names in the text').toEqual([]);

	// The next page of text is fetched and put in its place, dressed the same way.
	const next = text.getByRole('link', { name: 'Next page' });
	if (await next.count()) {
		expect(await style(next, 'borderTopColor')).toBe(GREY);
		await next.click();
		await expect(piece).not.toHaveAttribute('data-pdf-text-page', first);
		await expect(text.getByRole('link', { name: 'Previous page' })).toBeVisible();
		expect(await bootstrapNamesIn(text), 'Bootstrap names in the next page of text').toEqual([]);
	}

	// Read aloud: a grey button with a speaker picture, like the other buttons under the text.
	const aloud = text.locator('[data-pdf-text-speak]');
	if (await aloud.count() && await aloud.isVisible()) {
		await expect(aloud).toHaveText('Read aloud');
		expect(await style(aloud, 'borderTopColor')).toBe(GREY);
		expect(await style(aloud, 'color')).toBe(GREY);
		await expect(aloud.locator('svg')).toHaveCount(1);
	}

	// The text turns with the page being read in the viewer.
	const shown = await piece.getAttribute('data-pdf-text-page');
	const total = Number(await viewer.locator('[data-pdf-control="total-pages"]').textContent());
	const other = Number(shown) < total ? Number(shown) + 1 : Number(shown) - 1;
	if (other >= 1 && other !== Number(shown)) {
		await viewer.evaluate((el, n) => el.scoutingPdf.goToPage(n), other);
		await expect(piece).not.toHaveAttribute('data-pdf-text-page', shown);
		expect(await bootstrapNamesIn(text), 'Bootstrap names in the text after the page turned').toEqual([]);
	}

	// Pressing the button again puts the text away.
	await button.click();
	await expect(text).toBeHidden();
});

test('on a phone the viewer runs from edge to edge and its bars stack', async ({ page }) => {
	const viewer = await openViewer(page, 390, 800);
	const reading = viewer.locator('[data-pdf-role="viewport"]');
	const bottom = viewer.locator('[data-pdf-role="bottom-toolbar"]');

	const box = await viewer.boundingBox();
	expect(Math.round(box.x)).toBe(0);
	expect(Math.round(box.width)).toBe(await page.evaluate(() => document.documentElement.clientWidth));
	expect(await style(reading, 'paddingTop')).toBe('8px');

	// Page navigation takes a row of its own, above the zoom buttons.
	const [prev, zoomOut] = [await bottom.locator('[data-pdf-control="prev"]').boundingBox(), await bottom.locator('[data-pdf-control="zoom-out"]').boundingBox()];
	expect(prev.y).toBeLessThan(zoomOut.y);
	// Nothing sticks out of the viewer.
	for (const name of ['zoom-out', 'zoom-page', 'prev', 'next']) {
		const b = await bottom.locator(`[data-pdf-control="${name}"]`).boundingBox();
		expect(b.x).toBeGreaterThanOrEqual(0);
		expect(b.x + b.width).toBeLessThanOrEqual(390);
	}
});
