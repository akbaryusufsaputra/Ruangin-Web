# Handover: AHSP & HSPK per daerah (Rekap RAB)

Untuk: Akbar (backend & web) · Tanggal: 14 Des 2026

## Ringkasnya
App SketYuk! (Flutter) sekarang punya **Rekap RAB** di tab Export: volume dari denah × AHSP × harga daerah. Backend ini menyediakan datanya:

- **Wilayah**: 38 provinsi + 514 kab/kota (kode Kemendagri, mis. `32.71`).
- **Pustaka AHSP**: analisa harga satuan (koefisien bahan/upah/alat) per pekerjaan. Bisa nasional atau per daerah.
- **Daftar Harga (HSPK)**: harga bahan & upah per daerah.

Data yang dipakai app hanya yang **sudah terbit** (`published_at` terisi). Setelah terbit, isi terkunci (dicek di server, bukan cuma UI); perubahan lewat **Buat versi baru**. Yang masih bisa diubah setelah terbit cuma aktif/nonaktif.

## Yang harus dijalankan di server setelah deploy
Repo ini tidak punya skrip deploy otomatis, jadi jalankan manual:

```bash
php artisan migrate --force
php artisan db:seed --class=RegionSeeder --force
php artisan db:seed --class=AhspNasionalSeeder --force
php artisan db:seed --class=HspkSeeder --force
php artisan optimize:clear   # kalau config/route di-cache
```

- Migration `2026_12_14_100000_create_ahsp_and_price_list_tables` = tabel; `2026_12_14_100100_grant_ahsp_permissions` = hak akses ke role super-admin, admin, product-manager.
- Ketiga seeder aman diulang: hanya menulis kalau isinya berubah, status aktif yang diubah admin tidak ditimpa.
- `public/build` ikut di-commit (aset admin sudah di-build).

## API (untuk app)
Semua di `auth:sanctum` + `active`, selalu ada `synced_at`. Mendukung `?updated_after=<ISO>` untuk tarik delta.

| Endpoint | Isi |
|---|---|
| `GET /api/v1/regions` | daftar wilayah |
| `GET /api/v1/ahsp` | pustaka AHSP terbit, item + komponen di dalamnya |
| `GET /api/v1/price-lists?region_codes=31,32.71` | HSPK terbit untuk wilayah yang diminta |

- Tarik penuh: hanya yang `is_active = true`. Tarik delta: semua yang berubah, termasuk yang dinonaktifkan (supaya app bisa menyembunyikannya). Draf tidak pernah keluar.
- Mengubah item/komponen ikut menaikkan `updated_at` pustakanya.
- Kontrak lengkap (format JSON, arti `price_key`/`price_factor`, daftar `work_keys`): lihat `config/ahsp.php` dan feature test `tests/Feature/AhspAndPriceListTest.php`.

## Halaman admin (menu Master Data)
- **Wilayah** — daftar, filter, aktif/nonaktif. Permission `module.regions.*`.
- **Pustaka AHSP** — buat draf, edit item (work key dipilih dari daftar tetap), impor CSV dengan pratinjau error, Terbitkan, Buat versi baru. Permission `module.ahsp.*`.
- **Daftar Harga** — pola sama. Permission `module.price-lists.*`.

### Format CSV
Pemisah `,` atau `;`, desimal boleh `0,3`, harga boleh `72.000` / `Rp 72.000`.

- AHSP (satu baris per komponen; kolom item kosong = lanjut item di atasnya):
  `kode_item, uraian, satuan, work_keys, jenis, komponen, satuan_komponen, koefisien, price_key, price_factor`
  `jenis`: material/bahan, labor/upah/tenaga, equipment/alat. Koefisien > 0. Work key tak dikenal = error.
- Daftar harga: `price_key, label, unit, price_idr`

## Data awal (`database/data/`)
| File | Isi | Sumber |
|---|---|---|
| `regions.json` | 38 prov + 514 kab/kota | Kepmendagri 2025 (repo cahyadsn/wilayah) |
| `ahsp_nasional_2023.json` | 31 item AHSP | Permen PUPR 8/2023 Lampiran IV. 23 item dibaca langsung, 8 item perkiraan (`verified:false`, kolom `source` di `ahsp_items`) |
| `hspk_32_01_2026.json` | Kab. Bogor, 51 harga | Perbup Bogor 17/2025 (SHS TA 2026) |
| `hspk_32_71_2025.json` | Kota Bogor, upah saja | Kep. Wali Kota 900.1/Kep.213-BKAD/2024 |
| `hspk_31_2026.json` | DKI Jakarta, 47 harga | Bangun Jakarta (SE Dirjen Binkon 47/2026), diambil 19 Nov 2026 |

App memakai **DKI Jakarta sebagai daerah bawaan** (data DKI juga dibundel offline di app; salinan server menang kalau ada).

## Hal yang perlu diperhatikan
1. **Harga belum lengkap.** Sekitar 29 `price_key` baru (spandek, granit, genteng, cat per kg, dll.) belum ada di `pricebook_entries`. Di daerah tanpa HSPK, komponen itu tampil "tanpa harga" di app sampai Master Pricebook diisi.
2. **Daftar harga tidak punya kolom `version`.** "Versi baru" = salinan draf. Kalau ada dua daftar terbit & aktif untuk wilayah+tahun yang sama, app memilih yang `updated_at` terbaru; lebih rapi kalau yang lama dinonaktifkan.
3. **Respons `/pricebook` lama** mengirim `synced_at`, sementara app dulu membaca `server_time`; app sudah membaca keduanya untuk endpoint baru. Endpoint lama tidak diubah.
4. File `storage/framework/testing-play-sa.json` sengaja **tidak** di-commit (kredensial lokal).
5. Belum ada HSPK untuk daerah lain; tambah lewat admin → Daftar Harga → impor CSV → Terbitkan.

## Tes
`php artisan test` — termasuk `AhspAndPriceListTest` (API, kunci terbit, impor CSV) dan `AhspRealSeedTest` (seed asli terbaca, API price-lists).
