// Draws the article covers (public/images/posts/*.jpg, 1200x675) around our own product renders,
// plus favicon.ico, apple-touch-icon.png and the default share picture og-default.png from logo-icon.svg and APP_NAME.
//   PLAYWRIGHT_PATH=/path/to/node_modules/playwright node --env-file=.env scripts/post-covers.mjs [part of a file name | icons]
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { fileURLToPath } from 'node:url';

const { chromium } = createRequire(import.meta.url)(process.env.PLAYWRIGHT_PATH ?? 'playwright');
const root = fileURLToPath(new URL('../', import.meta.url));
const { models } = JSON.parse(readFileSync(root + 'scripts/product-art.json', 'utf8'));
const b64 = (file, type) => `data:${type};base64,${readFileSync(root + file).toString('base64')}`;

const NAVY = '#0B4174', CORAL = '#FF6B4A', INK = '#16324f', MUTE = '#c9d6e4', GREEN = '#22a06b', AMBER = '#f5b13d';

// ---- pieces ----
const g = (x, y, inner, rot = 0, s = 1) => `<g transform="translate(${x} ${y}) rotate(${rot}) scale(${s})">${inner}</g>`;
const rect = (x, y, w, h, r, fill, more = '') => `<rect x="${x}" y="${y}" width="${w}" height="${h}" rx="${r}" fill="${fill}" ${more}/>`;
const circle = (x, y, r, fill, more = '') => `<circle cx="${x}" cy="${y}" r="${r}" fill="${fill}" ${more}/>`;
const path = (d, fill, more = '') => `<path d="${d}" fill="${fill}" ${more}/>`;
const line = (d, color, w, more = '') => `<path d="${d}" fill="none" stroke="${color}" stroke-width="${w}" stroke-linecap="round" stroke-linejoin="round" ${more}/>`;
const text = (x, y, s, size, fill = INK, more = '') => `<text x="${x}" y="${y}" font-size="${size}" fill="${fill}" text-anchor="middle" ${more}>${s}</text>`;
const lift = (inner) => `<g filter="url(#lift)">${inner}</g>`;
const card = (x, y, w, h, inner, rot = 0, fill = '#fff', r = 26) => g(x, y, lift(rect(0, 0, w, h, r, fill)) + inner, rot);
const bars = (x, y, widths, color = MUTE, gap = 30) => widths.map((w, i) => rect(x, y + i * gap, w, 12, 6, color)).join('');

const ICONS = {
  check: '<path d="M5 12.5l4.5 4.5L19 7.5"/>',
  cross: '<path d="M6.5 6.5l11 11M17.5 6.5l-11 11"/>',
  camera: '<path d="M5.5 8H8l1.5-2.5h5L16 8h2.5a2 2 0 012 2v7a2 2 0 01-2 2h-13a2 2 0 01-2-2v-7a2 2 0 012-2z"/><circle cx="12" cy="13.2" r="3.3"/>',
  battery: '<rect x="2" y="7" width="17" height="10" rx="2.8"/><path d="M22 10.7v2.6M5.5 10.5v3M9 10.5v3"/>',
  screen: '<rect x="6" y="2" width="12" height="20" rx="3"/><path d="M10.5 19h3"/>',
  photo: '<rect x="3" y="4" width="18" height="16" rx="3"/><circle cx="8.5" cy="9.5" r="1.6"/><path d="M4 18l5.5-5.5 4 4 3-3L21 17"/>',
  chat: '<path d="M6 4.5h12a2.5 2.5 0 012.5 2.5v7a2.5 2.5 0 01-2.5 2.5h-7L6.5 20v-3.5H6A2.5 2.5 0 013.5 14V7A2.5 2.5 0 016 4.5z"/>',
  music: '<path d="M9 17.5V5.5L20 3.5v12"/><circle cx="6.5" cy="17.5" r="2.5"/><circle cx="17.5" cy="15.5" r="2.5"/>',
  user: '<circle cx="12" cy="8" r="4"/><path d="M4.5 20.5c0-4.2 3.3-6.5 7.5-6.5s7.5 2.3 7.5 6.5"/>',
  up: '<path d="M12 19.5v-15M6 10.5l6-6 6 6"/>',
  bolt: '<path d="M13 2.5L5.5 13.5h6L10.5 21.5l8-11h-6z"/>',
  chip: '<rect x="6.5" y="6.5" width="11" height="11" rx="2.5"/><path d="M10 3v3.5M14 3v3.5M10 17.5V21M14 17.5V21M3 10h3.5M3 14h3.5M17.5 10H21M17.5 14H21"/>',
  barcode: '<path d="M4 5.5v13M8 5.5v13M11 5.5v13M15.5 5.5v13M20 5.5v13"/>',
  sun: '<circle cx="12" cy="12" r="4"/><path d="M12 2.5v2M12 19.5v2M2.5 12h2M19.5 12h2M5.3 5.3l1.4 1.4M17.3 17.3l1.4 1.4M5.3 18.7l1.4-1.4M17.3 6.7l1.4-1.4"/>',
  heart: '<path d="M12 20S4 15 4 9.3A4.3 4.3 0 0112 7a4.3 4.3 0 018 2.3C20 15 12 20 12 20z"/>',
};
/** Icon centred on x,y. */
const icon = (name, x, y, size, color = NAVY, w = 2) => `<g transform="translate(${x - size / 2} ${y - size / 2}) scale(${size / 24})" fill="none" stroke="${color}" stroke-width="${w}" stroke-linecap="round" stroke-linejoin="round">${ICONS[name]}</g>`;
const badge = (x, y, r, name, fill = CORAL, color = '#fff') => lift(circle(x, y, r, fill)) + icon(name, x, y, r * 1.15, color, 2.4);
const tile = (x, y, s, name, fill = '#fff', color = NAVY, rot = 0) => g(x, y, lift(rect(-s / 2, -s / 2, s, s, s * 0.26, fill)) + icon(name, 0, 0, s * 0.56, color), rot);
const pill = (x, y, s, fill = NAVY, color = '#fff', size = 30) => { const w = s.length * size * 0.6 + size * 1.5; return lift(rect(x - w / 2, y - size, w, size * 2, size, fill)) + text(x, y + size * 0.36, s, size, color); };

