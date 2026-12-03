#!/usr/bin/env node
/**
 * Web logo v2: the header in EN, AR and RU at every width and browser zoom, at the top of the page and scrolled.
 *   QA_BASE_URL=http://127.0.0.1:8040 node scripts/qa/logo-matrix.mjs [--out=storage/qa/logo] [--langs=en] [--widths=1280]
 * Per case: the layout shown (one line A / two lines B: the file the browser chose), the letters' (cap) height on
 * screen, the clear space to the nearest menu label or button, menu labels on one line, no sideways scroll, a file
 * sharp enough for the screen (its pixels >= CSS px x device pixel ratio). Fails: cap < 12 px, clear space < cap
 * height, overlap, wrapped labels, blur. Writes <out>/results.json and one PNG per case (the header only).
 */
import { chromium } from '@playwright/test';
import fs from 'node:fs';
import path from 'node:path';
const BASE = (process.env.QA_BASE_URL || 'http://127.0.0.1:8040').replace(/\/$/, '');
const arg = (n, d) => process.argv.find((a) => a.startsWith(`--${n}=`))?.split('=')[1] ?? d;
const OUT = path.resolve(arg('out', 'storage/qa/logo'));
const LANGS = arg('langs', 'en,ar,ru').split(',');
const H = { 320: 640, 360: 780, 390: 844, 430: 932, 768: 1024, 1024: 768, 1180: 820, 1280: 800, 1366: 768, 1440: 900, 1536: 864, 1680: 1050, 1920: 1080, 2560: 1440 };
const only = arg('widths', '');
const sizes = Object.entries(H).filter(([w]) => !only || only.split(',').includes(w)).map(([w, h]) => ({ name: w, w: +w, h, dpr: 1 }));
const zooms = only && !process.argv.includes('--zooms') ? [] : [80, 90, 100, 110, 125, 150].map((z) => ({ name: `1440-zoom${z}`, w: Math.round(1440 / (z / 100)), h: Math.round(900 / (z / 100)), dpr: z / 100 }));
const CAP = JSON.parse(fs.readFileSync('public/images/brand/v2/manifest.json', 'utf8')).layouts;
fs.mkdirSync(OUT, { recursive: true });
const browser = await chromium.launch({ channel: 'chrome' });
const results = [];
for (const lang of LANGS) for (const s of [...sizes, ...zooms]) {
    const ctx = await browser.newContext({ viewport: { width: s.w, height: s.h }, deviceScaleFactor: s.dpr, isMobile: s.w < 768, hasTouch: s.w < 768, reducedMotion: 'reduce' });
    await ctx.addCookies([{ name: 'summit_consent', value: 'denied', url: BASE }]);
    const page = await ctx.newPage();
    for (let attempt = 1; ; attempt++) {
        try { const r = await page.goto(`${BASE}/${lang}/`, { waitUntil: 'networkidle', timeout: 90000 }); if (r?.status() === 200) break; } catch (e) { if (attempt >= 3) throw e; }
        await page.waitForTimeout(5000 * attempt);
    }
    await page.evaluate(() => document.fonts.ready);
    for (const state of ['top', 'scrolled']) {
        if (state === 'scrolled') { await page.evaluate(() => window.scrollTo(0, 600)); await page.waitForTimeout(500); }
        const m = await page.evaluate(() => {
            const img = document.querySelector('.d2-header .d2-logo img');
            const r = img.getBoundingClientRect();
            const src = img.currentSrc;
            const layout = /logo-a-/.test(src) ? 'a' : 'b';
            // naturalHeight is divided by the srcset density: the file's own pixels are its name's height × density.
            const fm = /logo-[ab]-(\d+)@(\d)x/.exec(src); const filePx = fm ? +fm[1] * +fm[2] : img.naturalHeight;
            const vis = (el) => { const b = el.getBoundingClientRect(); const st = getComputedStyle(el); return b.width > 0 && b.height > 0 && st.visibility !== 'hidden' && st.display !== 'none' && b.bottom > 0 && b.top < innerHeight; };
            const others = [...document.querySelectorAll('.d2-header .d2-nav__link, .d2-header .langmenu__trigger, .d2-header .d2-header__menu')].filter(vis).map((el) => el.getBoundingClientRect());
            const dist = (a, b) => { const dx = Math.max(0, Math.max(a.left, b.left) - Math.min(a.right, b.right)); const dy = Math.max(0, Math.max(a.top, b.top) - Math.min(a.bottom, b.bottom)); return Math.hypot(dx, dy); };
            const near = others.length ? Math.min(...others.map((o) => dist(r, o))) : null;
            const links = [...document.querySelectorAll('.d2-header .d2-nav__link')].filter(vis);
            const wrapped = links.some((a) => a.getBoundingClientRect().height > 60);
            const rows = new Set(links.map((a) => Math.round(a.getBoundingClientRect().top))).size;
            const bar = document.querySelector('.d2-header__mast').getBoundingClientRect();
            const navMid = links.length && Math.abs((links[0].getBoundingClientRect().top + links[0].getBoundingClientRect().bottom) / 2 - (r.top + r.bottom) / 2);
            return { layout, h: +r.height.toFixed(1), w: +r.width.toFixed(1), filePx, near, wrapped, rows, header: document.querySelector('.d2-header').className, over: document.documentElement.scrollWidth - innerWidth, inBar: r.top >= bar.top - 1 && r.bottom <= bar.bottom + 1, navMid };
        });
        const cap = +(m.h * CAP[m.layout].capRatio).toFixed(1);
        const fail = [];
        if (cap < 12) fail.push(`cap ${cap}px`);
        if (m.near !== null && m.near < cap) fail.push(`clear space ${m.near.toFixed(1)} < ${cap}`);
        if (m.wrapped) fail.push('labels wrap');
        if (m.over > 0) fail.push('sideways scroll');
        if (m.filePx < m.h * s.dpr - 0.5) fail.push(`blur: file ${m.filePx}px for ${(m.h * s.dpr).toFixed(0)} device px`);
        if (!m.inBar) fail.push('logo outside the bar');
        const file = `${lang}-${s.name}-${state}.png`;
        const clipH = Math.min(s.h, 200);
        await page.screenshot({ path: path.join(OUT, file), clip: { x: 0, y: 0, width: s.w, height: clipH } });
        results.push({ lang, size: s.name, vw: s.w, vh: s.h, dpr: s.dpr, state, layout: m.layout === 'a' ? 'one line' : 'two lines', height: m.h, width: m.w, cap, clear: m.near === null ? null : +m.near.toFixed(1), navRows: m.rows, inline: /is-inline/.test(m.header), fail });
        console.log(`${fail.length ? 'FAIL' : 'ok  '} ${lang} ${s.name.padEnd(13)} ${state.padEnd(8)} ${m.layout === 'a' ? 'one line ' : 'two lines'} h ${m.h} cap ${cap} clear ${m.near?.toFixed(0) ?? '-'} rows ${m.rows} ${/is-inline/.test(m.header) ? 'inline' : ''} ${fail.join('; ')}`);
    }
    await ctx.close();
}
await browser.close();
fs.writeFileSync(path.join(OUT, 'results.json'), JSON.stringify(results, null, 1));
const bad = results.filter((r) => r.fail.length);
console.log(`\n${results.length - bad.length}/${results.length} pass`);
process.exit(bad.length ? 1 : 0);
