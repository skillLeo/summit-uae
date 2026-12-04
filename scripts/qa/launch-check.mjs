/**
 * Launch check: the technical points of the go-live, on every page of the sitemap in every language, by script.
 *
 *   QA_BASE_URL=https://www.summitlegaluae.com node scripts/qa/launch-check.mjs --mode=production --out=storage/app/launch/live
 *   QA_BASE_URL=https://moccasin-turtle-185698.hostingersite.com node scripts/qa/launch-check.mjs --mode=staging --out=…
 *
 *   --mode=production|staging   what robots.txt, noindex and Google Analytics must look like (default production)
 *   --host=<origin>             the canonical origin (default https://www.summitlegaluae.com)
 *   --out=<prefix>              writes <prefix>.json and <prefix>.md
 *   --ga=off                    Analytics is off (launch day): no Google tag and no consent bar anywhere (default on)
 *   --no-mobile                 skip the browser part (overflow, targets, text size, console, interactions)
 *
 * Checks (seo.mjs covers titles, descriptions, canonical, hreflang, Open Graph and JSON-LD validity; this adds):
 *   meta        title and description lengths over 60 / 160 (a list, never a failure: approved copy is not shortened);
 *               no contact-form or Legal Translation wording in them
 *   canonical   one, absolute, on --host, self (the page's own path), no query, a folder URL; never a test domain
 *   hreflang    en, ar, ru, x-default (= the English page); every target answers 200 without a redirect;
 *               <html lang> and dir (rtl for Arabic)
 *   schema      Organization (name, logo, url, telephone +971524666191, WhatsApp contact point), WebSite, a WebPage-type
 *               node for the page, BreadcrumbList on every page but the home pages, FAQPage on the FAQ pages; no
 *               LocalBusiness type, address, rating or review
 *   og          og:url = canonical, og:site_name, og:locale (+ alternates), twitter:card summary_large_image; the
 *               og:image is 1200 × 630 (read from the file) and answers 200
 *   images      every <img> has an alt attribute (alt="" counts as decorative and is listed)
 *   statuses    every sitemap page 200 with no redirect; "/" one 301 to /en/; a missing page 404 (noindex); a page
 *               without its trailing slash one 301; …/index.html one 301; the Legal Translation addresses one 302;
 *               every redirect target 200 (no chains, no loops)
 *   icons       the head's icons, the touch icon and the manifest answer 200 with the right type
 *   sitemap     production host only, every page once with <lastmod> and its alternates, no Legal Translation or
 *               Powers of Attorney address
 *   robots      production: exactly the client's text; staging: no Sitemap line and every page sends noindex
 *   analytics   production: one loader of gtm.js?id=G-YDERNR1R8D per page (it runs only after Accept), no Google
 *               element in the HTML, no gtag('config'); staging or --ga=off: nothing of Google at all
 *   mobile      360, 375, 390, 414, 430 px: no sideways scrolling; tap targets >= 44 px (inline text links and the
 *               sample documents excepted); text >= 13 px; no console error; the menu, the language menu, the
 *               consent bar and the WhatsApp buttons work (EN, AR, RU)
 *
 * Exit 0: no failure. 1: a failure. 2: the site cannot be read.
 */
import { writeFileSync, mkdirSync } from 'node:fs';
import { dirname } from 'node:path';

const args = Object.fromEntries(process.argv.slice(2).map((a) => { const [k, v] = a.replace(/^--/, '').split('='); return [k, v ?? true]; }));
const BASE = (process.env.QA_BASE_URL || 'http://127.0.0.1:8040').replace(/\/$/, '');
const MODE = args.mode || 'production';
const HOST = (args.host || 'https://www.summitlegaluae.com').replace(/\/$/, '');
const OUT = args.out || null;
const GA = 'G-YDERNR1R8D';
const WIDTHS = [360, 375, 390, 414, 430];

const failures = [];
const notes = { longTitles: [], longDescriptions: [], decorativeImages: 0, images: 0, redirects: [], icons: [], sitemap: {}, robots: '', analytics: {}, mobile: {} };
const fail = (area, where, what) => failures.push({ area, where, what });
const local = (url) => url.replace(HOST, BASE);
const counts = {};
const tick = (area) => { counts[area] = (counts[area] || 0) + 1; };

