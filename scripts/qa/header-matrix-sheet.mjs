#!/usr/bin/env node
/**
 * Contact sheets of scripts/qa/header-matrix.mjs (one per language: every width and zoom, top and scrolled) and the
 * table width / zoom → the links in the row, "More", the menu button → the logo.
 *   node scripts/qa/header-matrix-sheet.mjs [storage/qa/header]
 */
import { chromium } from '@playwright/test';
import fs from 'node:fs';

const dir = process.argv[2] || 'storage/qa/header';
const res = JSON.parse(fs.readFileSync(`${dir}/results.json`, 'utf8'));
const NAMES = { en: 'English', ar: 'Arabic', ru: 'Russian' };
const label = (r) => (r.size.startsWith('1440-zoom') ? `1440 px screen at ${r.size.slice(9)} % (${r.vw} px)` : `${r.vw} px`);
const what = (r) => (r.links.length === 7 ? 'all 7 links' : r.links.length ? `${r.links.length} links + More` : 'menu button');
const logo = (r) => (r.layout === 'one line' ? 'one line' : 'two lines');

const browser = await chromium.launch({ channel: 'chrome' });
const page = await browser.newPage({ viewport: { width: 1600, height: 900 } });
for (const l of ['en', 'ar', 'ru']) {
    const rows = res.filter((r) => r.lang === l);
    const tiles = [...new Set(rows.map((r) => r.size))].map((s) => {
        const t = rows.find((r) => r.size === s && r.state === 'top');
        const sc = rows.find((r) => r.size === s && r.state === 'scrolled');
        const im = (st) => `<img src="data:image/png;base64,${fs.readFileSync(`${dir}/${l}-${s}-${st}.png`).toString('base64')}">`;
        const ok = !t.fail.length && !sc.fail.length;
        return `<section><h3>${label(t)} · ${what(t)} · logo ${logo(t)}, letters ${t.cap} px · ${ok ? 'pass' : 'FAIL: ' + [...t.fail, ...sc.fail].join('; ')}</h3><div class="pair"><div>${im('top')}<p>top (${t.height} px)</p></div><div>${im('scrolled')}<p>scrolled (${sc.height} px)</p></div></div></section>`;
    });
    await page.setContent(`<body style="margin:16px;background:#e4e4e7;font:13px system-ui"><h1 style="font-size:20px">Header · ${NAMES[l]}</h1>${tiles.join('')}<style>section{background:#fff;padding:8px;margin:0 0 12px;border-radius:6px}h3{margin:0 0 6px;font-size:13px}.pair{display:grid;grid-template-columns:1fr 1fr;gap:8px;align-items:start}img{display:block;max-width:100%;border:1px solid #ccc}p{margin:2px 0 0;color:#666;font-size:11px}</style>`);
    await page.waitForTimeout(500);
    await page.screenshot({ path: `${dir}/contact-sheet-${l}.png`, fullPage: true });
    console.log(`${dir}/contact-sheet-${l}.png`);
}
await browser.close();

const md = ['| Width / zoom | EN | AR | RU |', '|---|---|---|---|'];
for (const s of [...new Set(res.map((r) => r.size))]) {
    const cell = (l) => { const t = res.find((r) => r.lang === l && r.size === s && r.state === 'top'); return t ? `${what(t)} · ${logo(t)}` : '-'; };
    md.push(`| ${label(res.find((r) => r.size === s))} | ${cell('en')} | ${cell('ar')} | ${cell('ru')} |`);
}
const bad = res.filter((r) => r.fail.length).length;
md.push('', `${res.length - bad}/${res.length} cases pass (one row, the one-line logo from 384 px, letters ≥ 12 px (≥ 14 from 768 px), nothing overlapping, no change when the script runs).`);
fs.writeFileSync(`${dir}/table.md`, md.join('\n') + '\n');
console.log(md.join('\n'));
