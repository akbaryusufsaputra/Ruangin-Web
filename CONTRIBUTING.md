# Sebelum push ke repo ini

**Push ke `main` = langsung tayang di https://sketyuk.my.id.** GitHub Actions menjalankan tes, lalu memasang commit itu di server. Migrasi baru ikut dijalankan.

## Sebelum push

1. `git pull` dulu, lalu jalankan `php artisan test` di komputer lokal.
2. Kalau mengubah file Vue, JS, atau CSS, jalankan `npm run build` dan commit `public/build`. Server tidak mem-build sendiri.
3. Kalau menambah migrasi, coba dulu di lokal. Di produksi migrasi langsung jalan setelah database di-backup.
4. Jangan menghapus atau mengganti nama field API dan kolom yang masih dipakai aplikasi versi lama. Jangan mengubah ID produk Play dan kode paket `ruangin_*`.
5. Jangan commit `.env`, password, kunci, atau data user.

## Setelah push

1. Buka tab **Actions** dan tunggu sampai hijau.
   - Merah di `test`: server tidak disentuh. Perbaiki lalu push lagi.
   - Merah di `deploy`: baca log-nya. Kalau tertulis `MIGRASI GAGAL`, kabari Akbar dulu sebelum mencoba apa pun.
2. Untuk membatalkan perubahan, pakai `git revert` lalu push. Migrasi tidak ikut dibatalkan. Jangan pernah `git push --force` ke `main`.

## Di server

- Jangan mengedit file yang ada di Git. Deploy berikutnya bisa gagal.
- Jangan menjalankan `php artisan test` (bisa mengosongkan database produksi) atau `php artisan db:seed` (membuat akun dengan password contoh).
- Setelah mengubah `.env`, jalankan `php artisan config:cache`.
- Backup sebelum migrasi ada di `~/backups/sketyuk` (10 terakhir). Ini bukan pengganti backup rutin.

## Halaman gambar (`public/gambar`)

Isinya hasil build aplikasi Flutter dari repo aplikasi, jadi jangan diedit di sini. Untuk versi baru, ganti seluruh isinya tapi pertahankan `.htaccess`.
