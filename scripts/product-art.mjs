// Share pictures (1200x630) from the renders made by product-art.py, for the first colour of every model, signed with APP_NAME.
//   PLAYWRIGHT_PATH=/path/to/node_modules/playwright node --env-file=.env scripts/product-art.mjs [slug ...]
import { existsSync, mkdirSync, readFileSync } from 'node:fs';
import { createRequire } from 'node:module';

const { chromium } = createRequire(import.meta.url)(process.env.PLAYWRIGHT_PATH ?? 'playwright');
const { models } = JSON.parse(readFileSync(new URL('product-art.json', import.meta.url), 'utf8'));
const dir = new URL('../public/images/products/', import.meta.url);
const only = process.argv.slice(2);
const shop = (process.env.APP_NAME || 'phuonghihi').replaceAll('&', '&amp;').replaceAll('<', '&lt;');

mkdirSync(new URL('og/', dir), { recursive: true });
const browser = await chromium.launch();
const page = await browser.newPage({ viewport: { width: 1200, height: 630 } });
for (const [slug, { name }] of Object.entries(models)) {
  const picture = new URL(slug + '.webp', dir);
  if (only.length && !only.includes(slug)) continue;
  if (!existsSync(picture)) { console.log('no picture yet:', slug); continue; }
  await page.setContent(`<style>
    body { margin: 0; width: 1200px; height: 630px; overflow: hidden; background: linear-gradient(115deg, #fff, #eef2f6); font-family: 'Segoe UI', Arial, sans-serif; color: #0B4174 }
    img { position: absolute; right: 36px; top: -22px; width: 670px }
    h1 { position: absolute; left: 76px; top: 0; bottom: 40px; width: 440px; margin: auto; height: fit-content; font-size: 76px; line-height: 1.08; font-weight: 700; letter-spacing: -.02em }
    p { position: absolute; left: 80px; bottom: 56px; width: 440px; margin: 0; font-size: 34px; font-weight: 700 }
  </style><img src="data:image/webp;base64,${readFileSync(picture).toString('base64')}"><h1>${name.replace(' ', '<br>')}</h1><p>${shop}</p>`);
  await page.waitForFunction(() => document.images[0].complete);
  await page.screenshot({ path: decodeURIComponent(new URL(`og/${slug}.jpg`, dir).pathname).replace(/^\/(?=\w:)/, ''), type: 'jpeg', quality: 84 });
}
await browser.close();
