# Renders the product pictures from scripts/product-art.json (sizes in mm, y up, camera looks along -z).
#   blender -b --factory-startup -P scripts/product-art.py -- [slug[/colour] ...]
# No arguments = everything. Files that already exist are skipped; delete them to render again.
# ART_OUT = other output folder, ART_PX = other picture size, ART_SPP = other sample count (for quick tests).
import bpy, colorsys, json, math, os, shutil, sys, time
import numpy as np
from mathutils import Vector

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
OUT = os.environ.get('ART_OUT') or os.path.join(ROOT, 'public', 'images', 'products')
PX = int(os.environ.get('ART_PX', 1000))
SPP = int(os.environ.get('ART_SPP', 48))
FRAME = 186.0  # mm shown from top to bottom, the same for every model
YAW = math.radians(17)
THICK = {  # body thickness in mm
    '2g': 11.6, '3g': 12.3, '3gs': 12.3, '4': 9.3, '4s': 9.3, '5': 7.6, '5c': 9.0, '5s': 7.6, 'se-2016': 7.6,
    '6': 6.9, '6-plus': 7.1, '6s': 7.1, '6s-plus': 7.3, '7': 7.1, '7-plus': 7.3, '8': 7.3, '8-plus': 7.5,
    'x': 7.7, 'xs': 7.7, 'xs-max': 7.7, 'xr': 8.3, '11': 8.3, '11-pro': 8.1, '11-pro-max': 8.1,
    'se-2-2020': 7.3, 'se-3-2022': 7.3, '12': 7.4, '12-mini': 7.4, '12-pro': 7.4, '12-pro-max': 7.4,
    '13-mini': 7.65, '13': 7.65, '13-pro': 7.65, '13-pro-max': 7.65, '14': 7.8, '14-plus': 7.8, '14-pro': 7.85,
    '14-pro-max': 7.85, '15': 7.8, '15-plus': 7.8, '15-pro': 8.25, '15-pro-max': 8.25, '16': 7.8, '16-plus': 7.8,
    '16-pro': 8.25, '16-pro-max': 8.25,
}


# ---------- colour ----------
def srgb(h):
    return np.array([int(h[i:i + 2], 16) / 255 for i in (1, 3, 5)])

def lin(h):
    c = srgb(h)
    return np.where(c <= 0.04045, c / 12.92, ((c + 0.055) / 1.055) ** 2.4)

def mix(a, b, t):
    return lin(a) * (1 - t) + lin(b) * t


# ---------- materials ----------
def fill(p, base, metal=0.0, rough=0.4, coat=0.0, **inputs):
    vals = {'Base Color': (*(lin(base) if isinstance(base, str) else base), 1), 'Metallic': metal, 'Roughness': rough,
            'Coat Weight': coat, 'Coat Roughness': 0.025, 'Coat IOR': 1.36, **{k.replace('_', ' '): v for k, v in inputs.items()}}
    for k, v in vals.items():
        p.inputs[k].default_value = v

def material(name, base, **kw):
    m = bpy.data.materials.new(name)
    m.use_nodes = True
    fill(m.node_tree.nodes['Principled BSDF'], base, **kw)
    return m

def bands(m, axis, spans, base, **kw):
    """Second material where the object's x (0) or y (1) lies in one of the spans, with a fine dark joint around it."""
    N, L = m.node_tree.nodes, m.node_tree.links
    out = next(n for n in N if n.type == 'OUTPUT_MATERIAL')
    xyz = N.new('ShaderNodeSeparateXYZ')
    L.new(N.new('ShaderNodeTexCoord').outputs['Object'], xyz.inputs[0])
    joint, second = N.new('ShaderNodeBsdfPrincipled'), N.new('ShaderNodeBsdfPrincipled')
    fill(joint, [v * 0.35 for v in base], rough=0.6)
    fill(second, base, **kw)
    for shader, grow in ((joint, 0.09), (second, 0)):
        for lo, hi in spans:
            c, s = N.new('ShaderNodeMath'), N.new('ShaderNodeMixShader')
            c.operation = 'COMPARE'
            L.new(xyz.outputs[axis], c.inputs[0])
            c.inputs[1].default_value, c.inputs[2].default_value = (lo + hi) / 2, (hi - lo) / 2 + grow
            L.new(c.outputs[0], s.inputs[0]); L.new(out.inputs[0].links[0].from_socket, s.inputs[1])
            L.new(shader.outputs[0], s.inputs[2]); L.new(s.outputs[0], out.inputs[0])

def wallpaper(hexcolor):
    """Our own abstract wave picture in the hue of the phone."""
    h, s, v = colorsys.rgb_to_hsv(*srgb(hexcolor))
    if s < 0.13:
        h, s = 0.60, 0.62
    s = min(0.85, 0.45 + s * 0.6)
    col = lambda dh, sat, val: np.array(colorsys.hsv_to_rgb((h + dh) % 1, sat, val))
    away = (h - 0.72 + 0.5) % 1 - 0.5                   # dark parts lean towards violet, light parts away from it
    cool, warm = -0.22 * away, 0.10 * away
    W, H = 460, 1000
    x, y = np.meshgrid(np.linspace(0, 1, W), np.linspace(1, 0, H))
    up = y[..., None]
    img = col(cool, s, 0.30) * (1 - up) + col(cool, s * 0.9, 0.55) * up
    img = img + np.exp(-(((x - 0.75) / 0.5) ** 2 + ((y - 0.82) / 0.28) ** 2))[..., None] * col(warm, s * 0.6, 0.40)
    for i in range(7):
        t = i / 6
        edge = 0.80 - 0.115 * i + 0.075 * np.sin(2.6 * x + 0.75 * i) + 0.10 * (x - 0.5) * (1 - 1.6 * t)
        d = (edge - y)[..., None]                       # > 0 below the edge of the wave
        fade = np.exp(-np.clip(d, 0, 1) * 9)
        light = col(warm * (1 - 2 * t), s * (0.40 + 0.35 * t), 1.0 - 0.10 * t)
        deep = col(cool * (0.6 + 0.6 * t), min(1, s * 1.15), 0.62 - 0.26 * t)
        shade = 1 - 0.38 * np.exp(-np.clip(-d, 0, 1) * 26)   # the wave throws a shadow on the one behind
        a = np.clip(d * 700, 0, 1)
        img = img * shade * (1 - a) + (deep * (1 - fade) + light * fade) * a
    px = np.ones((H, W, 4), np.float32)
    px[..., :3] = np.clip(img[::-1], 0, 1)
    im = bpy.data.images.new('wallpaper', W, H)
    im.pixels.foreach_set(px.ravel())
    im.pack()
    return im

