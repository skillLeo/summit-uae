#!/usr/bin/env node
/**
 * Home hero at every width and browser zoom (client feedback 2026-12-03): screenshots and layout checks.
 *   QA_BASE_URL=http://127.0.0.1:8040 node scripts/qa/hero-matrix.mjs [--out=storage/qa/hero] [--langs=en,ar,ru] [--widths=1180,1280]
 * Pass rule: from 1024 px two columns (the visual beside the text, no empty half); below 1024 px one column with the
 * copy and the visual centred, nothing cut off, no sideways scrolling; the two buttons above the fold from 1024 px.
 * Zoom: a 1440 × 900 screen at 80–150 % is a CSS viewport of 1440/z × 900/z at device scale z.
 */
import { chromium } from '@playwright/test';
import fs from 'node:fs';
import path from 'node:path';

const BASE = (process.env.QA_BASE_URL || 'http://127.0.0.1:8040').replace(/\/$/, '');
const arg = (n, d) => process.argv.find((a) => a.startsWith(`--${n}=`))?.split('=')[1] ?? d;
const OUT = path.resolve(arg('out', 'storage/qa/hero'));
const LANGS = arg('langs', 'en,ar,ru').split(',');
const HEIGHT = { 320: 640, 360: 780, 375: 812, 390: 844, 414: 896, 430: 932, 600: 960, 768: 1024, 820: 1180, 834: 1194, 1024: 768, 1112: 834, 1180: 820, 1280: 800, 1366: 768, 1440: 900, 1536: 864, 1680: 1050, 1920: 1080, 2560: 1440 };
const only = arg('widths', '');
const sizes = Object.entries(HEIGHT).map(([w, h]) => ({ name: `${w}`, w: +w, h, dpr: 1 })).filter((s) => !only || only.split(',').includes(s.name));
const zooms = only ? [] : [80, 90, 100, 110, 125, 150].map((z) => ({ name: `1440-zoom${z}`, w: Math.round(1440 / (z / 100)), h: Math.round(900 / (z / 100)), dpr: z / 100 }));
fs.mkdirSync(OUT, { recursive: true });