const shield = (x, y, s) => g(x, y, lift(path('M0-150L125-105V10C125 85 70 130 0 160-70 130-125 85-125 10V-105Z', 'url(#navy)', 'stroke="#fff" stroke-width="12" stroke-linejoin="round"')) + path('M0-144V153C-66 125-119 82-119 10V-101Z', '#fff', 'fill-opacity=".14"'), 0, s);
const coin = (x, y, r) => lift(circle(x, y + r * 0.1, r, '#d98f1f') + circle(x, y, r, 'url(#gold)')) + circle(x, y, r * 0.78, 'none', 'stroke="#d98f1f" stroke-opacity=".6" stroke-width="3"') + text(x, y + r * 0.34, '₫', r, '#8a5208');
const magnifier = (x, y, r, rot = -40) => g(x, y, lift(rect(-r * 0.15, r * 1.02, r * 0.3, r * 1.15, r * 0.15, NAVY) + circle(0, 0, r, 'none', `stroke="${NAVY}" stroke-width="${r * 0.17}"`)) + circle(0, 0, r * 0.92, '#dff0ff', 'fill-opacity=".35"') + line(`M${-r * 0.6} ${-r * 0.3}A${r * 0.68} ${r * 0.68} 0 01${-r * 0.1} ${-r * 0.67}`, '#fff', r * 0.09), rot);
const padlock = (x, y, s) => g(x, y, lift(line('M-42 0V-52a42 42 0 0184 0V0', '#8fa3b8', 22) + rect(-75, -10, 150, 120, 26, 'url(#coral)')) + circle(0, 42, 15, '#fff') + rect(-6, 45, 12, 34, 6, '#fff'), 0, s);
const cloud = (x, y, s) => g(x, y, lift(path('M-130 90a75 75 0 01-12-149A108 108 0 0170-84 92 92 0 11112 90Z', 'url(#white)')), 0, s);
const tag = (x, y, s, rot, inner) => g(x, y, lift(path('M-60-90L0-140 60-90V110a20 20 0 01-20 20H-40a20 20 0 01-20-20Z', 'url(#coral)')) + circle(0, -92, 12, '#fff') + inner, rot, s);
const bank = (x, y, w, rot = 0, fill = 'url(#navy)') => g(x, y, lift(rect(0, 0, w, w * 0.63, w * 0.06, fill)) + path(`M${w * 0.5} 0Q${w * 0.55} ${w * 0.45} ${w} ${w * 0.5}V${w * 0.06}Q${w} 0 ${w * 0.94} 0Z`, '#fff', 'fill-opacity=".1"') + rect(w * 0.08, w * 0.2, w * 0.14, w * 0.11, w * 0.02, 'url(#gold)') + text(w * 0.08, w * 0.45, '••••  ••••  ••••', w * 0.075, '#fff', 'style="text-anchor:start"') + rect(w * 0.08, w * 0.52, w * 0.3, w * 0.03, w * 0.015, '#fff', 'fill-opacity=".6"'), rot);
const cardboard = (x, y, w, h) => lift(rect(x, y, w, h, 8, 'url(#box)')) + rect(x + w * 0.42, y, w * 0.16, h, 0, '#f0d3a6', 'fill-opacity=".75"');
const spark = (x, y, r, color = '#fff') => path(`M${x} ${y - r}Q${x} ${y} ${x + r} ${y}Q${x} ${y} ${x} ${y + r}Q${x} ${y} ${x - r} ${y}Q${x} ${y} ${x} ${y - r}Z`, color);

// Outline of the front phone in a render, from the camera set up in product-art.py (mm; the render shows 186 x 186).
const FRAME = 186, YAW = (17 * Math.PI) / 180, FAR = 1050, UP = 70, SHIFT = 0.022;
const outline = ({ w, h, r }) => {
  const pts = [];
  for (const z of [-3.6, 3.6]) for (const [sx, sy, from] of [[1, 1, 0], [-1, 1, 90], [-1, -1, 180], [1, -1, 270]]) for (let a = from; a <= from + 90; a += 6) {
    const t = (a * Math.PI) / 180, u = sx * (w / 2 - r) + r * Math.cos(t), v = sy * (h / 2 - r) + r * Math.sin(t);
    const depth = FAR / (FAR - 14 + u * Math.sin(YAW) - z * Math.cos(YAW));
    pts.push([FRAME / 2 + (w * 0.435 + u * Math.cos(YAW) + z * Math.sin(YAW)) * depth, FRAME / 2 - ((v - UP) * depth + UP - SHIFT * FRAME)]);
  }
  pts.sort((p, q) => p[0] - q[0] || p[1] - q[1]);
  const half = (list) => list.reduce((o, p) => { while (o.length > 1 && (o.at(-1)[0] - o.at(-2)[0]) * (p[1] - o.at(-2)[1]) <= (o.at(-1)[1] - o.at(-2)[1]) * (p[0] - o.at(-2)[0])) o.pop(); o.push(p); return o; }, []);
  return [...half(pts), ...half(pts.reverse())].map((p) => p.map((v) => v.toFixed(2)).join(' ')).join(' ');
};
/** A render with its body height h centred on x,y: 'pair' = back and front view, 'front' = the front view cut out. */
const phone = (slug, color, view, x, y, h, rot = 0) => {
  const m = models[slug], dx = view === 'front' ? m.w * 0.435 : 0;
  const img = `<image width="${FRAME}" height="${FRAME}" href="${b64(`public/images/products/${slug}/${color}.webp`, 'image/webp')}"/>`;
  return g(x, y, g(-FRAME / 2 - dx, -FRAME * (0.5 + SHIFT), view === 'front' ? `<clipPath id="${slug}"><polygon points="${outline(m)}"/></clipPath><g filter="url(#lift-mm)"><g clip-path="url(#${slug})">${img}</g></g>` : img), rot, h / m.h);
};

