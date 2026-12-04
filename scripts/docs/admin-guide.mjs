#!/usr/bin/env node
/**
 * The client's admin guide: docs/client/summit-admin-guide.md (with the screenshots of docs/client/admin-guide/) to an
 * A4 PDF in the style of the other client documents (Onest, gold rules).
 *
 *   node scripts/docs/admin-guide.mjs [docs/client/summit-admin-guide.md] [docs/client/summit-admin-guide.pdf]
 *
 * Markdown used by the guide: headings, paragraphs, numbered and bulleted lists (one nested level), "> " boxes,
 * tables, images on their own line with an optional {.class} (half, small, menu, cover-logo), **bold**, *italic* and
 * raw HTML lines (page breaks, the cover, two-column blocks).
 */
import { chromium } from 'playwright';
import fs from 'node:fs';
import path from 'node:path';

const src = process.argv[2] || 'docs/client/summit-admin-guide.md';
const out = process.argv[3] || src.replace(/\.md$/, '.pdf');
const base = path.dirname(src);
const DPR = 1.5;

const font = (g) => 'data:font/woff2;base64,' + fs.readFileSync('public/fonts/d2/' + fs.readdirSync('public/fonts/d2').find((f) => f.startsWith(g))).toString('base64');
const pngSize = (buf) => ({ w: buf.readUInt32BE(16), h: buf.readUInt32BE(20) });
const esc = (t) => t.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
const inline = (t) => esc(t).replace(/\*\*(.+?)\*\*/g, '<b>$1</b>').replace(/(^|[^*])\*([^*\s][^*]*?)\*(?!\*)/g, '$1<i>$2</i>').replace(/`([^`]+)`/g, '<code>$1</code>');

function image(line) {
    const m = line.match(/^!\[(.*?)\]\((.+?)\)(\{\.([\w-]+)\})?\s*$/);
    const file = path.resolve(base, m[2]);
    const buf = fs.readFileSync(file);
    const { w, h } = pngSize(buf);
    const cls = m[4] || '';
    const width = cls === 'cover-logo' ? '' : ` style="--w:${Math.round(w / DPR)}px"`;
    return `<figure class="shot ${cls}"><img src="data:image/png;base64,${buf.toString('base64')}" alt="${esc(m[1])}" width="${Math.round(w / DPR)}" height="${Math.round(h / DPR)}"${width}></figure>`;
}

function render(md) {
    const lines = md.split('\n');
    const html = [];
    let i = 0;
    while (i < lines.length) {
        const line = lines[i];
        if (/^\s*$/.test(line)) { i++; continue; }
        if (/^</.test(line)) { html.push(line); i++; continue; }
        if (/^!\[/.test(line)) { html.push(image(line)); i++; continue; }
        const h = line.match(/^(#{1,3}) (.*)$/);
        if (h) { html.push(`<h${h[1].length}>${inline(h[2])}</h${h[1].length}>`); i++; continue; }
        if (/^>/.test(line)) {
            const box = [];
            while (i < lines.length && /^>/.test(lines[i])) box.push(lines[i++].replace(/^> ?/, ''));
            html.push(`<aside class="tip">${render(box.join('\n'))}</aside>`);
            continue;
        }
        if (/^\|/.test(line)) {
            const rows = [];
            while (i < lines.length && /^\|/.test(lines[i])) rows.push(lines[i++]);
            const cells = (r) => r.replace(/^\||\|$/g, '').split('|').map((c) => c.trim());
            const head = cells(rows[0]);
            html.push('<table><thead><tr>' + head.map((c) => `<th>${inline(c)}</th>`).join('') + '</tr></thead><tbody>' +
                rows.slice(2).map((r) => '<tr>' + cells(r).map((c) => `<td>${inline(c)}</td>`).join('') + '</tr>').join('') + '</tbody></table>');
            continue;
        }
        const ol = line.match(/^(\d+)\. (.*)$/);
        const ul = line.match(/^- (.*)$/);
        if (ol || ul) {
            const tag = ol ? 'ol' : 'ul';
            const start = ol ? Number(ol[1]) : 1;
            const items = [];
            while (i < lines.length) {
                const l = lines[i];
                const m = ol ? l.match(/^(\d+)\. (.*)$/) : l.match(/^- (.*)$/);
                if (m) { items.push({ text: ol ? m[2] : m[1], sub: [] }); i++; continue; }
                const sub = l.match(/^\s{2,}- (.*)$/);
                if (sub && items.length) { items[items.length - 1].sub.push(sub[1]); i++; continue; }
                break;
            }
            html.push(`<${tag}${tag === 'ol' && start !== 1 ? ` start="${start}"` : ''}>` + items.map((it) => `<li>${inline(it.text)}${it.sub.length ? '<ul>' + it.sub.map((s) => `<li>${inline(s)}</li>`).join('') + '</ul>' : ''}</li>`).join('') + `</${tag}>`);
            continue;
        }
        const para = [];
        while (i < lines.length && !/^\s*$/.test(lines[i]) && !/^(#|<|!\[|>|\||\d+\. |- )/.test(lines[i])) para.push(lines[i++]);
        html.push(`<p>${inline(para.join(' '))}</p>`);
    }
    return html.join('\n');
}

const body = render(fs.readFileSync(src, 'utf8'));
const css = `
@font-face{font-family:O;src:url(${font('onest-latin-wght')});font-weight:100 900}
@page{size:A4;margin:14mm 16mm 16mm}
*{box-sizing:border-box}
body{margin:0;font:10.5pt/1.5 O,sans-serif;color:#111}
h1{font-size:30pt;line-height:1.1;margin:10mm 0 3mm;letter-spacing:-.01em}
h2{font-size:17pt;margin:0 0 3mm;padding-top:2.5mm;border-top:1.6px solid #c8a96a;letter-spacing:-.005em}
h3{font-size:12.5pt;margin:5mm 0 2mm}
p{margin:0 0 2.4mm}
ol,ul{margin:0 0 2.6mm;padding-left:6mm}li{margin:0 0 1.3mm}li ul{margin-top:1.2mm}
b{font-weight:650}
.page-break{break-after:page;height:0}
.shot{margin:2.5mm 0 4mm;break-inside:avoid}
.shot img{display:block;width:var(--w);max-width:100%;height:auto;max-height:205mm;object-fit:contain;object-position:left top;border:1px solid #d4d4d8;border-radius:2mm}
.shot.half img{max-width:72%}
.shot.small img{max-width:60%}
.tip{background:#f6f3ec;border-left:3px solid #c8a96a;border-radius:2mm;padding:3mm 4mm 1mm;margin:4mm 0;break-inside:avoid}
.tip p:first-child{margin-bottom:1.6mm}
table{width:100%;border-collapse:collapse;font-size:9.6pt;margin-top:2mm}
th,td{border-bottom:1px solid #e4e4e7;padding:2mm 2mm;text-align:left;vertical-align:top}
th{color:#555;font-weight:600;border-bottom:1.4px solid #c8a96a}
td:first-child{font-weight:600;width:26%}
.tour{display:grid;grid-template-columns:47mm 1fr;gap:7mm;align-items:start}
.tour .shot{margin:0}.tour .shot img{max-height:200mm;width:auto;max-width:100%}
.tour ul{margin-bottom:2mm}.tour p{margin:2mm 0 1mm}
.tour li{margin-bottom:.8mm;font-size:9.8pt}
.cover{height:262mm;background:#0b0b0c;border-radius:4mm;color:#fff;display:flex;flex-direction:column;justify-content:center;padding:0 18mm}
.cover .shot img{border:0;width:120mm;max-width:100%;margin-bottom:20mm}
.cover h1{color:#c8a96a;font-size:40pt;margin:0 0 3mm}
.cover p{font-size:15pt;margin:0 0 3mm;color:#e4e4e7}
.cover p b{color:#fff;font-weight:600}
`;
const html = `<!doctype html><html lang="en"><meta charset="utf-8"><title>Summit Legal Consultancy · Admin guide</title><style>${css}</style><body>${body}</body></html>`;
const b = await chromium.launch();
const p = await b.newPage();
await p.setContent(html, { waitUntil: 'load' });
await p.evaluate(() => document.fonts.ready);
await p.pdf({
    path: out, format: 'A4', printBackground: true, preferCSSPageSize: true, displayHeaderFooter: true,
    headerTemplate: '<span></span>',
    footerTemplate: '<div style="width:100%;text-align:center;font:7.5pt Helvetica,Arial,sans-serif;color:#777">Summit Legal Consultancy · Admin guide · <span class="pageNumber"></span> / <span class="totalPages"></span></div>',
});
await b.close();
console.log(out, (fs.statSync(out).size / 1048576).toFixed(1) + ' MB');