const browser = await chromium.launch({ channel: 'chrome' });
const results = [];
for (const lang of LANGS) {
    for (const s of [...sizes, ...zooms]) {
        const ctx = await browser.newContext({ viewport: { width: s.w, height: s.h }, deviceScaleFactor: s.dpr, isMobile: s.w < 768, hasTouch: s.w < 768, reducedMotion: 'reduce' });
        await ctx.addCookies([{ name: 'summit_consent', value: 'denied', url: BASE }]);
        const page = await ctx.newPage();
        const errors = [];
        page.on('pageerror', (e) => errors.push(e.message));
        // A slow line or the host's bot check: wait longer and try again (only our page counts).
        for (let attempt = 1; ; attempt++) {
            try {
                const r = await page.goto(`${BASE}/${lang}/`, { waitUntil: 'networkidle', timeout: 90000 });
                if (r?.status() === 200 && (await page.locator('.hero').count())) break;
            } catch (e) {
                if (attempt >= 4) throw e;
            }
            if (attempt >= 4) throw new Error('not our page after 4 attempts');
            await page.waitForTimeout(8000 * attempt);
        }
        await page.evaluate(() => document.fonts.ready);
        await page.waitForTimeout(400);
        const m = await page.evaluate(() => {
            const r = (sel) => { const el = document.querySelector(sel); if (!el) return null; const b = el.getBoundingClientRect(); return { x: b.left, y: b.top + scrollY, w: b.width, h: b.height, r: b.right, b: b.bottom + scrollY }; };
            const vis = (el) => { const b = el.getBoundingClientRect(); const st = getComputedStyle(el); return b.width > 0 && b.height > 0 && st.visibility !== 'hidden' && st.display !== 'none'; };
            const hero = r('.hero'), copy = r('.hero__copy'), visual = r('.hero__visual'), stage = r('.hero-stage'), grid = r('.hero__grid'), title = r('.hero__title');
            const btns = [...document.querySelectorAll('.hero__cta')].map((b) => b.getBoundingClientRect());
            const labels = [...document.querySelectorAll('.hero-doc.is-active .hero-callout')].filter(vis).map((el) => el.getBoundingClientRect());
            const notes = document.querySelector('.hero-notes'); const legend = !!notes && notes.getBoundingClientRect().height > 20;
            const pagerBtns = [...document.querySelectorAll('.hero-pager button')].filter(vis).map((b) => Math.round(Math.min(b.getBoundingClientRect().width, b.getBoundingClientRect().height)));
            const titleLines = Math.round(document.querySelector('.hero__title').getBoundingClientRect().height / parseFloat(getComputedStyle(document.querySelector('.hero__title')).lineHeight));
            return {
                vw: innerWidth, vh: innerHeight, scrollW: document.documentElement.scrollWidth,
                hero, copy, visual, stage, grid, title, titleLines, legend, pagerMin: Math.min(...pagerBtns),
                h1: parseFloat(getComputedStyle(document.querySelector('.hero__title')).fontSize),
                btns: btns.map((b) => ({ x: b.left, y: b.top, w: b.width, b: b.bottom })),
                labels: labels.map((b) => ({ x: b.left, r: b.right, y: b.top, b: b.bottom })),
                labelsOut: labels.some((b) => b.left < 0 || b.right > innerWidth),
                labelsOverlap: labels.some((a, i) => labels.some((c, j) => j > i && a.left < c.right && c.left < a.right && a.top < c.bottom && c.top < a.bottom)),
            };
        });
        const fail = [];
        const two = m.copy && m.visual && Math.abs(m.copy.y - m.visual.y) < m.visual.h && (m.copy.r <= m.visual.x + 1 || m.visual.r <= m.copy.x + 1);
        if (m.scrollW > m.vw) fail.push(`sideways scroll ${m.scrollW - m.vw}px`);
        if (m.vw >= 1024) {
            if (!two) fail.push('not two columns');
            const used = (m.copy.w + m.visual.w) / m.grid.w;
            if (used < 0.85) fail.push(`empty space: columns use ${Math.round(used * 100)}% of the row`);
            const lastBtn = Math.max(...m.btns.map((b) => b.b));
            if (lastBtn > m.vh) fail.push(`buttons below the fold (${Math.round(lastBtn)} > ${m.vh})`);
            if (m.stage.y + m.stage.h > m.hero.b + 1) fail.push('visual cut');
        } else {
            if (two) fail.push('two columns below 1024');
            const cx = m.vw / 2;
            const centred = (b) => Math.abs((b.x + b.r) / 2 - cx) < 3;
            if (!centred(m.stage)) fail.push(`visual not centred (${Math.round((m.stage.x + m.stage.r) / 2 - cx)}px)`);
            if (m.vw >= 768 && !centred(m.copy)) fail.push('copy not centred');
            if (m.stage.x < 0 || m.stage.r > m.vw) fail.push('visual cut');
            if (m.vw < 768) {
                if (m.btns.some((b) => Math.abs(b.w - m.copy.w) > 1)) fail.push('buttons not full width');
                if (m.btns.length === 2 && Math.round(m.btns[1].y - m.btns[0].b) !== 12) fail.push(`button gap ${Math.round(m.btns[1].y - m.btns[0].b)}`);
            }
            if (m.pagerMin < 44) fail.push(`pager control ${m.pagerMin}px`);
        }
        if (m.labelsOut) fail.push('label off the screen');
        if (m.labelsOverlap) fail.push('labels overlap');
        if (m.labels.some((l) => l.x < m.copy.r && l.r > m.copy.x && l.y < m.copy.b && l.b > m.copy.y)) fail.push('label touches the text');
        if (errors.length) fail.push('js: ' + errors.join(' | '));
        const file = path.join(OUT, `${lang}-${s.name}.png`);
        const hero = page.locator('.hero');
        await page.screenshot({ path: file, clip: { x: 0, y: 0, width: s.w, height: Math.max(s.h, Math.ceil(m.hero.b)) }, fullPage: true });
        results.push({ lang, size: s.name, vw: m.vw, vh: m.vh, h1: m.h1, titleLines: m.titleLines, legend: m.legend, stageW: Math.round(m.stage.w), fail });
        console.log(`${fail.length ? 'FAIL' : 'ok  '} ${lang} ${s.name.padEnd(12)} ${m.vw}x${m.vh} h1 ${m.h1}px/${m.titleLines} lines stage ${Math.round(m.stage.w)} ${m.legend ? 'legend' : 'labels'} ${fail.join('; ')}`);
        await ctx.close();
    }
}
await browser.close();
fs.writeFileSync(path.join(OUT, 'results.json'), JSON.stringify(results, null, 1));
const bad = results.filter((r) => r.fail.length);
console.log(`\n${results.length - bad.length}/${results.length} pass`);
process.exit(bad.length ? 1 : 0);
