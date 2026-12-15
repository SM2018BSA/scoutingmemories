/**
 * Watches the "Suggested subjects" box work in a real (headless) browser, on the test site.
 *
 * It opens the test page made by tests/forms/box-page.php (the "Add a Post" form as Scouting
 * Forms draws it, with the theme's stylesheet, Scouting Forms' script and this plugin's
 * script), types into it the way a person does, and checks what the box does. It sends no
 * form and saves nothing. It needs two approved subjects with validated rules, which
 * tests/integration/forms.php start sets up.
 *
 * It borrows Playwright from the guides folder, where it is already installed, and drives
 * the Edge (or Chrome) this PC already has.
 *
 * Run, from E:\WEB\worktrees\sm-forms (the first argument is where to save a picture of the box):
 *   node wp-content/plugins/scouting-memories-taxonomy/tests/forms/box-browser.mjs box.png
 */
import { createRequire } from 'node:module';

const guides = process.env.SMT_PLAYWRIGHT_FROM || 'E:/WEB/guides/package.json';
const { chromium } = createRequire(guides)('playwright');

const PAGE = 'https://sm-forms.ddev.site/wp-content/plugins/scouting-memories-taxonomy/tests/forms/box-page.html';
const ROUTE = '**/wp-json/sm-taxonomy/v1/form-suggestions';
const picture = process.argv[2] || '';

let failed = 0;
const check = (what, ok, shown) => {
    console.log((ok ? 'PASS  ' : 'FAIL  ') + what + (ok || shown === undefined ? '' : '  => ' + JSON.stringify(shown)));
    failed += ok ? 0 : 1;
};

// The browser is one this PC already has (Edge, or Chrome): nothing is downloaded.
let browser = null;
for (const channel of ['msedge', 'chrome']) {
    browser = await chromium.launch({ channel }).catch(() => null);
    if (browser) {
        break;
    }
}
if (!browser) {
    console.log('NOT RUN: this PC has neither Edge nor Chrome for Playwright to drive.');
    process.exit(2);
}
const context = await browser.newContext({ ignoreHTTPSErrors: true, viewport: { width: 1100, height: 900 } });

async function open(prepare) {
    const page = await context.newPage();
    const errors = [];
    const asked = [];
    page.on('pageerror', (e) => errors.push(String(e)));
    page.on('request', (r) => {
        if (r.url().includes('/wp-json/') && r.url().includes('/form-suggestions')) {
            asked.push(JSON.parse(r.postData() || '{}'));
        }
    });
    if (prepare) {
        await prepare(page);
    }
    await page.goto(PAGE, { waitUntil: 'load' });
    return { page, errors, asked };
}
const rows = (page) => page.$$eval('[data-smt-suggestions] label', (labels) => labels.map((l) => ({
    text: l.textContent.trim(),
    ticked: l.querySelector('input').checked,
    name: l.querySelector('input').name,
    value: l.querySelector('input').value,
})));
const boxHidden = (page) => page.$eval('[data-smt-suggestions]', (b) => b.hidden);
const title = '[data-sm-field="67"] input';
const subject = '[data-sm-field="234"] input';
// The Subject field sits in a part of the form that is folded shut until a person opens it,
// so it is filled in here the way the browser does it when a person types: value, then "input".
const type = (page, selector, value) => page.$eval(selector, (el, v) => { el.value = v; el.dispatchEvent(new Event('input', { bubbles: true })); }, value);