/** Background: two-tone gradient and one big disc. */
const bg = (a, b, dx = 760, dy = 330, r = 300) => `<linearGradient id="bg" x2="1" y2="1"><stop stop-color="${a}"/><stop offset="1" stop-color="${b}"/></linearGradient>`
  + rect(0, 0, 1200, 675, 0, 'url(#bg)') + circle(dx, dy, r, '#fff', 'fill-opacity=".75"');

// ---- one scene per article ----
const covers = {
  'nen-mua-iphone-nao-2026': () => bg('#e4effa', '#bcd8f1', 700, 300, 330)
    + [['iphone-13', 'xanh-luc-bao'], ['iphone-15', 'hong-pastel'], ['iphone-16', 'xanh-luu-ly-ultramarine'], ['iphone-16-pro', 'titan-sa-mac-desert']].map(([s, c], i) => {
      const x = 174 + i * 284, top = 570 - i * 45;
      return lift(rect(x - 132, top, 264, 300, 18, i === 2 ? 'url(#coral)' : 'url(#white)')) + phone(s, c, 'pair', x, top - 137, 280);
    }).join('') + badge(860, 160, 36, 'check'),

  'cach-kiem-tra-iphone-chinh-hang': () => bg('#e3f5ec', '#b9e3d0', 420, 350, 290)
    + phone('iphone-15-pro', 'titan-tu-nhien', 'pair', 345, 365, 500)
    + card(630, 110, 430, 190, text(70, 58, 'IMEI', 30) + [0, 14, 22, 40, 50, 66, 74, 92, 100, 122, 132, 144, 162, 172, 190, 198, 214, 232, 240, 258, 270, 280, 298, 312, 322, 340, 352].map((v, i) => rect(35 + v, 82, i % 3 ? 5 : 9, 74, 0, INK)).join(''), 3)
    + card(600, 345, 430, 250, [0, 1, 2].map((i) => circle(60, 62 + i * 64, 21, GREEN) + icon('check', 60, 62 + i * 64, 28, '#fff', 3) + bars(100, 56 + i * 64, [[250, 190, 220][i]])).join(''), -2)
    + magnifier(960, 300, 105),

  'cach-kiem-tra-pin-iphone': () => {
    const arc = (a, b, color) => { const p = (d) => { const t = (d * Math.PI) / 180; return `${(790 + 215 * Math.cos(t)).toFixed(1)} ${(385 + 215 * Math.sin(t)).toFixed(1)}`; }; return line(`M${p(a)}A215 215 0 01${p(b)}`, color, 46); };
    return bg('#fff4e6', '#ffdcb8', 790, 360, 320)
      + phone('iphone-13', 'xanh-luc-bao', 'front', 330, 365, 530, -6)
      + lift(arc(180, 228, '#ef5b4c') + arc(244, 282, AMBER) + arc(298, 360, GREEN))
      + g(790, 385, line('M0 0L0-150', NAVY, 16) + circle(0, 0, 26, NAVY), 40)
      + card(610, 455, 360, 120, text(180, 48, 'Dung lượng tối đa', 26, '#5b7086') + rect(40, 70, 280, 20, 10, '#e3eaf2') + rect(40, 70, 240, 20, 10, GREEN));
  },

  'nen-chon-iphone-pro-hay-ban-thuong': () => rect(0, 0, 1200, 675, 0, '#dce9f7') + path('M660 0H1200V675H540Z', NAVY) + circle(300, 360, 260, '#fff', 'fill-opacity=".7"') + circle(900, 340, 270, '#1b5b98', 'fill-opacity=".8"')
    + phone('iphone-16', 'xanh-luu-ly-ultramarine', 'pair', 290, 345, 430) + phone('iphone-16-pro', 'titan-sa-mac-desert', 'pair', 910, 340, 449)
    + pill(290, 615, 'Bản thường', '#fff', NAVY) + pill(910, 615, 'Pro', CORAL)
    + lift(circle(600, 337, 58, '#fff')) + text(600, 349, 'hay', 36, NAVY),

  'mua-iphone-tra-gop-can-giay-to-gi': () => bg('#efeafb', '#d3c8f3', 640, 340, 310)
    + phone('iphone-15', 'xanh-duong', 'pair', 930, 335, 500)
    + card(440, 60, 330, 450, bars(40, 50, [150], NAVY) + [0, 1, 2, 3].map((i) => rect(40, 105 + i * 72, 40, 40, 12, i < 3 ? GREEN : '#e3eaf2') + (i < 3 ? icon('check', 60, 125 + i * 72, 28, '#fff', 3) : '') + bars(100, 110 + i * 72, [180, 120], MUTE, 20)).join(''), -3)
    + card(80, 396, 440, 262, path('M0 62V26A26 26 0 0126 0H414A26 26 0 01440 26V62Z', 'url(#coral)') + text(220, 42, 'CĂN CƯỚC', 27, '#fff') + rect(34, 92, 116, 144, 16, '#dce9f7') + circle(92, 145, 27, '#7fa3c7') + path('M46 236c0-38 20-54 46-54s46 16 46 54Z', '#7fa3c7') + bars(180, 104, [210, 160, 190, 120], MUTE, 34), -6)
    + coin(720, 540, 56),

  'thu-cu-doi-moi-iphone-dinh-gia-the-nao': () => bg('#e2f4f6', '#a9dbe0', 600, 345, 290)
    + phone('iphone-11', 'den', 'pair', 225, 390, 400) + phone('iphone-16-pro', 'titan-sa-mac-desert', 'pair', 965, 350, 480)
    + g(592, 340, g(-600, -340, lift(line('M480 250A150 150 0 01720 250', CORAL, 26) + path('M752 292L748 212 682 262Z', CORAL) + line('M720 430A150 150 0 01480 430', NAVY, 26) + path('M448 388L452 468 518 418Z', NAVY))), 0, 0.88)
    + coin(592, 340, 62)
    + tag(415, 535, 0.8, 14, text(0, 45, '?', 110, '#fff')) + spark(715, 110, 30),

  'iphone-cu-co-nen-mua-khong': () => bg('#e9eef5', '#c3d0e0', 600, 345, 320)
    + circle(600, 345, 285, 'none', `stroke="${NAVY}" stroke-opacity=".3" stroke-width="4" stroke-dasharray="4 16" stroke-linecap="round"`)
    + phone('iphone-13', 'xanh-luc-bao', 'pair', 600, 325, 480)
    + [['barcode', 285, 215], ['battery', 285, 455], ['chip', 600, 595], ['camera', 915, 455], ['screen', 915, 215]].map(([n, x, y], i) => tile(x, y, 118, n) + lift(circle(x + 52, y - 52, 24, CORAL)) + text(x + 52, y - 43, i + 1, 26, '#fff')).join(''),

  'iphone-128gb-hay-256gb': () => {
    const tank = (x, y, cols, label) => { const w = cols * 92 + 26; return lift(rect(x, y, w, 394, 34, '#fff', 'fill-opacity=".72"')) + Array.from({ length: cols * 4 }, (_, i) => { const c = i % cols, r = 3 - Math.floor(i / cols), on = i < 8; return rect(x + 19 + c * 92, y + 19 + r * 92, 80, 80, 20, on ? ['url(#navy)', 'url(#coral)', '#4f9bd9', AMBER][(i + r) % 4] : '#dfe6f2', on ? '' : 'fill-opacity=".8"') + (on ? icon(['photo', 'camera', 'chat', 'music'][(i + r) % 4], x + 59 + c * 92, y + 59 + r * 92, 44, '#fff') : ''); }).join('') + pill(x + w / 2, y + 440, label, NAVY, '#fff', 32); };
    return bg('#eef0fd', '#c5cdf6', 720, 320, 320) + phone('iphone-16', 'xanh-luu-ly-ultramarine', 'front', 265, 380, 500, -6) + tank(455, 100, 2, '128GB') + tank(710, 100, 4, '256GB');
  },

  'cach-chuyen-du-lieu-tu-iphone-cu-sang-iphone-moi': () => bg('#dff0ff', '#9ccaf0', 600, 420, 330)
    + phone('iphone-12', 'trang', 'front', 280, 390, 480) + phone('iphone-16-pro', 'titan-tu-nhien', 'front', 920, 370, 530)
    + line('M400 330Q600 130 790 300', '#fff', 10, 'stroke-dasharray="2 24"') + line('M400 480Q600 330 790 450', '#fff', 10, 'stroke-dasharray="2 24"')
    + tile(455, 270, 92, 'photo', 'url(#coral)', '#fff', -12) + tile(600, 215, 104, 'chat', '#fff', NAVY, 4) + tile(735, 262, 92, 'user', 'url(#navy)', '#fff', 12)
    + tile(520, 430, 84, 'music', '#fff', CORAL, -6) + tile(675, 420, 84, 'camera', AMBER, '#fff', 8)
    + badge(600, 560, 44, 'up', GREEN).replace('<g transform="translate', '<g transform="rotate(90 600 560) translate'),

  'mua-iphone-cho-hoc-sinh-sinh-vien': () => {
    const book = (x, y, w, h, fill) => lift(rect(x, y, w, h, 12, fill)) + rect(x + w - 34, y + 9, 34, h - 18, 0, '#fdfaf2') + rect(x + 40, y, 16, h, 0, '#fff', 'fill-opacity=".35"');
    return bg('#fff8dc', '#ffe08f', 620, 300, 290)
      + phone('iphone-13', 'starlight', 'pair', 640, 275, 400)
      + book(330, 480, 580, 62, 'url(#navy)') + book(380, 542, 560, 56, 'url(#coral)') + book(310, 598, 620, 66, '#3a9f8c')
      + g(862, 88, lift(path('M0-62L130 0 0 62-130 0Z', NAVY) + path('M-70 27V84Q0 122 70 84V27L0 60Z', '#0a3560')) + line('M0 0L104 18V84', AMBER, 7) + circle(104, 94, 13, AMBER), 10, 0.95)
      + coin(1010, 590, 50) + coin(1010, 552, 50) + coin(1010, 514, 50)
      + g(190, 480, lift(rect(-16, -120, 32, 220, 4, AMBER) + path('M-16 100L0 142 16 100Z', '#f3d9b5') + rect(-16, -142, 32, 30, 8, CORAL)), 18);
  },

  'iphone-pro-max-co-dang-tien-hon-pro': () => {
    const k = 545 / 163, a = 149.6 * k, floor = 625, dim = (x, top, label) => line(`M${x} ${top}V${floor}M${x - 16} ${top}h32M${x - 16} ${floor}h32`, NAVY, 5) + pill(x, (top + floor) / 2, label, '#fff', NAVY, 24);
    return bg('#eef1f5', '#c9d3de', 620, 340, 320)
      + phone('iphone-16-pro', 'titan-trang', 'front', 430, floor - a / 2, a) + phone('iphone-16-pro-max', 'titan-sa-mac-desert', 'front', 780, floor - 545 / 2, 545)
      + dim(230, floor - a, '6,3 inch') + dim(1000, floor - 545, '6,9 inch');
  },

  'iphone-hao-pin-cach-tiet-kiem-pin': () => bg('#ffe9e3', '#ffb7a4', 480, 360, 270)
    + phone('iphone-14', 'xanh-duong', 'front', 300, 370, 520, -8)
    + g(470, 130, lift(rect(0, 0, 560, 240, 56, '#fff') + rect(572, 78, 28, 84, 14, '#fff')) + rect(20, 20, 520, 200, 40, '#e8edf3') + rect(20, 20, 118, 200, 40, 'url(#coral)') + icon('bolt', 280, 120, 130, NAVY, 1.7), 5)
    + card(520, 440, 500, 124, icon('battery', 66, 62, 56, AMBER) + `<text x="112" y="71" font-size="25" fill="${INK}">Nguồn điện thấp</text>` + rect(375, 34, 96, 56, 28, GREEN) + circle(443, 62, 23, '#fff'), -3),

  'tra-gop-the-tin-dung-hay-cong-ty-tai-chinh': () => bg('#fff0ea', '#ffd0c0', 600, 340, 300)
    + card(745, 110, 320, 440, bars(40, 50, [160], NAVY) + bars(40, 105, [240, 240, 200, 240, 150], MUTE, 32) + line('M78 335c20-50 40-40 36-8s20 10 34-8 14 26 40 2 24 8 50-2', NAVY, 6) + rect(40, 366, 240, 4, 2, MUTE), 6)
    + g(985, 440, lift(rect(-14, -170, 28, 200, 14, 'url(#coral)') + path('M-14 26L0 66 14 26Z', NAVY)), 32)
    + bank(110, 240, 430, -8) + bank(150, 350, 430, -3, 'url(#coral)')
    + phone('iphone-15-pro', 'titan-xanh', 'front', 625, 345, 540, 2),

  'cach-sao-luu-iphone': () => bg('#d9ecff', '#8fc1ee', 300, 420, 260)
    + phone('iphone-16', 'xanh-mong-ket-teal', 'front', 300, 375, 520, -6)
    + cloud(740, 220, 1.2) + g(780, 222, line('M0 62V-62M-50-14L0-64 50-14', CORAL, 26))
    + line('M430 400Q560 420 640 345', '#fff', 10, 'stroke-dasharray="2 24"')
    + g(790, 500, lift(rect(-190, -130, 380, 230, 22, '#22364c') + path('M-240 100H240L215 132H-215Z', '#dfe7ef')) + rect(-174, -114, 348, 198, 10, '#eaf3fc') + rect(-120, -12, 240, 24, 12, '#c8d8e8') + rect(-120, -12, 240, 24, 12, GREEN) + icon('check', 0, 48, 44, GREEN, 3) + bars(-60, -60, [120], NAVY))
    + tile(520, 460, 82, 'photo', '#fff', CORAL, -8),

  'bang-gia-iphone': () => bg('#ffeedd', '#ffc9a0', 520, 340, 300)
    + card(250, 70, 560, 540, [['iphone-13', 'xanh-luc-bao'], ['iphone-15', 'hong-pastel'], ['iphone-16', 'xanh-mong-ket-teal'], ['iphone-16-pro', 'titan-tu-nhien']].map(([s, c], i) => (i ? rect(34, 135 * i, 492, 2, 1, '#e8eef5') : '') + phone(s, c, 'pair', 88, 66 + i * 135, 112) + bars(150, 48 + i * 135, [[170, 190, 150, 210][i], 110], MUTE, 28) + rect(405, 46 + i * 135, 115, 44, 22, i % 2 ? '#dce9f7' : '#ffe1d9') + rect(425, 62 + i * 135, 75, 12, 6, i % 2 ? NAVY : CORAL)).join(''))
    + tag(930, 330, 1.9, 14, text(0, 55, '₫', 120, '#fff')),

  'iphone-chinh-hang-va-xach-tay-khac-nhau-the-nao': () => rect(0, 0, 1200, 675, 0, '#e1f3ea') + path('M660 0H1200V675H540Z', '#ffe3c4') + circle(320, 370, 240, '#fff', 'fill-opacity=".7"') + circle(890, 370, 240, '#fff', 'fill-opacity=".6"')
    + phone('iphone-15', 'xanh-duong', 'front', 260, 350, 460, -6) + shield(440, 420, 0.95) + icon('check', 440, 420, 150, '#fff', 2.6) + pill(330, 620, 'VN/A', NAVY)
    + g(930, 430, lift(line('M-60-135V-205H60V-135', '#8a5a2b', 20) + rect(-165, -140, 330, 280, 34, 'url(#box)')) + rect(-105, -140, 26, 280, 0, '#a8672f') + rect(79, -140, 26, 280, 0, '#a8672f'))
    + phone('iphone-15', 'xanh-duong', 'front', 760, 380, 440, 7)
    + g(1030, 165, lift(path('M108 48V24L12-36V-102a18 18 0 00-36 0V-36L-120 24V48L-24 18V84L-48 102V120L-6 108 36 120V102L12 84V18Z', NAVY)), 58, 0.72)
    + pill(900, 620, 'LL/A', CORAL),

  'face-id-khong-hoat-dong': () => bg('#ece8fb', '#bdb1ee', 800, 340, 285)
    + path('M430 150L740 60V610Z', '#fff', 'fill-opacity=".45"') + circle(800, 340, 285, '#f7f5fe')
    + phone('iphone-14-pro', 'deep-purple', 'front', 330, 360, 550, -5)
    + g(800, 340, path('M-190 235C-180 130-100 105-50 88H50C100 105 180 130 190 235Z', '#4f9bd9') + rect(-46, 40, 92, 86, 40, '#eab08a') + `<ellipse cy="-30" rx="105" ry="132" fill="#f7c9a8"/>` + path('M-112-20C-130-150-70-190 0-190S130-150 112-20C100-80 80-100 40-108-20-96-90-100-112-20Z', '#3a2a24') + circle(-40, -28, 9, INK) + circle(40, -28, 9, INK) + line('M-26 42Q0 58 26 42', '#b8664a', 7) + line('M0-14V12', '#d99a75', 6)
      + [-60, -20, 20, 60].flatMap((x) => [-70, -30, 10, 50].map((y) => circle(x, y, 4, '#fff', 'fill-opacity=".85"'))).join('')
      + line('M-170-160V-215H-115M115-215H170V-160M170 110V165H115M-115 165H-170V110', CORAL, 16))
    + lift(circle(1010, 520, 54, AMBER)) + text(1010, 545, '!', 72, '#fff'),

  'mua-iphone-lam-qua-tang': () => bg('#ffe6ec', '#ffb3c4', 600, 320, 300)
    + phone('iphone-16', 'xanh-mong-ket-teal', 'pair', 600, 255, 440)
    + lift(rect(340, 390, 520, 260, 18, 'url(#navy)')) + lift(rect(318, 352, 564, 76, 16, '#11528f')) + rect(562, 352, 76, 298, 0, 'url(#coral)')
    + g(600, 352, lift(path('M0 0C-40-90-150-90-140-30-134 14-50 10 0 0Z', CORAL) + path('M0 0C40-90 150-90 140-30 134 14 50 10 0 0Z', CORAL) + rect(-26, -30, 52, 44, 16, '#e5502f')))
    + tile(960, 210, 96, 'heart', '#fff', CORAL, 12) + spark(250, 260, 34) + spark(300, 330, 18) + spark(1010, 380, 26),

  'cach-kiem-tra-iphone-khoa-mang': () => bg('#dcf5f0', '#93d8cb', 480, 350, 280)
    + phone('iphone-12', 'xanh-duong', 'pair', 890, 340, 500)
    + g(370, 360, lift(path('M-150-190H80L160-110V170a28 28 0 01-28 28H-150a28 28 0 01-28-28V-162a28 28 0 0128-28Z', '#fff')) + rect(-100, -70, 190, 200, 30, 'url(#gold)') + line('M-100-5H-40M-100 65H-40M90-5H30M90 65H30M-40-70V130M30-70V130', '#b77a1c', 5) + text(-90, -118, 'SIM', 46, NAVY), -8)
    + padlock(530, 460, 1.15),

  'chon-iphone-ngan-sach-hep-man-hinh-camera-hay-pin': () => {
    const loupe = (x, y, r, inner) => lift(circle(x, y, r + 14, '#fff')) + `<clipPath id="c${x}"><circle cx="${x}" cy="${y}" r="${r}"/></clipPath><g clip-path="url(#c${x})">${circle(x, y, r, '#dce9f7')}${inner}</g>`;
    return bg('#e6edf8', '#b5c8e6', 600, 760, 420)
      + loupe(230, 410, 165, phone('iphone-16-pro', 'titan-sa-mac-desert', 'front', 215, 760, 900, 10))
      + loupe(970, 410, 165, phone('iphone-16-pro', 'titan-sa-mac-desert', 'pair', 1265, 830, 1150))
      + loupe(600, 340, 205, g(600, 335, lift(rect(-82, -130, 164, 290, 36, NAVY) + rect(-32, -158, 64, 40, 12, NAVY)) + rect(-66, -114, 132, 258, 24, '#fff') + rect(-56, -44, 112, 178, 18, GREEN) + icon('bolt', 0, 45, 105, '#fff'), 8))
      + tile(95, 560, 84, 'screen') + tile(1105, 560, 84, 'camera') + tile(600, 575, 92, 'battery', 'url(#coral)', '#fff');
  },

  'chinh-sach-bao-hanh-iphone-tai-phuonghihi': () => bg('#e0edfa', '#a9cbec', 660, 330, 310)
    + shield(800, 320, 1.7) + icon('check', 820, 315, 230, '#fff', 2.6)
    + phone('iphone-16-pro', 'titan-trang', 'pair', 360, 355, 500) + pill(800, 605, '12 tháng', CORAL, '#fff', 34),

  'cach-xoa-sach-du-lieu-iphone-truoc-khi-ban': () => {
    // The phone breaks up into squares from left to right; Math.sin keeps the scatter the same on every run.
    const n = 24, gone = [], bits = [];
    for (let i = 0; i < 14; i++) for (let j = 0; j < 26; j++) {
      const x = 490 + i * n, y = 40 + j * n, chance = Math.abs(Math.sin(i * 12.9 + j * 78.2) * 43758.5) % 1;
      if (chance < i / 6) gone.push(rect(x, y, n, n, 0, '#000'));
      if (y > 85 && y < 590 && chance > 0.25 + i / 20) bits.push(rect(x + 40 + i * 14, y + (chance - 0.6) * 60, n - i, n - i, 4, ['#4a74c9', CORAL, '#9dbdf0', NAVY][Math.floor(chance * 97) % 4], `fill-opacity="${(1 - i / 16).toFixed(2)}"`));
    }
    return bg('#f0f1f4', '#cdd3dd', 480, 340, 290)
      + `<mask id="gone" maskUnits="userSpaceOnUse" x="0" y="0" width="1200" height="675">${rect(0, 0, 1200, 675, 0, '#fff')}${rect(586, 0, 614, 675, 0, '#000')}${gone.join('')}</mask><g mask="url(#gone)">${phone('iphone-15', 'hong-pastel', 'front', 450, 345, 560)}</g>` + bits.join('')
      + badge(1030, 345, 62, 'check', GREEN);
  },

  '5-loi-thuong-gap-khi-mua-iphone-lan-dau': () => bg('#fff1d6', '#ffcf7d', 640, 340, 310)
    + lift(text(330, 590, '5', 660, 'url(#coral)', 'style="font-weight:900"')) + phone('iphone-16', 'den', 'pair', 740, 345, 510)
    + g(1050, 530, lift(path('M0-78L88 74H-88Z', NAVY, `stroke="${NAVY}" stroke-width="26" stroke-linejoin="round"`)) + text(0, 58, '!', 110, '#fff')),

  'giao-hang-va-thanh-toan-tai-phuonghihi': () => bg('#e3f1ff', '#a5cff5', 500, 340, 300)
    + path('M250 400L330 330H730L810 400Z', '#b98546') + phone('iphone-15-pro', 'titan-trang', 'pair', 530, 265, 420)
    + cardboard(250, 400, 560, 235) + path('M250 400L190 465H330L390 400Z', '#e2b87c') + path('M810 400L870 465H730L670 400Z', '#e2b87c')
    + line('M850 590Q1010 600 985 470', NAVY, 8, 'stroke-dasharray="2 20"')
    + g(985, 300, lift(path('M0 150C-60 70-100 30-100-30A100 100 0 01100-30C100 30 60 70 0 150Z', 'url(#coral)')) + circle(0, -30, 42, '#fff'))
    + pill(530, 540, 'COD', NAVY, '#fff', 36) + coin(1050, 575, 54),

  // ---- defaults per topic ----
  'topic-tu-van': () => bg('#e4effa', '#b4d2ef', 620, 340, 300)
    + phone('iphone-16', 'xanh-mong-ket-teal', 'pair', 600, 340, 500)
    + g(240, 380, lift(path('M-130-90H130a30 30 0 0130 30V50a30 30 0 01-30 30H60L90 130 0 80H-130a30 30 0 01-30-30V-60a30 30 0 0130-30Z', '#fff')) + text(0, 48, '?', 130, CORAL))
    + g(960, 230, lift(path('M-130-90H130a30 30 0 0130 30V50a30 30 0 01-30 30H0L-90 130-60 80H-130a30 30 0 01-30-30V-60a30 30 0 0130-30Z', NAVY)) + icon('check', 0, -5, 130, '#fff', 2.6)),
  'topic-so-sanh': () => bg('#eceafc', '#c3bdf0', 600, 340, 310)
    + lift(rect(588, 130, 24, 440, 12, NAVY) + rect(470, 560, 260, 34, 17, NAVY)) + g(600, 150, lift(rect(-330, -11, 660, 22, 11, NAVY)) + circle(0, 0, 32, CORAL), 0)
    + line('M165 540V262L280 160 395 262V540M805 540V262L920 160 1035 262V540', NAVY, 4, 'stroke-opacity=".5"')
    + phone('iphone-15', 'hong-pastel', 'pair', 280, 402, 262) + phone('iphone-15-pro', 'titan-xanh', 'pair', 920, 402, 262)
    + lift(path('M165 540H395Q380 596 280 596T165 540Z', CORAL) + path('M805 540H1035Q1020 596 920 596T805 540Z', CORAL)),
  'topic-huong-dan': () => bg('#e3f5ec', '#aadcc6', 400, 350, 280)
    + phone('iphone-16', 'xanh-luu-ly-ultramarine', 'front', 390, 350, 560, -6)
    + [0, 1, 2].map((i) => card(600 + i * 30, 95 + i * 170, 430, 140, circle(72, 70, 38, i === 1 ? CORAL : NAVY) + text(72, 84, i + 1, 40, '#fff') + bars(140, 48, [[230, 190, 210][i], [150, 230, 120][i]], MUTE, 32))).join(''),
  'topic-tin-moi': () => bg('#ffece6', '#ffbfae', 700, 340, 300)
    + phone('iphone-16-pro', 'titan-sa-mac-desert', 'pair', 880, 345, 500)
    + g(370, 390, lift(rect(-34, 50, 62, 150, 26, '#0a3560') + path('M-150-62H-20L180-170V170L-20 62H-150a30 30 0 01-30-30V-32a30 30 0 0130-30Z', 'url(#navy)') + `<ellipse cx="180" rx="44" ry="172" fill="${CORAL}"/>`) + `<ellipse cx="184" rx="24" ry="120" fill="#c9452a"/>`, -14)
    + line('M600 180L635 138M555 135L567 82M505 128L493 82', '#fff', 14),
};

