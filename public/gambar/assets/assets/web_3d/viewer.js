// SketYuk! realistic 3D viewer (three.js, offline, inside a WebView).
//
// Input: Scene3DData JSON (lib/features/viewer_3d/domain/scene_3d_data.dart).
// Data coordinates are meters, z up; a root group rotated -90 deg about X
// maps them to three.js (y up). Classic script: the page runs from file://
// where ES modules are blocked, so three is loaded as window.THREE.
//
// Dart -> JS: SketYuk.load(scene, settings), SketYuk.setSettings(partial),
//             SketYuk.takePhoto(), SketYuk.takeThumb()
// JS -> Dart: SketYukBridge.postMessage(JSON) with type ready | loaded |
//             quality | settings | photo | thumb | tap | error | noWebGL2
(function () {
  'use strict';
  const T = window.THREE;

  // ---------------------------------------------------------------- bridge
  function post(type, data) {
    const msg = JSON.stringify(Object.assign({ type: type }, data || {}));
    if (window.SketYukBridge && window.SketYukBridge.postMessage) {
      window.SketYukBridge.postMessage(msg);
    } else if (window.parent !== window) {
      window.parent.postMessage(msg, '*');
    } else {
      console.log('[bridge]', type, data && data.dataUrl ? '(photo ' + data.width + 'x' + data.height + ')' : data || '');
    }
  }
  window.addEventListener('error', (e) => post('error', { message: String(e.message || e) }));
  window.addEventListener('unhandledrejection', (e) =>
    post('error', { message: String((e.reason && e.reason.message) || e.reason) }));

  // ------------------------------------------------------------- materials
  // tex: texture set in tex/ (see LICENSES.md); s: meters per texture tile.
  const MATS = {
    wallPlaster: { label: 'Dinding plester aci', en: 'Plastered wall', tex: 'plaster', s: 2, color: 0xf3eee4, rough: 0.9, ns: 0.35 },
    wallBrick: { label: 'Dinding bata ekspos', en: 'Exposed brick wall', tex: 'brick', s: 1, rough: 0.85 },
    wallTile: { label: 'Keramik dinding', en: 'Wall tile', tex: 'tile', s: 1.2, rough: 0.3, ns: 0.5 },
    floorTile: { label: 'Lantai keramik', en: 'Tiled floor', tex: 'tile', s: 2.4, rough: 0.35, ns: 0.5 },
    floorWood: { label: 'Lantai kayu', en: 'Wood floor', tex: 'woodfloor', s: 1.6, rough: 0.6 },
    floorConcrete: { label: 'Lantai beton', en: 'Concrete floor', tex: 'concrete', s: 2, rough: 0.85 },
    floorPaving: { label: 'Paving', en: 'Paving', tex: 'brick', s: 1.6, rough: 0.9 },
    ceilingGypsum: { label: 'Plafon gipsum', en: 'Gypsum ceiling', tex: 'plaster', s: 3, color: 0xfbf9f5, rough: 0.95, ns: 0.15 },
    ceilingPvc: { label: 'Plafon PVC', en: 'PVC ceiling', color: 0xf6f6f3, rough: 0.45 },
    roofTileClay: { label: 'Genteng keramik', en: 'Clay roof tile', tex: 'rooftile', s: 1.5, rough: 0.7, ns: 1.2 },
    roofTileConcrete: { label: 'Genteng beton', en: 'Concrete roof tile', tex: 'roofconc', s: 1.8, color: 0xa3a7ab, rough: 0.8, ns: 1.2 },
    roofSpandek: { label: 'Atap spandek', en: 'Metal sheet roof', tex: 'spandek', s: 1, color: 0xa1443a, rough: 0.45, metal: 0.5, ns: 1.5 },
    roofAlderon: { label: 'Atap UPVC (alderon)', en: 'UPVC roof (alderon)', tex: 'spandek', s: 1, color: 0xeae6dd, rough: 0.5, ns: 1.5 },
    roofBitumen: { label: 'Atap bitumen', en: 'Bitumen roof', tex: 'roofconc', s: 1.2, color: 0x5d4c45, rough: 0.9 },
    roofConcrete: { label: 'Dak beton', en: 'Concrete deck', tex: 'concrete', s: 2, rough: 0.85 },
    roofPolycarbonate: { label: 'Atap polikarbonat', en: 'Polycarbonate roof', color: 0xd3e8f3, rough: 0.15, opacity: 0.45 },
    concrete: { label: 'Beton', en: 'Concrete', tex: 'concrete', s: 2, rough: 0.85 },
    glass: { label: 'Kaca', en: 'Glass', color: 0x9db9c9, rough: 0.05, opacity: 0.35 },
    wood: { label: 'Kayu', en: 'Timber', tex: 'wood', s: 0.8, color: 0xe0b98c, rough: 0.6, ns: 0.6 },
    steelLight: { label: 'Baja ringan', en: 'Light steel', color: 0xc8ced4, rough: 0.35, metal: 0.8 },
    steelHollow: { label: 'Besi hollow', en: 'Hollow steel', color: 0x40464d, rough: 0.5, metal: 0.4 },
    steelBlack: { label: 'Besi hitam', en: 'Black steel', color: 0x2b2b2b, rough: 0.55, metal: 0.4 },
    gutter: { label: 'Talang', en: 'Gutter', color: 0xb9bdc1, rough: 0.4, metal: 0.3 },
    fascia: { label: 'Lisplang', en: 'Fascia board', color: 0xebe6dc, rough: 0.6 },
    soffit: { label: 'Plafon teritis', en: 'Eaves ceiling', tex: 'plaster', s: 3, color: 0xf5f2eb, rough: 0.9, ns: 0.15 },
    flashing: { label: 'Nok / bubungan', en: 'Ridge cap', color: 0x6b6f73, rough: 0.6 },
    handle: { label: 'Gagang', en: 'Handle', color: 0xc3c7cb, rough: 0.3, metal: 0.9 },
    unknown: { label: 'Bahan lain', en: 'Other material', color: 0xcccccc, rough: 0.8 },
  };
  // Low quality keeps normal maps only where the relief really shows.
  const LOW_NORMALS = { brick: 1, rooftile: 1, roofconc: 1, spandek: 1 };

  // Struktur layer: one flat color per material, orange = span too long.
  const STRUCT_COLORS = {
    steelLight: 0x3db3e6, steelHollow: 0x6b7886, steelBlack: 0x2f2f2f,
    wood: 0xa86b32, concrete: 0x9d9d97, unknown: 0xb5b5b5,
  };
  const WARN_COLOR = 0xff8a1f;

  // Section sizes (m) and a rule-of-thumb max free span between supports.
  const PROFILES = {
    c75: { w: 0.035, d: 0.075, label: 'Baja ringan C75', en: 'Light steel C75', max: 2.4, rank: 2 },
    reng: { w: 0.045, d: 0.03, label: 'Reng baja ringan', en: 'Light steel batten', max: 1.2, rank: 0 },
    hollow4x4: { w: 0.04, d: 0.04, label: 'Hollow 4×4', en: 'Hollow 4×4', max: 1.5, rank: 1 },
    hollow10x10: { w: 0.1, d: 0.1, label: 'Hollow 10×10', en: 'Hollow 10×10', max: 3.5, rank: 3 },
    concreteBeam: { w: 0.15, d: 0.2, label: 'Balok beton', en: 'Concrete beam', max: 4, rank: 4 },
    concreteColumn: { w: 0.15, d: 0.15, label: 'Kolom beton', en: 'Concrete column', max: 4, rank: 4 },
    timber: { w: 0.05, d: 0.07, label: 'Kayu', en: 'Timber', max: 2, rank: 2 },
  };

  const LAYERS = [
    ['structure', 'Struktur'], ['roof', 'Atap'], ['ceiling', 'Plafon'],
    ['walls', 'Dinding'], ['columns', 'Kolom'], ['openings', 'Pintu & jendela'], ['floor', 'Lantai'], ['stairs', 'Tangga'],
  ];

  const LAYER_LABEL = Object.fromEntries(LAYERS);

  // World axes (see root in init): x = plan x, y = up, z = plan y. The front
  // (street, roof overhangFront) is the large plan y = large z, the bottom of
  // the 2D sketch. "Atas" keeps plan y pointing down the screen like the sketch.
  const ANGLES = [
    ['depan34', 'Serong', [0.65, 0.42, 1]],
    ['depan', 'Depan', [0, 0.22, 1]],
    ['kanan', 'Samping', [1, 0.3, 0.12]],
    ['belakang', 'Belakang', [-0.6, 0.4, -1]],
    ['atas', 'Atas', [0.001, 1, 0.18]],
  ];

  const num = (v, d) => {
    const s = (Math.round(v * Math.pow(10, d)) / Math.pow(10, d)).toFixed(d);
    return lang === 'en' ? s : s.replace('.', ',');
  };

  // -------------------------------------------------------------- geometry
  const UP = new T.Vector3(0, 0, 1);
  const vec = (a) => new T.Vector3(+(a && a[0]) || 0, +(a && a[1]) || 0, +(a && a[2]) || 0);

  function newell(pts) {
    const n = new T.Vector3();
    for (let i = 0; i < pts.length; i++) {
      const a = pts[i], b = pts[(i + 1) % pts.length];
      n.x += (a.y - b.y) * (a.z + b.z);
      n.y += (a.z - b.z) * (a.x + b.x);
      n.z += (a.x - b.x) * (a.y + b.y);
    }
    return n;
  }

  // Texture axes on a plane: u horizontal, v up the slope (tile rows level).
  function basis(N) {
    const t = Math.abs(N.z) > 0.999 ? new T.Vector3(1, 0, 0) : new T.Vector3().crossVectors(UP, N).normalize();
    return [t, new T.Vector3().crossVectors(N, t)];
  }

  function clean(pts) {
    const out = [];
    for (const p of pts) {
      if (!isFinite(p.x) || !isFinite(p.y) || !isFinite(p.z)) return [];
      if (!out.length || out[out.length - 1].distanceToSquared(p) > 1e-10) out.push(p);
    }
    if (out.length > 1 && out[0].distanceToSquared(out[out.length - 1]) < 1e-10) out.pop();
    return out;
  }

  // Triangle soup for one mesh (one floor x layer x material).
  class Acc {
    constructor() { this.p = []; this.n = []; this.uv = []; this.picks = []; }
    get tris() { return this.p.length / 9; }
    begin(info) { this.s0 = this.tris; this.info = info; }
    end() {
      const e = this.tris;
      if (e <= this.s0) return;
      const last = this.picks[this.picks.length - 1];
      if (last && last.info === this.info && last.end === this.s0) last.end = e;
      else this.picks.push({ start: this.s0, end: e, info: this.info });
    }
    poly(pts, N, s) {
      const [t, b] = basis(N);
      let faces;
      if (pts.length === 3) faces = [[0, 1, 2]];
      else faces = T.ShapeUtils.triangulateShape(pts.map((p) => new T.Vector2(p.dot(t), p.dot(b))), []);
      const e1 = new T.Vector3(), e2 = new T.Vector3();
      for (const f of faces) {
        let i = f[0], j = f[1], k = f[2];
        e1.subVectors(pts[j], pts[i]); e2.subVectors(pts[k], pts[i]);
        if (e1.cross(e2).dot(N) < 0) { const x = j; j = k; k = x; }
        for (const q of [pts[i], pts[j], pts[k]]) {
          this.p.push(q.x, q.y, q.z);
          this.n.push(N.x, N.y, N.z);
          this.uv.push(q.dot(t) / s, q.dot(b) / s);
        }
      }
    }
  }

  // Planar polygon, extruded backwards by `thick` when > 0. Returns area.
  function addSurface(acc, raw, thick, s) {
    const pts = clean(raw.map(vec));
    if (pts.length < 3) return 0;
    const nn = newell(pts);
    const area = nn.length() / 2;
    if (area < 1e-6) return 0;
    const N = nn.normalize();
    acc.poly(pts, N, s);
    if (thick > 0) {
      const off = N.clone().multiplyScalar(-thick);
      const back = pts.map((p) => p.clone().add(off)).reverse();
      acc.poly(back, N.clone().negate(), s);
      for (let i = 0; i < pts.length; i++) {
        const p0 = pts[i], p1 = pts[(i + 1) % pts.length];
        const sn = new T.Vector3().subVectors(p1, p0).cross(N);
        if (sn.lengthSq() < 1e-10) continue;
        acc.poly([p0, p0.clone().add(off), p1.clone().add(off), p1], sn.normalize(), s);
      }
    }
    return area;
  }

  // Box in a local frame (O origin, X/Y/Z unit axes); c = local center,
  // size = full extents along X/Y/Z.
  function addBox(acc, O, X, Y, Z, c, size, s) {
    const C = O.clone().addScaledVector(X, c[0]).addScaledVector(Y, c[1]).addScaledVector(Z, c[2]);
    const hx = X.clone().multiplyScalar(size[0] / 2);
    const hy = Y.clone().multiplyScalar(size[1] / 2);
    const hz = Z.clone().multiplyScalar(size[2] / 2);
    const face = (n, a, b) => {
      const ctr = C.clone().add(n);
      const pts = [
        ctr.clone().sub(a).sub(b), ctr.clone().add(a).sub(b),
        ctr.clone().add(a).add(b), ctr.clone().sub(a).add(b),
      ];
      acc.poly(pts, n.clone().normalize(), s);
    };
    if (size[0] <= 0 || size[1] <= 0 || size[2] <= 0) return;
    face(hx, hy, hz); face(hx.clone().negate(), hy, hz);
    face(hy, hx, hz); face(hy.clone().negate(), hx, hz);
    face(hz, hx, hy); face(hz.clone().negate(), hx, hy);
  }

  // Frame along a bar: X along it, Y horizontal across, Z "up" across.
  function barFrame(a, b) {
    const X = new T.Vector3().subVectors(b, a);
    const L = X.length();
    X.normalize();
    const Y = Math.abs(X.z) > 0.999 ? new T.Vector3(1, 0, 0) : new T.Vector3().crossVectors(UP, X).normalize();
    const Z = new T.Vector3().crossVectors(X, Y);
    return { X: X, Y: Y, Z: Z, L: L };
  }

  // ------------------------------------------------------------ state
  const stage = document.getElementById('stage');
  const $ = (id) => document.getElementById(id);
  let renderer = null, scene = null, camera = null, controls = null, root = null;
  let sun = null, hemi = null, groundShadow = null, groundAo = null, highlight = null;
  let quality = 'low', detected = null;
  let data = null;            // last scene JSON
  let floorsInfo = [];        // [{group, level, name, z}]
  let meshes = [];            // normal meshes (built once per scene)
  let structMeshes = [];      // built only while the Struktur layer is on
  let structBars = [];        // [{fi, bar, info}]
  let bounds = null;          // {center: Vector3 (world), radius}
  const texCache = {}, matCache = {}, maketCache = {};
  let ghostMat = null;
  let basePR = 1, dragPR = 0.75, lowRes = false, dragging = false;
  // "Hapus animasi" di setelan HP: kamera langsung pindah, tanpa luncuran.
  const lessMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
  let anim = null, rafId = 0;
  let composer = null;        // Tajam only: render + GTAO + output (tone map)
  let details = [];           // Tajam only: bolts / base plates, shown up close
  // Melihat potongan: kamera sejajar lurus ke bidang potong, terkunci.
  let persp = null;           // the normal orbit camera
  let ortho = null;           // section camera
  let orbitTarget = null;     // orbit target to return to after a section
  let capMeshes = [], capsOf = null;
  const inSection = () => !!camera && camera === ortho;

  const settings = {
    quality: 'auto', maket: false, groundShadow: true, floor: -1,
    layers: { structure: false, roof: true, ceiling: true, walls: true, columns: true, openings: true, floor: true, stairs: true },
  };

  // ------------------------------------------------------------- textures
  const texWaiters = {};
  window.__skyTex = function (name, url) {
    const w = texWaiters[name];
    if (w) { delete texWaiters[name]; w(url); }
  };
  function loadTexData(name) {
    return new Promise((resolve, reject) => {
      texWaiters[name] = resolve;
      const s = document.createElement('script');
      s.src = 'tex/' + name + '.js';
      s.onload = () => s.remove();
      s.onerror = () => { delete texWaiters[name]; s.remove(); reject(new Error('tekstur ' + name + ' tidak ada')); };
      document.head.appendChild(s);
    });
  }
  function loadTexture(name, srgb) {
    if (!texCache[name]) {
      texCache[name] = loadTexData(name).then((url) => {
        const img = new Image();
        img.src = url;
        return img.decode().then(() => {
          const tx = new T.Texture(img);
          tx.wrapS = tx.wrapT = T.RepeatWrapping;
          tx.colorSpace = srgb ? T.SRGBColorSpace : T.NoColorSpace;
          tx.anisotropy = Math.min(quality === 'high' ? 8 : 2, renderer.capabilities.getMaxAnisotropy());
          tx.needsUpdate = true;
          return tx;
        });
      });
    }
    return texCache[name];
  }

  // Key "wallPlaster#a1b2c3" = material dengan warna pilihan user (cat /
  // keramik). Tanpa "#" = warna bawaan material.
  function baseKey(key) { const i = key.indexOf('#'); return i > 0 ? key.slice(0, i) : key; }

  function realMat(fullKey) {
    if (matCache[fullKey]) return matCache[fullKey];
    const key = baseKey(fullKey);
    const tint = fullKey.length > key.length ? fullKey.slice(key.length) : '';
    const d = MATS[key] || MATS.unknown;
    const m = new T.MeshStandardMaterial({
      color: tint ? new T.Color(tint) : d.color != null ? d.color : 0xffffff,
      roughness: d.rough != null ? d.rough : 0.8,
      metalness: (d.metal || 0) * (quality === 'high' ? 1 : 0.35),
    });
    clip(m);
    if (d.opacity) { m.transparent = true; m.opacity = d.opacity; m.depthWrite = false; }
    if (quality === 'high' && (key === 'glass' || key === 'wallTile' || key === 'floorTile')) m.envMapIntensity = 1.4;
    if (d.tex) {
      const res = quality === 'high' ? '1k' : '512';
      loadTexture(d.tex + '_col_' + res, true).then((tx) => { m.map = tx; m.needsUpdate = true; bake(); })
        .catch((e) => post('error', { message: e.message }));
      if (quality === 'high' || LOW_NORMALS[d.tex]) {
        loadTexture(d.tex + '_nrm_' + res, false).then((tx) => {
          m.normalMap = tx;
          m.normalScale.set(d.ns || 1, d.ns || 1);
          m.needsUpdate = true;
          requestRender();
        }).catch((e) => post('error', { message: e.message }));
      }
    }
    matCache[fullKey] = m;
    return m;
  }

  function maketMat(fullKey) {
    const key = baseKey(fullKey);
    const glassy = key === 'glass' || key === 'roofPolycarbonate';
    const k = glassy ? 'glass' : key.indexOf('struct:') === 0 ? key : 'solid';
    if (!maketCache[k]) {
      maketCache[k] = glassy
        ? clip(new T.MeshStandardMaterial({ color: 0xd4e6ef, roughness: 0.2, transparent: true, opacity: 0.4, depthWrite: false }))
        : k === 'solid' ? clip(new T.MeshStandardMaterial({ color: 0xf2f0eb, roughness: 0.92 })) : structMat(key);
    }
    return maketCache[k];
  }

  function structMat(key) {
    if (!matCache[key]) {
      const c = key === 'struct:warn' ? WARN_COLOR : STRUCT_COLORS[key.slice(7)] || STRUCT_COLORS.unknown;
      matCache[key] = clip(new T.MeshStandardMaterial({ color: c, roughness: 0.55, metalness: 0.1 }));
    }
    return matCache[key];
  }

  // Floor cut plane, shared by every material. Per-material planes (not
  // renderer.clippingPlanes) so the baked shadow is cut as well.
  const clipPlanes = [];
  function clip(m) { m.clippingPlanes = clipPlanes; m.clipShadows = true; return m; }

  // --------------------------------------------------------------- render
  function requestRender() { if (!rafId && renderer) rafId = requestAnimationFrame(frame); }
  function bake() { if (renderer) { renderer.shadowMap.needsUpdate = true; requestRender(); } }

  function frame(t) {
    rafId = 0;
    if (!renderer) return;
    let moving = false;
    if (anim) moving = stepAnim(t) || moving;
    if (controls.update()) moving = true;
    // Zoomed back out in a section: put the drawing back in the middle.
    if (inSection() && camera.zoom <= 1.001 && !dragging) placeSection();
    updateDetails();
    // AO only on still frames: while dragging the plain pass keeps it smooth.
    if (composer && !lowRes && !inSection()) composer.render();
    else renderer.render(scene, camera);
    if (moving) requestRender();
    else if (lowRes && !dragging) { setLowRes(false); requestRender(); }
  }

  function setLowRes(on) {
    if (lowRes === on) return;
    lowRes = on;
    renderer.setPixelRatio(on ? dragPR : basePR);
    resize();
  }

  function resize() {
    if (!renderer) return;
    const w = stage.clientWidth || 1, h = stage.clientHeight || 1;
    renderer.setSize(w, h, false);
    if (composer) {
      composer.setPixelRatio(renderer.getPixelRatio());
      composer.setSize(w, h);
    }
    persp.aspect = w / h;
    persp.updateProjectionMatrix();
    if (inSection()) sizeSection();
    requestRender();
  }

  // ------------------------------------------------------------ quality
  function probeWebGL2() {
    const c = document.createElement('canvas');
    const gl = c.getContext('webgl2');
    if (!gl) return null;
    let gpu = '';
    try {
      const ext = gl.getExtension('WEBGL_debug_renderer_info');
      if (ext) gpu = String(gl.getParameter(ext.UNMASKED_RENDERER_WEBGL) || '');
    } catch (e) { /* not exposed */ }
    const g = gpu.toLowerCase();
    const mem = navigator.deviceMemory || 0, cores = navigator.hardwareConcurrency || 0;
    const maxTex = gl.getParameter(gl.MAX_TEXTURE_SIZE);
    const weakGpu = /mali-(4|t|g3\d|g5\d|g68)|adreno[^0-9]*(3\d\d|4\d\d|50\d|51\d|53\d|60\d|61\d)|powervr|sgx|swiftshader|llvmpipe/.test(g);
    const low = weakGpu || (mem && mem <= 4) || (cores && cores <= 4) || maxTex < 4096;
    const lose = gl.getExtension('WEBGL_lose_context');
    if (lose) lose.loseContext();
    return { value: low ? 'low' : 'high', gpu: gpu };
  }

  // --------------------------------------------------------------- setup
  function teardown() {
    if (!renderer) return;
    cancelAnimationFrame(rafId); rafId = 0;
    for (const k in texCache) texCache[k].then((tx) => tx.dispose()).catch(() => {});
    for (const k in texCache) delete texCache[k];
    for (const k in matCache) { matCache[k].dispose(); delete matCache[k]; }
    for (const k in maketCache) { maketCache[k].dispose(); delete maketCache[k]; }
    disposeTree(scene);
    if (composer) composer.dispose();
    composer = null; details = [];
    controls.dispose();
    renderer.dispose();
    renderer.forceContextLoss();
    renderer.domElement.remove();
    renderer = null; meshes = []; structMeshes = []; highlight = null;
    capMeshes = []; capsOf = null;
  }

  function disposeTree(obj) {
    obj.traverse((o) => { if (o.geometry) o.geometry.dispose(); });
  }

  function setup() {
    const hi = quality === 'high';
    // Antialias in both modes: without it wall edges and roof lines look jagged.
    renderer = new T.WebGLRenderer({ antialias: true, alpha: true, powerPreference: hi ? 'high-performance' : 'default' });
    const dpr = window.devicePixelRatio || 1;
    basePR = hi ? Math.min(dpr, 2) : Math.min(dpr, 1.25);
    dragPR = hi ? Math.min(dpr, 1.25) : Math.min(dpr, 0.75);
    renderer.setPixelRatio(basePR);
    renderer.outputColorSpace = T.SRGBColorSpace;
    renderer.toneMapping = T.ACESFilmicToneMapping;
    renderer.toneMappingExposure = 1.0;
    renderer.shadowMap.enabled = true;
    renderer.shadowMap.type = T.PCFShadowMap;
    renderer.shadowMap.autoUpdate = false; // baked: re-rendered only when the scene changes
    renderer.localClippingEnabled = true;
    stage.appendChild(renderer.domElement);
    const canvas = renderer.domElement;
    canvas.addEventListener('webglcontextlost', (e) => {
      e.preventDefault();
      // teardown() drops old contexts on purpose; only report the live one.
      if (renderer && renderer.domElement === canvas) post('error', { message: 'WebGL context lost' });
    });

    scene = new T.Scene();
    camera = persp = new T.PerspectiveCamera(40, 1, 0.1, 500);
    ortho = null; orbitTarget = null;
    camera.up.set(0, 1, 0);

    // Fixed midday sun (front-left, high) + sky fill.
    hemi = new T.HemisphereLight(0xe3efff, 0x8c8072, hi ? 0.55 : 1.15);
    scene.add(hemi);
    sun = new T.DirectionalLight(0xfff4e2, 3.0);
    sun.castShadow = true;
    sun.shadow.mapSize.set(hi ? 2048 : 1024, hi ? 2048 : 1024);
    sun.shadow.bias = -0.0004;
    sun.shadow.normalBias = 0.04; // 0.02 left shadow-acne stripes on walls
    scene.add(sun, sun.target);

    if (hi) {
      // Sky gradient used only as lighting/reflection environment.
      const pm = new T.PMREMGenerator(renderer);
      const sky = new T.Scene();
      const geo = new T.SphereGeometry(10, 32, 16);
      const col = [];
      const pos = geo.attributes.position;
      const top = new T.Color(0xa9c8f0), hor = new T.Color(0xf4f1ea), bot = new T.Color(0x7d7568);
      for (let i = 0; i < pos.count; i++) {
        const y = pos.getY(i) / 10;
        const c = y > 0 ? hor.clone().lerp(top, Math.pow(y, 0.6)) : hor.clone().lerp(bot, Math.min(1, -y * 3));
        col.push(c.r, c.g, c.b);
      }
      geo.setAttribute('color', new T.Float32BufferAttribute(col, 3));
      sky.add(new T.Mesh(geo, new T.MeshBasicMaterial({ side: T.BackSide, vertexColors: true })));
      scene.environment = pm.fromScene(sky, 0.02).texture;
      scene.environmentIntensity = 0.55;
      geo.dispose(); pm.dispose();
    }

    controls = new T.OrbitControls(camera, renderer.domElement);
    controls.enableDamping = !lessMotion.matches;
    controls.dampingFactor = 0.12;
    controls.screenSpacePanning = true;
    controls.maxPolarAngle = Math.PI * 0.49;
    // Mouse sama dengan Mode Cepat: tengah = putar, Shift + tengah = geser,
    // kiri hanya memilih. Jari tidak berubah.
    controls.mouseButtons = { LEFT: null, MIDDLE: T.MOUSE.ROTATE, RIGHT: null };
    const zoomBy = (e) => { controls.zoomToCursor = inSection() || e.pointerType !== 'touch'; };
    renderer.domElement.addEventListener('pointerdown', zoomBy, { capture: true });
    renderer.domElement.addEventListener('wheel', zoomBy, { capture: true, passive: true });
    controls.addEventListener('change', () => { if (dragging) fadeUi(); requestRender(); });
    controls.addEventListener('start', () => { dragging = true; anim = null; setLowRes(true); });
    controls.addEventListener('end', () => { dragging = false; hideTimer = setTimeout(poke, 250); requestRender(); });

    ghostMat = clip(new T.MeshBasicMaterial({ color: 0xffffff, transparent: true, opacity: 0.16, depthWrite: false }));
    matCache.__ghost = ghostMat;

    root = new T.Group();
    // Data is z-up with the sketch's y pointing down the plan; flip y first
    // so 3D is not a mirror image of the 2D plan (same as the old viewer),
    // then turn z-up into three's y-up. three.js flips face winding itself
    // for a mirrored matrix (also in the shadow pass and raycasts).
    root.scale.y = -1;
    root.rotation.x = -Math.PI / 2;
    scene.add(root);

    // Tajam: screen-space ambient occlusion (GTAO) darkens inside corners,
    // under eaves and where walls meet the floor. OutputPass applies the
    // renderer's ACES tone mapping and sRGB at the end of the chain.
    if (hi && T.EffectComposer && T.GTAOPass) {
      // Multisampled target: the composer's default target has no MSAA, so
      // the canvas antialias was lost in Tajam mode.
      composer = new T.EffectComposer(
        renderer,
        T.WebGLRenderTarget && T.HalfFloatType
          ? new T.WebGLRenderTarget(1, 1, { type: T.HalfFloatType, samples: 4 })
          : undefined,
      );
      composer.addPass(new T.RenderPass(scene, camera));
      const ao = new T.GTAOPass(scene, camera, 1, 1);
      ao.updateGtaoMaterial({ radius: 0.4, distanceExponent: 1.5, thickness: 1.0, scale: 1.0, samples: 12 });
      ao.updatePdMaterial({ lumaPhi: 10, depthPhi: 2, normalPhi: 3, radius: 6, rings: 2, samples: 12 });
      ao.blendIntensity = 0.85;
      composer.addPass(ao);
      composer.addPass(new T.OutputPass());
    }
    resize();
  }

  // ---------------------------------------------------------------- build
  function accFor(map, layer, key) {
    const k = layer + '|' + key;
    if (!map[k]) map[k] = { layer: layer, key: key, acc: new Acc() };
    return map[k];
  }

  function makeMesh(entry, fi, group, opts) {
    const a = entry.acc;
    if (!a.tris) return null;
    const g = new T.BufferGeometry();
    g.setAttribute('position', new T.Float32BufferAttribute(a.p, 3));
    g.setAttribute('normal', new T.Float32BufferAttribute(a.n, 3));
    g.setAttribute('uv', new T.Float32BufferAttribute(a.uv, 2));
    g.computeBoundingSphere();
    const isStruct = entry.key.indexOf('struct:') === 0;
    const mr = isStruct ? structMat(entry.key) : realMat(entry.key);
    const mesh = new T.Mesh(g, mr);
    const transparent = !!mr.transparent;
    mesh.castShadow = !transparent;
    mesh.receiveShadow = !transparent;
    if (transparent) mesh.renderOrder = 2;
    mesh.userData = { fi: fi, layer: entry.layer, key: entry.key, picks: a.picks, mr: mr, cast: !transparent, struct: !!(opts && opts.struct) };
    group.add(mesh);
    return mesh;
  }

  // Material a nok/ridge bar should look like: the roof it caps.
  function roofMatOf(floor, g) {
    for (const s of floor.surfaces || []) if (s.g === g && s.l === 'roof' && /^roof/.test(s.m)) return s.m;
    return null;
  }

  function buildOpening(acc3, o, info) {
    const O = vec(o.c);
    const d = o.dir || [1, 0];
    const X = new T.Vector3(+d[0] || 0, +d[1] || 0, 0);
    if (X.lengthSq() < 1e-8) X.set(1, 0, 0);
    X.normalize();
    const Y = new T.Vector3(X.y, -X.x, 0);
    const Z = UP;
    const W = +o.w || 0, H = +o.h || 0, s = +o.s || 0, wt = +o.wt || 0.1;
    if (W <= 0 || H <= 0) return;
    const fw = 0.06, fd = Math.min(0.12, wt * 0.9);
    const kind = o.k || 'window';
    const style = o.st || '';
    const wood = acc3.wood, glass = acc3.glass, handle = acc3.handle;
    for (const a of [wood, glass, handle]) a.begin(info);
    // kusen
    addBox(wood, O, X, Y, Z, [-W / 2 + fw / 2, 0, s + H / 2], [fw, fd, H], 0.8);
    addBox(wood, O, X, Y, Z, [W / 2 - fw / 2, 0, s + H / 2], [fw, fd, H], 0.8);
    addBox(wood, O, X, Y, Z, [0, 0, s + H - fw / 2], [W - 2 * fw, fd, fw], 0.8);
    const cw = W - 2 * fw;
    let z0 = s, z1 = s + H - fw;
    if (kind !== 'door') { addBox(wood, O, X, Y, Z, [0, 0, s + fw / 2], [W - 2 * fw, fd, fw], 0.8); z0 = s + fw; }
    const ch = z1 - z0;
    if (cw <= 0.02 || ch <= 0.02) { for (const a of [wood, glass, handle]) a.end(); return; }

    const isShutter = style === 'rollingDoor' || style === 'rollingDoorSplit';
    if (kind === 'door' && isShutter) {
      // Pintu gulung: kotak gulungan di atas + bilah mendatar rapat (bagi 2 = dua gulungan + tiang tengah).
      const parts = style === 'rollingDoorSplit' ? 2 : 1;
      const box = Math.min(0.28, ch * 0.12);
      const pw = (cw - (parts - 1) * 0.1) / parts;
      for (let p = 0; p < parts; p++) {
        const cx = -cw / 2 + pw * (p + 0.5) + p * 0.1;
        addBox(handle, O, X, Y, Z, [cx, 0, z1 - box / 2], [pw, Math.min(0.3, fd * 2), box], 0.2);
        const slats = Math.max(4, Math.round((ch - box) / 0.075));
        const sh = (ch - box) / slats;
        for (let i = 0; i < slats; i++) {
          addBox(handle, O, X, Y, Z, [cx, 0, z0 + sh * (i + 0.5)], [pw - 0.02, 0.03, sh * 0.82], 0.2);
        }
      }
      if (parts === 2) addBox(handle, O, X, Y, Z, [0, 0, z0 + (ch - box) / 2], [0.1, 0.1, ch - box], 0.2);
    } else if (kind === 'door' && style === 'garageDoor') {
      // Garasi: panel mendatar bersirip + dua pegangan.
      const secs = 4, sh = ch / secs;
      for (let i = 0; i < secs; i++) {
        addBox(wood, O, X, Y, Z, [0, 0, z0 + sh * (i + 0.5)], [cw - 0.01, 0.045, sh - 0.012], 0.8);
        addBox(wood, O, X, Y, Z, [0, 0.026, z0 + sh * (i + 0.5)], [cw * 0.9, 0.006, sh * 0.6], 0.8);
      }
      for (const hx of [-cw * 0.3, cw * 0.3]) addBox(handle, O, X, Y, Z, [hx, 0.04, z0 + sh * 0.5], [0.12, 0.02, 0.025], 0.2);
    } else if (kind === 'door' && style === 'foldingDoor') {
      // Lipat: panel tegak 6 buah berselang-seling (zigzag tipis).
      const n = 6, lw = cw / n;
      for (let i = 0; i < n; i++) {
        addBox(wood, O, X, Y, Z, [-cw / 2 + lw * (i + 0.5), i % 2 ? 0.03 : -0.03, z0 + ch / 2], [lw - 0.008, 0.025, ch - 0.01], 0.8);
      }
      addBox(handle, O, X, Y, Z, [cw / 2 - 0.08, 0.05, z0 + 1.0], [0.03, 0.02, 0.12], 0.2);
    } else if (kind === 'door' && style === 'slidingDoor') {
      const pw = cw / 2 + 0.03;
      for (let i = 0; i < 2; i++) {
        const cx = -cw / 2 + pw / 2 + i * (cw - pw);
        addBox(wood, O, X, Y, Z, [cx, i ? 0.025 : -0.025, z0 + ch / 2], [pw, 0.04, ch - 0.01], 0.8);
        addBox(handle, O, X, Y, Z, [i ? cx - pw / 2 + 0.08 : cx + pw / 2 - 0.08, i ? 0.055 : -0.055, z0 + 1.0], [0.025, 0.02, 0.15], 0.2);
      }
    } else if (kind === 'door') {
      const n = style === 'double' || style === 'doubleDoor' || W > 1.2 ? 2 : 1;
      const lw = cw / n;
      for (let i = 0; i < n; i++) {
        const cx = -cw / 2 + lw * (i + 0.5);
        addBox(wood, O, X, Y, Z, [cx, 0, z0 + ch / 2 + 0.005], [lw - 0.006, 0.04, ch - 0.01], 0.8);
        // simple raised panels both sides
        for (const side of [-1, 1]) {
          addBox(wood, O, X, Y, Z, [cx, side * 0.022, z0 + ch * 0.72], [lw * 0.62, 0.006, ch * 0.34], 0.8);
          addBox(wood, O, X, Y, Z, [cx, side * 0.022, z0 + ch * 0.28], [lw * 0.62, 0.006, ch * 0.34], 0.8);
        }
        const hx = n === 2 ? (i === 0 ? cx + lw / 2 - 0.08 : cx - lw / 2 + 0.08) : cx + lw / 2 - 0.08;
        for (const side of [-1, 1]) {
          addBox(handle, O, X, Y, Z, [hx, side * 0.03, z0 + 1.0], [0.03, 0.02, 0.03], 0.2);
          addBox(handle, O, X, Y, Z, [hx - 0.05 * (i === 1 ? -1 : 1), side * 0.045, z0 + 1.0], [0.12, 0.018, 0.018], 0.2);
        }
      }
    } else if (kind === 'vent' && (style === 'ventilation' || style === 'tiltVent')) {
      // Bouven kaca: mati (rata) atau jungkit (daun miring terbuka ke atas).
      if (style === 'ventilation') {
        addBox(glass, O, X, Y, Z, [0, 0, z0 + ch / 2], [cw, 0.006, ch], 1);
      } else {
        const ang = 0.5;
        const Yr = Y.clone().multiplyScalar(Math.cos(ang)).addScaledVector(Z, Math.sin(ang));
        const Zr = new T.Vector3().crossVectors(X, Yr);
        const Oc = O.clone().addScaledVector(Z, z0);
        addBox(glass, Oc, X, Yr, Zr, [0, 0, ch / 2], [cw, 0.006, ch], 1);
        addBox(handle, Oc, X, Yr, Zr, [0, 0, ch], [cw, 0.02, 0.02], 0.2);
      }
    } else if (kind === 'vent') {
      const slats = Math.max(2, Math.round(ch / 0.08));
      const pitch = ch / slats, ang = 0.6;
      const Yr = Y.clone().multiplyScalar(Math.cos(ang)).addScaledVector(Z, Math.sin(ang));
      const Zr = new T.Vector3().crossVectors(X, Yr);
      for (let i = 0; i < slats; i++) {
        const Oc = O.clone().addScaledVector(Z, z0 + pitch * (i + 0.5));
        addBox(wood, Oc, X, Yr, Zr, [0, 0, 0], [cw, Math.min(fd, pitch * 1.4), 0.012], 0.8);
      }
    } else {
      if (style === 'nakoWindow') {
        // Nako: bilah kaca miring bersusun.
        const slats = Math.max(3, Math.round(ch / 0.09));
        const pitch = ch / slats, ang = 0.7;
        const Yr = Y.clone().multiplyScalar(Math.cos(ang)).addScaledVector(Z, Math.sin(ang));
        const Zr = new T.Vector3().crossVectors(X, Yr);
        for (let i = 0; i < slats; i++) {
          const Oc = O.clone().addScaledVector(Z, z0 + pitch * (i + 0.5));
          addBox(glass, Oc, X, Yr, Zr, [0, 0, 0], [cw, Math.min(0.09, pitch * 1.5), 0.006], 1);
        }
        for (const a of [wood, glass, handle]) a.end();
        return;
      }
      const slideStyle = style === 'sliding' || style === 'slidingWindow';
      const oneLeaf = style === 'casementWindow' || style === 'tiltWindow' || style === 'fixedWindow';
      const n = oneLeaf ? 1 : (style === 'double' || style === 'window' || slideStyle || W > 1.0 ? 2 : 1);
      const pw = cw / n, sw = style === 'fixedWindow' ? 0.02 : 0.04;
      for (let i = 0; i < n; i++) {
        let cx = -cw / 2 + pw * (i + 0.5), y = 0, wpx = pw;
        if (slideStyle) { y = i === 0 ? -0.022 : 0.022; wpx = pw + 0.03; cx += i === 0 ? 0.015 : -0.015; }
        const zc = z0 + ch / 2;
        addBox(wood, O, X, Y, Z, [cx - wpx / 2 + sw / 2, y, zc], [sw, 0.04, ch], 0.8);
        addBox(wood, O, X, Y, Z, [cx + wpx / 2 - sw / 2, y, zc], [sw, 0.04, ch], 0.8);
        addBox(wood, O, X, Y, Z, [cx, y, z0 + sw / 2], [wpx - 2 * sw, 0.04, sw], 0.8);
        addBox(wood, O, X, Y, Z, [cx, y, z1 - sw / 2], [wpx - 2 * sw, 0.04, sw], 0.8);
        addBox(glass, O, X, Y, Z, [cx, y, zc], [wpx - 2 * sw, 0.006, ch - 2 * sw], 1);
        const hx = slideStyle ? cx : n === 2 ? (i === 0 ? cx + wpx / 2 - 0.06 : cx - wpx / 2 + 0.06) : cx + wpx / 2 - 0.06;
        if (style !== 'fixedWindow') addBox(handle, O, X, Y, Z, [hx, y - 0.03, zc], [0.015, 0.02, 0.1], 0.2);
      }
    }
    for (const a of [wood, glass, handle]) a.end();
  }

  function addBarGeom(acc, bar, kind) {
    const a = vec(bar.a), b = vec(bar.b);
    const f = barFrame(a, b);
    if (!(f.L > 1e-4)) return;
    const prof = PROFILES[bar.pr] || PROFILES.c75;
    // Ring balok sits flush in the wall: draw it a little bigger so the two
    // surfaces never share a plane (speckles).
    const grow = bar.pr === 'concreteBeam' ? 0.008 : 0;
    const w = (+bar.w || prof.w) + grow, d = (+bar.d || prof.d) + grow;
    if (kind === 'gutter') {
      // U channel open to the sky
      addBox(acc, a, f.X, f.Y, f.Z, [f.L / 2, 0, -0.05], [f.L, 0.12, 0.008], 1);
      addBox(acc, a, f.X, f.Y, f.Z, [f.L / 2, 0.06, 0], [f.L, 0.008, 0.1], 1);
      addBox(acc, a, f.X, f.Y, f.Z, [f.L / 2, -0.06, 0], [f.L, 0.008, 0.1], 1);
    } else if (kind === 'ridge') {
      // inverted V cap over the ridge line
      const ang = 0.45, half = 0.13;
      for (const sgn of [-1, 1]) {
        const Yr = f.Y.clone().multiplyScalar(Math.cos(ang) * sgn).addScaledVector(f.Z, -Math.sin(ang));
        const Zr = new T.Vector3().crossVectors(f.X, Yr);
        const O = a.clone().addScaledVector(Yr, half);
        addBox(acc, O, f.X, Yr, Zr, [f.L / 2, 0, 0], [f.L, half * 2, 0.015], 1);
      }
    } else if (kind === 'c') {
      // light-steel C section (High quality only)
      addBox(acc, a, f.X, f.Y, f.Z, [f.L / 2, -w / 2 + 0.002, 0], [f.L, 0.004, d], 1);
      addBox(acc, a, f.X, f.Y, f.Z, [f.L / 2, 0, d / 2 - 0.002], [f.L, w, 0.004], 1);
      addBox(acc, a, f.X, f.Y, f.Z, [f.L / 2, 0, -d / 2 + 0.002], [f.L, w, 0.004], 1);
    } else {
      addBox(acc, a, f.X, f.Y, f.Z, [f.L / 2, 0, 0], [f.L, w, d], 1);
    }
  }

  function buildScene(json) {
    const t0 = performance.now();
    data = json;
    floorsInfo = [];
    structBars = [];
    const floors = (json.floors || []).slice().sort((p, q) => (p.level || 0) - (q.level || 0));
    floors.forEach((fl, fi) => {
      const group = new T.Group();
      root.add(group);
      floorsInfo.push({ group: group, level: fl.level || 0, name: fl.name || 'Lantai ' + ((fl.level || 0) + 1), z: fl.z || 0, data: fl });
      const accs = {};
      const infos = {};
      for (const s of fl.surfaces || []) {
        const key = MATS[s.m] ? s.m : 'unknown';
        const layer = LAYER_LABEL[s.l] ? s.l : 'walls';
        const ik = (s.g || '') + '|' + key + '|' + layer;
        const info = infos[ik] || (infos[ik] = { kind: 'surface', g: s.g || '', m: key, layer: layer, floor: fi, area: 0, pitch: null });
        const tint = typeof s.c === 'string' && /^#[0-9a-f]{6}$/i.test(s.c) ? s.c.toLowerCase() : '';
        const e = accFor(accs, layer, key + tint);
        e.acc.begin(info);
        const area = addSurface(e.acc, s.p || [], +s.t || 0, (MATS[key].s || 2));
        e.acc.end();
        info.area += area;
        if (layer === 'roof' && /^roof/.test(key) && area > 0) {
          const n = newell(clean((s.p || []).map(vec))).normalize();
          info.pitch = Math.round(Math.acos(Math.min(1, Math.abs(n.z))) * 180 / Math.PI);
        }
      }
      const oacc = {
        wood: accFor(accs, 'openings', 'wood').acc,
        glass: accFor(accs, 'openings', 'glass').acc,
        handle: accFor(accs, 'openings', 'handle').acc,
      };
      for (const o of fl.openings || []) {
        buildOpening(oacc, o, { kind: 'opening', g: o.g || '', k: o.k || 'window', st: o.st || '', w: +o.w || 0, h: +o.h || 0, s: +o.s || 0, floor: fi });
      }
      for (const b of fl.bars || []) {
        const layer = b.l || 'structure';
        const info = { kind: 'bar', g: b.g || '', pr: b.pr || 'c75', m: b.m || 'unknown', layer: layer, floor: fi,
          a: vec(b.a).toArray(), b: vec(b.b).toArray(), len: vec(b.a).distanceTo(vec(b.b)) };
        if (layer === 'structure') { structBars.push({ fi: fi, bar: b, info: info }); continue; }
        let key = MATS[b.m] ? b.m : 'unknown', kind = 'box';
        if (b.m === 'gutter') kind = 'gutter';
        else if (b.m === 'flashing') { kind = 'ridge'; key = roofMatOf(fl, b.g) || 'flashing'; }
        const e = accFor(accs, LAYER_LABEL[layer] ? layer : 'roof', key);
        e.acc.begin(info);
        addBarGeom(e.acc, b, kind);
        e.acc.end();
      }
      // Lapisan Listrik (electrical.js): only sent while its chip is on.
      if (fl.el && fl.el.length && window.SketYukElectrical) {
        const ctx = { fi: fi, group: group, floorZ: fl.z || 0, matCache: matCache, clip: clip };
        for (const m of window.SketYukElectrical.build(T, fl.el, ctx)) meshes.push(m);
      }
      for (const k in accs) {
        const m = makeMesh(accs[k], fi, group);
        if (m) meshes.push(m);
      }
    });
    computeSpans();
    fitBounds();
    buildGround();
    if (settings.layers.structure) buildStructure();
    buildDetails();
    applyVisibility();
    buildRail();
    buildLayerRows();
    const tris = meshes.reduce((n, m) => n + m.userData.picks.reduce((x, p) => x + p.end - p.start, 0), 0);
    $('loading').hidden = true;
    const detailCount = details.reduce((n, m) => n + m.count, 0);
    post('loaded', { quality: quality, triangles: tris, details: detailCount, ms: Math.round(performance.now() - t0), floors: floorsInfo.length });
  }

  // Tops of walls and columns per floor (scene meters): what bars rest on.
  function wallTops() {
    return floorsInfo.map((f) => {
      const tops = [];
      for (const s of f.data.surfaces || []) {
        if (s.l !== 'walls' && s.l !== 'columns') continue;
        const pts = clean((s.p || []).map(vec));
        const n = newell(pts);
        if (pts.length < 3 || n.z < 0.5 * n.length()) continue;
        const box = new T.Box3().setFromPoints(pts);
        tops.push({ pts: pts, box: box });
      }
      return tops;
    });
  }

  // Is p over (or within 10 cm of) this wall top?
  function overTop(p, pts) {
    let inside = false;
    for (let i = 0, j = pts.length - 1; i < pts.length; j = i++) {
      const a = pts[i], b = pts[j];
      if ((a.y > p.y) !== (b.y > p.y) && p.x < ((b.x - a.x) * (p.y - a.y)) / (b.y - a.y) + a.x) inside = !inside;
      const ex = b.x - a.x, ey = b.y - a.y, l2 = ex * ex + ey * ey;
      const k = l2 ? Math.max(0, Math.min(1, ((p.x - a.x) * ex + (p.y - a.y) * ey) / l2)) : 0;
      if (Math.hypot(p.x - a.x - ex * k, p.y - a.y - ey * k) < 0.1) return true;
    }
    return inside;
  }

  // Points along bar a→b (m from a) that rest on a wall or column. A beam is
  // not carried where the wall below it is open (door, window).
  function wallStops(a, b, depth, tops, openings) {
    const L = a.distanceTo(b), n = Math.max(1, Math.ceil(L / 0.1)), out = [];
    const box = new T.Box3().setFromPoints([a, b]).expandByVector(new T.Vector3(0.1, 0.1, 0.5));
    const near = tops.filter((t) => t.box.intersectsBox(box));
    if (!near.length) return out;
    const p = new T.Vector3();
    for (let i = 0; i <= n; i++) {
      p.lerpVectors(a, b, i / n);
      const lo = p.z - depth / 2 - 0.1, hi = p.z + depth / 2 + 0.15;
      if (!near.some((t) => t.box.max.z >= lo && t.box.min.z <= hi && overTop(p, t.pts))) continue;
      const open = openings.some((o) => {
        const c = vec(o.c), dx = +(o.dir && o.dir[0]) || 0, dy = +(o.dir && o.dir[1]) || 0;
        const u = (p.x - c.x) * dx + (p.y - c.y) * dy, v = (p.y - c.y) * dx - (p.x - c.x) * dy;
        const top = c.z + (+o.s || 0) + (+o.h || 0);
        return Math.abs(u) < (+o.w || 0) / 2 && Math.abs(v) < 0.2 && top <= p.z && p.z - top < 1.5;
      });
      if (!open) out.push((L * i) / n);
    }
    return out;
  }

  // Longest free span of every structure bar: supports are walls and columns
  // under it, joints (another bar's end on it) and crossings with a bar of
  // the same or heavier class.
  function computeSpans() {
    const tops = wallTops();
    const segs = structBars.map((s) => {
      const a = vec(s.bar.a), b = vec(s.bar.b);
      const p = PROFILES[s.bar.pr] || PROFILES.c75;
      return { a: a, b: b, size: Math.max(+s.bar.w || p.w, +s.bar.d || p.d), rank: p.rank, fi: s.fi,
        box: new T.Box3().setFromPoints([a, b]) };
    });
    const pa = new T.Vector3(), pb = new T.Vector3();
    for (let i = 0; i < segs.length; i++) {
      const si = segs[i], L = si.a.distanceTo(si.b);
      const bar = structBars[i].bar;
      const stops = [0, L].concat(wallStops(si.a, si.b, +bar.d || (PROFILES[bar.pr] || PROFILES.c75).d, tops[si.fi] || [],
        bar.pr === 'concreteBeam' ? floorsInfo[si.fi].data.openings || [] : []));
      for (let j = 0; j < segs.length; j++) {
        if (i === j) continue;
        const sj = segs[j];
        if (sj.fi !== si.fi) continue;
        const tol = (si.size + sj.size) / 2 + 0.05;
        if (si.box.distanceToPoint(sj.a) > tol + sj.a.distanceTo(sj.b)) continue;
        const ray = new T.Ray(si.a, new T.Vector3().subVectors(si.b, si.a).normalize());
        const d2 = ray.distanceSqToSegment(sj.a, sj.b, pa, pb);
        if (d2 > tol * tol) continue;
        const s = pa.distanceTo(si.a);
        if (s > L + tol) continue;
        const atEnd = pb.distanceTo(sj.a) < tol || pb.distanceTo(sj.b) < tol;
        if (atEnd || sj.rank >= si.rank) stops.push(Math.min(L, Math.max(0, s)));
      }
      stops.sort((x, y) => x - y);
      let span = 0;
      for (let k = 1; k < stops.length; k++) span = Math.max(span, stops[k] - stops[k - 1]);
      const info = structBars[i].info;
      const prof = PROFILES[info.pr] || PROFILES.c75;
      info.span = span;
      info.maxSpan = prof.max;
      info.warn = span > prof.max + 1e-3;
    }
  }

  function buildStructure() {
    disposeStructure();
    const perFloor = {};
    for (const s of structBars) {
      const accs = perFloor[s.fi] || (perFloor[s.fi] = {});
      const key = s.info.warn ? 'struct:warn' : 'struct:' + (STRUCT_COLORS[s.bar.m] ? s.bar.m : 'unknown');
      const e = accFor(accs, 'structure', key);
      e.acc.begin(s.info);
      addBarGeom(e.acc, s.bar, quality === 'high' && s.bar.pr === 'c75' ? 'c' : 'box');
      e.acc.end();
    }
    for (const fi in perFloor) {
      for (const k in perFloor[fi]) {
        const m = makeMesh(perFloor[fi][k], +fi, floorsInfo[fi].group, { struct: true });
        if (m) structMeshes.push(m);
      }
    }
  }

  // ------------------------------------------------------------ details
  // Tajam only, shown when the camera is close: a bolt at each end of every
  // C75 member at a truss joint (Struktur layer), and a base plate with four
  // anchors under every kanopi post (with the roof). One InstancedMesh per
  // kind and floor, in data coordinates like the rest of `root`.
  const BOLT_AXIS = new T.Vector3(0, 1, 0);

  function buildDetails() {
    details = [];
    if (quality !== 'high') return;
    const boltMat = matCache.__bolt || (matCache.__bolt = clip(new T.MeshStandardMaterial({ color: 0x3b4148, metalness: 0.7, roughness: 0.4 })));
    const plateMat = matCache.__plate || (matCache.__plate = clip(new T.MeshStandardMaterial({ color: 0x59606a, metalness: 0.6, roughness: 0.5 })));
    const boltGeo = new T.CylinderGeometry(0.011, 0.011, 0.012, 6); // hex head ~22 mm
    const anchorGeo = new T.CylinderGeometry(0.008, 0.008, 0.05, 6);
    const plateGeo = new T.BoxGeometry(0.20, 0.20, 0.01);
    const key = (v) => Math.round(v.x * 100) + ',' + Math.round(v.y * 100) + ',' + Math.round(v.z * 100);
    const m4 = new T.Matrix4(), q = new T.Quaternion(), one = new T.Vector3(1, 1, 1);
    const zUp = new T.Quaternion().setFromUnitVectors(BOLT_AXIS, new T.Vector3(0, 0, 1));

    floorsInfo.forEach((fl, fi) => {
      const bars = fl.data.bars || [];
      // Joints: a C75 end resting on another C75 member, at its end or
      // anywhere along it (webs land mid-chord). One bolt per member end,
      // on the web face, just inside the joint.
      const c75 = [];
      for (const b of bars) {
        if ((b.l || 'structure') !== 'structure' || b.pr !== 'c75') continue;
        const a = vec(b.a), c = vec(b.b);
        const d = new T.Vector3().subVectors(c, a);
        if (d.lengthSq() < 1e-6) continue;
        c75.push({ a: a, b: c, d: d.normalize() });
      }
      const bolts = [], seen = {}, onSeg = new T.Vector3();
      for (let i = 0; i < c75.length; i++) {
        const s = c75[i];
        for (const [p, dir] of [[s.a, s.d], [s.b, s.d.clone().negate()]]) {
          let n = null;
          for (let j = 0; j < c75.length && !n; j++) {
            if (j === i) continue;
            const o = c75[j];
            new T.Line3(o.a, o.b).closestPointToPoint(p, true, onSeg);
            if (onSeg.distanceToSquared(p) > 0.03 * 0.03) continue;
            const c = new T.Vector3().crossVectors(dir, o.d);
            if (c.lengthSq() > 1e-4) n = c.normalize();
          }
          if (!n) continue;
          const pos = p.clone().addScaledVector(dir, 0.05).addScaledVector(n, 0.02);
          const k = key(pos);
          if (seen[k]) continue;
          seen[k] = 1;
          q.setFromUnitVectors(BOLT_AXIS, n);
          bolts.push(m4.compose(pos, q, one).clone());
        }
      }
      // Kanopi posts: base plate + 4 anchors at the foot.
      const plates = [], anchors = [];
      for (const b of bars) {
        if (b.pr !== 'hollow10x10') continue;
        const a = vec(b.a), c = vec(b.b);
        if (Math.abs(a.x - c.x) > 0.01 || Math.abs(a.y - c.y) > 0.01) continue; // not upright
        const foot = a.z < c.z ? a : c;
        plates.push(m4.compose(new T.Vector3(foot.x, foot.y, foot.z + 0.005), new T.Quaternion(), one).clone());
        for (const [sx, sy] of [[1, 1], [1, -1], [-1, 1], [-1, -1]]) {
          anchors.push(m4.compose(new T.Vector3(foot.x + sx * 0.075, foot.y + sy * 0.075, foot.z + 0.02), zUp, one).clone());
        }
      }
      const add = (geo, mat, list, kind) => {
        if (!list.length) return;
        const im = new T.InstancedMesh(geo, mat, list.length);
        list.forEach((mx, i) => im.setMatrixAt(i, mx));
        im.instanceMatrix.needsUpdate = true;
        im.computeBoundingSphere();
        im.visible = false;
        im.userData = { fi: fi, detail: kind };
        fl.group.add(im);
        details.push(im);
      };
      add(boltGeo, boltMat, bolts, 'bolt');
      add(plateGeo, plateMat, plates, 'plate');
      add(anchorGeo, boltMat, anchors, 'plate');
    });
  }

  // Up close = zoomed in well past the framing distance (about 2.3 R).
  function updateDetails() {
    if (!details.length || !bounds) return;
    const near = !inSection() && camera.position.distanceTo(controls.target) < bounds.radius * 1.1;
    const L = settings.layers, sel = settings.floor;
    for (const m of details) {
      const fl = floorsInfo[m.userData.fi];
      const floorOk = sel < 0 || !fl || fl.level <= sel;
      const layerOn = m.userData.detail === 'bolt' ? !!L.structure : L.roof !== false;
      m.visible = near && floorOk && layerOn;
    }
  }

  function disposeStructure() {
    for (const m of structMeshes) { m.parent.remove(m); m.geometry.dispose(); }
    structMeshes = [];
  }

  function fitBounds() {
    const box = new T.Box3();
    root.updateMatrixWorld(true);
    for (const m of meshes) box.expandByObject(m);
    if (box.isEmpty()) box.set(new T.Vector3(-1, 0, -1), new T.Vector3(1, 2, 1));
    const sphere = box.getBoundingSphere(new T.Sphere());
    bounds = { box: box, center: sphere.center, radius: Math.max(1, sphere.radius) };
    const R = bounds.radius;
    const dir = new T.Vector3(-0.45, 0.85, 0.55).normalize(); // world: from front-left, high
    sun.position.copy(bounds.center).addScaledVector(dir, R * 3);
    sun.target.position.copy(bounds.center);
    const sc = sun.shadow.camera;
    sc.left = -R * 1.1; sc.right = R * 1.1; sc.top = R * 1.1; sc.bottom = -R * 1.1;
    sc.near = R * 0.5; sc.far = R * 6;
    sc.updateProjectionMatrix();
    persp.near = Math.max(0.05, R / 200);
    persp.far = R * 30;
    controls.minDistance = Math.max(1, R * 0.15);
    controls.maxDistance = R * 6;
    setAngle(settings.angle || 'depan34', false);
  }

  // Soft contact shadow only: sun shadow catcher + blurred footprint AO.
  function buildGround() {
    for (const g of [groundShadow, groundAo]) if (g) { scene.remove(g); g.geometry.dispose(); g.material.dispose(); if (g.material.alphaMap) g.material.alphaMap.dispose(); }
    const box = bounds.box;
    const y = box.min.y - 0.002;
    const sx = box.max.x - box.min.x + 8, sz = box.max.z - box.min.z + 8;
    const cx = (box.max.x + box.min.x) / 2, cz = (box.max.z + box.min.z) / 2;
    groundShadow = new T.Mesh(new T.PlaneGeometry(sx, sz), new T.ShadowMaterial({ opacity: 0.28, depthWrite: false }));
    groundShadow.rotation.x = -Math.PI / 2;
    groundShadow.position.set(cx, y, cz);
    groundShadow.receiveShadow = true;
    scene.add(groundShadow);

    // Footprint of the lowest floor's slabs + walls, blurred into an alpha map.
    const size = 256, cnv = document.createElement('canvas');
    cnv.width = cnv.height = size;
    const ctx = cnv.getContext('2d');
    ctx.fillStyle = '#000'; ctx.fillRect(0, 0, size, size);
    ctx.filter = 'blur(6px)';
    ctx.fillStyle = '#fff';
    const toPx = (x, yData) => [((x - (cx - sx / 2)) / sx) * size, ((yData - (cz - sz / 2)) / sz) * size]; // world z = data y
    const base = floorsInfo[0] && floorsInfo[0].data;
    for (const s of (base && base.surfaces) || []) {
      if (s.l !== 'floor' && s.l !== 'walls' && s.l !== 'columns') continue;
      const pts = (s.p || []).filter((p) => (+p[2] || 0) <= box.min.y + 0.3);
      if (pts.length < 2) continue;
      ctx.beginPath();
      if (pts.length === 2 || s.l === 'walls' || s.l === 'columns') {
        ctx.lineWidth = Math.max(2, ((+s.t || 0.15) / sx) * size * 2);
        ctx.strokeStyle = '#fff';
        ctx.moveTo.apply(ctx, toPx(pts[0][0], pts[0][1]));
        for (const p of pts.slice(1)) ctx.lineTo.apply(ctx, toPx(p[0], p[1]));
        ctx.stroke();
      } else {
        ctx.moveTo.apply(ctx, toPx(pts[0][0], pts[0][1]));
        for (const p of pts.slice(1)) ctx.lineTo.apply(ctx, toPx(p[0], p[1]));
        ctx.closePath();
        ctx.fill();
      }
    }
    const tx = new T.CanvasTexture(cnv);
    groundAo = new T.Mesh(new T.PlaneGeometry(sx, sz), new T.MeshBasicMaterial({ color: 0x000000, alphaMap: tx, transparent: true, opacity: 0.32, depthWrite: false }));
    groundAo.rotation.x = -Math.PI / 2;
    groundAo.position.set(cx, y - 0.001, cz);
    groundAo.renderOrder = -1;
    scene.add(groundAo);
  }

  // ------------------------------------------------------------ visibility
  function applyVisibility() {
    const L = settings.layers;
    const structOn = !!L.structure;
    const sel = settings.floor;
    // Roof/ceiling coverings (not posts) hide in a floor cut and turn
    // see-through while the frame layer is on.
    const covering = (m) => (m.userData.layer === 'roof' || m.userData.layer === 'ceiling') &&
      !/^(steel|wood$|concrete$)/.test(m.userData.key);
    const floorOk = (m) => {
      const fl = floorsInfo[m.userData.fi];
      if (sel < 0 || !fl) return true;
      if (fl.level > sel) return false;
      return !(fl.level === sel && (covering(m) || m.userData.struct));
    };
    // Floor cut: clip everything above the selected floor's ceiling line.
    const cut = sel >= 0 && floorsInfo.find((f) => f.level === sel);
    clipPlanes.length = 0;
    if (cut) clipPlanes.push(new T.Plane(new T.Vector3(0, -1, 0), cut.z + (+cut.data.h || 3) + 0.02));
    // Garis potongan: buang semua yang ada di belakang mata (data (x, y, z)
    // tampil di three sebagai (x, z, y), lihat root).
    const sc = sectionOf(settings.section);
    if (sc) clipPlanes.push(new T.Plane(new T.Vector3(sc.dx, 0, sc.dy), -(sc.dx * sc.px + sc.dy * sc.py)));
    for (const m of meshes) {
      const layer = m.userData.layer;
      m.visible = L[layer] !== false && floorOk(m);
      const ghost = structOn && covering(m);
      m.userData.ghost = ghost;
      m.material = ghost ? ghostMat : settings.maket ? maketMat(m.userData.key) : m.userData.mr;
      m.castShadow = m.userData.cast && !ghost;
    }
    for (const m of structMeshes) m.visible = floorOk(m);
    if (groundShadow) groundShadow.visible = groundAo.visible = !!settings.groundShadow && !sc;
    sun.castShadow = !sc;
    showCaps(sc, floorOk);
    buildFrameLegend();
    document.body.classList.toggle('section', !!sc);
    if (sc) { $('sheetAngle').hidden = true; syncRailVisibility(); }
    clearHighlight();
    bake();
  }

  // ---------------------------------------------------------------- camera
  /// {dx, dy, px, py} yang valid dari Flutter, atau null.
  function sectionOf(s) {
    if (!s) return null;
    const n = (v) => (typeof v === 'number' && isFinite(v) ? v : null);
    const dx = n(s.dx), dy = n(s.dy), px = n(s.px), py = n(s.py);
    if (dx === null || dy === null || px === null || py === null || (!dx && !dy)) return null;
    return { dx: dx, dy: dy, px: px, py: py };
  }

  /// Enter, move or leave the section view.
  function aimSection() {
    const sc = sectionOf(settings.section);
    anim = null;
    if (!sc) {
      if (!inSection()) return;
      camera = persp;
      controls.object = persp;
      controls.enableRotate = controls.enablePan = true;
      controls.maxPolarAngle = Math.PI * 0.49;
      if (orbitTarget) controls.target.copy(orbitTarget);
      orbitTarget = null;
      controls.update();
      requestRender();
      return;
    }
    if (!inSection()) {
      orbitTarget = controls.target.clone();
      ortho = camera = new T.OrthographicCamera(-1, 1, 1, -1, 0.01, 100);
      controls.object = ortho;
      controls.enableRotate = controls.enablePan = false;
      controls.zoomToCursor = true;
      controls.minZoom = 1; controls.maxZoom = 8;
      controls.maxPolarAngle = Math.PI;
    }
    camera.zoom = 1;
    sizeSection();
    placeSection();
  }

  // Room for the label above and the button bar below the drawing (px).
  const SEC_TOP = 64, SEC_BOTTOM = 92, SEC_SIDE = 24;

  /// Meters per pixel so the whole drawing fits between label and bar.
  function sectionScale() {
    const sc = sectionOf(settings.section), b = bounds.box;
    const w = Math.max(80, (stage.clientWidth || 1) - SEC_SIDE * 2);
    const h = Math.max(80, (stage.clientHeight || 1) - SEC_TOP - SEC_BOTTOM);
    const len = Math.hypot(sc.dx, sc.dy);
    const wide = ((b.max.x - b.min.x) * Math.abs(sc.dy) + (b.max.z - b.min.z) * Math.abs(sc.dx)) / len;
    return Math.max(wide / w, (b.max.y - b.min.y) / h, 0.001);
  }

  function sizeSection() {
    const k = sectionScale();
    const w = (stage.clientWidth || 1) * k / 2, h = (stage.clientHeight || 1) * k / 2;
    ortho.left = -w; ortho.right = w; ortho.top = h; ortho.bottom = -h;
    ortho.near = 0.01; ortho.far = bounds.radius * 8;
    ortho.updateProjectionMatrix();
  }

  function placeSection() {
    const sc = sectionOf(settings.section);
    const dir = new T.Vector3(sc.dx, 0, sc.dy).normalize();
    const at = bounds.box.getCenter(new T.Vector3());
    at.y -= sectionScale() * (SEC_BOTTOM - SEC_TOP) / 2;
    const pos = at.clone().addScaledVector(dir, -bounds.radius * 3);
    if (pos.distanceToSquared(camera.position) < 1e-8 && at.distanceToSquared(controls.target) < 1e-8) return;
    camera.position.copy(pos);
    controls.target.copy(at);
    controls.update();
    requestRender();
  }

  // Solid faces where the section cuts walls, slabs, roof and frame bars.
  // Flat color without light, a hair in front of the cut plane.
  function showCaps(sc, floorOk) {
    const list = sc && Array.isArray(settings.section.caps) ? settings.section.caps : null;
    if (list !== capsOf) {
      for (const m of capMeshes) { m.parent.remove(m); m.geometry.dispose(); m.material.dispose(); }
      capMeshes = [];
      capsOf = list;
      const accs = {};
      for (const c of list || []) {
        const fi = floorsInfo.findIndex((f) => f.data === data.floors[c.f]);
        const pts = clean((c.p || []).map(vec));
        if (fi < 0 || pts.length < 3) continue;
        const rank = c.m ? 2 : c.l === 'openings' ? 1 : 0;
        const k = fi + '|' + c.l + '|' + (c.m || '');
        const e = accs[k] || (accs[k] = { fi: fi, layer: c.l, m: c.m || '', rank: rank, acc: new Acc() });
        const n = newell(pts);
        if (n.length() < 1e-7) continue;
        const off = 0.003 + rank * 0.003, len = Math.hypot(sc.dx, sc.dy);
        for (const p of pts) { p.x -= sc.dx / len * off; p.y -= sc.dy / len * off; }
        e.acc.poly(pts, n.normalize(), 1);
      }
      for (const k in accs) {
        const e = accs[k];
        const g = new T.BufferGeometry();
        g.setAttribute('position', new T.Float32BufferAttribute(e.acc.p, 3));
        const m = new T.Mesh(g, new T.MeshBasicMaterial({ side: T.DoubleSide, toneMapped: false }));
        m.userData = { fi: e.fi, layer: e.layer, key: e.m ? 'struct:' + e.m : 'cap', mat: e.m, struct: !!e.m && e.layer === 'structure' };
        floorsInfo[e.fi].group.add(m);
        capMeshes.push(m);
      }
    }
    const dark = document.body.getAttribute('data-theme') === 'dark';
    for (const m of capMeshes) {
      const u = m.userData;
      const on = u.layer === 'structure' ? settings.layers.structure : settings.layers[u.layer] !== false;
      m.visible = !!on && floorOk(m);
      m.material.color.set(u.mat ? STRUCT_COLORS[u.mat] || STRUCT_COLORS.unknown
        : u.layer === 'openings' ? 0x38bdf8
          : u.layer === 'walls' || u.layer === 'columns' ? (dark ? 0x94a3b8 : 0x64748b) : dark ? 0xe2e8f0 : 0x334155);
    }
  }

  function setAngle(id, animate) {
    const a = ANGLES.find((x) => x[0] === id) || ANGLES[0];
    settings.angle = a[0];
    if (inSection()) return; // locked
    aimDir(a[2], animate);
  }

  function aimDir(arr, animate) {
    const dir = new T.Vector3().fromArray(arr).normalize();
    const R = bounds.radius;
    const vfov = (camera.fov * Math.PI) / 180;
    const hfov = 2 * Math.atan(Math.tan(vfov / 2) * camera.aspect);
    // Bounding sphere overestimates a box-shaped house; trim it a little.
    const dist = (R / Math.sin(Math.min(vfov, hfov) / 2)) * 0.88;
    const toPos = bounds.center.clone().addScaledVector(dir, dist);
    const toTarget = bounds.center.clone();
    if (!animate || lessMotion.matches) {
      camera.position.copy(toPos);
      controls.target.copy(toTarget);
      controls.update();
      requestRender();
      return;
    }
    anim = { t0: performance.now(), p0: camera.position.clone(), q0: controls.target.clone(), p1: toPos, q1: toTarget };
    requestRender();
  }

  function stepAnim(t) {
    const k = Math.min(1, (t - anim.t0) / 450);
    const e = k < 0.5 ? 2 * k * k : 1 - Math.pow(-2 * k + 2, 2) / 2;
    camera.position.lerpVectors(anim.p0, anim.p1, e);
    controls.target.lerpVectors(anim.q0, anim.q1, e);
    if (k >= 1) anim = null;
    return true;
  }

  // ---------------------------------------------------------------- photo
  function takePhoto() {
    if (!renderer) return;
    const gl = renderer.getContext();
    const maxSide = Math.min(gl.getParameter(gl.MAX_RENDERBUFFER_SIZE), quality === 'high' ? 2560 : 1920);
    const w0 = stage.clientWidth || 1, h0 = stage.clientHeight || 1;
    const sc = maxSide / Math.max(w0, h0);
    const w = Math.round(w0 * sc), h = Math.round(h0 * sc);
    const hl = highlight && highlight.visible;
    if (highlight) highlight.visible = false;
    renderer.setPixelRatio(1);
    renderer.setSize(w, h, false);
    renderer.setClearColor(0xeef1f5, 1);
    if (composer) {
      composer.setPixelRatio(1);
      composer.setSize(w, h);
    }
    if (composer && !inSection()) composer.render();
    else renderer.render(scene, camera);
    const url = renderer.domElement.toDataURL('image/jpeg', 0.92);
    renderer.setClearColor(0x000000, 0);
    renderer.setPixelRatio(lowRes ? dragPR : basePR);
    if (highlight) highlight.visible = hl;
    resize();
    const fl = $('flash');
    fl.style.opacity = '0.8';
    setTimeout(() => { fl.style.opacity = '0'; }, 120);
    toast(lang === 'en' ? 'Photo saved' : 'Foto tersimpan');
    post('photo', { dataUrl: url, width: w, height: h });
  }

  // Gambar kecil 16:9 untuk preview kartu proyek di Beranda. Diam-diam (tanpa
  // kilat/toast); sudut kamera sama, hanya bidang pandang dilebarkan.
  function takeThumb() {
    // The project card shows the whole model, not a section drawing.
    if (!renderer || !camera || inSection()) return;
    const w = 640, h = 360;
    const hl = highlight && highlight.visible;
    if (highlight) highlight.visible = false;
    renderer.setPixelRatio(1);
    renderer.setSize(w, h, false);
    camera.aspect = w / h;
    camera.updateProjectionMatrix();
    renderer.setClearColor(0xeef1f5, 1);
    if (composer) {
      composer.setPixelRatio(1);
      composer.setSize(w, h);
      composer.render();
    } else {
      renderer.render(scene, camera);
    }
    const url = renderer.domElement.toDataURL('image/jpeg', 0.82);
    renderer.setClearColor(0x000000, 0);
    renderer.setPixelRatio(lowRes ? dragPR : basePR);
    if (highlight) highlight.visible = hl;
    resize();
    post('thumb', { dataUrl: url, width: w, height: h });
  }

  // ---------------------------------------------------------------- picking
  const raycaster = new T.Raycaster();
  function pick(clientX, clientY) {
    const r = renderer.domElement.getBoundingClientRect();
    const p = new T.Vector2(((clientX - r.left) / r.width) * 2 - 1, -((clientY - r.top) / r.height) * 2 + 1);
    raycaster.setFromCamera(p, camera);
    let rec = null, obj = null, at = null;
    // Thin frame members: nearest bar within ~half a finger on screen.
    const bar = pickBar(clientX - r.left, clientY - r.top, r.width, r.height);
    if (bar) { rec = bar.rec; obj = bar.mesh; }
    if (!rec) {
      const cands = meshes.concat(structMeshes).filter((m) => m.visible && !m.userData.ghost && m.parent);
      // The ray also hits what the cut planes hide: skip those.
      const hit = raycaster.intersectObjects(cands, false).find((h) => notCut(h.point));
      if (!hit) { closeCard(); return; }
      const picks = hit.object.userData.picks;
      let lo = 0, hi = picks.length - 1;
      while (lo <= hi) {
        const mid = (lo + hi) >> 1;
        if (hit.faceIndex < picks[mid].start) hi = mid - 1;
        else if (hit.faceIndex >= picks[mid].end) lo = mid + 1;
        else { rec = picks[mid]; break; }
      }
      obj = hit.object;
      // Titik ketuk dalam koordinat data (penentu sisi dinding di app).
      if (root) at = root.worldToLocal(hit.point.clone());
    }
    if (!rec) { closeCard(); return; }
    showHighlight(obj, rec.info);
    showCard(rec.info);
    const out = Object.assign({}, rec.info);
    out.floorName = floorsInfo[rec.info.floor] ? floorsInfo[rec.info.floor].name : '';
    if (at) out.at = [+at.x.toFixed(3), +at.y.toFixed(3), +at.z.toFixed(3)];
    post('tap', { info: out });
  }

  const notCut = (p) => clipPlanes.every((c) => c.distanceToPoint(p) >= -0.002);

  function pickBar(x, y, w, h) {
    const pa = new T.Vector3(), pb = new T.Vector3(), on = new T.Vector3();
    let best = null, bestD = 22;
    root.updateMatrixWorld();
    for (const m of structMeshes) {
      if (!m.visible) continue;
      for (const r of m.userData.picks) {
        pa.fromArray(r.info.a).applyMatrix4(root.matrixWorld).project(camera);
        pb.fromArray(r.info.b).applyMatrix4(root.matrixWorld).project(camera);
        if (pa.z > 1 || pb.z > 1) continue;
        const ax = (pa.x + 1) / 2 * w, ay = (1 - pa.y) / 2 * h;
        const bx = (pb.x + 1) / 2 * w, by = (1 - pb.y) / 2 * h;
        const dx = bx - ax, dy = by - ay, l2 = dx * dx + dy * dy;
        const t = l2 > 0 ? Math.max(0, Math.min(1, ((x - ax) * dx + (y - ay) * dy) / l2)) : 0;
        const d = Math.hypot(x - (ax + t * dx), y - (ay + t * dy));
        if (d < bestD) {
          on.fromArray(r.info.a).lerp(pb.fromArray(r.info.b), t).applyMatrix4(root.matrixWorld);
          if (!notCut(on)) continue;
        }
        if (d < bestD) { bestD = d; best = { rec: r, mesh: m }; }
      }
    }
    return best;
  }

  function showHighlight(mesh, info) {
    clearHighlight();
    const src = mesh.geometry.attributes.position.array;
    const out = [];
    for (const r of mesh.userData.picks) {
      if (r.info !== info) continue;
      for (let i = r.start * 9; i < r.end * 9; i++) out.push(src[i]);
    }
    const g = new T.BufferGeometry();
    g.setAttribute('position', new T.Float32BufferAttribute(out, 3));
    highlight = new T.Mesh(g, clip(new T.MeshBasicMaterial({
      color: 0x4cc2ff, transparent: true, opacity: 0.38, depthWrite: false,
      polygonOffset: true, polygonOffsetFactor: -2, polygonOffsetUnits: -2,
    })));
    highlight.renderOrder = 5;
    mesh.parent.add(highlight);
    requestRender();
  }

  function clearHighlight() {
    if (!highlight) return;
    highlight.parent.remove(highlight);
    highlight.geometry.dispose(); highlight.material.dispose();
    highlight = null;
    requestRender();
  }

  // -------------------------------------------------------------------- UI
  const uiEls = Array.from(document.querySelectorAll('.ui'));
  const sheets = ['sheetAngle', 'sheetLayers', 'sheetMore'].map($);
  let hideTimer = 0;
  let lang = 'id';
  const I18N = {
    id: {
      loading: 'Menyiapkan 3D…',
      angle: 'Sudut', layers: 'Lapisan', photo: 'Foto', more: 'Lainnya',
      viewFrom: 'Lihat dari', show: 'Tampilkan', maket: 'Mode Maket',
      shadow: 'Bayangan di lantai', quality: 'Kualitas gambar',
      all: 'Semua', floorShort: 'Lt ',
      qAuto: 'Otomatis', qLow: 'Hemat', qHigh: 'Tajam',
      angles: { depan34: 'Serong', depan: 'Depan', kanan: 'Samping', belakang: 'Belakang', atas: 'Atas' },
      layersMap: { walls: 'Dinding', columns: 'Kolom', floor: 'Lantai', ceiling: 'Plafon', roof: 'Atap', openings: 'Pintu & Jendela', stairs: 'Tangga', structure: 'Struktur' },
      kinds: { door: 'Pintu', window: 'Jendela', vent: 'Ventilasi', other: 'Bukaan' },
      styles: { single: '1 daun', double: '2 daun', sliding: 'geser', bouvenlight: 'bouvenlight' },
      close: 'Tutup', allFloors: 'Semua lantai', viewFloor: 'Lihat ', unsupported: '3D realistis tidak didukung di perangkat ini.',
      areaPrefix: 'Luas ± ', pitchPrefix: 'Kemiringan ', widthPrefix: 'Lebar ', heightMid: ' m × tinggi ',
      sillPrefix: 'Tinggi dari lantai ', lenPrefix: 'Panjang batang ', spanPrefix: 'Bentang bebas terpanjang ',
      frameWarn: 'Bentang terlalu panjang',
      spanWarn: (s, m) => '⚠ Bentang ' + s + ' m melebihi batas aman ± ' + m + ' m. Tambah tumpuan atau pakai profil lebih besar.',
      frame: { steelLight: 'Baja ringan', steelHollow: 'Besi hollow', steelBlack: 'Besi hitam', wood: 'Kayu', concrete: 'Beton', unknown: 'Bahan lain' },
    },
    en: {
      loading: 'Preparing 3D…',
      angle: 'Angles', layers: 'Layers', photo: 'Photo', more: 'More',
      viewFrom: 'View from', show: 'Show', maket: 'Model mode',
      shadow: 'Floor shadow', quality: 'Image quality',
      all: 'All', floorShort: 'Fl ',
      qAuto: 'Auto', qLow: 'Fast', qHigh: 'Sharp',
      angles: { depan34: 'Angled', depan: 'Front', kanan: 'Side', belakang: 'Back', atas: 'Top' },
      layersMap: { walls: 'Walls', columns: 'Columns', floor: 'Floor', ceiling: 'Ceiling', roof: 'Roof', openings: 'Doors & Windows', stairs: 'Stairs', structure: 'Structure' },
      kinds: { door: 'Door', window: 'Window', vent: 'Vent', other: 'Opening' },
      styles: { single: 'single leaf', double: 'double leaf', sliding: 'sliding', bouvenlight: 'transom' },
      close: 'Close', allFloors: 'All floors', viewFloor: 'View ', unsupported: 'Realistic 3D is not supported on this device.',
      areaPrefix: 'Area ≈ ', pitchPrefix: 'Slope ', widthPrefix: 'Width ', heightMid: ' m × height ',
      sillPrefix: 'Sill height ', lenPrefix: 'Member length ', spanPrefix: 'Max clear span ',
      frameWarn: 'Span too long',
      spanWarn: (s, m) => '⚠ The ' + s + ' m span is over the safe limit of about ' + m + ' m. Add a support or use a larger section.',
      frame: { steelLight: 'Light steel', steelHollow: 'Hollow steel', steelBlack: 'Black steel', wood: 'Timber', concrete: 'Concrete', unknown: 'Other' },
    },
  };
  function tr(k) { return (I18N[lang] || I18N.id)[k] || I18N.id[k] || k; }
  const nameOf = (e) => (lang === 'en' && e.en) || e.label;
  function applyLang() {
    document.documentElement.lang = lang;
    if ($('loading')) $('loading').textContent = tr('loading');
    if ($('lblAngle')) $('lblAngle').textContent = tr('angle');
    if ($('lblLayers')) $('lblLayers').textContent = tr('layers');
    if ($('lblPhoto')) $('lblPhoto').textContent = tr('photo');
    if ($('lblMore')) $('lblMore').textContent = tr('more');
    if ($('hAngle')) $('hAngle').textContent = tr('viewFrom');
    if ($('hLayers')) $('hLayers').textContent = tr('show');
    if ($('lblMaket')) $('lblMaket').textContent = tr('maket');
    if ($('lblShadow')) $('lblShadow').textContent = tr('shadow');
    $('tgMaket').setAttribute('aria-label', tr('maket'));
    $('tgShadow').setAttribute('aria-label', tr('shadow'));
    $('cardClose').setAttribute('aria-label', tr('close'));
    if ($('hQuality')) $('hQuality').textContent = tr('quality');
    const am = tr('angles');
    for (const b of $('angleChips').children) {
      if (b.dataset.a && am[b.dataset.a]) {
        b.lastChild.textContent = am[b.dataset.a];
      }
    }
    const qm = { auto: tr('qAuto'), low: tr('qLow'), high: tr('qHigh') };
    for (const b of $('qualityChips').children) {
      if (b.dataset.q && qm[b.dataset.q]) b.textContent = qm[b.dataset.q];
    }
    buildRail();
    buildLayerRows();
    buildFrameLegend();
  }
  window.setLang = function (code) {
    lang = code === 'en' ? 'en' : 'id';
    applyLang();
  };

  // Buttons fade only while the model is being moved, as in Mode Cepat.
  function fadeUi() {
    clearTimeout(hideTimer);
    for (const e of uiEls) e.classList.add('off');
  }

  function poke() {
    for (const e of uiEls) e.classList.remove('off');
    clearTimeout(hideTimer);
  }

  function toast(msg) {
    const t = $('toast');
    t.textContent = msg; t.hidden = false;
    clearTimeout(toast.timer);
    toast.timer = setTimeout(() => { t.hidden = true; }, 1600);
  }

  function syncRailVisibility() {
    const rail = $('rail');
    const anyOpen = sheets.some((x) => !x.hidden) || !$('card').hidden;
    rail.hidden = anyOpen || floorsInfo.length <= 1;
    for (const k of ['Angle', 'Layers', 'More']) {
      const open = !$('sheet' + k).hidden;
      $('btn' + k).classList.toggle('on', open);
      $('btn' + k).setAttribute('aria-expanded', open ? 'true' : 'false');
    }
  }

  function openSheet(id) {
    const s = $(id);
    const show = s.hidden;
    for (const x of sheets) x.hidden = true;
    closeCard();
    s.hidden = !show;
    syncRailVisibility();
    poke();
  }

  function closeCard() { $('card').hidden = true; clearHighlight(); syncRailVisibility(); }

  function showCard(info) {
    for (const x of sheets) x.hidden = true;
    syncRailVisibility();
    const lines = [];
    let title = '', warn = '';
    const floorName = floorsInfo[info.floor] ? floorsInfo[info.floor].name : '';
    if (info.kind === 'surface') {
      title = nameOf(MATS[info.m] || MATS.unknown);
      lines.push((tr('layersMap')[info.layer] || '') + (floorName ? ' · ' + floorName : ''));
      lines.push(tr('areaPrefix') + num(info.area, 1) + ' m²');
      if (info.pitch != null) lines.push(tr('pitchPrefix') + info.pitch + '°');
    } else if (info.kind === 'opening') {
      const kinds = tr('kinds'), style = tr('styles')[info.st];
      title = (kinds[info.k] || kinds.other) + (style ? (lang === 'en' ? ', ' : ' ') + style : '');
      lines.push(tr('widthPrefix') + num(info.w, 2) + tr('heightMid') + num(info.h, 2) + ' m');
      if (info.k !== 'door') lines.push(tr('sillPrefix') + num(info.s, 2) + ' m');
      lines.push(lang === 'en' ? ('Wood frame' + (info.k === 'window' ? ', clear glass' : '')) : ('Kusen & daun kayu' + (info.k === 'window' ? ', kaca bening' : '')));
    } else if (info.kind === 'electrical' && window.SketYukElectrical) {
      const c = window.SketYukElectrical.card(info, lang);
      title = c.title;
      for (const l of c.lines) lines.push(l + (floorName ? ' · ' + floorName : ''));
    } else if (info.kind === 'bar') {
      const p = PROFILES[info.pr] || PROFILES.c75;
      title = nameOf(p);
      lines.push(nameOf(MATS[info.m] || MATS.unknown) + (floorName ? ' · ' + floorName : ''));
      lines.push(tr('lenPrefix') + num(info.len, 2) + ' m');
      if (info.span != null) {
        lines.push(tr('spanPrefix') + num(info.span, 2) + ' m');
        if (info.warn) warn = tr('spanWarn')(num(info.span, 2), num(info.maxSpan, 1));
      }
    }
    const body = $('cardBody');
    body.textContent = '';
    const el = (cls, txt) => { const d = document.createElement('div'); d.className = cls; d.textContent = txt; body.appendChild(d); };
    el('title', title);
    for (const l of lines) el('line', l);
    if (warn) el('warn', warn);
    $('card').hidden = false;
  }

  function toggleBtn(el, on) { el.classList.toggle('on', !!on); el.setAttribute('aria-pressed', on ? 'true' : 'false'); }

  // Seluruh baris bisa disentuh, bukan hanya sakelarnya.
  function wholeRow(row, b) {
    row.onclick = (e) => { if (e.target !== b) b.click(); };
  }

  function buildLayerRows() {
    const rows = $('layerRows');
    rows.textContent = '';
    const present = {};
    for (const m of meshes) present[m.userData.layer] = 1;
    if (structBars.length) present.structure = 1;
    for (const [id, label] of LAYERS) {
      if (!present[id]) continue;
      const shownLabel = (tr('layersMap')[id]) || label;
      const row = document.createElement('div');
      row.className = 'row';
      row.appendChild(document.createTextNode(shownLabel));
      const b = document.createElement('button');
      b.className = 'toggle';
      b.setAttribute('aria-label', shownLabel);
      toggleBtn(b, settings.layers[id] !== false);
      b.onclick = () => {
        settings.layers[id] = !(settings.layers[id] !== false);
        toggleBtn(b, settings.layers[id]);
        if (id === 'structure') {
          if (settings.layers.structure) buildStructure(); else disposeStructure();
        }
        applyVisibility();
        emitSettings();
        poke();
      };
      row.appendChild(b);
      wholeRow(row, b);
      rows.appendChild(row);
    }
  }

  // What the frame colors mean, on screen as long as the frame is shown.
  function buildFrameLegend() {
    const lg = $('frameLegend');
    lg.textContent = '';
    lg.hidden = !settings.layers.structure || !structBars.length || !!sectionOf(settings.section);
    if (lg.hidden) return;
    const used = {};
    let warns = 0;
    for (const s of structBars) {
      if (s.info.warn) warns++;
      else used[STRUCT_COLORS[s.bar.m] ? s.bar.m : 'unknown'] = 1;
    }
    const add = (color, text) => {
      const r = document.createElement('div');
      const sw = document.createElement('span');
      sw.style.background = '#' + color.toString(16).padStart(6, '0');
      r.appendChild(sw);
      const label = document.createElement('div');
      label.textContent = text;
      r.appendChild(label);
      lg.appendChild(r);
    };
    if (warns) add(WARN_COLOR, tr('frameWarn'));
    for (const k in STRUCT_COLORS) if (used[k]) add(STRUCT_COLORS[k], tr('frame')[k]);
  }

  function buildRail() {
    const rail = $('rail');
    rail.textContent = '';
    if (floorsInfo.length <= 1) { rail.hidden = true; return; }
    syncRailVisibility();
    const mk = (label, level) => {
      const b = document.createElement('button');
      b.textContent = label;
      b.setAttribute('aria-label', level < 0 ? tr('allFloors') : tr('viewFloor') + label);
      toggleBtn(b, settings.floor === level);
      b.onclick = () => {
        settings.floor = settings.floor === level && level >= 0 ? -1 : level;
        for (const x of rail.children) toggleBtn(x, false);
        toggleBtn(settings.floor === level ? b : rail.firstChild, true);
        applyVisibility();
        emitSettings();
        poke();
      };
      rail.appendChild(b);
    };
    mk(tr('all'), -1);
    for (let i = floorsInfo.length - 1; i >= 0; i--) mk(tr('floorShort') + (floorsInfo[i].level + 1), floorsInfo[i].level);
  }

  const ANGLE_ICONS = {
    // 3/4 Isometric cube
    depan34: '<svg viewBox="0 0 24 24"><path d="M12 3l8 4.5v9L12 21l-8-4.5v-9z"/><path d="M12 12l8-4.5M12 12v9M12 12L4 7.5"/></svg>',
    // Front elevation (house/cube front face highlighted)
    depan: '<svg viewBox="0 0 24 24"><rect x="4" y="6" width="16" height="13" rx="2"/><path d="M9 19v-6h6v6"/></svg>',
    // Side elevation (clean side profile + right arrow, distinct from 3/4 cube)
    kanan: '<svg viewBox="0 0 24 24"><rect x="3.5" y="6" width="10.5" height="13" rx="1.5"/><path d="M17.5 9l3 3-3 3M14 12h6.5"/></svg>',
    // Back elevation (orbit back arrow)
    belakang: '<svg viewBox="0 0 24 24"><path d="M4 12a8 8 0 0 1 13.7-5.6"/><path d="M18 3v4h-4"/><path d="M20 12a8 8 0 0 1-13.7 5.6"/><path d="M6 21v-4h4"/></svg>',
    // Top-down plan view
    atas: '<svg viewBox="0 0 24 24"><rect x="4" y="4" width="16" height="16" rx="2"/><path d="M4 11h10M14 4v16"/></svg>',
  };

  function buildStaticUi() {
    const chips = $('angleChips');
    for (const a of ANGLES) {
      const b = document.createElement('button');
      b.dataset.a = a[0];
      b.innerHTML = (ANGLE_ICONS[a[0]] || '') + '<span></span>';
      b.lastChild.textContent = a[1];
      b.onclick = () => {
        setAngle(a[0], true);
        for (const x of chips.children) toggleBtn(x, x === b);
        emitSettings();
        poke();
      };
      chips.appendChild(b);
    }
    const q = $('qualityChips');
    for (const [id, label] of [['auto', 'Otomatis'], ['low', 'Hemat'], ['high', 'Tajam']]) {
      const b = document.createElement('button');
      b.textContent = label;
      b.dataset.q = id;
      b.onclick = () => { setSettings({ quality: id }); emitSettings(); poke(); };
      q.appendChild(b);
    }
    $('btnAngle').onclick = () => openSheet('sheetAngle');
    $('btnLayers').onclick = () => openSheet('sheetLayers');
    $('btnMore').onclick = () => openSheet('sheetMore');
    $('btnPhoto').onclick = () => { for (const x of sheets) x.hidden = true; closeCard(); takePhoto(); poke(); };
    $('cardClose').onclick = closeCard;
    $('tgMaket').onclick = () => { setSettings({ maket: !settings.maket }); emitSettings(); poke(); };
    $('tgShadow').onclick = () => { setSettings({ groundShadow: !settings.groundShadow }); emitSettings(); poke(); };

    for (const id of ['tgMaket', 'tgShadow']) wholeRow($(id).parentNode, $(id));

    let down = null;
    stage.addEventListener('pointerdown', (e) => { down = { x: e.clientX, y: e.clientY, t: performance.now() }; });
    stage.addEventListener('pointerup', (e) => {
      if (!down || !renderer) return;
      const moved = Math.hypot(e.clientX - down.x, e.clientY - down.y);
      const quick = performance.now() - down.t < 500;
      down = null;
      if (moved < 8 && quick) {
        for (const x of sheets) x.hidden = true;
        syncRailVisibility();
        pick(e.clientX, e.clientY);
      }
    });
    window.addEventListener('resize', resize);
    syncUi();
    poke();
  }

  function syncUi() {
    toggleBtn($('tgMaket'), settings.maket);
    toggleBtn($('tgShadow'), settings.groundShadow);
    for (const b of $('qualityChips').children) toggleBtn(b, b.dataset.q === settings.quality);
    for (const b of $('angleChips').children) toggleBtn(b, b.dataset.a === settings.angle);
  }

  function emitSettings() {
    syncUi();
    const out = Object.assign({}, settings);
    delete out.section; // owned by the app
    post('settings', { settings: JSON.parse(JSON.stringify(out)), resolvedQuality: quality });
  }

  // ------------------------------------------------------------------- API
  function resolveQuality() {
    if (settings.quality === 'low' || settings.quality === 'high') return settings.quality;
    return detected ? detected.value : 'low';
  }

  function start() {
    const keepCam = persp && renderer ? { p: persp.position.clone(), t: (orbitTarget || controls.target).clone() } : null;
    teardown();
    quality = resolveQuality();
    setup();
    if (data) {
      buildScene(data);
      if (keepCam) { camera.position.copy(keepCam.p); controls.target.copy(keepCam.t); controls.update(); }
      if (sectionOf(settings.section)) aimSection();
    }
    requestRender();
  }

  function setSettings(s) {
    if (!s) return;
    const prevQ = resolveQuality();
    const prevStruct = !!settings.layers.structure;
    const prevAngle = settings.angle, prevFloor = settings.floor;
    const prevSection = JSON.stringify(settings.section || null);
    if (s.layers) Object.assign(settings.layers, s.layers);
    for (const k of ['quality', 'maket', 'groundShadow', 'floor', 'angle', 'section']) if (s[k] !== undefined) settings[k] = s[k];
    const sectionChanged = JSON.stringify(settings.section || null) !== prevSection;
    syncUi();
    if (!renderer) return;
    if (resolveQuality() !== prevQ) { start(); return; }
    if (!!settings.layers.structure !== prevStruct) {
      if (settings.layers.structure) buildStructure(); else disposeStructure();
    }
    if (data) {
      if (sectionChanged) aimSection();
      else if (s.angle && s.angle !== prevAngle) setAngle(s.angle, true);
      if (settings.floor !== prevFloor) buildRail();
      if (s.layers) buildLayerRows();
      applyVisibility();
    }
  }

  function load(sceneJson, s) {
    try {
      const json = typeof sceneJson === 'string' ? JSON.parse(sceneJson) : sceneJson;
      if (!json || !Array.isArray(json.floors)) throw new Error('data 3D kosong / tidak valid');
      if ((json.v || 1) > 1) post('error', { message: 'Versi data 3D ' + json.v + ' lebih baru dari viewer; dicoba tetap tampil.' });
      if (s) {
        if (s.layers) Object.assign(settings.layers, s.layers);
        for (const k of ['quality', 'maket', 'groundShadow', 'floor', 'angle']) if (s[k] !== undefined) settings[k] = s[k];
      }
      data = json;
      if (settings.quality === 'auto' && detected) post('quality', { value: detected.value, auto: true, gpu: detected.gpu });
      start();
      syncUi();
    } catch (e) {
      post('error', { message: String(e.message || e) });
    }
  }

  window.SketYuk = { load: load, setSettings: setSettings, takePhoto: takePhoto, takeThumb: takeThumb };

  // Section fill follows the app theme.
  new MutationObserver(() => { if (renderer && data && capMeshes.length) applyVisibility(); })
    .observe(document.body, { attributes: true, attributeFilter: ['data-theme'] });

  detected = probeWebGL2();
  if (!detected) {
    $('loading').textContent = tr('unsupported');
    for (const e of uiEls) e.hidden = true;
    post('noWebGL2', {});
    return;
  }
  buildStaticUi();
  post('ready', { gpu: detected.gpu, suggested: detected.value });

  // Browser testing: index.html?sample[&q=low|high][&maket=1][&struct=1]
  const qs = new URLSearchParams(location.search);
  if (qs.has('sample')) {
    fetch('sample_scene.json').then((r) => r.json()).then((j) => load(j, {
      quality: qs.get('q') || 'auto',
      maket: qs.get('maket') === '1',
      layers: { structure: qs.get('struct') === '1' },
      angle: qs.get('angle') || undefined,
    })).then(() => {
      // Coba potongan di browser: &cut=dx,dy,px,py (arah lihat, lalu satu
      // titik di bidang potong), mis. &cut=0,-1,0,2.
      const c = (qs.get('cut') || '').split(',').map(Number);
      if (c.length === 4 && c.every(isFinite)) setSettings({ section: { dx: c[0], dy: c[1], px: c[2], py: c[3] } });
    });
  }
})();