def screen_material(hexcolor, w, h):
    m = material('screen', '#030304', rough=0.05, Specular_IOR_Level=0.2)
    N, L = m.node_tree.nodes, m.node_tree.links
    p = N['Principled BSDF']
    tc, mp, im = N.new('ShaderNodeTexCoord'), N.new('ShaderNodeMapping'), N.new('ShaderNodeTexImage')
    im.image, im.extension = wallpaper(hexcolor), 'EXTEND'
    mp.inputs['Scale'].default_value = (1 / w, 1 / h, 1)
    mp.inputs['Location'].default_value = (0.5, 0.5, 0)
    L.new(tc.outputs['Object'], mp.inputs[0]); L.new(mp.outputs[0], im.inputs[0]); L.new(im.outputs[0], p.inputs['Emission Color'])
    p.inputs['Emission Strength'].default_value = 0.95
    return m

def cover_glass():
    """Thin clear glass: mirror by Fresnel, the rest passes straight through."""
    m = bpy.data.materials.new('cover')
    m.use_nodes = True
    N, L = m.node_tree.nodes, m.node_tree.links
    N.clear()
    out, s, f, g = (N.new('ShaderNode' + t) for t in ('OutputMaterial', 'MixShader', 'Fresnel', 'BsdfGlossy'))
    f.inputs[0].default_value = 1.22
    g.inputs['Roughness'].default_value = 0.02
    L.new(f.outputs[0], s.inputs[0]); L.new(N.new('ShaderNodeBsdfTransparent').outputs[0], s.inputs[1])
    L.new(g.outputs[0], s.inputs[2]); L.new(s.outputs[0], out.inputs[0])
    return m


# ---------- shapes ----------
def rr(w, h, r, cx=0, cy=0, k=20):
    """Rounded rectangle, counter-clockwise; Apple-like continuous corners when there is room for them."""
    r = min(r, w / 2, h / 2)
    a, n = (1.28 * r, 2.67) if 1.28 * r < min(w, h) / 2 else (r, 2.0)
    t = np.linspace(0, math.pi / 2, k)
    px, py = np.cos(t).clip(0) ** (2 / n) * a, np.sin(t).clip(0) ** (2 / n) * a
    X, Y = w / 2 - a, h / 2 - a
    q = [np.c_[X + px, Y + py], np.c_[-X - py, Y + px], np.c_[-X - px, -Y - py], np.c_[X + py, -Y - px]]
    return np.concatenate(q) + (cx, cy)

def ring(p, z):
    return np.c_[p, np.full(len(p), z)]

def arc(r, k=6):
    """(inset, distance below the top) along a rounded edge, from the wall to the top."""
    return [(r * (1 - math.cos(a)), r * (1 - math.sin(a))) for a in np.linspace(0, math.pi / 2, k)]

class Phone:
    def __init__(self):
        self.objects = []
        self.map = lambda p: p

    def loft(self, rings, mat, cap0=False, cap1=True, closed=True):
        n, v = len(rings[0]), self.map(np.concatenate(rings))
        f = [(i * n + j, i * n + (j + 1) % n, (i + 1) * n + (j + 1) % n, (i + 1) * n + j)
             for i in range(len(rings) - 1) for j in range(n if closed else n - 1)]
        if cap0:
            f.append(tuple(range(n))[::-1])
        if cap1:
            f.append(tuple(range((len(rings) - 1) * n, len(rings) * n)))
        me = bpy.data.meshes.new('part')
        me.from_pydata(v.tolist(), [], f)
        me.shade_smooth()
        me.set_sharp_from_angle(angle=math.radians(38))
        me.materials.append(mat)
        o = bpy.data.objects.new('part', me)
        bpy.context.collection.objects.link(o)
        self.objects.append(o)

    def slab(self, w, h, r, z0, z1, mat, cx=0, cy=0, fillet=0.15, foot=0.0, k=20):
        """Plate from z0 up to z1 with a rounded top edge and, with foot, a hollow foot like moulded glass."""
        at = lambda i, z: ring(rr(w - 2 * i, h - 2 * i, max(r - i, 0.01), cx, cy, k), z)
        R = [at(-i, z0 + d) for i, d in arc(foot)[::-1]] if foot else [at(0, z0)]
        R += [at(i, z1 - d) for i, d in arc(fillet)] + [at(fillet * 1.3, z1)]
        self.loft(R, mat)

    def lathe(self, cx, cy, prof, mat, cap=True, k=64):
        t = np.linspace(0, 2 * math.pi, k, endpoint=False)
        c = np.c_[np.cos(t), np.sin(t)]
        self.loft([ring(c * max(r, 1e-3) + (cx, cy), z) for r, z in prof], mat, cap1=cap)