async function get(url, opts = {}) {
    const r = await fetch(url, { redirect: 'manual', headers: { 'user-agent': 'Mozilla/5.0 (launch-check)', ...(opts.headers || {}) } });
    return r;
}
const attr = (tag, name) => (tag.match(new RegExp(`\\s${name}="([^"]*)"`, 'i')) || [])[1];
const metas = (html, key, val) => [...html.matchAll(/<meta\b[^>]*>/gi)].map((m) => m[0]).filter((t) => attr(t, key) === val).map((t) => attr(t, 'content'));
const links = (html, rel) => [...html.matchAll(/<link\b[^>]*>/gi)].map((m) => m[0]).filter((t) => (attr(t, 'rel') || '').split(/\s+/).includes(rel));
const decode = (s) => (s || '').replace(/&amp;/g, '&').replace(/&quot;/g, '"').replace(/&#0?39;/g, "'").replace(/&lt;/g, '<').replace(/&gt;/g, '>');

function imageSize(buf) {
    const b = Buffer.from(buf);
    if (b[0] === 0x89 && b[1] === 0x50) return { w: b.readUInt32BE(16), h: b.readUInt32BE(20), type: 'png' };
    if (b[0] === 0xff && b[1] === 0xd8) {
        let i = 2;
        while (i < b.length) {
            if (b[i] !== 0xff) { i++; continue; }
            const m = b[i + 1];
            if (m >= 0xc0 && m <= 0xc3) return { w: b.readUInt16BE(i + 7), h: b.readUInt16BE(i + 5), type: 'jpeg' };
            i += 2 + b.readUInt16BE(i + 2);
        }
    }
    if (b.toString('ascii', 0, 4) === 'RIFF' && b.toString('ascii', 8, 12) === 'WEBP') {
        const chunk = b.toString('ascii', 12, 16);
        if (chunk === 'VP8X') return { w: 1 + b.readUIntLE(24, 3), h: 1 + b.readUIntLE(27, 3), type: 'webp' };
        if (chunk === 'VP8 ') return { w: b.readUInt16LE(26) & 0x3fff, h: b.readUInt16LE(28) & 0x3fff, type: 'webp' };
    }
    return null;
}

// ------------------------------------------------------------------ sitemap and robots
const smRes = await get(`${BASE}/sitemap.xml`).catch(() => null);
if (!smRes || smRes.status !== 200) { console.error(`${BASE}/sitemap.xml cannot be read`); process.exit(2); }
const sitemap = await smRes.text();
const blocks = [...sitemap.matchAll(/<url>([\s\S]*?)<\/url>/g)].map((m) => m[1]);
const locs = blocks.map((b) => (b.match(/<loc>([^<]+)<\/loc>/) || [])[1]);
notes.sitemap = { urls: locs.length, withLastmod: blocks.filter((b) => /<lastmod>\d{4}-\d{2}-\d{2}<\/lastmod>/.test(b)).length, withAlternates: blocks.filter((b) => (b.match(/xhtml:link/g) || []).length >= 4).length };
tick('sitemap');
if (new Set(locs).size !== locs.length) fail('sitemap', 'sitemap.xml', 'a URL is listed twice');
for (const [i, loc] of locs.entries()) {
    if (!loc.startsWith(HOST + '/')) fail('sitemap', loc, `not on ${HOST}`);
    if (/hostingersite|127\.0\.0\.1|localhost/.test(loc)) fail('sitemap', loc, 'a test address');
    if (/legal-translation|powers-of-attorney/.test(loc)) fail('sitemap', loc, 'a removed or draft page');
    if (!/<lastmod>\d{4}-\d{2}-\d{2}<\/lastmod>/.test(blocks[i])) fail('sitemap', loc, 'no <lastmod>');
    if ((blocks[i].match(/xhtml:link/g) || []).length < 4) fail('sitemap', loc, 'missing hreflang alternates');
}
const robotsRes = await get(`${BASE}/robots.txt`);
const robots = await robotsRes.text();
notes.robots = robots;
tick('robots');
const PROD_ROBOTS = `User-agent: *\nAllow: /\n\nSitemap: ${HOST}/sitemap.xml\n`;
if (MODE === 'production') {
    if (robots !== PROD_ROBOTS) fail('robots', '/robots.txt', `not exactly the client's text: ${JSON.stringify(robots)}`);
} else {
    if (/Sitemap:/i.test(robots)) fail('robots', '/robots.txt', 'the test site names a sitemap');
    if (/Disallow:\s*\/(en|ar|ru)\b/i.test(robots) && MODE === 'production') fail('robots', '/robots.txt', 'a language is disallowed');
}

// ------------------------------------------------------------------ every page
const paths = locs.map((l) => new URL(l).pathname);
const pageData = {};
const seenTitles = new Map();
for (const path of paths) {
    const res = await get(BASE + path);
    tick('pages');
    if (res.status !== 200) { fail('status', path, `answers ${res.status}${res.headers.get('location') ? ' → ' + res.headers.get('location') : ''}`); continue; }
    const html = await res.text();
    const loc = path.split('/')[1];
    const xrobots = res.headers.get('x-robots-tag') || '';
    const metaRobots = metas(html, 'name', 'robots').join(' ');
    if (MODE === 'production' && /noindex/i.test(xrobots + ' ' + metaRobots)) fail('robots', path, 'sends noindex on production');
    if (MODE === 'staging' && !/noindex/i.test(xrobots)) fail('robots', path, 'the test site page has no X-Robots-Tag noindex');

    // meta
    const title = decode((html.match(/<title>([^<]*)<\/title>/) || [])[1] || '').trim();
    const desc = decode(metas(html, 'name', 'description')[0] || '').trim();
    if ([...title].length > 60) notes.longTitles.push({ path, length: [...title].length, title });
    if ([...desc].length > 160) notes.longDescriptions.push({ path, length: [...desc].length });
    if (/consultation form|contact form|the form|legal translation|نموذج|ترجمة قانونية|(?<![а-яё])форм[аеуыо]й?(?![а-яё])|юридическ\S* перевод/iu.test(title + ' ' + desc)) fail('meta', path, 'form or Legal Translation wording in the title or description');
    tick('meta');

    // canonical
    const canon = links(html, 'canonical').map((t) => attr(t, 'href'));
    if (canon.length !== 1) fail('canonical', path, `${canon.length} canonical tags`);
    const c = canon[0] || '';
    if (c !== HOST + path) fail('canonical', path, `canonical ${c} is not ${HOST + path}`);
    if (/[?#]/.test(c) || !c.endsWith('/')) fail('canonical', path, 'query, fragment or no trailing slash');
    // A test domain never appears; a local address only matters when the site under test is not itself local.
    const testAddress = /^https?:\/\/(127\.0\.0\.1|localhost)/.test(BASE) ? /hostingersite/ : /hostingersite|127\.0\.0\.1|localhost/;
    // The test site shares its own addresses (og:url, og:image, assets: by design); there only the canonical, the
    // alternates and the structured data must name production.
    const mustBeProduction = MODE === 'production' ? html : [c, ...links(html, 'alternate').map((t) => attr(t, 'href') || ''), ...[...html.matchAll(/<script type="application\/ld\+json"[^>]*>([\s\S]*?)<\/script>/g)].map((m) => m[1])].join(' ');
    if (testAddress.test(mustBeProduction)) fail('canonical', path, 'a test address appears where production must be named');
    tick('canonical');

    // hreflang and language
    const alts = Object.fromEntries(links(html, 'alternate').filter((t) => attr(t, 'hreflang')).map((t) => [attr(t, 'hreflang'), attr(t, 'href')]));
    for (const h of ['en', 'ar', 'ru', 'x-default']) if (!alts[h]) fail('hreflang', path, `no hreflang ${h}`);
    if (alts['x-default'] && alts['x-default'] !== alts.en) fail('hreflang', path, 'x-default is not the English page');
    if (alts[loc] !== c) fail('hreflang', path, 'its own hreflang is not its canonical');
    const htmlTag = (html.match(/<html\b[^>]*>/) || [''])[0];
    if (attr(htmlTag, 'lang') !== loc) fail('hreflang', path, `<html lang="${attr(htmlTag, 'lang')}">`);
    if ((attr(htmlTag, 'dir') || 'ltr') !== (loc === 'ar' ? 'rtl' : 'ltr')) fail('hreflang', path, `<html dir="${attr(htmlTag, 'dir')}">`);
    pageData[path] = { alts, canonical: c };
    tick('hreflang');

    // schema
    const ld = [...html.matchAll(/<script type="application\/ld\+json"[^>]*>([\s\S]*?)<\/script>/g)];
    let graph = [];
    for (const m of ld) { try { const d = JSON.parse(m[1]); graph = graph.concat(d['@graph'] || [d]); } catch (e) { fail('schema', path, 'invalid JSON-LD: ' + e.message); } }
    const types = graph.flatMap((n) => [].concat(n['@type'] || []));
    const org = graph.find((n) => [].concat(n['@type']).includes('Organization'));
    if (!org) fail('schema', path, 'no Organization');
    else {
        if (org.name !== 'Summit Legal Consultancy') fail('schema', path, 'Organization name');
        if (org.telephone !== '+971524666191') fail('schema', path, 'Organization telephone');
        if (!org.logo?.url?.startsWith(HOST)) fail('schema', path, 'Organization logo');
        if (!String(org.url || '').startsWith(HOST)) fail('schema', path, 'Organization url');
        if (!(org.contactPoint || []).some((p) => /^https:\/\/wa\.me\/971524666191$/.test(p.url || ''))) fail('schema', path, 'no WhatsApp contact point');
        if (org.sameAs) fail('schema', path, 'sameAs without confirmed profiles');
    }
    if (!types.includes('WebSite')) fail('schema', path, 'no WebSite');
    const page = graph.find((n) => n['@id'] === c + '#webpage');
    if (!page) fail('schema', path, 'no WebPage node for the page');
    const isHome = /^\/(en|ar|ru)\/$/.test(path);
    if (!isHome && !types.includes('BreadcrumbList')) fail('schema', path, 'no BreadcrumbList');
    if (/\/faq\/$/.test(path) && !types.includes('FAQPage')) fail('schema', path, 'no FAQPage on the FAQ page');
    const json = ld.map((m) => m[1]).join(' ');
    for (const bad of ['LocalBusiness', 'LegalService', '"address"', 'PostalAddress', 'aggregateRating', '"review', 'ratingValue']) if (json.includes(bad)) fail('schema', path, `contains ${bad}`);
    pageData[path].types = [...new Set(types)];
    tick('schema');

    // Open Graph and Twitter
    const og = (p) => metas(html, 'property', p);
    if (og('og:url')[0] !== c && !(MODE === 'staging' && og('og:url')[0] === BASE + path)) fail('og', path, 'og:url is not the canonical');
    for (const p of ['og:title', 'og:description', 'og:type', 'og:site_name', 'og:locale', 'og:image']) if (!og(p)[0]) fail('og', path, `no ${p}`);
    if (og('og:locale:alternate').length !== 2) fail('og', path, `${og('og:locale:alternate').length} og:locale:alternate`);
    if (metas(html, 'name', 'twitter:card')[0] !== 'summary_large_image') fail('og', path, 'twitter:card is not summary_large_image');
    const img = og('og:image')[0] || '';
    if (!/^https:\/\//.test(img)) fail('og', path, 'og:image is not an absolute https URL');
    pageData[path].ogImage = img;
    tick('og');

    // images
    for (const m of html.matchAll(/<img\b[^>]*>/gi)) {
        notes.images++;
        const alt = attr(m[0], 'alt');
        if (alt === undefined) fail('images', path, `<img> without alt: ${attr(m[0], 'src')}`);
        else if (alt === '') notes.decorativeImages++;
    }

    // analytics
    // The tag loads only after Accept: the page holds one loader with the ID and no Google element at all.
    const loaders = html.split(`})('${GA}');`).length - 1;
    if (MODE === 'production' && args.ga !== 'off') {
        if (loaders !== 1) fail('analytics', path, `${loaders} Google tag loaders (expected exactly 1)`);
        if (/<(script|link|img|iframe)\b[^>]*(google|gtm\.js)/i.test(html)) fail('analytics', path, 'a Google element in the page (the tag must wait for Accept)');
        const consent = html.indexOf("'consent', 'default'");
        if (consent < 0 || consent > html.indexOf('googletagmanager.com/gtm.js')) fail('analytics', path, 'the consent default is not before the loader');
        if (/gtag\(\s*['"]config['"]/.test(html)) fail('analytics', path, "gtag('config') present (Google's snippet has none)");
    } else if (loaders || /googletagmanager/.test(html)) fail('analytics', path, 'a Google tag where there must be none');
    tick('analytics');
}
// hreflang reciprocity and targets
const answered = new Map();
for (const [path, d] of Object.entries(pageData)) {
    for (const [h, url] of Object.entries(d.alts || {})) {
        const p = new URL(url).pathname;
        if (!answered.has(p)) { const r = await get(BASE + p); answered.set(p, r.status); }
        if (answered.get(p) !== 200) fail('hreflang', path, `hreflang ${h} → ${p} answers ${answered.get(p)}`);
        const back = pageData[p];
        if (h !== 'x-default' && back && !Object.values(back.alts || {}).includes(d.canonical)) fail('hreflang', path, `${p} does not link back`);
    }
}
// og:image files
const images = [...new Set(Object.values(pageData).map((d) => d.ogImage).filter(Boolean))];
notes.ogImages = [];
for (const url of images) {
    const r = await get(local(url));
    const buf = r.status === 200 ? await r.arrayBuffer() : null;
    const size = buf ? imageSize(buf) : null;
    notes.ogImages.push({ url, status: r.status, ...(size || {}) });
    if (r.status !== 200) fail('og', url, `og:image answers ${r.status}`);
    else if (!size || size.w !== 1200 || size.h !== 630) fail('og', url, `og:image is ${size ? size.w + '×' + size.h : 'unreadable'}, not 1200×630`);
}

// ------------------------------------------------------------------ statuses and redirects
async function chain(path, max = 5) {
    const hops = []; let url = BASE + path;
    for (let i = 0; i < max; i++) {
        const r = await get(url);
        hops.push({ url: url.replace(BASE, ''), status: r.status });
        const loc = r.headers.get('location');
        if (r.status >= 300 && r.status < 400 && loc) { url = new URL(loc, url).href.replace(HOST, BASE); continue; }
        return hops;
    }
    return hops;
}
const expectRedirect = async (path, status, to) => {
    const hops = await chain(path);
    notes.redirects.push({ path, hops });
    if (hops[0].status !== status) fail('status', path, `answers ${hops[0].status}, expected ${status}`);
    if (hops.length !== 2) fail('status', path, `${hops.length - 1} hops (expected exactly 1)`);
    if (to && hops[1] && hops[1].url !== to) fail('status', path, `goes to ${hops[1].url}, expected ${to}`);
    if (hops.at(-1).status !== 200) fail('status', path, `ends with ${hops.at(-1).status}`);
};
await expectRedirect('/', 301, '/en/');
await expectRedirect('/index.html', 301, '/en/');
for (const l of ['en', 'ar', 'ru']) {
    await expectRedirect(`/${l}/practice-areas/legal-translation/`, 302, `/${l}/practice-areas/`);
    await expectRedirect(`/${l}/about`, 301, `/${l}/about/`);
    await expectRedirect(`/${l}/legal-disclaimer/index.html`, 301, `/${l}/legal-disclaimer/`);
}
for (const l of ['en', 'ar', 'ru']) {
    const r = await get(`${BASE}/${l}/no-such-page-launch-check/`);
    const body = await r.text();
    if (r.status !== 404) fail('status', `/${l}/no-such-page-launch-check/`, `answers ${r.status}, expected 404`);
    if (!/noindex/i.test((r.headers.get('x-robots-tag') || '') + metas(body, 'name', 'robots').join(' '))) fail('status', `/${l}/no-such-page-launch-check/`, 'the 404 page is not noindex');
}
tick('status');

// ------------------------------------------------------------------ icons
const home = await (await get(`${BASE}/en/`)).text();
const iconLinks = [...links(home, 'icon'), ...links(home, 'apple-touch-icon'), ...links(home, 'manifest')].map((t) => attr(t, 'href'));
for (const href of [...new Set([...iconLinks, '/favicon.ico', '/apple-touch-icon.png'])]) {
    const url = href.startsWith('http') ? local(href) : BASE + (href.startsWith('/') ? '' : '/') + href;
    const r = await get(url);
    const type = r.headers.get('content-type') || '';
    notes.icons.push({ href, status: r.status, type });
    if (r.status !== 200) fail('icons', href, `answers ${r.status}`);
    else if (!/image|icon|manifest|json/.test(type)) fail('icons', href, `type ${type}`);
}
tick('icons');

// ------------------------------------------------------------------ mobile (browser)
if (!args['no-mobile']) {
    const { chromium } = await import('../../node_modules/playwright/index.mjs');
    const browser = await chromium.launch({ channel: 'chrome' });
    const mobile = { pagesTimesWidths: 0, overflow: [], smallTargets: [], smallText: [], console: [], interactions: [], blocked: [] };
    const measure = () => {
        const W = window.innerWidth;
        const overflow = Math.max(document.documentElement.scrollWidth, document.body.scrollWidth) - W;
        const exempt = (el) => el.closest('.doc, [data-doc], .hero__visual, .sr-only, [aria-hidden="true"], [hidden], .visually-hidden, template');
        const visible = (el) => { const r = el.getBoundingClientRect(); const s = getComputedStyle(el); return r.width > 0 && r.height > 0 && s.visibility !== 'hidden' && s.display !== 'none' && r.right > 0 && r.left < W; };
        const inline = (el) => { if (el.tagName !== 'A') return false; const p = el.parentElement; if (!p) return false; const own = (el.textContent || '').trim().length; const all = (p.textContent || '').trim().length; return getComputedStyle(el).display === 'inline' && all > own + 2 && !el.closest('nav, header, footer .d2-footer__nav, .btn'); };
        const covers = (el, r) => { const cx = r.left + r.width / 2, cy = r.top + r.height / 2; const pts = [[cx - 21, cy], [cx + 21, cy], [cx, cy - 21], [cx, cy + 21]]; return pts.every(([x, y]) => { if (x < 0 || y < 0 || x > W || y > innerHeight) return true; const hit = document.elementFromPoint(x, y); return hit && (hit === el || el.contains(hit)); }); };
        const small = [];
        for (const el of document.querySelectorAll('a[href], button, input:not([type=hidden]), select, textarea, summary, [role=button], [role=tab]')) {
            if (exempt(el) || !visible(el) || inline(el)) continue;
            const r = el.getBoundingClientRect();
            if (r.width >= 44 && r.height >= 44) continue;
            if (r.top >= 0 && r.bottom <= innerHeight && covers(el, r)) continue; // a larger invisible hit area (::after)
            if (r.top < 0 || r.bottom > innerHeight) { // off screen: judge by size plus the button's hit-area rule
                const after = getComputedStyle(el, '::after'); if (after.content !== 'none' && el.matches('.btn, .icon-btn, .chip, [class*="__link"]')) continue;
            }
            small.push(`${el.tagName.toLowerCase()}${el.id ? '#' + el.id : ''}.${[...el.classList].slice(0, 2).join('.')} ${Math.round(r.width)}×${Math.round(r.height)} "${(el.textContent || el.getAttribute('aria-label') || '').trim().slice(0, 30)}"`);
        }
        const tiny = new Set();
        const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
        for (let n = walker.nextNode(); n; n = walker.nextNode()) {
            if (!n.textContent.trim()) continue;
            const el = n.parentElement; if (!el || exempt(el) || !visible(el)) continue;
            const fs = parseFloat(getComputedStyle(el).fontSize);
            if (fs < 13) tiny.add(`${el.tagName.toLowerCase()}.${[...el.classList].slice(0, 2).join('.')} ${fs}px "${n.textContent.trim().slice(0, 30)}"`);
        }
        return { overflow, small, tiny: [...tiny] };
    };
    // A host may answer fast visits with its own protection page: only a page with our main landmark counts as checked.
    const pause = Number(args.delay || 0);
    const open = async (page, p, errors) => {
        for (let attempt = 1; attempt <= 4; attempt++) {
            if (pause) await page.waitForTimeout(pause);
            let status = 0;
            await page.goto(BASE + p, { waitUntil: 'networkidle' }).then((r) => { status = r?.status() || 0; }).catch((e) => errors.push('goto: ' + e.message.slice(0, 120)));
            if (status === 200 && await page.locator('#main-content').count()) { if (attempt > 1) errors.length = 0; return; }
            mobile.blocked.push({ p, attempt, status, title: await page.title().catch(() => '') });
            if (attempt < 4) { await page.waitForTimeout(8000 * attempt); errors.length = 0; }
        }
        fail('mobile', p, 'not our page after 4 attempts (nothing was measured)');
    };
    const jobs = [];
    for (const w of WIDTHS) for (const p of paths) jobs.push([w, p]);
    let next = 0;
    async function worker() {
        const ctx = await browser.newContext({ viewport: { width: 390, height: 844 }, hasTouch: true, isMobile: true, deviceScaleFactor: 1 });
        await ctx.addCookies([{ name: 'summit_consent', value: 'denied', url: BASE }]);
        const page = await ctx.newPage();
        await page.route(/google-analytics\.com|googletagmanager\.com|analytics\.google\.com/, (r) => r.abort());
        const errors = [];
        page.on('console', (m) => { if (m.type() === 'error' && !/google|gtm|net::ERR_FAILED/i.test(m.text())) errors.push(m.text().slice(0, 200)); });
        page.on('pageerror', (e) => errors.push('pageerror: ' + e.message.slice(0, 200)));
        while (next < jobs.length) {
            const [w, p] = jobs[next++];
            await page.setViewportSize({ width: w, height: 844 });
            errors.length = 0;
            await open(page, p, errors);
            const m = await page.evaluate(measure);
            mobile.pagesTimesWidths++;
            if (m.overflow > 0) { mobile.overflow.push({ p, w, px: m.overflow }); fail('mobile', `${p} @${w}`, `${m.overflow}px sideways scrolling`); }
            for (const s of m.small) mobile.smallTargets.push({ p, w, el: s });
            for (const t of m.tiny) mobile.smallText.push({ p, w, el: t });
            for (const e of errors) mobile.console.push({ p, w, error: e });
        }
        await ctx.close();
    }
    await Promise.all(Array.from({ length: Number(args.workers || 4) }, worker));
    const uniq = (list, key) => [...new Map(list.map((x) => [key(x), x])).values()];
    mobile.smallTargets = uniq(mobile.smallTargets, (x) => x.p + x.el.replace(/\d+×\d+/, ''));
    mobile.smallText = uniq(mobile.smallText, (x) => x.p + x.el);
    for (const s of mobile.smallTargets) fail('mobile', `${s.p} @${s.w}`, `tap target under 44px: ${s.el}`);
    for (const s of mobile.smallText) fail('mobile', `${s.p} @${s.w}`, `text under 13px: ${s.el}`);
    for (const e of uniq(mobile.console, (x) => x.p + x.error)) fail('console', `${e.p} @${e.w}`, e.error);

    // interactions at 390 px
    for (const l of ['en', 'ar', 'ru']) {
        const ctx = await browser.newContext({ viewport: { width: 390, height: 844 }, hasTouch: true, isMobile: true });
        const page = await ctx.newPage();
        await page.route(/google-analytics\.com|googletagmanager\.com|analytics\.google\.com/, (r) => r.abort());
        await open(page, `/${l}/`, []);
        const result = { l };
        const bar = page.locator('[data-consent-banner], .consent').first();
        result.consentShown = await bar.isVisible().catch(() => false);
        const accept = page.locator('[data-consent-accept], [data-consent="accept"], .consent button').first();
        if (result.consentShown && await accept.count()) { await accept.click(); await page.waitForTimeout(300); result.consentClosed = !(await bar.isVisible().catch(() => false)); result.cookie = (await ctx.cookies()).find((c) => c.name === 'summit_consent')?.value || null; }
        const menuBtn = page.locator('[data-menu-toggle], [aria-controls*="sheet"], .d2-header__menu-btn, button[aria-label*="enu"], button[aria-haspopup="dialog"]').first();
        if (await menuBtn.count()) { await menuBtn.click(); await page.waitForTimeout(400); result.menuOpen = await page.locator('[role="dialog"]:visible, .sheet.is-open, [data-sheet][aria-hidden="false"], dialog[open]').count() > 0; await page.keyboard.press('Escape'); await page.waitForTimeout(300); }
        // The language menu: in the header, or on phones inside the menu sheet (its language row opens the language
        // sheet; owner decision, 2026-12-04).
        const langBtn = page.locator('.langmenu__trigger').filter({ visible: true }).first();
        if (await langBtn.count()) {
            await langBtn.click(); await page.waitForTimeout(300);
            const options = page.locator('.langmenu__option').filter({ visible: true });
            result.langMenu = await options.count();
            result.langLinks = await options.evaluateAll((as) => as.map((a) => new URL(a.href).pathname));
            await page.keyboard.press('Escape');
        } else if (await menuBtn.count()) {
            result.langIn = 'menu sheet';
            await menuBtn.click(); await page.waitForTimeout(400);
            const row = page.locator('.menu-sheet__langrow').filter({ visible: true }).first();
            if (await row.count()) {
                await row.click(); await page.waitForTimeout(400);
                const options = page.locator('.lang-sheet__option').filter({ visible: true });
                result.langMenu = await options.count();
                result.langLinks = await options.evaluateAll((as) => as.map((a) => new URL(a.href).pathname));
            }
            await page.keyboard.press('Escape'); await page.waitForTimeout(300);
        }
        const wa = await page.$$eval('a[href^="https://wa.me/971524666191"]', (as) => as.map((a) => ({ href: a.href, target: a.target, visible: a.getBoundingClientRect().width > 0 })));
        result.whatsapp = { links: wa.length, visible: wa.filter((a) => a.visible).length, allNewTab: wa.every((a) => a.target === '_blank'), allMessage: wa.every((a) => a.href.includes('?text=')) };
        mobile.interactions.push(result);
        // The consent bar exists only where Google Analytics runs (production); the test site has neither.
        if (MODE === 'production' && args.ga === 'off' && result.consentShown) fail('mobile', `/${l}/`, 'a consent bar while Analytics is off');
        if (MODE === 'production' && args.ga !== 'off' && (!result.consentShown || !result.consentClosed)) fail('mobile', `/${l}/`, 'the consent bar does not show or close');
        if (MODE === 'staging' && result.consentShown) fail('mobile', `/${l}/`, 'a consent bar on the test site (no analytics there)');
        if (!result.menuOpen) fail('mobile', `/${l}/`, 'the menu does not open');
        if (result.langMenu !== 3 || !['/en/', '/ar/', '/ru/'].every((p) => (result.langLinks || []).includes(p))) fail('mobile', `/${l}/`, `the language menu does not offer the three languages (${result.langMenu})`);
        if (!result.whatsapp.links || !result.whatsapp.allNewTab || !result.whatsapp.allMessage) fail('mobile', `/${l}/`, 'a WhatsApp link without the message or a new tab');
        await ctx.close();
    }
    await browser.close();
    notes.mobile = { ...mobile, overflow: mobile.overflow.length, smallTargets: mobile.smallTargets.length, smallText: mobile.smallText.length, console: mobile.console.length, blocked: mobile.blocked, interactions: mobile.interactions };
}

// ------------------------------------------------------------------ report
const byArea = failures.reduce((a, f) => ((a[f.area] = (a[f.area] || 0) + 1), a), {});
const summary = { base: BASE, mode: MODE, host: HOST, pages: paths.length, failures: failures.length, byArea, checked: counts, notes };
if (OUT) {
    mkdirSync(dirname(OUT), { recursive: true });
    writeFileSync(`${OUT}.json`, JSON.stringify({ summary, failures }, null, 1));
    const md = [`# Launch check: ${BASE} (${MODE})`, '', `Pages: ${paths.length}. Failures: ${failures.length}.`, '', '| Area | Failures |', '|---|---|',
        ...['meta', 'canonical', 'hreflang', 'schema', 'og', 'sitemap', 'robots', 'analytics', 'mobile', 'status', 'images', 'icons', 'console'].map((a) => `| ${a} | ${byArea[a] || 0} |`),
        '', `Titles over 60 characters: ${notes.longTitles.length}. Descriptions over 160: ${notes.longDescriptions.length}.`,
        `Images: ${notes.images} (${notes.decorativeImages} decorative alt="").`, `Sitemap: ${JSON.stringify(notes.sitemap)}.`,
        '', '## Failures', '', ...failures.slice(0, 400).map((f) => `- [${f.area}] ${f.where}: ${f.what}`)];
    writeFileSync(`${OUT}.md`, md.join('\n') + '\n');
}
console.log(JSON.stringify({ base: BASE, mode: MODE, pages: paths.length, failures: failures.length, byArea, longTitles: notes.longTitles.length, longDescriptions: notes.longDescriptions.length, sitemap: notes.sitemap, mobile: notes.mobile && { overflow: notes.mobile.overflow, smallTargets: notes.mobile.smallTargets, smallText: notes.mobile.smallText, console: notes.mobile.console, interactions: notes.mobile.interactions } }, null, 1));
process.exit(failures.length ? 1 : 0);
