/**
 * The About page's team portraits in EN, AR and RU on desktop (1440), tablet (820) and mobile (390): one sheet per locale and width
 * with the three profile cards side by side (the same frame, crop and eye line), the pending member's card in its
 * page, and the measured frames (size, panel colour, the icon's name).
 * The sticky header, tab bar and sticky contact button are taken out of the shots so they never cover a card.
 *
 *   QA_BASE_URL=http://127.0.0.1:8040 node scripts/qa/team-portraits.mjs [out-dir]
 */
import fs from 'node:fs';
import path from 'node:path';
import { chromium } from 'playwright';

const base = process.env.QA_BASE_URL || 'http://127.0.0.1:8040';
const out = process.argv[2] || 'storage/qa/team-portraits';
fs.mkdirSync(out, { recursive: true });

const viewports = { desktop: { width: 1440, height: 900 }, tablet: { width: 820, height: 1180 }, mobile: { width: 390, height: 844 } };
const browser = await chromium.launch();
const report = [];
let failures = 0;

for (const locale of ['en', 'ar', 'ru']) {
    for (const [device, viewport] of Object.entries(viewports)) {
        // bypassCSP: the shots' own style tag (hides the sticky bars) is not one of the page's nonce'd styles
        const page = await browser.newPage({ viewport, deviceScaleFactor: 2, bypassCSP: true });
        await page.goto(`${base}/${locale}/about/`, { waitUntil: 'networkidle' });
        await page.addStyleTag({ content: '[data-d2-header],.d2-header,.tabbar,.sticky-cta,[class*="sticky-cta"]{position:static!important;visibility:hidden!important}' });
        await page.evaluate(() => document.fonts.ready);

        const frames = await page.evaluate(() =>
            [...document.querySelectorAll('#team .portrait')].map((el) => {
                const box = el.getBoundingClientRect();
                const panel = el.querySelector('.portrait__panel');
                const icon = el.querySelector('svg.portrait__avatar');
                return {
                    member: el.dataset.member,
                    radius: getComputedStyle(el.closest('.card__media') ?? el).borderStartStartRadius,
                    width: Math.round(box.width),
                    height: Math.round(box.height),
                    kind: icon ? 'icon' : el.querySelector('img') ? 'photo' : 'other',
                    name: icon?.getAttribute('aria-label') ?? el.querySelector('img')?.alt ?? null,
                    panel: panel ? getComputedStyle(panel).backgroundColor : null,
                    stroke: icon ? getComputedStyle(icon).color : null,
                };
            }),
        );
        const sizes = new Set(frames.map((f) => `${f.width}x${f.height}`));
        if (frames.length !== 3 || sizes.size !== 1) failures++;
        report.push({ locale, device, frames });

        const shots = [];
        for (const [i, card] of (await page.locator('#team article .profile').all()).entries()) {
            await card.scrollIntoViewIfNeeded();
            await page.waitForTimeout(250);
            const file = path.join(out, `${locale}-${device}-card-${i + 1}.png`);
            await card.screenshot({ path: file });
            shots.push(file);
        }
        const sarah = page.locator('#team article:has([data-photo-pending])').first();
        if (await sarah.count()) {
            await sarah.scrollIntoViewIfNeeded();
            await sarah.screenshot({ path: path.join(out, `${locale}-${device}-pending-in-page.png`) });
        }
        await page.close();

        // the three cards side by side, in the page's reading order
        const sheet = await browser.newPage({ viewport: { width: 1200, height: 400 }, deviceScaleFactor: 1 });
        const images = shots.map((f) => `<img src="data:image/png;base64,${fs.readFileSync(f).toString('base64')}">`).join('');
        await sheet.setContent(`<body style="margin:0;padding:24px;background:#fff;font:14px system-ui"><p>${locale.toUpperCase()} · ${device} ${viewport.width}px · About, team</p><div dir="${locale === 'ar' ? 'rtl' : 'ltr'}" style="display:flex;gap:24px;align-items:flex-start">${images}</div><style>img{width:${device === 'mobile' ? 300 : 360}px;height:auto;border:1px solid #ddd}</style></body>`);
        await sheet.screenshot({ path: path.join(out, `sheet-${locale}-${device}.png`), fullPage: true });
        await sheet.close();
        shots.forEach((f) => fs.rmSync(f));
    }
}
await browser.close();

fs.writeFileSync(path.join(out, 'report.json'), JSON.stringify(report, null, 1));
for (const r of report) console.log(r.locale, r.device, r.frames.map((f) => `${f.member}:${f.kind} ${f.width}x${f.height} r${f.radius} ${f.name ?? ''}${f.panel && f.kind === 'icon' ? ` panel ${f.panel} line ${f.stroke}` : ''}`).join(' | '));
console.log(failures ? `${failures} failure(s)` : 'all frames the same size');
process.exit(failures ? 1 : 0);
