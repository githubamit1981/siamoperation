// Traces the small raster logo (crm/public/images/logo.png, 200x99) into vector SVGs, then renders the icon and
// splash PNGs that `capacitor-assets generate` turns into Android resources.
//
// Output (assets/):
//   logo.svg       the mark + the name + "EXAMPLE LOGISTICS PVT. LTD." (the thin tagline does not trace cleanly: left out)
//   mark.svg       the "S" mark alone, square
//   wordmark.svg   "EXAMPLE LOGISTICS PVT. LTD." alone (Android 12+ splash branding line)
//   icon-only.png, icon-foreground.png, icon-background.png, splash.png, splash-dark.png
//
// Run: node scripts/trace-logo.js   (or: npm run assets)
const fs = require('fs');
const path = require('path');
const sharp = require('sharp');
const { Potrace } = require('potrace');

const SRC = path.join(__dirname, '../../../crm/public/images/logo.png');
const OUT = path.join(__dirname, '../assets');
const SCALE = 8;

// The logo's ink colours; every pixel goes to the nearest one (or to white = background).
const PALETTE = {
  white: [255, 255, 255],
  red: [214, 48, 49],
  navy: [42, 74, 122],
  dark: [40, 40, 40],
  light: [170, 182, 200],
};
const LAYERS = ['red', 'navy', 'dark'];

const dist = (a, b) => (a[0] - b[0]) ** 2 + (a[1] - b[1]) ** 2 + (a[2] - b[2]) ** 2;
const nearest = (px) => Object.entries(PALETTE).reduce((best, [k, c]) => (dist(px, c) < dist(px, PALETTE[best]) ? k : best), 'white');

function trace(maskPng, turdSize = 40) {
  return new Promise((resolve, reject) => {
    const p = new Potrace({ turdSize, optTolerance: 0.4, alphaMax: 1, threshold: 128 });
    p.loadImage(maskPng, (err) => {
      if (err) return reject(err);
      const m = p.getPathTag('#000').match(/ d="([^"]+)"/);
      resolve(m ? m[1] : '');
    });
  });
}