// ---- render ----
const grad = (id, a, b) => `<linearGradient id="${id}" x2="1" y2="1"><stop stop-color="${a}"/><stop offset="1" stop-color="${b}"/></linearGradient>`;
const defs = `<defs><filter id="lift" filterUnits="userSpaceOnUse" x="-1200" y="-1200" width="3600" height="3600"><feDropShadow dx="0" dy="14" stdDeviation="16" flood-color="#0b2545" flood-opacity=".24"/></filter>`
  + '<filter id="lift-mm" x="-30%" y="-30%" width="160%" height="170%"><feDropShadow dx="0" dy="3.5" stdDeviation="4.5" flood-color="#0b2545" flood-opacity=".3"/></filter>'
  + grad('navy', '#1f69ac', '#0a3a68') + grad('coral', '#ff8a6b', '#f4542f') + grad('gold', '#ffe08a', '#f0a92e') + grad('white', '#ffffff', '#e3edf7') + grad('box', '#dcae70', '#c58d4b') + '</defs>';
const css = ['latin', 'vietnamese'].map((s) => `@font-face{font-family:Inter;font-weight:100 900;src:url(${b64(`resources/fonts/inter-${s}.woff2`, 'font/woff2')});${s === 'vietnamese' ? 'unicode-range:U+0102-0103,U+0110-0111,U+0128-0129,U+0168-0169,U+01A0-01B0,U+0300-0301,U+0303-0304,U+0308-0309,U+0323,U+0329,U+1EA0-1EF9,U+20AB' : ''}}`).join('');

