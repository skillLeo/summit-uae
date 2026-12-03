import sharp from 'sharp'; import fs from 'node:fs'; import path from 'node:path';
const ROOT='/Applications/XAMPP/htdocs/summit-main', K=process.argv[2];
const light=path.join(ROOT,'package/brand/logo-04-gold-on-light.png'), dark=path.join(ROOT,'package/brand/logo-03-gold-on-black.png');
const man=JSON.parse(fs.readFileSync(ROOT+'/public/images/d2/brand/manifest.json','utf8')); const t=man.trim;
// the emblem: the columns of the trim up to the first wide empty gap
const {data,info}=await sharp(light).extract({left:t.left,top:t.top,width:t.width,height:t.height}).ensureAlpha().raw().toBuffer({resolveWithObject:true});
const colHas=(x)=>{for(let y=0;y<info.height;y++) if(data[(y*info.width+x)*4+3]>0) return true; return false;};
let x=0; while(colHas(x)) x++; const ew=x; let gap=0; while(!colHas(x)){x++;gap++;}
console.log('emblem width',ew,'gap',gap);
// rows of the emblem
let y0=info.height,y1=0; for(let yy=0;yy<info.height;yy++) for(let xx=0;xx<ew;xx++) if(data[(yy*info.width+xx)*4+3]>0){y0=Math.min(y0,yy);y1=Math.max(y1,yy);}
const mk=(...p)=>{fs.mkdirSync(path.join(K,...p.slice(0,-1)),{recursive:true}); return path.join(K,...p);};
const opt={kernel:'mitchell'};
// 1. lockup transparent: the site's exact files, and the master trim at 3000 wide
for (const d of ['1x','2x','3x']) fs.copyFileSync(`${ROOT}/public/images/d2/brand/lockup@${d}.png`, mk('1-lockup-transparent',`summit-lockup-gold-transparent@${d}.png`));
await sharp(light).extract({left:t.left,top:t.top,width:t.width,height:t.height}).resize({width:3000,...opt}).png({compressionLevel:9}).toFile(mk('1-lockup-transparent','summit-lockup-gold-transparent-3000w.png'));
await sharp(light).extract({left:t.left,top:t.top,width:t.width,height:t.height}).png({compressionLevel:9}).toFile(mk('1-lockup-transparent','summit-lockup-gold-transparent-original-2820w.png'));
// 2. on black: the client's own black master, the same box with an even margin
const pad=Math.round(t.height*0.5);
for (const [w,name] of [[3000,'3000w'],[1200,'1200w']]) {
  const img=sharp(dark).extract({left:t.left-pad,top:t.top-pad,width:t.width+2*pad,height:t.height+2*pad}).resize({width:w,...opt}).flatten({background:'#000000'});
  await img.clone().png({compressionLevel:9}).toFile(mk('2-lockup-on-black',`summit-lockup-gold-on-black-${name}.png`));
  await img.clone().jpeg({quality:95,chromaSubsampling:'4:4:4'}).toFile(mk('2-lockup-on-black',`summit-lockup-gold-on-black-${name}.jpg`));
}
// 3. the shield mark alone, transparent: native size and 2000 px tall
const em={left:t.left,top:t.top+y0,width:ew,height:y1-y0+1};
await sharp(light).extract(em).png({compressionLevel:9}).toFile(mk('3-shield-mark',`summit-shield-gold-transparent-original-${ew}x${em.height}.png`));
await sharp(light).extract(em).resize({height:2000,...opt}).png({compressionLevel:9}).toFile(mk('3-shield-mark','summit-shield-gold-transparent-2000h.png'));
// 4. favicons and the share image: the site's exact files
for (const [src,dst] of [['favicon.ico','favicon.ico'],['icons/icon-192.png','icon-192.png'],['icons/icon-512.png','icon-512.png'],['icons/maskable-512.png','icon-maskable-512.png'],['apple-touch-icon.png','apple-touch-icon-180.png'],['icon.svg','favicon.svg']]) fs.copyFileSync(`${ROOT}/public/${src}`, mk('4-favicons',dst));
fs.copyFileSync(`${ROOT}/public/images/og-default.png`, mk('5-social-share','summit-social-share-1200x630.png'));
console.log(JSON.stringify({em,pad}));