def body_path(T, ef, zf, eb, zb, flat=12):
    """Edge of the body from the front over the side to the back as (inset, z); s = 0 where the front starts to curve."""
    t = np.linspace(0, math.pi / 2, 28)
    p = [(ef + flat, T / 2)] + [(ef * (1 - math.sin(a)), T / 2 - zf * (1 - math.cos(a))) for a in t]
    p += [(eb * (1 - math.cos(a)), -T / 2 + zb * (1 - math.sin(a))) for a in t] + [(eb + 1.5, -T / 2)]
    p = np.array(p)
    p = p[np.r_[True, np.hypot(*np.diff(p, axis=0).T) > 1e-6]]
    s = np.r_[0, np.cumsum(np.hypot(*np.diff(p, axis=0).T))]
    return s - flat, p

def build(slug, m, c):
    key = slug.replace('iphone-', '')
    ph = Phone()
    w, h, r, T, back, flat = m['w'], m['h'], m['r'], THICK[key], m['back'], m['flatSides']
    num = int(''.join(ch for ch in key.split('-')[0] if ch.isdigit()) or 0)     # 0 for X, XR, XS and SE
    pro = 'pro' in key
    white_front = lin(c['front']).mean() > 0.5
    light = lin(c['back']).mean() > 0.35
    old = key in ('2g', '3g', '3gs')

    # edge: front curve (inset, depth), back curve (inset, depth), where glass meets frame, where frame meets back
    if key in ('3g', '3gs'):
        ef, zf, eb, zb, s1, s2 = 1.6, 1.8, 15, 9.6, -0.2, 3.6
    elif key == '2g':
        ef, zf, eb, zb, s1, s2 = 1.8, 2.2, 9, 7.5, -0.2, 3.8
    elif key == '5c':
        ef, zf, eb, zb, s1, s2 = 0.7, 0.7, 4.5, 5.5, 0.0, None
    elif back == 'two-tone-5':
        ef, zf, eb, zb, s1, s2 = 0.55, 0.55, 0.55, 0.55, -0.15, None
    elif key in ('4', '4s'):
        ef, zf, eb, zb, s1, s2 = 0.35, 0.35, 0.35, 0.35, 0, 0
    elif flat:
        e = 1.15 if num >= 15 else 0.4
        ef, zf, eb, zb, s1, s2 = e, e, e, e, (0.25 if num >= 15 else -0.55), 0
    elif back == 'antenna-bands':
        ef, zf, eb, zb, s1, s2 = 3.4, T / 2 - 0.1, 3.6, T / 2, 1.5, None
    else:
        ef, zf, eb, zb, s1, s2 = 3.4, T / 2 - 0.2, 3.4, T / 2 - 0.2, 1.9, 0
    s, P = body_path(T, ef, zf, eb, zb)
    end = s[-1] - 1.5                     # where the flat back starts
    if s2 == 0:
        s2 = end - s1                     # the back glass mirrors the front glass
    at = lambda q: np.array([np.interp(q, s, P[:, 0]), np.interp(q, s, P[:, 1])])
    # the corners get tighter towards the middle, except on the 3G whose whole back is one soft curve
    inset = lambda i: rr(w - 2 * i, h - 2 * i, r if eb > 12 else r * math.exp(-i / r), k=24)

    def shell(q0, q1, mat, cap0, cap1):
        """Part of the body between two places on the edge; open ends dip into the joint."""
        near = sorted({*s, -0.1, end + 0.1, q0 + 0.3, q1 - 0.3})      # the extra rings keep the flat faces flat in the shading
        qs = [q for q in near if (cap0 or q > q0 + 0.2) and (cap1 or q < q1 - 0.2)]
        def inward(q):
            t = at(q + 0.02) - at(q - 0.02)
            return np.array([-t[1], t[0]]) / np.hypot(*t)
        def dip(q, sign):
            a, b = q + sign * 0.05, q + sign * 0.12
            return [at(a) + inward(a) * 0.5, at(a) + inward(a) * 0.05, at(b)]
        pts = ([] if cap0 else dip(q0, 1)) + [at(q) for q in qs] + ([] if cap1 else dip(q1, -1)[::-1])
        ph.loft([ring(inset(i), z) for i, z in pts][::-1], mat, cap0=cap1, cap1=cap0)

    # materials
    black = material('black', '#050506', rough=0.5)
    gloss = material('gloss', '#030304', rough=0.05, Specular_IOR_Level=0.25)
    front = material('front', '#e9e9e8' if white_front else '#030304', rough=0.05, Specular_IOR_Level=0.2)
    chrome = material('chrome', '#d8d9db', metal=1, rough=0.07)
    polished = num in (4,) or key in ('x', 'xs', 'xs-max') or pro and 11 <= num <= 14
    frame = material('frame', c['frame'], metal=1, rough=0.13 if polished else 0.36 if pro else 0.27)
    accent = lin(c['accent']) if c.get('accent') else None
    if back in ('glass', 'matte'):
        col = lin('#0c0c0d') if num == 4 else mix(c['frame'], '#6f7073' if light else '#8b8c90', 0.45)
        for ax, d in ((1, h / 2 - (16 if num >= 12 else 13)), (0, w / 2 - 16)):
            bands(frame, ax, [(d - 0.45, d + 0.45), (-d - 0.45, -d + 0.45)], col, rough=0.45)

    if back in ('glass', 'plastic') or key == '7-plus' and lin(c['back']).mean() < 0.01:   # Jet Black is polished
        cover = material('back', c['back'], rough=0.3, coat=1, Specular_IOR_Level=0.15)
    elif back == 'matte':
        cover = material('back', c['back'], rough=0.42, Specular_IOR_Level=0.55)
    else:
        cover = material('back', c['back'], metal=0.65, rough=0.38)
    if back == 'two-tone-2g':
        bands(cover, 1, [(-h, -h / 2 + 22.5)], accent, rough=0.28, coat=0.6, Specular_IOR_Level=0.15)
    elif back == 'two-tone-5':
        bands(cover, 1, [(h / 2 - 12.3, h), (-h, -h / 2 + 10.4)], accent, rough=0.25, coat=1, Specular_IOR_Level=0.15)
    elif num == 6:
        y = h / 2 - 9.8
        bands(cover, 1, [(y - 0.65, y + 0.65), (-y - 0.65, -y + 0.65)], accent, rough=0.45)

    # body
    shell(-99, s1, front, True, False)
    if s2 is None:
        shell(s1, 99, cover, False, True)
    else:
        shell(s1, s2, chrome if old else frame, False, False)
        shell(s2, 99, cover, False, True)
    core = [(at(q)[0] + 0.35, np.clip(at(q)[1], -T / 2 + 0.4, T / 2 - 0.4)) for q in np.linspace(s[0], s[-1], 60)]
    ph.loft([ring(inset(i), z) for i, z in core][::-1], black, True, True)
    if num == 7:   # antenna line that follows the top and bottom edge
        o = inset(0)
        for sign in (1, -1):
            idx = np.where(o[:, 1] * sign > h / 2 - 11.5)[0]
            gap = np.diff(idx)
            if gap.max() > 1:
                idx = np.roll(idx, -(gap.argmax() + 1))
            ph.loft([ring(inset(at(q)[0] - 0.015), at(q)[1] - 0.02)[idx] for q in np.linspace(end - 1.7, end - 0.6, 6)],
                    material('line', accent, rough=0.45), False, False, closed=False)

    details_front(ph, key, num, m, c, T / 2, white_front, front, gloss)
    buttons(ph, key, num, w, h, T, chrome if old else cover if key == '5c' else frame)
    ph.map = lambda p: np.c_[-p[:, 0], p[:, 1], -p[:, 2] - T / 2]
    camera(ph, key, num, m, c, pro, frame, chrome, gloss, black, cover)
    return ph


