#!/usr/bin/env node
/**
 * The header's "More" (priority+) and its neighbours, by hand: English and Arabic at 1280 px, Russian at 1440 px.
 *   QA_BASE_URL=http://127.0.0.1:8040 node scripts/qa/header-more.mjs [--out=storage/qa/header-more]
 * Keyboard: Tab reaches "More"; Enter opens it on its first link; ArrowDown moves; Esc closes it and returns focus to
 * "More". The list holds exactly the links missing from the row, in their order; it hangs under the header's line,
 * inside the window (RTL: under the toggle's end edge, mirrored). The mega menu still hangs under the header. Phones:
 * the menu sheet holds the language. Screenshots of each state.
 */
import { chromium } from '@playwright/test';
import fs from 'node:fs';
import path from 'node:path';

const BASE = (process.env.QA_BASE_URL || 'http://127.0.0.1:8040').replace(/\/$/, '');
const OUT = path.resolve(process.argv.find((a) => a.startsWith('--out='))?.slice(6) ?? 'storage/qa/header-more');
fs.mkdirSync(OUT, { recursive: true });
const browser = await chromium.launch({ channel: 'chrome' });
const fails = [];
const check = (ok, what) => { console.log(`${ok ? 'ok  ' : 'FAIL'} ${what}`); if (!ok) fails.push(what); };

for (const [lang, width] of [['en', 1280], ['ar', 1280], ['ru', 1440]]) {
    const ctx = await browser.newContext({ viewport: { width, height: 800 }, reducedMotion: 'reduce' });
    await ctx.addCookies([{ name: 'summit_consent', value: 'denied', url: BASE }]);
    const page = await ctx.newPage();
    await page.goto(`${BASE}/${lang}/faq/`, { waitUntil: 'networkidle' });
    await page.evaluate(() => document.fonts.ready);
    await page.waitForTimeout(300);
    const state = await page.evaluate(() => {
        const h = document.querySelector('[data-d2-header]');
        const shown = (el) => el.getClientRects().length > 0;
        return {
            row: [...h.querySelectorAll('.d2-nav__list > li[data-nav-key]')].filter(shown).map((li) => li.dataset.navKey),
            all: [...h.querySelectorAll('.d2-nav__list > li[data-nav-key]')].map((li) => li.dataset.navKey),
            more: shown(h.querySelector('.d2-nav__more')),
        };
    });
    check(state.more, `${lang} ${width}: "More" shows (${state.row.length} links in the row)`);

    // Keyboard: Tab from the logo to "More".
    await page.focus('.d2-brand');
    let reached = false;
    for (let i = 0; i < 12 && !reached; i++) {
        await page.keyboard.press('Tab');
        reached = await page.evaluate(() => document.activeElement?.classList.contains('d2-nav__more-toggle'));
    }
    check(reached, `${lang}: Tab reaches "More"`);
    await page.keyboard.press('Enter');
    await page.waitForTimeout(150);
    const open = await page.evaluate(() => {
        const h = document.querySelector('[data-d2-header]');
        const panel = h.querySelector('.d2-more__panel');
        const toggle = h.querySelector('.d2-nav__more-toggle');
        const items = [...panel.querySelectorAll('.d2-more__item')].filter((li) => li.getClientRects().length).map((li) => li.dataset.moreKey);
        const p = panel.getBoundingClientRect();
        const t = toggle.getBoundingClientRect();
        const line = h.querySelector('.d2-header__mast').getBoundingClientRect().bottom;
        return { hidden: panel.hidden, expanded: toggle.getAttribute('aria-expanded'), items, focus: document.activeElement?.closest('.d2-more__item')?.dataset.moreKey ?? null,
            top: Math.round(p.top - line), inWindow: p.left >= 0 && p.right <= innerWidth, endAligned: document.dir === 'rtl' ? Math.abs(p.left - t.left) < 30 : Math.abs(p.right - t.right) < 30 };
    });
    const missing = state.all.filter((k) => !state.row.includes(k));
    check(!open.hidden && open.expanded === 'true', `${lang}: Enter opens it (aria-expanded true)`);
    check(JSON.stringify(open.items) === JSON.stringify(missing), `${lang}: it lists exactly the links missing from the row, in order (${open.items.join(', ')})`);
    check(open.focus === missing[0], `${lang}: focus on its first link`);
    check(open.top === 8, `${lang}: 8 px under the header's line (${open.top})`);
    check(open.inWindow && open.endAligned, `${lang}: inside the window, under the toggle's end edge`);
    await page.screenshot({ path: path.join(OUT, `${lang}-${width}-more-open.png`), clip: { x: 0, y: 0, width, height: 420 } });
    await page.keyboard.press('ArrowDown');
    const second = await page.evaluate(() => document.activeElement?.closest('.d2-more__item')?.dataset.moreKey ?? null);
    check(second === missing[1] || (missing.length === 1 && second === missing[0]), `${lang}: ArrowDown moves to the next link`);
    await page.keyboard.press('Escape');
    await page.waitForTimeout(100);
    const closed = await page.evaluate(() => ({ hidden: document.querySelector('.d2-more__panel').hidden, focus: document.activeElement?.classList.contains('d2-nav__more-toggle') }));
    check(closed.hidden && closed.focus, `${lang}: Esc closes it and returns focus to "More"`);
    await page.screenshot({ path: path.join(OUT, `${lang}-${width}-more-focus.png`), clip: { x: 0, y: 0, width, height: 120 } });

    // The mega menu still hangs under the header (the bar is its containing block now).
    await page.click('.d2-nav__item--mega > .d2-nav__toggle');
    await page.waitForTimeout(300);
    const mega = await page.evaluate(() => {
        const p = document.querySelector('.megamenu').getBoundingClientRect();
        const line = document.querySelector('.d2-header__mast').getBoundingClientRect().bottom;
        return { top: Math.round(p.top - line), width: Math.round(p.width), left: Math.round(p.left), right: Math.round(innerWidth - p.right) };
    });
    check(mega.top === 8 && mega.width <= 1200 && Math.abs(mega.left - mega.right) <= 1, `${lang}: the mega menu 8 px under the header, at most 1200 px, centred (${JSON.stringify(mega)})`);
    await page.screenshot({ path: path.join(OUT, `${lang}-${width}-mega.png`), clip: { x: 0, y: 0, width, height: 560 } });
    await page.keyboard.press('Escape');

    // Scrolled: the compact bar, "More" again hangs 8 px under it.
    await page.evaluate(() => window.scrollTo(0, 700));
    await page.waitForTimeout(400);
    await page.click('.d2-nav__more-toggle');
    await page.waitForTimeout(150);
    const scrolled = await page.evaluate(() => {
        const p = document.querySelector('.d2-more__panel').getBoundingClientRect();
        return { top: Math.round(p.top), bar: Math.round(document.querySelector('.d2-header__mast').getBoundingClientRect().bottom) };
    });
    check(scrolled.bar === 64 && scrolled.top === 72, `${lang}: scrolled, the 64 px bar, "More" 8 px under it (${JSON.stringify(scrolled)})`);
    await page.screenshot({ path: path.join(OUT, `${lang}-${width}-scrolled-more.png`), clip: { x: 0, y: 0, width, height: 420 } });
    await ctx.close();
}

