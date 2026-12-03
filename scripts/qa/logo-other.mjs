#!/usr/bin/env node
/** Web logo v2 outside the header: footer, menu sheet, admin sign-in, an error page (EN/AR at 1440 and 390 px). */
import { chromium } from '@playwright/test';
import path from 'node:path';
const BASE = (process.env.QA_BASE_URL || 'http://127.0.0.1:8040').replace(/\/$/, '');
const OUT = path.resolve(process.argv.find((a) => a.startsWith('--out='))?.slice(6) || 'storage/qa/logo-other');
const b = await chromium.launch({ channel: 'chrome' });
const ctxFor = async (w, h) => { const c = await b.newContext({ viewport: { width: w, height: h }, isMobile: w < 768, hasTouch: w < 768, reducedMotion: 'reduce' }); await c.addCookies([{ name: 'summit_consent', value: 'denied', url: BASE }]); return c; };
for (const [l, w, h] of [['en', 1440, 900], ['ar', 1440, 900], ['en', 390, 844], ['ru', 320, 640]]) {
  const c = await ctxFor(w, h); const p = await c.newPage(); await p.goto(`${BASE}/${l}/about/`, { waitUntil: 'networkidle' }); await p.evaluate(() => document.fonts.ready);
  await p.evaluate(() => document.querySelectorAll('.d2-header, .tabbar').forEach((el) => { el.style.visibility = 'hidden'; }));
  const f = p.locator('.d2-footer'); await f.scrollIntoViewIfNeeded(); await p.waitForTimeout(300);
  await f.screenshot({ path: `${OUT}/footer-${l}-${w}.png` });
  await p.evaluate(() => document.querySelectorAll('.d2-header, .tabbar').forEach((el) => { el.style.visibility = ''; }));
  const logo = await p.evaluate(() => { const i = document.querySelector('.d2-footer .d2-logo img'); const r = i.getBoundingClientRect(); return `${i.currentSrc.split('/').pop()} ${Math.round(r.width)}x${Math.round(r.height)}`; });
  console.log('footer', l, w, logo);
  if (w < 768) { await p.evaluate(() => window.scrollTo(0, 0)); await p.locator('.d2-header__menu').first().click(); await p.waitForTimeout(700); await p.screenshot({ path: `${OUT}/menu-sheet-${l}-${w}.png` }); console.log('sheet', l, w, await p.evaluate(() => { const i = document.querySelector('.sheet--menu .d2-logo img'); return i ? `${i.currentSrc.split('/').pop()} ${Math.round(i.getBoundingClientRect().height)}` : 'none'; })); }
  await c.close();
}
for (const [w, h] of [[1440, 900], [390, 844]]) { const c = await ctxFor(w, h); const p = await c.newPage(); await p.goto(`${BASE}/admin/login`, { waitUntil: 'networkidle' }); await p.waitForTimeout(400); await p.screenshot({ path: `${OUT}/admin-login-${w}.png` }); await c.close(); }
{ const c = await ctxFor(1440, 900); const p = await c.newPage(); await p.goto(`${BASE}/ar/no-such-page/`, { waitUntil: 'networkidle' }); await p.screenshot({ path: `${OUT}/error-ar-1440.png`, clip: { x: 0, y: 0, width: 1440, height: 400 } }); await c.close(); }
await b.close();