def details_front(ph, key, num, m, c, z, white, front, gloss):
    w, h, sw, sh = m['w'], m['h'], m['screen']['w'], m['screen']['h']
    margin, top = (w - sw) / 2, sh / 2
    home = m['front'] == 'home'
    mesh = material('mesh', '#55565a' if white else '#17181a', rough=0.5)
    selfie = material('selfie', '#10131f', rough=0.05, coat=1)
    sensor = material('sensor', '#0a0a0e', rough=0.05)
    disc = lambda x, y, r, z0, mat: ph.lathe(x, y, [(r, z0 - 0.02), (r, z0), (r - 0.03, z0 + 0.005)], mat, k=40)
    if home:
        ph.slab(sw + 0.9, sh + 0.9, 0.5, z, z + 0.01, gloss, fillet=0.004)
    ph.slab(sw, sh, 0.25 if home else max(1.0, m['r'] - margin), z, z + 0.03, screen_material(c['back'], sw, sh), fillet=0.004)
    if m['front'].startswith('notch'):
        small = m['front'] == 'notch-small'
        nw, nd, f, b = (26.6, 5.5, 1.3, 3.0) if small else (34.6, 5.3, 1.4, 3.2)
        t = np.linspace(0, math.pi / 2, 12)
        half = [(nw / 2 + f, top + 0.15)]
        half += [(nw / 2 + f - f * math.sin(a), top - f + f * math.cos(a)) for a in t]          # hollow shoulder
        half += [(nw / 2 - b + b * math.cos(a), top - nd + b - b * math.sin(a)) for a in t]     # round lower corner
        pts = np.concatenate([half, np.array(half)[::-1] * (-1, 1)])[::-1]
        ph.loft([ring(pts, z + 0.03), ring(pts, z + 0.05)], gloss)
        if small:
            ph.slab(11, 0.75, 0.37, z, z + 0.07, mesh, 0, h / 2 - margin * 0.60, fillet=0.02)
            disc(-7.6, top - 2.6, 1.45, z + 0.07, selfie); disc(8.0, top - 2.6, 1.5, z + 0.06, sensor)
        else:
            ph.slab(8.6, 1.0, 0.5, z + 0.03, z + 0.08, mesh, 0, top - 1.7, fillet=0.02)
            disc(8.4, top - 2.5, 1.45, z + 0.07, selfie); disc(-12.2, top - 2.5, 1.5, z + 0.06, sensor)
    elif m['front'] == 'island':
        ph.slab(20.6, 6.0, 3.0, z + 0.02, z + 0.06, gloss, 0, top - 4.9, fillet=0.01)
        disc(7.1, top - 4.9, 1.5, z + 0.075, selfie)
        ph.slab(11.5, 0.5, 0.25, z, z + 0.05, mesh, 0, h / 2 - margin * 0.62, fillet=0.02)
    else:
        bezel = (h - sh) / 2
        small = num in (2, 3, 4, 5) or key == 'se-2016'
        five = num == 5 or key == 'se-2016'
        ey = h / 2 - bezel * (0.46 if five else 0.52)
        ph.slab(10.5 if small else 11.5, 1.35, 0.67, z, z + 0.04, mesh, 0, ey, fillet=0.02)
        if five:
            disc(0, ey + 4.0, 1.25, z + 0.04, selfie)
        elif num not in (2, 3):
            disc(-9.5 if num == 4 else -10.5, ey, 1.35, z + 0.04, selfie)
        hy, R = -h / 2 + bezel / 2, 5.5
        if m['homeButton'] == 'ring':
            glass_back = m['back'] == 'glass'      # 8 and SE 2/3: the ring is as dark as the front on black phones
            metal = material('ring', '#3a3b3e' if glass_back and not white else '#c9cacc' if num == 7 and white else c['frame'], metal=1, rough=0.2)
            ph.lathe(0, hy, [(R, z), (R, z + 0.08), (R - 0.1, z + 0.12), (R - 0.55, z + 0.12), (R - 0.7, z + 0.03)], metal, cap=False)
            ph.lathe(0, hy, [(R - 0.68, z + 0.05), (R - 1.6, z + 0.02), (R - 3, z + 0.012), (0.3, z + 0.01)], front)
        else:   # dished button with the rounded square
            ph.lathe(0, hy, [(R + 0.18, z), (R + 0.18, z + 0.02)], mesh if white else gloss)
            ph.lathe(0, hy, [(R, z), (R, z + 0.05)] + [(R * a, z + 0.034 + 0.066 * a * a) for a in (0.97, 0.9, 0.75, 0.6, 0.4, 0.2, 0.03)],
                     material('dish', '#e4e4e3' if white else '#060607', rough=0.16, Specular_IOR_Level=0.3))
            ph.loft([ring(rr(3.9, 3.9, 0.95, 0, hy, 8), z + 0.10), ring(rr(3.4, 3.4, 0.72, 0, hy, 8), z + 0.10)],
                    material('icon', '#9b9ca0', rough=0.4), False, False)


