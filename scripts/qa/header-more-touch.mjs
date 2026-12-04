/**
 * "More" on touch screens and in Arabic (the owner, 2026-12-04): a tap opens it, a tap outside (on plain text) closes
 * it, scrolling closes it, and in Arabic it opens under its trigger towards the page's centre (the mirror of English),
 * inside the window. A tablet in landscape (1180 px, touch) and a 1280 px desktop.
 *
 *   QA_BASE_URL=http://127.0.0.1:8040 node scripts/qa/header-more-touch.mjs [out-dir]
 */
import fs from 'node:fs';
import path from 'node:path';
import { chromium } from 'playwright';

const base = process.env.QA_BASE_URL || 'http://127.0.0.1:8040';
const out = process.argv[2] || 'storage/qa/header-more-touch';
fs.mkdirSync(out, { recursive: true });
const browser = await chromium.launch();
const rows = [];
let failures = 0;
const check = (ok, label) => {
    rows.push(`${ok ? 'ok  ' : 'FAIL'} ${label}`);
    if (!ok) failures++;
};

for (const locale of ['en', 'ar', 'ru']) {
    for (const [device, opts] of [
        ['tablet-touch', { viewport: { width: 1180, height: 820 }, hasTouch: true, isMobile: false }],
        ['desktop', { viewport: { width: 1280, height: 800 } }],
    ]) {
        const ctx = await browser.newContext({ ...opts, deviceScaleFactor: 1 });
        const page = await ctx.newPage();
        await page.goto(`${base}/${locale}/faq/`, { waitUntil: 'networkidle' });
        const more = page.locator('.d2-nav__more');
        const toggle = more.locator('[aria-expanded]').first();
        if (!(await toggle.isVisible())) {
            rows.push(`--   ${locale} ${device}: no "More" at this width`);
            await ctx.close();
            continue;
        }
        const isOpen = async () => (await toggle.getAttribute('aria-expanded')) === 'true';
        const tap = (loc) => (opts.hasTouch ? loc.tap() : loc.click());

        await tap(toggle);
        await page.waitForTimeout(250);
        check(await isOpen(), `${locale} ${device}: a ${opts.hasTouch ? 'tap' : 'click'} opens More`);
        const panel = more.locator('.d2-more__panel');
        const [t, p] = [await toggle.boundingBox(), await panel.boundingBox()];
        const vw = opts.viewport.width;
        check(p && p.x >= 0 && p.x + p.width <= vw, `${locale} ${device}: the panel is inside the window`);
        // English: the panel ends at the trigger's right edge and opens to the left; Arabic: the mirror.
        const side = locale === 'ar' ? Math.abs(p.x - t.x) <= 16 : Math.abs(p.x + p.width - (t.x + t.width)) <= 16;
        check(side, `${locale} ${device}: opens under its trigger towards the centre (panel ${Math.round(p.x)}–${Math.round(p.x + p.width)}, trigger ${Math.round(t.x)}–${Math.round(t.x + t.width)})`);
        await page.screenshot({ path: path.join(out, `${locale}-${device}-open.png`), clip: { x: 0, y: 0, width: vw, height: 360 } });

        // a tap on plain text outside
        const text = page.locator('main h1').first();
        await tap(text);
        await page.waitForTimeout(250);
        check(!(await isOpen()), `${locale} ${device}: a ${opts.hasTouch ? 'tap' : 'click'} on text outside closes it`);

        // scrolling closes it
        await tap(toggle);
        await page.waitForTimeout(250);
        await page.mouse.wheel(0, 300);
        await page.waitForTimeout(400);
        check(!(await isOpen()), `${locale} ${device}: scrolling closes it`);
        await ctx.close();
    }
}
await browser.close();
fs.writeFileSync(path.join(out, 'report.txt'), rows.join('\n') + '\n');
console.log(rows.join('\n'));
console.log(failures ? `${failures} failure(s)` : 'all pass');
process.exit(failures ? 1 : 0);