const out = root + 'public/images/posts/';
mkdirSync(out, { recursive: true });
const browser = await chromium.launch();
const page = await browser.newPage({ viewport: { width: 1200, height: 675 } });
for (const [name, draw] of Object.entries(covers)) {
  if (process.argv[2] && !name.includes(process.argv[2])) continue;
  await page.setContent(`<style>${css}*{margin:0}svg{display:block;font-family:Inter;font-weight:800}</style><svg xmlns="http://www.w3.org/2000/svg" width="1200" height="675" viewBox="0 0 1200 675">${defs}${draw()}</svg>`);
  await page.evaluate(() => document.fonts.ready);
  let q = 86, jpg;
  do jpg = await page.screenshot({ type: 'jpeg', quality: q }); while (jpg.length > 70_000 && (q -= 4) > 50);
  writeFileSync(out + name + '.jpg', jpg);
  console.log(name, q, Math.round(jpg.length / 1024) + ' KB');
}

// ---- icons and the default share picture ----
if (!process.argv[2] || process.argv[2] === 'icons') {
  const logo = b64('public/images/logo-icon.svg', 'image/svg+xml');
  const png = async (size, back) => {
    await page.setViewportSize({ width: size, height: size });
    await page.setContent(`<body style="margin:0;background:${back}"><img src="${logo}" width="${size}" height="${size}" style="display:block">`);
    return page.screenshot({ omitBackground: back === 'transparent' });
  };
  writeFileSync(root + 'public/apple-touch-icon.png', await png(180, NAVY));
  const sizes = [32, 16], pngs = [await png(32, 'transparent'), await png(16, 'transparent')];
  const head = Buffer.alloc(6 + 16 * sizes.length);
  head.writeUInt16LE(1, 2);
  head.writeUInt16LE(sizes.length, 4);
  let offset = head.length;
  sizes.forEach((size, i) => {
    const at = 6 + 16 * i;
    head.writeUInt8(size, at);
    head.writeUInt8(size, at + 1);
    head.writeUInt16LE(1, at + 4);
    head.writeUInt16LE(32, at + 6);
    head.writeUInt32LE(pngs[i].length, at + 8);
    head.writeUInt32LE(offset, at + 12);
    offset += pngs[i].length;
  });
  writeFileSync(root + 'public/favicon.ico', Buffer.concat([head, ...pngs]));

  // Only the logo and the shop name: no price or terms that could go out of date. Both sit in the middle
  // 630px so apps that crop the picture to a square keep them.
  await page.setViewportSize({ width: 1200, height: 630 });
  await page.setContent(`<style>${css}
    body { margin: 0; height: 630px; overflow: hidden; background: ${NAVY}; color: #fff; font: 800 120px/1.05 Inter; letter-spacing: -.035em; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 20px }
    i { position: absolute; box-sizing: border-box; border-radius: 999px }
    img { width: 380px; margin: -72px 0 -52px }
    h1 { margin: 0; max-width: 580px; font: inherit; text-align: center; text-wrap: balance }
  </style><i style="left:-190px;top:250px;width:420px;height:420px;border:96px solid #14528f"></i><i style="left:84px;top:-90px;width:96px;height:270px;background:${CORAL}"></i>
    <i style="right:-170px;top:-150px;width:420px;height:420px;border:96px solid #14528f"></i><i style="right:84px;bottom:-90px;width:96px;height:380px;background:#14528f"></i><img src="${logo}"><h1></h1>`);
  await page.evaluate(async (name) => {
    const h1 = document.querySelector('h1');
    h1.textContent = name;
    await document.fonts.ready;
    for (let size = 120; size > 40 && (h1.scrollWidth > 580 || h1.offsetHeight > 260); size -= 2) h1.style.fontSize = size + 'px';
  }, process.env.APP_NAME || 'phuonghihi');
  writeFileSync(root + 'public/images/og-default.png', await page.screenshot());
}
await browser.close();