def buttons(ph, key, num, w, h, T, mat):
    zc = T / 2 - 4.0 if num in (2, 3) else 0
    def pill(side, y, length, wide=2.7, proud=0.45):
        """side: -1 left, 1 right (seen from the front), 0 top; y: distance from the top (for the top button: x)."""
        if side:
            ph.map = lambda p: np.c_[side * (w / 2 + p[:, 2]), -side * p[:, 0] + h / 2 - y, p[:, 1] + zc]
        else:
            ph.map = lambda p: np.c_[p[:, 0] + y, h / 2 + p[:, 2], zc - p[:, 1]]
        ph.slab(length, wide, wide / 2, -0.8, proud, mat, fillet=min(0.18, proud / 2), k=10)
    if num in (2, 3):
        pill(0, w / 2 - 14.5, 10.5, 2.4); pill(-1, 17, 5, 1.8, 0.9); pill(-1, 32, 17, 2.0)
    elif num in (4, 5) or key == 'se-2016':
        pill(0, w / 2 - 14.5, 10.5, 2.4); pill(-1, 17.5, 6, 2.2, 0.9)
        size = (8, 2.4) if key == '5c' else (4.8, 4.8)
        pill(-1, 28.5, *size); pill(-1, 39, *size)
    elif num >= 12:
        k = h / 146.7
        action = key.startswith(('15-pro', '16'))
        pill(-1, 32 * k, 7.6 if action else 6, 2.7, 0.45 if action else 0.8)
        pill(-1, 46 * k, 11); pill(-1, 60 * k, 11); pill(1, 53 * k, 18)
        if num == 16:
            pill(1, 97 * k, 19, 3.0, 0.04)
    elif key[0] == 'x' or num == 11:
        k = h / 143.6
        pill(-1, 24.5 * k, 5.6, 2.3, 0.8); pill(-1, 36.5 * k, 10); pill(-1, 49 * k, 10); pill(1, 43 * k, 17)
    else:
        pill(-1, 19, 5.6, 2.2, 0.8); pill(-1, 30.5, 10, 2.5); pill(-1, 42.5, 10, 2.5); pill(1, 30.5, 10, 2.5)


