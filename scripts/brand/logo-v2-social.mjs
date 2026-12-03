#!/usr/bin/env node
/**
 * The share image and the schema logo from the web logo v2 masters (only placed and scaled down, never redrawn):
 *   public/images/og/summit-share.v2.png       1200 × 630, the one-line logo (A) 880 px wide, centred on the site's
 *                                               black (#0B0B0C), 160 px clear on each side (WhatsApp, LinkedIn crops)
 *   public/images/brand/v2/logo-square-600.v2.png  600 × 600, the two-line logo (B: the shield and the name) 440 px
 *                                               wide, centred on the same black (schema.org Organization logo)
 */
import fs from 'node:fs';
import sharp from 'sharp';
const BLACK = { r: 11, g: 11, b: 12, alpha: 1 };
const master = async (f) => (await sharp(`resources/brand/logo-v2/${f}`).ensureAlpha().trim({ threshold: 0 }).toBuffer());
const place = async (file, w, h, art, artW, out) => {
    const logo = await sharp(art).resize({ width: artW, kernel: 'lanczos3' }).toBuffer({ resolveWithObject: true });
    await sharp({ create: { width: w, height: h, channels: 4, background: BLACK } })
        .composite([{ input: logo.data, left: Math.round((w - logo.info.width) / 2), top: Math.round((h - logo.info.height) / 2) }])
        .flatten({ background: BLACK }).png({ compressionLevel: 9 }).toFile(out);
    console.log(out, `${w}x${h}`, 'logo', `${logo.info.width}x${logo.info.height}`);
};
fs.mkdirSync('public/images/og', { recursive: true });
await place('a', 1200, 630, await master('summit-lockup-A-one-line-gold-transparent-master.png'), 880, 'public/images/og/summit-share.v2.png');
await place('b', 600, 600, await master('summit-lockup-B-two-line-gold-transparent-master.png'), 440, 'public/images/brand/v2/logo-square-600.v2.png');
