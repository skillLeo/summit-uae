#!/usr/bin/env node
/** Contact sheets of scripts/qa/hero-matrix.mjs: one PNG per language (and a PDF of all three). node scripts/qa/hero-sheet.mjs [--dir=storage/qa/hero] */
import { chromium } from '@playwright/test';
import fs from 'node:fs';
import path from 'node:path';

const dir = path.resolve(process.argv.find((a) => a.startsWith('--dir='))?.slice(6) || 'storage/qa/hero');
const results = JSON.parse(fs.readFileSync(path.join(dir, 'results.json'), 'utf8'));
const names = { en: 'English', ar: 'Arabic', ru: 'Russian' };
const browser = await chromium.launch({ channel: 'chrome' });
const page = await browser.newPage({ viewport: { width: 1800, height: 1000 } });
for (const lang of Object.keys(names)) {
    const rows = results.filter((r) => r.lang === lang);
    if (!rows.length) continue;
    const tiles = rows.map((r) => {
        const img = 'data:image/png;base64,' + fs.readFileSync(path.join(dir, `${lang}-${r.size}.png`)).toString('base64');
        const label = r.size.startsWith('1440-zoom') ? `1440 px screen at ${r.size.slice(9)} % zoom (${r.vw} × ${r.vh})` : `${r.vw} × ${r.vh}`;
        const span = r.vw >= 1024 ? 'wide' : r.vw >= 768 ? 'mid' : 'narrow';
        return `<figure class="${span}"><img src="${img}"><figcaption><b>${label}</b> · ${r.vw >= 1024 ? 'two columns' : 'one column'} · ${r.legend ? 'legend' : 'labels'} · ${r.fail.length ? 'FAIL: ' + r.fail.join('; ') : 'pass'}</figcaption></figure>`;
    }).join('');
    await page.setContent(`<!doctype html><meta charset="utf-8"><style>body{margin:24px;font:14px system-ui;background:#eee}h1{font-size:22px;margin:0 0 4px}p{margin:0 0 16px;color:#555}main{display:grid;grid-template-columns:repeat(6,1fr);gap:16px;align-items:start}figure{margin:0;background:#fff;padding:8px;border-radius:8px;box-shadow:0 1px 2px #0002}figure.wide{grid-column:span 3}figure.mid{grid-column:span 2}img{width:100%;display:block;border:1px solid #ddd}figcaption{margin-top:6px;font-size:12px;color:#333}</style><h1>Home hero, ${names[lang]}</h1><p>Each tile is the first screen and the whole hero at that size (white below the fold line is the rest of the hero). Generated ${new Date().toISOString().slice(0, 10)}.</p><main>${tiles}</main>`);
    await page.waitForTimeout(500);
    await page.screenshot({ path: path.join(dir, `contact-sheet-${lang}.png`), fullPage: true });
    console.log(path.join(dir, `contact-sheet-${lang}.png`));
}
await browser.close();