# ---------- camera (seen from behind: u to the right, v up, z out of the back) ----------
def camera(ph, key, num, m, c, pro, frame, chrome, gloss, black, cover):
    clear = cover_glass()
    barrel = material('barrel', '#141416', metal=0.6, rough=0.32)
    outer = material('outer', '#150f26', rough=0.03, Thin_Film_Thickness=430.0, Thin_Film_IOR=1.75)
    inner = material('inner', '#0c1a38', rough=0.03, Thin_Film_Thickness=310.0, Thin_Film_IOR=1.9)
    white_led = material('flash', '#efeee6', rough=0.22, coat=1)
    amber = material('led', '#f3dc8a', rough=0.3, coat=1)
    ring_mat = material('lensring', c['frame'], metal=1, rough=0.12 if pro or key[0] == 'x' else 0.2)

    def lens(u, v, R, z, metal, ringw, tall):
        """Metal ring, clear cover, black barrel with steps and coated glass elements."""
        top, r = z + tall, R - ringw
        f = top - 0.30
        k = min(1.0, (f - z - 0.02) / 0.40)       # flat lenses have less room for the glass
        ph.lathe(u, v, [(R + 0.12, z - 0.5)] + [(R - i, top - d) for i, d in arc(min(0.28, ringw / 2))]
                 + [(r + 0.1, top), (r, top - 0.1), (r, top - 0.35)], metal, cap=False)
        ph.lathe(u, v, [(r + 0.02, f), (r * 0.70, f), (r * 0.68, f - 0.06 * k)], gloss, cap=False)
        ph.lathe(u, v, [(r * a, f - d * k) for a, d in ((0.68, 0.06), (0.66, 0.14), (0.60, 0.15), (0.585, 0.24), (0.52, 0.25),
                                                    (0.50, 0.36), (0.44, 0.37))], barrel, cap=False)
        for mat, a, b in ((outer, 0.45, 0.25), (inner, 0.24, 0.0)):       # two rings of one strongly curved lens
            ph.lathe(u, v, [(r * q, f + k * (0.09 * min(r, 4) * (1 - (q / 0.45) ** 2) - 0.40)) for q in np.linspace(a, b, 8)], mat, cap=b == 0)
        ph.lathe(u, v, [(r + 0.01, top - 0.16), (r * 0.5, top - 0.13), (0.01, top - 0.12)], clear)

    def flash(u, v, R, z, metal, tall=0.12):
        ph.lathe(u, v, [(R + 0.18, z), (R + 0.18, z + tall), (R, z + tall + 0.03), (R - 0.05, z + tall - 0.02)], metal, cap=False)
        ph.lathe(u, v, [(R - 0.02, z + tall - 0.03)] + [(R * a, z + tall - 0.02 + 0.03 * (i % 2))
                 for i, a in enumerate((0.93, 0.86, 0.79, 0.72, 0.65, 0.58))], white_led)
        ph.slab(R * 0.5, R * 0.62, 0.15, z + tall, z + tall + 0.035, amber, u, v, fillet=0.01, k=6)

    dot = lambda u, v, R, z: ph.lathe(u, v, [(R, z - 0.05), (R, z + 0.02)], black, k=24)

    w, h, kind, bw, bh = m['w'], m['h'], m['camera'], m['bump']['w'], m['bump']['h']
    L, U = -w / 2, h / 2
    towards = '#ffffff' if lin(c['back']).mean() > 0.12 else '#000000'
    if kind in ('triple', 'dual-v-square', 'dual-diag'):
        gap = 2.6 if pro and num >= 13 else 3.4
        x0, y0 = L + gap, U - gap
        shiny = m['back'] == 'matte'      # the camera plate always has the other finish than the back
        plate = material('plateau', mix(c['back'], towards, 0.06), rough=0.22 if shiny else 0.42, coat=1.0 if shiny else 0.0)
        rise = 1.7 if num >= 13 and pro else 1.2
        ph.slab(bw, bh, bw * 0.285, -0.05, rise, plate, x0 + bw / 2, y0 - bh / 2, fillet=0.45, foot=0.35, k=24)
        R = bh * 0.215
        e, q = bh * 0.047 + R, bw * 0.205
        for a, b in {'triple': [(e, e), (e, bh - e), (bw - e, bh / 2)], 'dual-v-square': [(e, e), (e, bh - e)],
                     'dual-diag': [(e, e), (bw - e, bh - e)]}[kind]:
            lens(x0 + a, y0 - b, R, rise, ring_mat, 1.35 if pro else 0.95, 1.5 if pro else 1.25)
        if kind == 'triple':
            flash(x0 + bw - q, y0 - q, bh * 0.078, rise, ring_mat)
            if m['lidar']:
                a, b, Q = x0 + bw - q, y0 - bh + q, bh * 0.078
                ph.lathe(a, b, [(Q + 0.15, rise), (Q + 0.15, rise + 0.08), (Q, rise + 0.10)], ring_mat, cap=False)
                ph.lathe(a, b, [(Q, rise + 0.08), (0.02, rise + 0.09)], gloss)
                dot(x0 + bw * 0.52, y0 - bh * 0.90, 0.5, rise)
            else:
                dot(x0 + bw - q, y0 - bh + q, 0.55, rise)
        elif kind == 'dual-v-square':
            flash(x0 + bw * 0.76, y0 - bh / 2, bh * 0.095, rise, ring_mat)
            dot(x0 + bw * 0.76, y0 - bh * 0.76, 0.55, rise)
        else:
            q *= 1.12
            flash(x0 + bw - q, y0 - q, bh * 0.09, rise, ring_mat)
            dot(x0 + q, y0 - bh + q, 0.55, rise)
    elif kind == 'dual-v-pill-16':
        cx, cy, rise = L + 4.3 + bw / 2, U - 4.6 - bh / 2, 1.5
        plate = material('plateau', mix(c['back'], towards, 0.05), rough=0.2, coat=1)
        ph.slab(bw, bh, bw / 2, -0.05, rise, plate, cx, cy, fillet=0.5, foot=0.35, k=32)
        for d in (1, -1):
            lens(cx, cy + d * (bh - bw) / 2, bw * 0.425, rise, ring_mat, 0.95, 1.3)
        flash(cx + bw / 2 + 5.6, cy, 2.9, 0, ring_mat)
        dot(cx + 7.0, cy, 0.45, rise)
    elif kind in ('dual-v-pill', 'dual-h-pill'):
        vert = kind == 'dual-v-pill'
        cx, cy, rise = L + (5.6 if vert else 5.2) + bw / 2, U - (6.0 if vert else 5.0) - bh / 2, 1.0
        q, d = min(bw, bh) / 2, abs(bw - bh) / 2
        ph.slab(bw, bh, q, -0.05, rise, cover if num == 7 else ring_mat, cx, cy, fillet=0.35, foot=0.25, k=32)
        ph.slab(bw - 1.5, bh - 1.5, q - 0.75, rise - 0.1, rise + 0.03, gloss, cx, cy, fillet=0.02, k=32)
        for sign in (1, -1):
            a, b = (cx, cy + sign * d) if vert else (cx - sign * d, cy)
            lens(a, b, q * 0.80, rise, material('rim', '#6a6b70', metal=1, rough=0.2), 0.22, 0.42)
        if vert:
            flash(cx, cy, 1.75, rise, gloss, 0.05)
        else:
            flash(cx + bw / 2 + 6.0, cy, 2.5, 0, ring_mat, 0.05)
            dot(cx + bw / 2 + 2.0, cy, 0.5, 0)
    elif kind == 'single-xr':
        R = bw / 2
        a, b = L + 5.2 + R, U - 5.4 - R
        lens(a, b, R, 0, ring_mat, 0.9, 1.5)
        dot(a, b - R - 2.6, 0.5, 0)
        flash(a, b - R - 7.0, 2.7, 0, ring_mat, 0.05)
    elif kind == 'single-round':
        R, d = bw / 2, 6.3 if num == 6 else 5.5
        a, b = L + d + R, U - d - R
        if num == 6:
            lens(a, b, R, 0, ring_mat, 0.75, 0.75)
        else:
            ph.lathe(a, b, [(R + 0.7, -0.03), (R + 0.3, 0.12), (R + 0.05, 0.5)] + [(R - i, 0.95 - d) for i, d in arc(0.35)] + [(R - 1.0, 0.95)],
                     cover if num == 7 else ring_mat, cap=False)
            lens(a, b, R - 0.95, 0.3, ring_mat, 0.12, 0.68)
        dot(a + R + 2.2, b, 0.5, 0)
        flash(a + R + 6.4, b, 2.4, 0, ring_mat, 0.05)
    elif kind == 'single-flash':
        four = num == 4
        R, a, b = (3.5, L + 8.0, U - 7.4) if four else (3.7, L + 8.2, U - 6.9)
        lens(a, b, R, 0, chrome if four else frame, 0.45, 0.62)
        if key in ('5s', 'se-2016'):
            ph.slab(3.0, 5.0, 1.5, 0, 0.06, frame, a + R + 5.0, b, fillet=0.03)
            for d, g in ((1.05, white_led), (-1.05, amber)):
                ph.lathe(a + R + 5.0, b + d, [(0.95, 0.06), (0.95, 0.10), (0.8, 0.13)], g, k=32)
        else:
            flash(a + R + (3.6 if four else 5.0), b, 1.45 if four else 1.7, 0, gloss if four else frame, 0.05)
        if not four:
            dot(a + R + 1.9, b, 0.45, 0)
    elif kind == 'single-2g':
        lens(L + 10.5, U - 10.0, 3.9, 0, chrome, 0.7, 0.65)
    else:
        lens(L + 14.5, U - 14.0, 3.6, 0, chrome, 0.7, 0.62)


