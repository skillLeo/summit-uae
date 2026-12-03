#!/usr/bin/env node
/** Checks that the v2 lockups (resources/brand/logo-v2 or a folder given) are the original logo's own pieces: the gold,
 *  the shield and the letters compared with package/brand/logo-04-gold-on-light.png (alpha masks, intersection over union). */
import sharp from 'sharp';
const DIR = process.argv[2] || 'resources/brand/logo-v2';
const master = 'package/brand/logo-04-gold-on-light.png';
const T = { left: 710, top: 1728, width: 2820, height: 710 }; // the master's lockup box (public/images/d2/brand/manifest.json)
const alpha = async (src, box) => { const { data, info } = await sharp(src).extract(box).ensureAlpha().raw().toBuffer({ resolveWithObject: true }); return { data, info }; };
const cols = (img) => { const out = []; for (let x = 0; x < img.info.width; x++) { let on = false; for (let y = 0; y < img.info.height && !on; y++) on = img.data[(y * img.info.width + x) * 4 + 3] > 0; out.push(on); } return out; };
const runs = (flags, minGap) => { const r = []; let s = null, gap = 0; flags.forEach((on, i) => { if (on) { if (s === null) s = i; gap = 0; r.at(-1) && gap; } else if (s !== null) { gap++; if (gap >= minGap) { r.push([s, i - gap]); s = null; gap = 0; } } }); if (s !== null) r.push([s, flags.length - 1 - gap]); return r; };
const bbox = (img, x0, x1) => { let y0 = 1e9, y1 = -1; for (let y = 0; y < img.info.height; y++) for (let x = x0; x <= x1; x++) if (img.data[(y * img.info.width + x) * 4 + 3] > 0) { y0 = Math.min(y0, y); y1 = Math.max(y1, y); } return { left: x0, top: y0, width: x1 - x0 + 1, height: y1 - y0 + 1 }; };
const iou = async (a, aBox, b, bBox) => {
  const w = 400, h = Math.round(400 * aBox.height / aBox.width);
  const m = async (src, box) => (await sharp(src).extract(box).ensureAlpha().extractChannel(3).resize(w, h, { fit: 'fill' }).raw().toBuffer());
  const [p, q] = await Promise.all([m(a, aBox), m(b, bBox)]); let i = 0, u = 0; for (let k = 0; k < p.length; k++) { const x = p[k] > 127, y = q[k] > 127; if (x && y) i++; if (x || y) u++; } return i / u;
};
const gold = async (src) => { const { data } = await sharp(src).ensureAlpha().raw().toBuffer({ resolveWithObject: true }); const c = {}; for (let k = 0; k < data.length; k += 4) if (data[k + 3] === 255) { const key = `${data[k]},${data[k + 1]},${data[k + 2]}`; c[key] = (c[key] || 0) + 1; } return Object.entries(c).sort((x, y) => y[1] - x[1]).slice(0, 2); };
const m = await alpha(master, T); const mr = runs(cols(m), 40);
const mShield = bbox(m, mr[0][0], mr[0][1]); const mText = bbox(m, mr[1][0], mr.at(-1)[1]);
mShield.left += T.left; mShield.top += T.top; mText.left += T.left; mText.top += T.top;
console.log('master gold', await gold(master));
for (const name of ['summit-lockup-A-one-line-gold-transparent-master.png', 'summit-lockup-B-two-line-gold-transparent-master.png']) {
  const f = `${DIR}/${name}`; const meta = await sharp(f).metadata(); const img = await alpha(f, { left: 0, top: 0, width: meta.width, height: meta.height });
  const r = runs(cols(img), 20); const shield = bbox(img, r[0][0], r[0][1]);
  console.log(name, meta.width + 'x' + meta.height, 'gold', JSON.stringify(await gold(f)), 'shield IoU', (await iou(master, mShield, f, shield)).toFixed(4));
  if (name.includes('-A-')) { const text = bbox(img, r[1][0], r.at(-1)[1]); console.log('  text IoU', (await iou(master, mText, f, text)).toFixed(4), 'text width', text.width, 'vs master', mText.width, 'cap px', text.height, 'vs', mText.height); }
}
