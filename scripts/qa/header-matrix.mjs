#!/usr/bin/env node
/**
 * The header (one row, the one-line logo, priority+ links; owner, 2026-12-04) in EN, AR and RU at every width and on
 * a 1440 px screen at every browser zoom, at the top of the page and scrolled.
 *   QA_BASE_URL=http://127.0.0.1:8040 node scripts/qa/header-matrix.mjs [--out=storage/qa/header] [--langs=en] [--widths=1280]
 * Per case: the logo shown (one line A / two lines B: the file the browser chose) and its letters' height, the links
 * in the row, "More", the menu button, the header's height. Fails: two lines from 384 px (one line under 384), letters
 * under 12 px (under 14 px from 768 px), more than one row, anything overlapping or outside the bar, a header not
 * 64 / 80 px tall at the top (56 / 64 scrolled), sideways scrolling, a blurred logo, a header that changes once its
 * script runs (the server's state, read with JavaScript off, must be the measured one), fewer than 2 links in the row
 * (then the menu button). Writes <out>/results.json and one PNG per case (the header and the space under it).
 */
import { chromium } from '@playwright/test';
import fs from 'node:fs';
import path from 'node:path';

const BASE = (process.env.QA_BASE_URL || 'http://127.0.0.1:8040').replace(/\/$/, '');
const arg = (n, d) => process.argv.find((a) => a.startsWith(`--${n}=`))?.split('=')[1] ?? d;
const OUT = path.resolve(arg('out', 'storage/qa/header'));
const LANGS = arg('langs', 'en,ar,ru').split(',');
const H = { 320: 640, 360: 780, 375: 812, 390: 844, 414: 896, 430: 932, 768: 1024, 820: 1180, 1024: 768, 1180: 820, 1280: 800, 1366: 768, 1440: 900, 1536: 864, 1680: 1050, 1920: 1080, 2560: 1440 };
const only = arg('widths', '');
const sizes = Object.entries(H).filter(([w]) => !only || only.split(',').includes(w)).map(([w, h]) => ({ name: w, w: +w, h, dpr: 1 }));
const zooms = only && !process.argv.includes('--zooms') ? [] : [80, 90, 100, 110, 125, 150, 175].map((z) => ({ name: `1440-zoom${z}`, w: Math.round(1440 / (z / 100)), h: Math.round(900 / (z / 100)), dpr: z / 100 }));
const CAP = JSON.parse(fs.readFileSync('public/images/brand/v2/manifest.json', 'utf8')).layouts;
fs.mkdirSync(OUT, { recursive: true });

/** The header's state, in the page. */
function read() {
    const header = document.querySelector('[data-d2-header]');
    const shown = (el) => !!el && el.getClientRects().length > 0 && getComputedStyle(el).visibility !== 'hidden';
    const box = (el) => el.getBoundingClientRect();
    const img = header.querySelector('.d2-brand img');
    const src = img.currentSrc;
    const fm = /logo-([ab])-(\d+)@(\d)x/.exec(src);
    const links = [...header.querySelectorAll('.d2-nav__list > li[data-nav-key]')].filter(shown);
    const more = header.querySelector('.d2-nav__more');
    const menu = header.querySelector('.d2-header__menu');
    const lang = header.querySelector('.d2-header__lang');
    const bar = box(header.querySelector('.d2-header__bar'));
    const mast = box(header.querySelector('.d2-header__mast'));
    const parts = [['logo', img], ...links.map((li) => [li.dataset.navKey, li.querySelector('.d2-nav__link')]), ['more', shown(more) && more.querySelector('.d2-nav__link')], ['lang', shown(lang) && lang.querySelector('.langmenu__trigger')], ['menu', shown(menu) && menu]]
        .filter(([, el]) => el).map(([name, el]) => [name, box(el)]);
    const overlaps = [];
    for (let i = 0; i < parts.length; i++) for (let j = i + 1; j < parts.length; j++) {
        const [a, ra] = parts[i]; const [b, rb] = parts[j];
        if (ra.left < rb.right - 0.5 && rb.left < ra.right - 0.5 && ra.top < rb.bottom - 0.5 && rb.top < ra.bottom - 0.5) overlaps.push(`${a}/${b}`);
    }
    const outside = parts.filter(([, r]) => r.left < bar.left - 1 || r.right > bar.right + 1 || r.top < mast.top - 1 || r.bottom > mast.bottom + 1).map(([n]) => n);
    const rows = new Set(parts.map(([, r]) => Math.round((r.top + r.bottom) / 2))).size;
    const logo = box(img);
    // Clear space: from the logo to the nearest control (to the menu button's icon: the button itself has no fill).
    const glyph = shown(menu) ? box(menu.querySelector('svg') || menu) : null;
    const others = parts.filter(([n]) => n !== 'logo' && n !== 'menu').map(([, r]) => r).concat(glyph ? [glyph] : []);
    const clear = others.length ? Math.min(...others.map((r) => Math.max(r.left - logo.right, logo.left - r.right))) : null;
    return {
        layout: fm ? fm[1] : '?', filePx: fm ? +fm[2] * +fm[3] : 0, logoH: +logo.height.toFixed(1), logoW: +logo.width.toFixed(1),
        links: links.map((li) => li.dataset.navKey), more: shown(more), menu: shown(menu), lang: shown(lang),
        inMore: [...header.querySelectorAll('.d2-more__item')].filter((li) => getComputedStyle(li).display !== 'none').map((li) => li.dataset.moreKey),
        overlaps, outside, rows, clear: clear === null ? null : +clear.toFixed(1), height: +mast.height.toFixed(1), visible: +(mast.bottom).toFixed(1),
        sideways: document.documentElement.scrollWidth - innerWidth, classes: header.className,
    };
}