# ---------- studio ----------
def studio():
    """World light painted by hand: bright above and in front, dark at the sides so that white phones get edges."""
    W, H = 512, 256
    u, v = np.meshgrid((np.arange(W) + 0.5) / W, (np.arange(H) + 0.5) / H)
    az, el = (0.5 - u) * 2 * math.pi, (v - 0.5) * math.pi
    x, z = np.cos(el) * np.cos(az), -np.cos(el) * np.sin(az)      # the sky has z up, we have y up: see the mapping below
    ang, el = np.degrees(np.arctan2(x, z)), np.degrees(el)        # 0 = from the camera, 90 = right, -90 = left
    def soft(d, a, b):                                            # 1 up to a, falling to 0 at b
        t = np.clip((b - np.abs(d)) / (b - a), 0, 1)
        return t * t * (3 - 2 * t)
    f = 0.34 + 0.42 * soft(90 - el, 20, 65)
    f *= 1 - 0.70 * soft(np.abs(ang) - 92, 18, 42) * soft(el, 35, 60)
    f += 0.55 * soft(ang + 146, 5, 15) * soft(el - 14, 26, 60)     # behind left: the long light on the flat edges
    f += 1.5 * soft(ang - 128, 7, 16) * soft(el - 10, 25, 60)
    px = np.ones((H, W, 4), np.float32)
    px[..., :3] = f[..., None]
    im = bpy.data.images.new('studio', W, H, float_buffer=True)
    im.colorspace_settings.name = 'Non-Color'
    im.pixels.foreach_set(px.ravel())
    im.pack()
    wo = bpy.data.worlds.new('studio')
    wo.use_nodes = True
    bpy.context.scene.world = wo
    N, L = wo.node_tree.nodes, wo.node_tree.links
    env, tc, mp = (N.new('ShaderNode' + t) for t in ('TexEnvironment', 'TexCoord', 'Mapping'))
    env.image = im
    mp.inputs['Rotation'].default_value = (math.pi / 2, 0, 0)
    L.new(tc.outputs['Generated'], mp.inputs[0]); L.new(mp.outputs[0], env.inputs[0]); L.new(env.outputs[0], N['Background'].inputs[0])

def softbox(pos, sx, sy, radiance, gradient=None):
    d = bpy.data.lights.new('softbox', 'AREA')
    d.shape, d.size, d.size_y, d.energy = 'RECTANGLE', sx, sy, radiance * math.pi * sx * sy
    if gradient:
        d.use_nodes = True
        N, L = d.node_tree.nodes, d.node_tree.links
        geo, sep, ramp = (N.new('ShaderNode' + t) for t in ('NewGeometry', 'SeparateXYZ', 'ValToRGB'))
        L.new(geo.outputs['Parametric'], sep.inputs[0]); L.new(sep.outputs[0], ramp.inputs[0])
        ramp.color_ramp.interpolation = 'EASE'
        ramp.color_ramp.elements[0].position, ramp.color_ramp.elements[1].position = gradient
        L.new(ramp.outputs[0], N['Emission'].inputs['Color'])
    o = bpy.data.objects.new('softbox', d)
    o.location = pos
    o.rotation_euler = (-Vector(pos)).to_track_quat('-Z', 'Y').to_euler()
    if gradient:
        o.rotation_euler.rotate_axis('Z', 0.5)
    bpy.context.collection.objects.link(o)

