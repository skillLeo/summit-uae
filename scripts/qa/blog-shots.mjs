#!/usr/bin/env node
/** Blog screenshots (list, post; EN/AR/RU; 1440 and 390 px) and the header with the Blog link at every width.
 *  QA_BASE_URL=http://127.0.0.1:8040 node scripts/qa/blog-shots.mjs [--out=storage/qa/blog] [--post=slug] [--tag=label] [--header-only] */
import { chromium } from '@playwright/test';
import fs from 'node:fs';
import path from 'node:path';
const BASE = (process.env.QA_BASE_URL || 'http://127.0.0.1:8040').replace(/\/$/, '');
const arg = (n, d) => process.argv.find((a) => a.startsWith(`--${n}=`))?.split('=')[1] ?? d;
const OUT = path.resolve(arg('out', 'storage/qa/blog')); const POST = arg('post', ''); const TAG = arg('tag', '');
fs.mkdirSync(OUT, { recursive: true });
const b = await chromium.launch({ channel: 'chrome' });
const shot = async (url, w, h, file, full = true) => {
  const ctx = await b.newContext({ viewport: { width: w, height: h }, isMobile: w < 768, hasTouch: w < 768, reducedMotion: 'reduce' });
  await ctx.addCookies([{ name: 'summit_consent', value: 'denied', url: BASE }]);
  const p = await ctx.newPage(); const errors = []; p.on('pageerror', (e) => errors.push(e.message));
  const r = await p.goto(BASE + url, { waitUntil: 'networkidle' }); await p.evaluate(() => document.fonts.ready); await p.waitForTimeout(300);
  const m = await p.evaluate(() => ({ over: document.documentElement.scrollWidth - innerWidth, navRows: (() => { const l = [...document.querySelectorAll('.d2-nav__link')].filter((a) => a.getBoundingClientRect().width > 0); return new Set(l.map((a) => Math.round(a.getBoundingClientRect().top))).size; })(), blog: !!document.querySelector('.d2-nav__item[data-nav-key="blog"] a, a.d2-nav__link[href*="/blog/"]'), inline: document.querySelector('.d2-header')?.className || '' }));
  await p.screenshot({ path: path.join(OUT, file), fullPage: full });
  console.log(`${r.status()} ${file} overflow ${m.over} navRows ${m.navRows} blogLink ${m.blog} ${errors.join('|')}`);
  await ctx.close();
};
if (!process.argv.includes('--header-only')) for (const l of ['en', 'ar', 'ru']) {
  for (const [w, h] of [[1440, 900], [390, 844]]) {
    await shot(`/${l}/blog/`, w, h, `list-${l}-${w}.png`);
    if (POST) await shot(`/${l}/blog/${POST}/`, w, h, `post-${l}-${w}.png`);
  }
}
for (const l of ['en', 'ar', 'ru']) for (const w of [1024, 1180, 1280, 1366, 1440, 1920]) await shot(`/${l}/`, w, 200, `header${TAG}-${l}-${w}.png`, false);
await b.close();
