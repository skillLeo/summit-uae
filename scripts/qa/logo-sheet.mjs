#!/usr/bin/env node
/** Contact sheets of scripts/qa/logo-matrix.mjs (one per language: every width and zoom, top and scrolled) and a table. */
import { chromium } from '@playwright/test';
import fs from 'node:fs';
const dir = process.argv[2] || 'storage/qa/logo';
const res = JSON.parse(fs.readFileSync(`${dir}/results.json`, 'utf8'));
const b = await chromium.launch({ channel: 'chrome' }); const p = await b.newPage({ viewport: { width: 1600, height: 900 } });
for (const l of ['en', 'ar', 'ru']) {
  const rows = res.filter((r) => r.lang === l);
  const sizes = [...new Set(rows.map((r) => r.size))];
  const tiles = sizes.map((s) => { const t = rows.find((r) => r.size === s && r.state === 'top'), sc = rows.find((r) => r.size === s && r.state === 'scrolled');
    const im = (st) => `<img src="data:image/png;base64,${fs.readFileSync(`${dir}/${l}-${s}-${st}.png`).toString('base64')}">`;
    const label = s.startsWith('1440-zoom') ? `1440 px screen at ${s.slice(9)} % (${t.vw} px)` : `${t.vw} px`;
    return `<section><h3>${label} · ${t.layout} · letters ${t.cap} px top / ${sc.cap} px scrolled · ${t.fail.length || sc.fail.length ? 'FAIL' : 'pass'}</h3><div class="pair"><div>${im('top')}<p>top</p></div><div>${im('scrolled')}<p>scrolled</p></div></div></section>`; });
  await p.setContent(`<body style="margin:16px;background:#e4e4e7;font:13px system-ui"><h1 style="font-size:20px">Header logo · ${({ en: 'English', ar: 'Arabic', ru: 'Russian' })[l]}</h1>${tiles.join('')}<style>section{background:#fff;padding:8px;margin:0 0 12px;border-radius:6px}h3{margin:0 0 6px;font-size:13px}.pair{display:grid;grid-template-columns:1fr 1fr;gap:8px}img{display:block;max-width:100%;border:1px solid #ccc}p{margin:2px 0 0;color:#666;font-size:11px}</style>`);
  await p.waitForTimeout(500); await p.screenshot({ path: `${dir}/contact-sheet-${l}.png`, fullPage: true }); console.log(`${dir}/contact-sheet-${l}.png`);
}
await b.close();
const md = ['| Width / zoom | EN | AR | RU |', '|---|---|---|---|'];
for (const s of [...new Set(res.map((r) => r.size))]) {
  const cell = (l) => { const t = res.find((r) => r.lang === l && r.size === s && r.state === 'top'), sc = res.find((r) => r.lang === l && r.size === s && r.state === 'scrolled'); return `${t.layout === 'one line' ? 'one line' : 'two lines'} · ${t.cap} / ${sc.cap} px`; };
  const v = res.find((r) => r.size === s);
  md.push(`| ${s.startsWith('1440-zoom') ? `1440 at ${s.slice(9)} % (${v.vw} px)` : `${v.vw} px`} | ${cell('en')} | ${cell('ar')} | ${cell('ru')} |`);
}
fs.writeFileSync(`${dir}/table.md`, md.join('\n') + '\n'); console.log(md.join('\n'));