def render(slug, m, c, path):
    bpy.ops.wm.read_factory_settings(use_empty=True)
    s = bpy.context.scene
    s.render.engine = 'CYCLES'
    for k, v in dict(device='CPU', samples=SPP, use_adaptive_sampling=True, adaptive_threshold=0.02, use_denoising=True,
                     denoiser='OPENIMAGEDENOISE', max_bounces=6, diffuse_bounces=2, glossy_bounces=4, transparent_max_bounces=6,
                     caustics_reflective=False, caustics_refractive=False, sample_clamp_indirect=4).items():
        setattr(s.cycles, k, v)
    s.render.film_transparent = True
    s.render.resolution_x = s.render.resolution_y = PX
    s.view_settings.view_transform = 'Standard'      # keeps the hex colours; AgX greys them, PBR Neutral crushes the dark ones
    i = s.render.image_settings
    i.file_format, i.color_mode, i.quality = 'WEBP', 'RGBA', 86

    studio()
    ph = build(slug, m, c)
    half = m['w'] * 0.435
    for x, z, yaw in ((half, 14, YAW), (-half, -26, YAW + math.pi)):     # front view, back view behind it
        e = bpy.data.objects.new('phone', None)
        bpy.context.collection.objects.link(e)
        e.location, e.rotation_euler = (x, 0, z), (0, yaw, 0)
        for o in ph.objects:
            if yaw > 1:
                o = o.copy()
                bpy.context.collection.objects.link(o)
            o.visible_glossy = yaw > 1       # or the front phone is mirrored in the glass of the one behind it
            o.parent = e
    me, floor = bpy.data.meshes.new('floor'), -m['h'] / 2
    me.from_pydata([(-900, floor, 700), (900, floor, 700), (900, floor, -900), (-900, floor, -900)], [], [(0, 1, 2, 3)])
    ground = material('floor', '#d0d0d0', rough=0.9)            # fades to nothing before the edge of the picture
    N, L = ground.node_tree.nodes, ground.node_tree.links
    tc, mp, gr, mu = (N.new('ShaderNode' + t) for t in ('TexCoord', 'Mapping', 'TexGradient', 'Math'))
    mu.operation, mu.use_clamp, mu.inputs[1].default_value = 'MULTIPLY', True, 2.2
    gr.gradient_type = 'SPHERICAL'
    mp.inputs['Location'].default_value = (0, 0, 20 / 82)
    mp.inputs['Scale'].default_value = (1 / 92, 0, 1 / 82)
    L.new(tc.outputs['Object'], mp.inputs[0]); L.new(mp.outputs[0], gr.inputs[0])
    L.new(gr.outputs[1], mu.inputs[0]); L.new(mu.outputs[0], N['Principled BSDF'].inputs['Alpha'])
    me.materials.append(ground)
    fl = bpy.data.objects.new('floor', me)
    fl.is_shadow_catcher = True
    fl.visible_glossy = False            # or its shadow shows as a line in the glass
    bpy.context.collection.objects.link(fl)

    softbox((-250, 330, 800), 620, 620, 3.9)                        # key
    softbox((560, 190, 800), 900, 1100, 2.4, (0.38, 0.66))           # its edge is the sheen on the flat glass
    softbox((0, 640, -120), 700, 380, 1.3)                           # top

    D, up = 1050, 70
    cam = bpy.data.cameras.new('cam')
    cam.sensor_width, cam.lens, cam.clip_start, cam.clip_end = 36, 36 * D / FRAME, 10, 5000
    cam.shift_y = -up / FRAME + 0.022      # looks straight ahead, so that vertical edges stay vertical
    s.camera = bpy.data.objects.new('cam', cam)
    s.camera.location = (0, up, D)
    bpy.context.collection.objects.link(s.camera)
    s.render.filepath = path
    bpy.ops.render.render(write_still=True)

def thumb(path):
    im = bpy.data.images.load(path)
    im.scale(500, 500)
    im.filepath_raw, im.file_format = path[:-5] + '-thumb.webp', 'WEBP'
    im.save(quality=78)
    bpy.data.images.remove(im)

want = sys.argv[sys.argv.index('--') + 1:] if '--' in sys.argv else []
models = json.load(open(os.path.join(ROOT, 'scripts', 'product-art.json'), encoding='utf8'))['models']
jobs = [(k, c) for k in (dict.fromkeys(a.split('/')[0] for a in want) or models) for c in models[k]['colors']
        if not want or k in want or f"{k}/{c['slug']}" in want]
for n, (slug, c) in enumerate(jobs, 1):
    path = os.path.join(OUT, slug, c['slug'] + '.webp')
    if not os.path.exists(path[:-5] + '-thumb.webp'):
        t = time.time()
        render(slug, models[slug], c, path)
        thumb(path)
        print(f"[{n}/{len(jobs)}] {slug}/{c['slug']} {time.time() - t:.0f}s {os.path.getsize(path) // 1024} KB", flush=True)
    if c is models[slug]['colors'][0]:
        for end in ('.webp', '-thumb.webp'):
            shutil.copyfile(path[:-5] + end, os.path.join(OUT, slug + end))
