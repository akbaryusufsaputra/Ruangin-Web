// SketYuk! lapisan Listrik untuk viewer realistis (three.js, offline).
//
// Model prosedural ukuran asli titik listrik (Mode Elektrikal tahap C):
// stop kontak model Indonesia (ceruk + 2 lubang + jepit ground), saklar
// rocker, TV/data, downlight (sedikit menyala), exhaust, AC split indoor,
// water heater, panel MCB. Ukuran sama dengan Electrical3DModels di
// lib/features/viewer_3d/domain/electrical_3d.dart.
//
// Input: floor.el = [{id, k, c:[x,y,z], n:[nx,ny,nz], w?, r?}] (Scene3DData).
// c = tengah sisi belakang alat di permukaan dinding/plafon, n = arah muka.
// viewer.js memanggil SketYukElectrical.build(...) hanya bila floor.el ada.
(function () {
  'use strict';

  const LABEL = {
    id: {
      lamp: 'Lampu downlight', switchSingle: 'Saklar tunggal', switchDouble: 'Saklar ganda',
      outlet: 'Stop kontak', outletDouble: 'Stop kontak ganda', ac: 'AC split',
      exhaustFan: 'Exhaust fan', waterHeater: 'Water heater', tvData: 'Stop kontak TV/data',
      panel: 'Panel MCB',
    },
    en: {
      lamp: 'Downlight', switchSingle: 'Single switch', switchDouble: 'Double switch',
      outlet: 'Socket outlet', outletDouble: 'Double socket outlet', ac: 'Split AC',
      exhaustFan: 'Exhaust fan', waterHeater: 'Water heater', tvData: 'TV/data outlet',
      panel: 'MCB panel',
    },
  };

  // Bahan: plastik doff dengan pantulan halus, logam, lensa menyala.
  const MAT = {
    plastic: { phys: true, color: 0xf3f3ef, rough: 0.5, coat: 0.3, coatRough: 0.4 },
    cup: { color: 0xe6e8eb, rough: 0.65, side: 'double' },
    shadow: { color: 0x9ea6b0, rough: 0.8 },
    hole: { color: 0x15181c, rough: 0.95 },
    metal: { color: 0xc9cfd6, rough: 0.28, metal: 0.95 },
    brass: { color: 0xc9a85a, rough: 0.3, metal: 0.95 },
    dark: { color: 0x353b43, rough: 0.6 },
    glass: { color: 0x2a3038, rough: 0.12, coat: 0.6, phys: true },
    glow: { color: 0xfff6e2, rough: 0.3, emissive: 0xffe0a3, ei: 1.35 },
    led: { color: 0x38bdf8, rough: 0.3, emissive: 0x38bdf8, ei: 1.2 },
    panelBody: { phys: true, color: 0x9aa3ae, rough: 0.45, metal: 0.25, coat: 0.2, coatRough: 0.5 },
    panelDoor: { phys: true, color: 0xbac2cb, rough: 0.42, metal: 0.2, coat: 0.2, coatRough: 0.5 },
  };

  function material(T, ctx, key) {
    const ck = 'el:' + key;
    if (ctx.matCache[ck]) return ctx.matCache[ck];
    const d = MAT[key];
    const o = { color: d.color, roughness: d.rough, metalness: d.metal || 0 };
    if (d.emissive != null) { o.emissive = d.emissive; o.emissiveIntensity = d.ei; }
    let m;
    if (d.phys) {
      o.clearcoat = d.coat || 0; o.clearcoatRoughness = d.coatRough != null ? d.coatRough : 0.3;
      m = new T.MeshPhysicalMaterial(o);
    } else {
      m = new T.MeshStandardMaterial(o);
    }
    if (d.side === 'double') m.side = T.DoubleSide;
    ctx.clip(m);
    ctx.matCache[ck] = m;
    return m;
  }

  // ------------------------------------------------------------ shapes
  function roundRect(T, w, h, r, cx, cy, path) {
    const s = path || new T.Shape();
    const x0 = (cx || 0) - w / 2, y0 = (cy || 0) - h / 2;
    r = Math.min(r, w / 2, h / 2);
    s.moveTo(x0 + r, y0);
    s.lineTo(x0 + w - r, y0); s.quadraticCurveTo(x0 + w, y0, x0 + w, y0 + r);
    s.lineTo(x0 + w, y0 + h - r); s.quadraticCurveTo(x0 + w, y0 + h, x0 + w - r, y0 + h);
    s.lineTo(x0 + r, y0 + h); s.quadraticCurveTo(x0, y0 + h, x0, y0 + h - r);
    s.lineTo(x0, y0 + r); s.quadraticCurveTo(x0, y0, x0 + r, y0);
    return s;
  }
  function circlePath(T, r, cx, cy) {
    const p = new T.Path();
    p.absarc(cx, cy, r, 0, Math.PI * 2, true);
    return p;
  }

  // Part collector in the device frame: x right, y up, z out of the wall.
  class Parts {
    constructor(T) { this.T = T; this.list = []; }
    add(geo, key, m) {
      if (m) geo.applyMatrix4(m);
      this.list.push({ geo: geo, key: key });
    }
    // Extruded flat outline from z0 to z1 with a soft rounded front edge.
    slab(shape, z0, z1, key, bevel) {
      const T = this.T;
      const b = Math.min(bevel != null ? bevel : 0.0015, (z1 - z0) * 0.45);
      const g = new T.ExtrudeGeometry(shape, {
        depth: Math.max(1e-4, z1 - z0 - 2 * b), bevelEnabled: b > 0, bevelThickness: b, bevelSize: b,
        bevelOffset: -b, bevelSegments: 3, curveSegments: 10,
      });
      g.translate(0, 0, z0 + b);
      this.add(g, key);
    }
    box(cx, cy, cz, w, h, d, key, rotX) {
      const T = this.T;
      const g = new T.BoxGeometry(w, h, d);
      const m = new T.Matrix4();
      if (rotX) m.makeRotationX(rotX);
      m.setPosition(cx, cy, cz);
      this.add(g, key, m);
    }
    // Cylinder along z from z0 to z1.
    cyl(cx, cy, z0, z1, r, key, seg, open) {
      const T = this.T;
      const g = new T.CylinderGeometry(r, r, Math.abs(z1 - z0), seg || 24, 1, !!open);
      const m = new T.Matrix4().makeRotationX(Math.PI / 2);
      m.setPosition(cx, cy, (z0 + z1) / 2);
      this.add(g, key, m);
    }
    disc(cx, cy, z, r, key, seg) {
      const g = new this.T.CircleGeometry(r, seg || 32);
      g.translate(cx, cy, z);
      this.add(g, key);
    }
  }

  // ------------------------------------------------------------ models
  const PW = 0.08, PH = 0.12, PD = 0.01;

  // Wall plate 8 × 12 × 1 cm with optional round/rect holes.
  function plate(T, P, holes) {
    const s = roundRect(T, PW, PH, 0.008);
    for (const h of holes || []) s.holes.push(h);
    P.slab(s, 0, PD, 'plastic', 0.0022);
  }

  // Schuko recess (Indonesia): round cup, 2 pin holes, earth clips at the rim.
  function socket(T, P, cy) {
    const R = 0.0185, depth = 0.012;
    P.cyl(0, cy, PD - depth, PD, R, 'cup', 40, true);
    P.disc(0, cy, PD - depth + 0.0002, R, 'cup', 40);
    for (const s of [-1, 1]) {
      P.cyl(s * 0.0095, cy, PD - depth - 0.001, PD - depth + 0.0006, 0.0024, 'hole', 16);
      // Earth clip: bent spring strip on the cup wall.
      P.box(0, cy + s * (R - 0.0012), PD - depth / 2, 0.0062, 0.0016, depth * 0.8, 'metal');
      P.box(0, cy + s * (R - 0.0026), PD - depth + 0.003, 0.0062, 0.0022, 0.0016, 'metal');
    }
  }

  function socketHoles(T, ys) { return ys.map((y) => circlePath(T, 0.0185, 0, y)); }

  function outlet(T, P, doubled) {
    const ys = doubled ? [0.029, -0.029] : [0];
    plate(T, P, socketHoles(T, ys));
    for (const y of ys) socket(T, P, y);
  }

  // Rocker key in its own frame opening, slightly tilted (top out).
  function switches(T, P, n) {
    const H = 0.066, W = n === 1 ? 0.05 : 0.025, gap = 0.0015;
    const xs = n === 1 ? [0] : [-0.0135, 0.0135];
    const holes = [roundRect(T, (n === 1 ? W : 0.052) + 0.003, H + 0.003, 0.002, 0, 0, new T.Path())];
    plate(T, P, holes);
    P.box(0, 0, PD - 0.004, (n === 1 ? W : 0.052) + 0.003, H + 0.003, 0.0008, 'shadow');
    for (const x of xs) {
      const key = roundRect(T, W - gap, H - gap, 0.0025);
      const g = new T.ExtrudeGeometry(key, {
        depth: 0.0045, bevelEnabled: true, bevelThickness: 0.0012, bevelSize: 0.0012,
        bevelOffset: -0.0012, bevelSegments: 3, curveSegments: 6,
      });
      const m = new T.Matrix4().makeRotationX(-0.075);
      m.setPosition(x, 0, PD - 0.0022);
      P.add(g, 'plastic', m);
      // small "I" mark near the top
      P.box(x, H / 2 - 0.011, PD + 0.0058, 0.0012, 0.006, 0.0006, 'dark', -0.075);
    }
  }

  function tvData(T, P) {
    const holes = [circlePath(T, 0.0075, 0, 0.024), roundRect(T, 0.0165, 0.0145, 0.0015, 0, -0.026, new T.Path())];
    plate(T, P, holes);
    // TV: threaded F/IEC connector with a centre pin.
    P.cyl(0, 0.024, PD - 0.004, PD + 0.006, 0.0052, 'metal', 24);
    P.disc(0, 0.024, PD + 0.0061, 0.0033, 'hole', 20);
    P.cyl(0, 0.024, PD, PD + 0.0063, 0.0007, 'metal', 8);
    // Data: RJ45 jack with gold contacts and latch notch.
    P.box(0, -0.026, PD - 0.004, 0.0165, 0.0145, 0.0008, 'hole');
    P.box(0, -0.0315, PD - 0.002, 0.0165, 0.0035, 0.004, 'dark');
    P.box(-0.0055, -0.0205, PD - 0.002, 0.0055, 0.0035, 0.004, 'dark');
    P.box(0.0055, -0.0205, PD - 0.002, 0.0055, 0.0035, 0.004, 'dark');
    for (let i = 0; i < 8; i++) P.box(-0.0049 + i * 0.0014, -0.0225, PD - 0.003, 0.0006, 0.004, 0.0008, 'brass');
  }

  // Round downlight: white bezel Ø12 cm, warm lens (emissive).
  function downlight(T, P) {
    const prof = [
      [0.0455, 0.0045], [0.0475, 0.0075], [0.055, 0.0085], [0.0598, 0.0062], [0.0602, 0.001], [0.0602, 0],
    ].map((p) => new T.Vector2(p[0], p[1]));
    const g = new T.LatheGeometry(prof, 64);
    g.applyMatrix4(new T.Matrix4().makeRotationX(Math.PI / 2));
    P.add(g, 'plastic');
    // inner reflector ring and lens
    const ring = new T.LatheGeometry([new T.Vector2(0.0455, 0.0045), new T.Vector2(0.041, 0.0)].reverse(), 48);
    ring.applyMatrix4(new T.Matrix4().makeRotationX(Math.PI / 2));
    P.add(ring, 'metal');
    P.disc(0, 0, 0.0025, 0.0415, 'glow', 48);
  }

  // Exhaust: 25 × 25 cm frame, louvre slats across the opening.
  function exhaust(T, P) {
    const s = roundRect(T, 0.25, 0.25, 0.014);
    s.holes.push(roundRect(T, 0.19, 0.19, 0.006, 0, 0, new T.Path()));
    P.slab(s, 0, 0.016, 'plastic', 0.004);
    // Back cover is white so a ceiling unit seen from above is not a black hole.
    P.box(0, 0, 0.001, 0.19, 0.19, 0.002, 'plastic');
    P.box(0, 0, 0.0025, 0.19, 0.19, 0.001, 'hole');
    for (let i = 0; i < 9; i++) {
      const y = -0.095 + 0.19 * (i + 0.5) / 9;
      P.box(0, y, 0.011, 0.19, 0.019, 0.0022, 'plastic', -0.62);
    }
  }

  // Split AC indoor ± 80 × 28 × 20 cm: curved front, intake grille on top,
  // air outlet + louvre flap below, small display.
  function acFront(t) {
    const a = Math.PI * (0.10 + 0.80 * t);
    return [0.112 + 0.088 * Math.sin(a), 0.14 - 0.255 * t];
  }
  function ac(T, P) {
    const W = 0.80, b = 0.012;
    // Profile in (n, u), drawn as shape (x = n, y = u).
    const s = new T.Shape();
    s.moveTo(0, 0.14);
    s.lineTo(0.145, 0.14);
    s.quadraticCurveTo(0.158, 0.14, 0.164, 0.108);
    for (let i = 2; i <= 16; i++) { const p = acFront(i / 16 * 0.875 + 0.0625); s.lineTo(p[0], p[1]); }
    s.lineTo(0.115, -0.115);
    s.lineTo(0.082, -0.134);
    s.lineTo(0.004, -0.14);
    s.lineTo(0, -0.14);
    s.lineTo(0, 0.14);
    const g = new T.ExtrudeGeometry(s, {
      depth: W - 2 * b, bevelEnabled: true, bevelThickness: b, bevelSize: b * 0.8, bevelOffset: -b * 0.8,
      bevelSegments: 4, curveSegments: 12,
    });
    // shape x → local z (out), shape y → local y (up), extrude z → local -x.
    const m = new T.Matrix4().makeBasis(new T.Vector3(0, 0, 1), new T.Vector3(0, 1, 0), new T.Vector3(-1, 0, 0));
    m.setPosition(W / 2 - b, 0, 0);
    P.add(g, 'plastic', m);
    // Intake grille slots on top.
    for (let i = 0; i < 10; i++) P.box(0, 0.1405, 0.02 + i * 0.013, W - 0.08, 0.0012, 0.006, 'dark');
    // Air outlet channel and louvre flap.
    P.box(0, -0.1195, 0.10, W - 0.07, 0.008, 0.034, 'hole', 0.55);
    P.box(0, -0.122, 0.128, W - 0.09, 0.0035, 0.045, 'plastic', 0.45);
    // Front panel seam and display with LED.
    const sp = acFront(0.30);
    P.box(0, sp[1], sp[0] + 0.0002, W - 0.03, 0.0015, 0.001, 'shadow', -0.28);
    const dp = acFront(0.62);
    P.box(W / 2 - 0.12, dp[1], dp[0] - 0.001, 0.06, 0.018, 0.004, 'glass', 0.52);
    const led = new T.CircleGeometry(0.0025, 16);
    led.applyMatrix4(new T.Matrix4().makeRotationX(0.52));
    led.translate(W / 2 - 0.07, dp[1], dp[0] + 0.0012);
    P.add(led, 'led');
  }

  // Electric water heater: soft white box, thermostat knob, two pipes below.
  function waterHeater(T, P) {
    const W = 0.36, H = 0.48, D = 0.24;
    P.slab(roundRect(T, W, H, 0.06), 0, D, 'plastic', 0.022);
    P.cyl(0, -0.15, D - 0.004, D + 0.004, 0.031, 'shadow', 40);
    P.cyl(0, -0.15, D, D + 0.016, 0.024, 'metal', 40);
    P.box(0, -0.141, D + 0.0165, 0.004, 0.016, 0.0012, 'dark');
    P.disc(0.07, -0.15, D + 0.0002, 0.004, 'led', 16);
    for (const x of [-0.07, 0.07]) {
      const g = new T.CylinderGeometry(0.011, 0.011, 0.11, 20);
      g.translate(x, -H / 2 - 0.045, 0.12);
      P.add(g, 'metal');
      const nut = new T.CylinderGeometry(0.016, 0.016, 0.018, 6);
      nut.translate(x, -H / 2 - 0.006, 0.12);
      P.add(nut, 'metal');
    }
  }

  // MCB panel: grey enclosure, door with window over a row of breakers.
  function panel(T, P) {
    const W = 0.22, H = 0.30, D = 0.09;
    P.slab(roundRect(T, W, H, 0.01), 0, D, 'panelBody', 0.005);
    P.slab(roundRect(T, W - 0.026, H - 0.036, 0.006, 0, -0.004), D - 0.001, D + 0.003, 'panelDoor', 0.0012);
    P.box(0, 0.05, D + 0.0028, 0.165, 0.068, 0.002, 'glass');
    for (let i = 0; i < 6; i++) {
      const x = -0.0625 + i * 0.025;
      P.box(x, 0.05, D + 0.0035, 0.0165, 0.054, 0.003, 'plastic');
      P.box(x, 0.056, D + 0.0062, 0.0075, 0.014, 0.004, 'dark');
    }
    P.box(0.078, -0.075, D + 0.006, 0.012, 0.03, 0.006, 'metal');
  }

  const BUILD = {
    outlet: (T, P) => outlet(T, P, false),
    outletDouble: (T, P) => outlet(T, P, true),
    switchSingle: (T, P) => switches(T, P, 1),
    switchDouble: (T, P) => switches(T, P, 2),
    tvData: tvData,
    lamp: downlight,
    exhaustFan: exhaust,
    ac: ac,
    waterHeater: waterHeater,
    panel: panel,
  };

  // Device frame in data coordinates (z up): x right, y up, z = normal.
  function frameOf(T, p) {
    const n = new T.Vector3(+(p.n && p.n[0]) || 0, +(p.n && p.n[1]) || 0, p.n ? +p.n[2] || 0 : -1);
    if (n.lengthSq() < 1e-9) n.set(0, 0, -1);
    n.normalize();
    const up = Math.abs(n.z) > 0.9 ? new T.Vector3(0, 1, 0) : new T.Vector3(0, 0, 1);
    const u = up.clone().addScaledVector(n, -up.dot(n)).normalize();
    const r = new T.Vector3().crossVectors(u, n);
    const c = p.c || [];
    return new T.Matrix4().makeBasis(r, u, n).setPosition(+c[0] || 0, +c[1] || 0, +c[2] || 0);
  }

  /// Meshes for one floor's points: one merged mesh per material, with
  /// picks (triangle ranges) per point like the other viewer meshes.
  function build(T, points, ctx) {
    const accs = {};
    for (const p of points || []) {
      const make = BUILD[p.k];
      if (!make) continue;
      const P = new Parts(T);
      make(T, P);
      const M = frameOf(T, p);
      const ceiling = !!(p.n && +p.n[2] < -0.5);
      const info = {
        kind: 'electrical', id: String(p.id || ''), k: p.k, floor: ctx.fi, ceiling: ceiling,
        h: ceiling ? null : (+(p.c && p.c[2]) || 0) - (ctx.floorZ || 0),
      };
      for (const part of P.list) {
        const g = part.geo.index ? part.geo.toNonIndexed() : part.geo;
        if (g !== part.geo) part.geo.dispose();
        g.applyMatrix4(M);
        const a = accs[part.key] || (accs[part.key] = { p: [], n: [], picks: [] });
        const s0 = a.p.length / 9;
        const pos = g.attributes.position.array, nrm = g.attributes.normal.array;
        for (let i = 0; i < pos.length; i++) { a.p.push(pos[i]); a.n.push(nrm[i]); }
        const e = a.p.length / 9;
        const last = a.picks[a.picks.length - 1];
        if (last && last.info === info && last.end === s0) last.end = e;
        else a.picks.push({ start: s0, end: e, info: info });
        g.dispose();
      }
    }
    const out = [];
    for (const key in accs) {
      const a = accs[key];
      if (!a.p.length) continue;
      const g = new T.BufferGeometry();
      g.setAttribute('position', new T.Float32BufferAttribute(a.p, 3));
      g.setAttribute('normal', new T.Float32BufferAttribute(a.n, 3));
      g.computeBoundingSphere();
      const mr = material(T, ctx, key);
      const mesh = new T.Mesh(g, mr);
      const glow = key === 'glow' || key === 'led';
      mesh.castShadow = !glow;
      mesh.receiveShadow = !glow;
      mesh.userData = { fi: ctx.fi, layer: 'electrical', key: 'el:' + key, picks: a.picks, mr: mr, cast: !glow };
      ctx.group.add(mesh);
      out.push(mesh);
    }
    return out;
  }

  const num = (v, d) => (Math.round(v * Math.pow(10, d)) / Math.pow(10, d)).toFixed(d).replace('.', ',');

  /// Info card text for a tapped point.
  function card(info, lang) {
    const L = LABEL[lang === 'en' ? 'en' : 'id'];
    const lines = [];
    if (info.ceiling) lines.push(lang === 'en' ? 'On the ceiling' : 'Di plafon');
    else if (info.h != null) lines.push((lang === 'en' ? 'Height from floor ' : 'Tinggi dari lantai ') + num(info.h, 2) + ' m');
    return { title: L[info.k] || (lang === 'en' ? 'Electrical point' : 'Titik listrik'), lines: lines };
  }

  window.SketYukElectrical = { build: build, card: card, kinds: Object.keys(BUILD) };
})();