// Phones: the logo and the menu button; the language is in the menu sheet.
for (const [lang, width] of [['en', 390], ['ar', 390], ['ru', 375]]) {
    const ctx = await browser.newContext({ viewport: { width, height: 844 }, isMobile: true, hasTouch: true, reducedMotion: 'reduce' });
    await ctx.addCookies([{ name: 'summit_consent', value: 'denied', url: BASE }]);
    const page = await ctx.newPage();
    await page.goto(`${BASE}/${lang}/`, { waitUntil: 'networkidle' });
    await page.evaluate(() => document.fonts.ready);
    await page.screenshot({ path: path.join(OUT, `${lang}-${width}-phone.png`), clip: { x: 0, y: 0, width, height: 200 } });
    await page.click('.d2-header__menu');
    await page.waitForTimeout(500);
    const sheet = await page.evaluate(() => {
        const s = document.querySelector('.sheet--menu');
        return { open: !!s && s.getClientRects().length > 0, lang: !!s?.querySelector('.menu-sheet__langrow') && s.querySelector('.menu-sheet__langrow').getClientRects().length > 0 };
    });
    check(sheet.open && sheet.lang, `${lang} ${width}: the menu button opens the menu sheet, with the language in it`);
    await page.screenshot({ path: path.join(OUT, `${lang}-${width}-menu-sheet.png`) });
    await ctx.close();
}
await browser.close();
console.log(`\n${fails.length ? `${fails.length} FAIL` : 'all pass'}`);
process.exit(fails.length ? 1 : 0);
