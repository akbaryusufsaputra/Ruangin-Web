# Aset viewer 3D realistis — sumber & lisensi

Semua aset di folder ini dipakai offline (dibundel di APK).

## Kode

| File | Sumber | Lisensi |
|---|---|---|
| `lib/three.classic.js` | three.js r187 (npm `three@0.187.0`): `build/three.core.min.js`, `build/three.module.min.js`, `examples/jsm/controls/OrbitControls.js`, diunduh dari jsDelivr. Diubah jadi satu script klasik (`window.THREE`) oleh `tool/web_3d/build_three_classic.mjs`; isi kode tidak diubah. | MIT — Copyright © 2010-2026 Three.js Authors |
| `index.html`, `viewer.js` | Dibuat untuk SketYuk! | Milik proyek |

### Lisensi MIT three.js

```
The MIT License

Copyright © 2010-2026 three.js authors

Permission is hereby granted, free of charge, to any person obtaining a copy
of this software and associated documentation files (the "Software"), to deal
in the Software without restriction, including without limitation the rights
to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
copies of the Software, and to permit persons to whom the Software is
furnished to do so, subject to the following conditions:

The above copyright notice and this permission notice shall be included in
all copies or substantial portions of the Software.

THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN
THE SOFTWARE.
```

## Tekstur (`tex/`)

Semua dari **ambientCG** (https://ambientcg.com), lisensi **CC0 1.0 Universal**
(domain publik, bebas dipakai komersial, tanpa wajib atribusi). Diunduh paket
`1K-JPG`; dipakai peta Color + NormalGL, diperkecil ke 512 px (Hemat) dan
1024 px (Tajam), dikompres JPEG q78–80, lalu dibungkus jadi file `.js`
(`tool/web_3d/prepare_textures.ps1`) karena halaman jalan dari `file://`.

| Nama di viewer | Asset ambientCG | Dipakai untuk |
|---|---|---|
| `brick` | [Bricks059](https://ambientcg.com/view?id=Bricks059) | dinding bata ekspos |
| `plaster` | [Plaster001](https://ambientcg.com/view?id=Plaster001) | dinding plester, plafon gipsum, plafon teritis |
| `rooftile` | [RoofingTiles006](https://ambientcg.com/view?id=RoofingTiles006) | genteng keramik, nok |
| `roofconc` | [RoofingTiles015A](https://ambientcg.com/view?id=RoofingTiles015A) | genteng beton, atap bitumen (diwarnai) |
| `spandek` | [CorrugatedSteel005](https://ambientcg.com/view?id=CorrugatedSteel005) | spandek, alderon (diwarnai) |
| `wood` | [Wood049](https://ambientcg.com/view?id=Wood049) | kusen, daun pintu |
| `woodfloor` | [WoodFloor043](https://ambientcg.com/view?id=WoodFloor043) | lantai kayu |
| `tile` | [Tiles107](https://ambientcg.com/view?id=Tiles107) | keramik lantai & dinding |
| `concrete` | [Concrete046](https://ambientcg.com/view?id=Concrete046) | beton, lantai beton, dak |

Kaca, baja, talang, lisplang, polikarbonat: warna + parameter PBR saja (tanpa tekstur).
Cahaya langit (mode Tajam) dibuat prosedural di `viewer.js`, bukan file HDRI.

## Data contoh

`sample_scene.json` — rumah 1 lantai + kanopi carport untuk uji viewer,
dibuat oleh `tool/web_3d/gen_sample_scene.mjs` (milik proyek).
