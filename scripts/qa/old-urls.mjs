#!/usr/bin/env node
/**
 * Every old address of summitlegaluae.com on the live (or a local) site: the old site's sitemap pages, every file of
 * the old site (scripts/qa/old-site-paths.json, from the launch backup), and the address shapes Google often
 * keeps for a site (the pages without their language prefix, as …/index.html and .html files, the usual other names of
 * the legal and contact pages). Each must answer 200 at its own address or one 301 to its new page (Legal Translation: its temporary 302); never a 404.
 *   BASE=https://www.summitlegaluae.com node scripts/qa/old-urls.mjs [--out=storage/app/launch/old-urls]
 * Writes <out>.csv and <out>.md (old URL → new URL → reason, and which old pages could become a blog post).
 */
import fs from 'node:fs';

const BASE = (process.env.BASE || 'https://www.summitlegaluae.com').replace(/\/$/, '');
const OUT = process.argv.find((a) => a.startsWith('--out='))?.slice(6) || 'storage/app/launch/old-urls';
const SITE = 'https://www.summitlegaluae.com';
const old = JSON.parse(fs.readFileSync('scripts/qa/old-site-paths.json', 'utf8'));
const LOCALES = ['en', 'ar', 'ru'];
const NAMES = { 'practice-areas': 'Practice Areas', resources: 'Legal Resources', 'case-studies': 'Case Studies', faq: 'FAQs', about: 'About Us', contact: 'Contact Us', 'legal-disclaimer': 'Legal Disclaimer', 'privacy-policy': 'Privacy Policy', 'terms-and-conditions': 'Terms and Conditions' };
const BLOG = {
    'practice-areas/legal-translation/': 'Yes: the removed Legal Translation service page (726 words in English, also Arabic and Russian) has no place on the new site; it can become a post on legal translation in the UAE (needs the client\'s review, the service is no longer offered).',
};
const rows = [];
const add = (from, to, reason, blog = '') => rows.push({ from, to, reason, blog });
const page = (p) => p.replace(/index\.html$/, '');
const target = (p) => (p.includes('/practice-areas/legal-translation/') ? `/${p.split('/')[1]}/practice-areas/` : p);

add('/', '/en/', 'Root: the site opens in English (no language chooser).');
for (const p of old.sitemap) {
    const lt = p.includes('legal-translation');
    const rest = p.split('/').slice(2).join('/');
    add(p, target(p), lt ? 'Legal Translation was removed from the site: a temporary 302 to Practice Areas (owner decision), a 301 to Powers of Attorney once that page is live.' : 'The same page at the same address.', BLOG[rest] || '');
}
for (const f of old.files) {
    if (f.endsWith('index.html')) add(f, f === '/index.html' ? '/en/' : target(page(f)), f === '/index.html' ? 'The old home file.' : 'The old file of the same page.');
    else if (/\.(png|ico)$/.test(f)) add(f, { '/favicon.ico': '/favicon.ico', '/apple-touch-icon.png': '/apple-touch-icon.png', '/favicon-192.png': '/icons/icon-192.png' }[f] || '/images/d2/brand/lockup@2x.png', f.includes('logo') ? 'The old logo file: the current logo.' : 'The site icon.');
    else add(f, f, 'Rebuilt for the new site (same address).');
}
// Shapes Google keeps for a site: no language prefix, files, other names.
const pages = old.sitemap.filter((p) => p.startsWith('/en/') && p !== '/en/').map((p) => p.slice(4));
for (const rest of [...pages, 'contact/']) {
    add('/' + rest, target('/en/' + rest), 'No language in the address: the English page.');
    add('/' + rest.replace(/\/$/, '.html'), target('/en/' + rest), 'A page written as a file: the English page.');
}
const ALIASES = { 'privacy/': 'privacy-policy/', 'cookie-policy/': 'privacy-policy/', 'terms/': 'terms-and-conditions/', 'terms-of-use/': 'terms-and-conditions/', 'legal-notice/': 'legal-disclaimer/', 'disclaimer/': 'legal-disclaimer/', 'faqs/': 'faq/', 'contact-us/': 'contact/', 'about-us/': 'about/', 'services/': 'practice-areas/' };
for (const l of LOCALES) for (const [a, to] of Object.entries(ALIASES)) add(`/${l}/${a}`, `/${l}/${to}`, `Another name of the ${NAMES[to.slice(0, -1)]} page: that page in the same language.`);

const seen = new Set();
const out = [];
let pass = 0;
for (const r of rows) {
    if (seen.has(r.from)) continue;
    seen.add(r.from);
    let url = BASE + r.from, hops = 0, first = null, status, codes = [];
    for (;;) {
        const res = await fetch(url, { redirect: 'manual', headers: { 'user-agent': 'Mozilla/5.0 (old-urls check)' } });
        status = res.status; codes.push(status); if (first === null) first = status;
        const loc = res.headers.get('location');
        if (status >= 300 && status < 400 && loc && hops < 5) { url = new URL(loc, url).href.replace(SITE, BASE); hops++; continue; }
        break;
    }
    const final = new URL(url).pathname;
    const expect = r.from.includes('legal-translation') ? 302 : 301;
    const ok = status === 200 && final === r.to && (r.from === r.to ? hops === 0 : hops === 1 && first === expect);
    if (ok) pass++;
    out.push({ ...r, first, hops, final, status, ok });
    if (!ok) console.log('FAIL', r.from, codes.join('→'), final);
}
const csv = ['old_url,new_url,first_status,hops,final_status,result,reason,blog_candidate', ...out.map((r) => [SITE + r.from, SITE + r.to, r.first, r.hops, r.status, r.ok ? 'PASS' : 'FAIL', `"${r.reason}"`, `"${r.blog}"`].join(','))];
fs.writeFileSync(`${OUT}.csv`, csv.join('\n') + '\n');
const md = [`# Old addresses of summitlegaluae.com (${BASE}, ${new Date().toISOString().slice(0, 10)})`, '', `${out.length} addresses, ${pass} pass, ${out.length - pass} fail. A 404 is a failure; every redirect is one hop to its final page: a 301, or a temporary 302 for Legal Translation.`, '', '| Old URL | New URL | Answer | Reason | Blog post? |', '|---|---|---|---|---|',
    ...out.map((r) => `| ${r.from} | ${r.to} | ${r.from === r.to ? r.status : `${r.first} → ${r.status}`}${r.ok ? '' : ' **FAIL**'} | ${r.reason} | ${r.blog ? r.blog : ''} |`)];
fs.writeFileSync(`${OUT}.md`, md.join('\n') + '\n');
console.log(JSON.stringify({ rows: out.length, pass, fail: out.length - pass }));
process.exit(out.length === pass ? 0 : 1);