(async () => {
  fs.mkdirSync(OUT, { recursive: true });

  // Upscale first so the tracer has smooth edges to follow.
  const big = await sharp(SRC).flatten({ background: '#ffffff' })
    .resize({ width: 200 * SCALE, kernel: 'lanczos3' }).raw().toBuffer({ resolveWithObject: true });
  const { width: W, height: H } = big.info;
  const px = big.data;

  // Per layer: a black-on-white mask, its average real colour, and its bounding box.
  const layers = {};
  for (const name of LAYERS) {
    const mask = Buffer.alloc(W * H, 255);
    let sum = [0, 0, 0], n = 0, box = [W, H, 0, 0];
    for (let y = 0; y < H; y++) {
      for (let x = 0; x < W; x++) {
        const i = (y * W + x) * 3;
        const c = [px[i], px[i + 1], px[i + 2]];
        if (nearest(c) !== name) continue;
        mask[y * W + x] = 0;
        sum = sum.map((s, k) => s + c[k]); n++;
        box = [Math.min(box[0], x), Math.min(box[1], y), Math.max(box[2], x), Math.max(box[3], y)];
      }
    }
    const hex = '#' + sum.map((s) => Math.round(s / Math.max(n, 1)).toString(16).padStart(2, '0')).join('');
    layers[name] = { mask, hex, box };
  }
  // The company-name line is thin grey text: its anti-aliased edges fall nearer "light" than "dark", which eats the
  // full stops. Re-take it as every darkish pixel in its own rows (from below the mark to above the tagline).
  {
    const d = layers.dark;
    const y0 = Math.max(0, d.box[1] - SCALE), y1 = Math.min(H - 1, d.box[3] + SCALE);
    const mask = Buffer.alloc(W * H, 255);
    let box = [W, H, 0, 0];
    for (let y = y0; y <= y1; y++) {
      for (let x = 0; x < W; x++) {
        const i = (y * W + x) * 3;
        const lum = 0.299 * px[i] + 0.587 * px[i + 1] + 0.114 * px[i + 2];
        if (lum >= 150) continue;
        mask[y * W + x] = 0;
        box = [Math.min(box[0], x), Math.min(box[1], y), Math.max(box[2], x), Math.max(box[3], y)];
      }
    }
    layers.dark = { mask, hex: d.hex, box };
  }
  // The S mark is red + navy left of the first column gap after the S; find it from the navy/red mask.
  const inkCols = new Array(W).fill(0);
  for (const name of ['red', 'navy']) {
    const { mask, box } = layers[name];
    for (let y = 0; y < layers.dark.box[1]; y++) for (let x = 0; x < W; x++) if (mask[y * W + x] === 0) inkCols[x]++;
    void box;
  }
  let x = 0;
  while (x < W && inkCols[x] === 0) x++;              // left edge of the S
  const sLeft = x;
  while (x < W && inkCols[x] > 0) x++;                // through the S
  const sRight = x;                                    // first empty column = gap before the "I"

  const toPng = (mask, crop) => sharp(mask, { raw: { width: W, height: H, channels: 1 } })
    .extract(crop).png().toBuffer();

  // Trace each layer over three crops: the whole logo (minus tagline), the S mark, the company-name line.
  const PAD = 2 * SCALE;                               // room so no edge of a letter is cut
  const top = Math.max(0, Math.min(layers.red.box[1], layers.navy.box[1]) - PAD);
  const markBottom = layers.dark.box[1] - 1;
  const wm = layers.dark.box;
  const crops = {
    logo: { left: 0, top, width: W, height: Math.min(H, wm[3] + 1 + PAD) - top },
    mark: { left: Math.max(0, sLeft - PAD), top, width: sRight - sLeft + 2 * PAD, height: markBottom - top },
    wordmark: { left: Math.max(0, wm[0] - PAD), top: Math.max(0, wm[1] - PAD), width: Math.min(W, wm[2] + PAD) - Math.max(0, wm[0] - PAD), height: Math.min(H, wm[3] + PAD) - Math.max(0, wm[1] - PAD) },
  };
  const svgs = {};
  for (const [key, crop] of Object.entries(crops)) {
    const names = key === 'mark' ? ['red', 'navy'] : key === 'wordmark' ? ['dark'] : LAYERS;
    const paths = [];
    for (const name of names) {
      const d = await trace(await toPng(layers[name].mask, crop), name === 'dark' ? 6 : 40);
      if (d) paths.push(`<path fill="${layers[name].hex}" fill-rule="evenodd" d="${d}"/>`);
    }
    let { width: w, height: h } = crop;
    let open = `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${w} ${h}">`;
    if (key === 'mark') {                              // square viewBox, mark centred
      const s = Math.max(w, h);
      open = `<svg xmlns="http://www.w3.org/2000/svg" viewBox="${-(s - w) / 2} ${-(s - h) / 2} ${s} ${s}">`;
    }
    svgs[key] = `${open}${paths.join('')}</svg>\n`;
    fs.writeFileSync(path.join(OUT, `${key}.svg`), svgs[key]);
    console.log(`${key}.svg  ${w}x${h}  layers: ${names.join(', ')}`);
  }

  // Android 12+ splash: vector drawables made from the same paths (sharp on every screen density).
  //   splash_mark.xml      288dp icon area; the mark sits inside the central 192dp circle (Android's mask)
  //   splash_wordmark.xml  200x80dp branding line at the bottom of the splash
  const RES = path.join(__dirname, '../android/app/src/main/res/drawable');
  const vector = (svg, widthDp, heightDp, contentFrac) => {
    const [vx, vy, vw, vh] = svg.match(/viewBox="([^"]+)"/)[1].split(' ').map(Number);
    const paths = [...svg.matchAll(/<path fill="([^"]+)" fill-rule="evenodd" d="([^"]+)"\/>/g)];
    // Fit the art into contentFrac of the drawable, centred, keeping its aspect ratio.
    const vpW = vw / contentFrac, vpH = vpW * (heightDp / widthDp);
    const fitH = vh / contentFrac;
    const vpw = Math.max(vpW, fitH * (widthDp / heightDp)), vph = vpw * (heightDp / widthDp);
    const tx = (vpw - vw) / 2 - vx, ty = (vph - vh) / 2 - vy;
    return `<?xml version="1.0" encoding="utf-8"?>
<!-- Generated by scripts/trace-logo.js from crm/public/images/logo.png. Do not edit by hand. -->
<vector xmlns:android="http://schemas.android.com/apk/res/android"
    android:width="${widthDp}dp" android:height="${heightDp}dp"
    android:viewportWidth="${vpw.toFixed(1)}" android:viewportHeight="${vph.toFixed(1)}">
    <group android:translateX="${tx.toFixed(1)}" android:translateY="${ty.toFixed(1)}">
${paths.map(([, fill, d]) => `        <path android:fillColor="${fill}" android:fillType="evenOdd" android:pathData="${d}"/>`).join('\n')}
    </group>
</vector>
`;
  };
  fs.writeFileSync(path.join(RES, 'splash_mark.xml'), vector(svgs.mark, 288, 288, 0.42));
  fs.writeFileSync(path.join(RES, 'splash_wordmark.xml'), vector(svgs.wordmark, 200, 80, 0.95));
  console.log('Android splash drawables written');

  // The site uses the mark and the logo in its in-app top bar and sign-in screens.
  const PUB = path.join(__dirname, '../../../crm/public/images');
  fs.writeFileSync(path.join(PUB, 'siam-mark.svg'), svgs.mark);
  fs.writeFileSync(path.join(PUB, 'siam-logo.svg'), svgs.logo);

  // PNGs for capacitor-assets.
  const onSquare = async (svg, size, frac, bg) => {
    const art = await sharp(Buffer.from(svg), { density: 600 }).resize({ width: Math.round(size * frac), height: Math.round(size * frac), fit: 'inside' }).png().toBuffer();
    return sharp({ create: { width: size, height: size, channels: 4, background: bg } })
      .composite([{ input: art, gravity: 'centre' }]).png();
  };
  // The mark fills most of the icon: Android shows only the middle two-thirds of an adaptive icon and also insets
  // the foreground, so a smaller mark looks tiny on the home screen.
  await (await onSquare(svgs.mark, 1024, 0.90, '#ffffff')).toFile(path.join(OUT, 'icon-only.png'));
  await (await onSquare(svgs.mark, 1024, 0.85, { r: 0, g: 0, b: 0, alpha: 0 })).toFile(path.join(OUT, 'icon-foreground.png'));
  await sharp({ create: { width: 1024, height: 1024, channels: 4, background: '#ffffff' } }).png().toFile(path.join(OUT, 'icon-background.png'));
  await (await onSquare(svgs.logo, 2732, 0.40, '#ffffff')).toFile(path.join(OUT, 'splash.png'));
  await (await onSquare(svgs.logo, 2732, 0.40, '#ffffff')).toFile(path.join(OUT, 'splash-dark.png'));
  console.log('PNGs written to assets/');
})().catch((e) => { console.error(e); process.exit(1); });
