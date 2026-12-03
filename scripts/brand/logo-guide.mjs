#!/usr/bin/env node
/** One-page "Logo usage guide" PDF for the client (web logo v2): node scripts/brand/logo-guide.mjs <out.pdf> */
import { chromium } from '@playwright/test';
import fs from 'node:fs';
const out = process.argv[2];
const img = (f) => 'data:image/png;base64,' + fs.readFileSync(f).toString('base64');
const font = (g) => 'data:font/woff2;base64,' + fs.readFileSync('public/fonts/d2/' + fs.readdirSync('public/fonts/d2').find((f) => f.startsWith(g))).toString('base64');
const A = img('public/images/brand/v2/logo-a-48@3x.v2.png'), B = img('public/images/brand/v2/logo-b-56@3x.v2.png');
const capA = JSON.parse(fs.readFileSync('public/images/brand/v2/manifest.json')).layouts;
const html = `<!doctype html><meta charset="utf-8"><style>
@font-face{font-family:O;src:url(${font('onest-latin-wght')});font-weight:100 900}
@page{size:A4;margin:10mm 13mm}*{box-sizing:border-box}body{margin:0;font:8.6pt/1.42 O,sans-serif;color:#111}
h1{font-size:19pt;margin:0 0 1mm;letter-spacing:-.01em}h2{font-size:10.5pt;margin:3.4mm 0 1.4mm;padding-top:1.8mm;border-top:1.4px solid #c8a96a}
p{margin:0 0 1.4mm}.sub{color:#555;margin-bottom:2mm}.grid{display:grid;grid-template-columns:1fr 1fr;gap:3mm}
.tile{border-radius:2.5mm;padding:3.5mm;display:grid;place-items:center;min-height:18mm}.tile img{height:9mm}.tile.b img{height:12mm}
.dark{background:#0b0b0c}.white{background:#fff;border:1px solid #ddd}.cap{font-size:7.4pt;color:#555;margin-top:1mm}
table{width:100%;border-collapse:collapse;font-size:8.2pt}td,th{border-bottom:1px solid #e4e4e7;padding:1.3mm 1.5mm;text-align:left;vertical-align:top}th{color:#555;font-weight:600}
.cs{position:relative;display:inline-block;padding:6mm;background:#0b0b0c;border-radius:2mm}.cs img{height:12mm;display:block;outline:1px dashed #c8a96a;outline-offset:4.6mm}
.sw{display:flex;gap:3mm;align-items:center}.chip{width:13mm;height:13mm;border-radius:2mm}
ul{margin:0;padding-left:4.5mm}li{margin:0 0 .8mm}.two{display:grid;grid-template-columns:1.1fr .9fr;gap:5mm}
.note{background:#f6f6f7;border-radius:2mm;padding:2.5mm 3mm;margin-top:3mm}</style>
<h1>Summit Legal Consultancy · Logo usage guide</h1><p class="sub">Web logo, December 2026. Same shield, same letters and same gold as the original logo, arranged in one line (A) or two lines (B).</p>
<div class="grid"><div><div class="tile dark"><img src="${A}"></div><div class="cap">A · one line · on black (preferred)</div></div><div><div class="tile dark b"><img src="${B}"></div><div class="cap">B · two lines · on black (preferred)</div></div>
<div><div class="tile white"><img src="${A}"></div><div class="cap">A on white</div></div><div><div class="tile white b"><img src="${B}"></div><div class="cap">B on white</div></div></div>
<h2>Which version to use where</h2><table><tr><th>Use</th><th>Version</th><th>Files (folder)</th></tr>
<tr><td>Website header on laptops, tablets and phones, narrow spaces, app and admin screens</td><td>B · two lines</td><td>3-web-two-line</td></tr>
<tr><td>Website header on wide screens, website footer, e-mail signatures and headers, documents, letterheads, presentations, wide banners</td><td>A · one line</td><td>2-web-one-line</td></tr>
<tr><td>Social media profile pictures, stamps, watermarks, app icons</td><td>Shield only</td><td>4-shield-icon, 5-favicons</td></tr>
<tr><td>Link previews (WhatsApp, LinkedIn, Facebook, X)</td><td>Share image</td><td>6-social-share</td></tr></table>
<div class="two"><div><h2>Minimum size</h2><p>The name must stay readable: its capital letters at least <b>12 px</b> tall on screen (about 2 mm in print).</p><table>
<tr><th></th><th>Screen</th><th>Print</th></tr><tr><td>A · one line</td><td>32 px tall (293 px wide)</td><td>50 mm wide</td></tr><tr><td>B · two lines</td><td>40 px tall (163 px wide)</td><td>30 mm wide</td></tr><tr><td>Shield only</td><td>16 px</td><td>6 mm tall</td></tr></table>
<h2>Clear space</h2><p>Keep empty space around the logo at least as large as the height of its capital letters. No text, edge, image or button inside it.</p>
<div class="cs"><img src="${B}"></div></div>
<div><h2>Colour</h2><div class="sw"><div class="chip" style="background:#c8a96a"></div><div><b>Summit gold</b><br>HEX #C8A96A<br>RGB 200 169 106</div></div>
<h2>Backgrounds</h2><ul><li><b>Black</b> (#0B0B0C) or a dark plain colour: the preferred use.</li><li><b>White</b> or a light plain colour: allowed; use the logo large enough.</li><li>Never on a busy or low-contrast photograph, pattern or gradient.</li></ul>
<h2>Don’ts</h2><ul><li>Do not stretch, squeeze, skew or rotate the logo.</li><li>Do not recolour it, outline it or add shadows, glows or other effects.</li><li>Do not change the letters, their size against the shield, or rearrange the parts.</li><li>Do not crop it or place it on busy photographs.</li><li>Do not retype the name in another font next to the shield.</li></ul></div></div>
<div class="note"><b>Vector file.</b> There is no vector (Illustrator, EPS, PDF or SVG) version of the logo: every file in this kit is a high-resolution PNG or JPG. For print (signs, business cards, embroidery) please ask your designer for the original vector file.</div>`;
const b = await chromium.launch({ channel: 'chrome' }); const p = await b.newPage(); await p.setContent(html); await p.evaluate(() => document.fonts.ready);
await p.pdf({ path: out, format: 'A4', printBackground: true, preferCSSPageSize: true }); await b.close(); console.log(out, Object.keys(capA));
