#!/usr/bin/env node
/**
 * The client's logo kit with the web logo v2 (client, 2026-12-03): node scripts/brand/logo-kit-v2.mjs <old-kit-dir> <out-dir>
 *   1-original        the previous kit's lockup files, unchanged
 *   2-web-one-line    A: the masters, the website's sizes, 600 / 1200 px wide, and on black (PNG, JPG)
 *   3-web-two-line    B: the same
 *   4-shield-icon     the shield alone (previous kit), 5-favicons, 6-social-share (the new share image, the square logo)
 * Only copies and downscales (Lanczos); never redraws or recolours.
 */
import fs from 'node:fs';
import path from 'node:path';
import sharp from 'sharp';
const [OLD, OUT] = process.argv.slice(2);
const SRC = 'resources/brand/logo-v2';
const cp = (from, to) => { fs.mkdirSync(path.dirname(to), { recursive: true }); fs.copyFileSync(from, to); };
const copyDir = (from, to) => { for (const f of fs.readdirSync(from)) cp(path.join(from, f), path.join(to, f)); };
copyDir(`${OLD}/1-lockup-transparent`, `${OUT}/1-original/transparent`);
copyDir(`${OLD}/2-lockup-on-black`, `${OUT}/1-original/on-black`);
copyDir(`${OLD}/3-shield-mark`, `${OUT}/4-shield-icon`);
copyDir(`${OLD}/4-favicons`, `${OUT}/5-favicons`);
cp('public/images/og/summit-share.v2.png', `${OUT}/6-social-share/summit-social-share-1200x630.png`);
cp('public/images/brand/v2/logo-square-600.v2.png', `${OUT}/6-social-share/summit-logo-square-600x600-on-black.png`);
const BLACK = { r: 11, g: 11, b: 12, alpha: 1 };
for (const [key, dir, name, webHeights] of [['A-one-line', '2-web-one-line', 'summit-logo-one-line', [32, 40, 48]], ['B-two-line', '3-web-two-line', 'summit-logo-two-line', [40, 44, 56]]]) {
  const tMaster = `${SRC}/summit-lockup-${key}-gold-transparent-master.png`, bMaster = `${SRC}/summit-lockup-${key}-gold-on-black-master.png`;
  cp(tMaster, `${OUT}/${dir}/master/${name}-gold-transparent-master.png`);
  cp(bMaster, `${OUT}/${dir}/master/${name}-gold-on-black-master.png`);
  const trimmed = await sharp(tMaster).ensureAlpha().trim({ threshold: 0 }).toBuffer();
  const v = key[0].toLowerCase();
  for (const sub of ['transparent', 'on-black']) fs.mkdirSync(`${OUT}/${dir}/${sub}`, { recursive: true });
  for (const h of webHeights) for (const d of [1, 2, 3]) cp(`public/images/brand/v2/logo-${v}-${h}@${d}x.v2.png`, `${OUT}/${dir}/website/${name}-${h}px@${d}x.png`);
  for (const w of [600, 1200]) await sharp(trimmed).resize({ width: w, kernel: 'lanczos3' }).png({ compressionLevel: 9 }).toFile(`${OUT}/${dir}/transparent/${name}-gold-transparent-${w}w.png`);
  const meta = await sharp(bMaster).metadata();
  for (const w of [1200, meta.width]) {
    const img = sharp(bMaster).resize({ width: w, kernel: 'lanczos3' }).flatten({ background: BLACK });
    const tag = w === meta.width ? `${w}w-full` : `${w}w`;
    await img.clone().png({ compressionLevel: 9 }).toFile(`${OUT}/${dir}/on-black/${name}-gold-on-black-${tag}.png`);
    await img.clone().jpeg({ quality: 95, chromaSubsampling: '4:4:4' }).toFile(`${OUT}/${dir}/on-black/${name}-gold-on-black-${tag}.jpg`);
  }
}
console.log('kit in', OUT);
