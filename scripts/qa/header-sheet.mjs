#!/usr/bin/env node
/** Contact sheet of the header screenshots of scripts/qa/blog-shots.mjs: both Blog placements, EN/AR/RU, 1024–1920 px. */
import { chromium } from '@playwright/test';
import fs from 'node:fs';
const dir = process.argv[2] || 'storage/qa/blog';
const tiles = [];
for (const tag of ['after-resources', 'last']) for (const l of ['en', 'ar', 'ru']) for (const w of [1024, 1180, 1280, 1366, 1440, 1920]) {
  const f = `${dir}/header-${tag}-${l}-${w}.png`; if (fs.existsSync(f)) tiles.push(`<figure><figcaption>${tag === 'last' ? 'Option B: Blog last' : 'Option A: Blog after Legal Resources'} · ${l.toUpperCase()} · ${w} px</figcaption><img src="data:image/png;base64,${fs.readFileSync(f).toString('base64')}"></figure>`);
}
const b = await chromium.launch({ channel: 'chrome' }); const p = await b.newPage({ viewport: { width: 1920, height: 900 } });
await p.setContent(`<body style="margin:16px;background:#ddd;font:13px system-ui">${tiles.join('')}<style>figure{margin:0 0 12px}img{display:block;max-width:100%;border:1px solid #999}figcaption{margin:4px 0}</style>`);
await p.waitForTimeout(500); await p.screenshot({ path: `${dir}/header-options.png`, fullPage: true }); await b.close(); console.log(`${dir}/header-options.png`);
