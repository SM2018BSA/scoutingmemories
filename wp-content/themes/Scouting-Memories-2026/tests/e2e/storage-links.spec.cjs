// The site's stored files (pictures, PDFs, spreadsheets) are asked for over https, like the
// pages themselves, and a picture inside a memory really shows. Read-only.
//
// Memories were saved with http:// addresses of the storage; the core plugin (Content\StorageLinks)
// sends them out as https and leaves out a picture's "other sizes" when they point somewhere the
// picture is not.
const { test, expect } = require('@playwright/test');
const { BasePage } = require('./pages/BasePage.cjs');

const PAGES = [
	{ name: 'a memory that is a picture', path: '/brooklyn-scout-camps-5/', picture: true },
	{ name: 'a memory with a link to a stored file', path: '/2019-nentico-lodge-year-end-membership-report/', link: true },
	{ name: 'a memory with a PDF', path: '/the-trail-1914-1917/' },
	{ name: 'search results', path: '/?s=brooklyn' },
	{ name: 'a category page', path: '/photographs/' },
];

for (const target of PAGES) {
	test(`${target.name}: nothing on the page is asked for over http`, async ({ page }) => {
		const insecure = [];
		page.on('request', (request) => {
			if (request.url().startsWith('http://')) insecure.push(request.url().slice(0, 120));
		});
		const mixed = [];
		page.on('console', (message) => {
			if (/mixed content/i.test(message.text())) mixed.push(message.text().slice(0, 160));
		});

		await new BasePage(page).open(target.path);

		// No address of the storage is written with http:// anywhere in the page.
		const written = await page.evaluate(() =>
			[...document.querySelectorAll('[src], [href], [srcset], [poster]')]
				.flatMap((el) => ['src', 'href', 'srcset', 'poster'].map((name) => el.getAttribute(name) || ''))
				.filter((value) => /http:\/\/storage\.scoutingmemories\.org/i.test(value))
				.map((value) => value.slice(0, 120))
		);
		expect(written, 'storage addresses written with http://').toEqual([]);
		expect(insecure, 'requests made over http').toEqual([]);
		expect(mixed, 'mixed content warnings').toEqual([]);

		if (target.picture) {
			const picture = page.locator('main img[src*="storage.scoutingmemories.org"]').first();
			await expect(picture).toHaveAttribute('src', /^https:\/\//);
			// It really shows: the browser got the file.
			await expect.poll(() => picture.evaluate((img) => img.complete && img.naturalWidth > 0), { timeout: 30000 }).toBe(true);
			expect(await picture.evaluate((img) => img.currentSrc)).toMatch(/^https:\/\/storage\.scoutingmemories\.org\//);
		}
		if (target.link) {
			await expect(page.locator('main a[href*="storage.scoutingmemories.org"]').first()).toHaveAttribute('href', /^https:\/\//);
		}
	});
}