// ---- 1. The ordinary way.
{
    const { page, errors, asked } = await open();
    check('the page has the form and the box, and the box is hidden while nothing is typed', (await page.$('form[data-sm-form="6"]')) !== null && (await boxHidden(page)) === true && (await rows(page)).length === 0);
    const sheet = await page.evaluate(() => getComputedStyle(document.querySelector('[data-sm-field="67"] input')).borderTopLeftRadius);
    check('the theme\'s stylesheet is in use on the page', sheet !== '0px', sheet);

    await page.waitForTimeout(1500);
    check('before anything is typed, the site is not asked', asked.length === 0, asked.length);

    await page.click(title);
    await page.keyboard.type('Our troop at the 1937 National Jamboree', { delay: 15 });
    await page.waitForFunction(() => !document.querySelector('[data-smt-suggestions]').hidden, null, { timeout: 8000 }).catch(() => {});
    let list = await rows(page);
    const first = list.find((r) => r.value === 'national-jamboree-1937');
    check('after a title is typed, the box appears with the 1937 jamboree, ticked', (await boxHidden(page)) === false && !!first && first.ticked === true && first.name === 'smt_form_subjects[]', list);
    check('the row says the subject\'s name and what was found where', !!first && first.text.startsWith('1937 National Jamboree') && first.text.includes('in the title'), first);
    check('the site was asked once for the whole title, not once per letter', asked.length === 1 && asked[0].title === 'Our troop at the 1937 National Jamboree', asked.map((a) => a.title));
    check('what was asked holds the years shown in the form and the box\'s code', !!asked[0] && asked[0].year_start === '1900' && asked[0].year_end.length === 4 && typeof asked[0].code === 'string' && asked[0].code.length > 5, asked[0]);

    const look = await page.$eval('[data-smt-suggestions]', (b) => {
        const s = (el) => getComputedStyle(el);
        const h = b.querySelector('h3');
        const c = b.querySelector('input[type=checkbox]');
        return { title: h.textContent, titleFont: s(h).fontSize, titleBorder: s(h).borderBottomWidth, check: s(c).width, help: s(b.querySelector('p')).fontSize, above: b.compareDocumentPosition(b.closest('form').querySelector('[type=submit]')) & Node.DOCUMENT_POSITION_FOLLOWING };
    });
    check('the box looks like a section of the form: title with a line under it, small help text, a 16-pixel tick box, above the button', look.title === 'Suggested subjects' && look.titleBorder === '1px' && parseFloat(look.titleFont) >= 18 && look.check === '16px' && parseFloat(look.help) < 16 && look.above > 0, look);
    if (picture) {
        await page.locator('[data-smt-suggestions]').screenshot({ path: picture });
    }

    // What the person decides is kept, whatever the site says next.
    await page.uncheck('[data-smt-suggestions] input[value="national-jamboree-1937"]');
    await type(page, subject, 'National Jamboree');
    await page.waitForTimeout(2500);
    list = await rows(page);
    check('a tick the person took off stays off when the suggestions come again', asked.length === 2 && list.find((r) => r.value === 'national-jamboree-1937')?.ticked === false, list);
    check('the Subject field was read too', asked[1]?.subject === 'National Jamboree', asked[1]);

    await page.check('[data-smt-suggestions] input[value="national-jamboree-1937"]');
    await page.fill(title, 'A weekend at camp');
    await type(page, subject, '');
    await page.waitForTimeout(2500);
    list = await rows(page);
    check('a subject the person ticked stays in the list, ticked, when the text no longer brings it up', asked.length === 3 && list.length === 1 && list[0].value === 'national-jamboree-1937' && list[0].ticked === true, list);

    // The text box of the editor and a picked place are read as well.
    await page.$eval('[data-sm-field="79"] textarea', (t) => { t.value = '<p>We camped at the 1937 National Jamboree.</p>'; t.dispatchEvent(new Event('input', { bubbles: true })); });
    await page.$eval('[data-sm-field="288"] select', (s) => { s.options[1].selected = true; s.dispatchEvent(new Event('change', { bubbles: true })); });
    const state = await page.$eval('[data-sm-field="288"] select', (s) => s.options[1].value);
    await page.waitForTimeout(2500);
    const last = asked[asked.length - 1];
    check('the text of the memory and the picked state are read', last?.content.includes('1937 National Jamboree') && JSON.stringify(last?.places?.state) === JSON.stringify([state]), last);

    const sent = await page.$eval('form[data-sm-form="6"]', (f) => new FormData(f).getAll('smt_form_subjects[]'));
    const code = await page.$eval('form[data-sm-form="6"]', (f) => new FormData(f).get('smt_form_token'));
    check('the ticked subject and the box\'s code would be sent with the form', JSON.stringify(sent) === '["national-jamboree-1937"]' && typeof code === 'string' && code.length > 5, sent);
    check('no script error on the page', errors.length === 0, errors);
    await page.close();
}

// ---- 2. The site does not answer, answers with an error, or answers late: no box, and the form is untouched.
for (const [what, prepare] of [
    ['the request fails', (page) => page.route(ROUTE, (route) => route.abort())],
    ['the site answers with an error', (page) => page.route(ROUTE, (route) => route.fulfill({ status: 500, body: 'Internal Server Error' }))],
    ['the site answers with something that is not an answer', (page) => page.route(ROUTE, (route) => route.fulfill({ status: 200, contentType: 'text/html', body: '<html>Maintenance</html>' }))],
    ['the code is refused', (page) => page.route(ROUTE, (route) => route.fulfill({ status: 403, contentType: 'application/json', body: '{"code":"rest_forbidden"}' }))],
    ['the answer comes after 8 seconds', (page) => page.route(ROUTE, async (route) => { await new Promise((r) => setTimeout(r, 8000)); await route.continue().catch(() => {}); })],
]) {
    const { page, errors, asked } = await open(prepare);
    await page.click(title);
    await page.keyboard.type('Our troop at the 1937 National Jamboree', { delay: 5 });
    await page.waitForTimeout(what.includes('8 seconds') ? 9500 : 2500);
    const typedStill = await page.inputValue(title);
    const button = await page.$eval('form[data-sm-form="6"] [type=submit]', (b) => !b.disabled);
    check(`when ${what}: the box stays hidden, the form keeps what was typed, its button works, no script error`, asked.length === 1 && (await boxHidden(page)) === true && typedStill === 'Our troop at the 1937 National Jamboree' && button && errors.length === 0, { asked: asked.length, errors });
    await page.close();
}

await browser.close();
console.log(failed ? `\n${failed} CHECKS FAILED` : '\nALL CHECKS PASSED');
process.exit(failed ? 1 : 0);