const browser = await chromium.launch({ channel: 'chrome' });
const results = [];
for (const lang of LANGS) for (const s of [...sizes, ...zooms]) {
    const opts = { viewport: { width: s.w, height: s.h }, deviceScaleFactor: s.dpr, isMobile: s.w < 768, hasTouch: s.w < 768, reducedMotion: 'reduce' };
    // The server's state: what shows before any script runs.
    const raw = await browser.newContext({ ...opts, javaScriptEnabled: false });
    await raw.addCookies([{ name: 'summit_consent', value: 'denied', url: BASE }]);
    const rawPage = await raw.newPage();
    await rawPage.goto(`${BASE}/${lang}/`, { waitUntil: 'networkidle', timeout: 90000 });
    await rawPage.evaluate(() => document.fonts.ready);
    const before = await rawPage.evaluate(read);
    await raw.close();

    const ctx = await browser.newContext(opts);
    await ctx.addCookies([{ name: 'summit_consent', value: 'denied', url: BASE }]);
    const page = await ctx.newPage();
    await page.goto(`${BASE}/${lang}/`, { waitUntil: 'networkidle', timeout: 90000 });
    await page.evaluate(() => document.fonts.ready);
    await page.waitForTimeout(300);
    for (const state of ['top', 'scrolled']) {
        if (state === 'scrolled') { await page.evaluate(() => window.scrollTo(0, 600)); await page.waitForTimeout(500); }
        const m = await page.evaluate(read);
        const cap = +(m.logoH * (CAP[m.layout]?.capRatio ?? 0)).toFixed(1);
        const phone = s.w < 768;
        const fail = [];
        if (s.w >= 384 && m.layout !== 'a') fail.push('two-line logo');
        if (s.w < 384 && m.layout !== 'b') fail.push('one-line logo under 384 px');
        if (cap < 12) fail.push(`letters ${cap} px`);
        if (!phone && cap < 14) fail.push(`letters ${cap} px (< 14)`);
        if (m.rows > 1) fail.push(`${m.rows} rows`);
        if (m.overlaps.length) fail.push(`overlap ${m.overlaps.join(', ')}`);
        if (m.outside.length) fail.push(`outside the bar: ${m.outside.join(', ')}`);
        if (m.sideways > 0) fail.push('sideways scroll');
        if (m.filePx < m.logoH * s.dpr - 0.5) fail.push('blurred logo');
        if (m.clear !== null && m.clear < cap - 0.5) fail.push(`clear space ${m.clear} < ${cap}`);
        if (m.links.length === 1) fail.push('one link alone');
        if (!m.links.length && !m.menu) fail.push('no links and no menu button');
        if (m.links.length && m.links.length < 7 && !m.more) fail.push('links missing without "More"');
        if (m.more && m.inMore.length + m.links.length < 7) fail.push('a link in neither the row nor "More"');
        const expectH = state === 'top' ? (phone ? 64 : 80) : (phone ? 56 : 64);
        if (state === 'top' && Math.abs(m.height - expectH) > 0.5) fail.push(`height ${m.height} (not ${expectH})`);
        if (state === 'scrolled' && Math.abs(m.visible - expectH) > 0.5) fail.push(`visible height ${m.visible} (not ${expectH})`);
        if (state === 'top' && (before.links.join() !== m.links.join() || before.more !== m.more || before.menu !== m.menu || before.layout !== m.layout))
            fail.push(`changes when its script runs: ${before.links.length}${before.more ? '+More' : ''}${before.menu ? '+menu' : ''} → ${m.links.length}${m.more ? '+More' : ''}${m.menu ? '+menu' : ''}`);
        const file = `${lang}-${s.name}-${state}.png`;
        await page.screenshot({ path: path.join(OUT, file), clip: { x: 0, y: 0, width: s.w, height: Math.min(s.h, 160) } });
        results.push({ lang, size: s.name, vw: s.w, dpr: s.dpr, state, layout: m.layout === 'a' ? 'one line' : 'two lines', cap, links: m.links, more: m.more, inMore: m.inMore, menu: m.menu, lang_button: m.lang, height: state === 'top' ? m.height : m.visible, clear: m.clear, fail });
        const what = m.links.length ? `${m.links.length} links${m.more ? ' + More' : ''}` : 'menu button';
        console.log(`${fail.length ? 'FAIL' : 'ok  '} ${lang} ${s.name.padEnd(13)} ${state.padEnd(8)} ${m.layout === 'a' ? 'A' : 'B'} cap ${cap} · ${what}${m.menu && m.links.length ? ' + menu' : ''} · h ${state === 'top' ? m.height : m.visible} ${fail.join('; ')}`);
    }
    await ctx.close();
}
await browser.close();
fs.writeFileSync(path.join(OUT, 'results.json'), JSON.stringify(results, null, 1));
const bad = results.filter((r) => r.fail.length);
console.log(`\n${results.length - bad.length}/${results.length} pass`);
process.exit(bad.length ? 1 : 0);
