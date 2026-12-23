# SketYuk! Web

Backend API untuk aplikasi SketYuk! dan panel admin (`/backend`). Laravel 12, Inertia + Vue, PHP 8.2 ke atas.

## Menjalankan di lokal

Butuh PHP 8.2+ (dengan ekstensi `sodium`, `pdo_sqlite` atau `pdo_mysql`), Composer, dan Node 22.

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
php artisan db:seed        # hanya di lokal: membuat role, paket, dan akun contoh
npm ci
npm run dev                # atau: composer dev (server, queue, log, dan Vite sekaligus)
```

Login panel di `/login` dengan akun dari `RoleAndAdminSeeder` (password `password123`).

Tes: `php artisan test`. Format kode: `vendor/bin/pint`.

Hasil `npm run build` (`public/build`) ikut di-commit. Setelah mengubah file Vue/CSS, jalankan `npm run build` sebelum commit.

## Isi `.env` yang wajib di produksi

| Kunci | Isi |
|---|---|
| `APP_ENV`, `APP_DEBUG`, `LOG_LEVEL` | `production`, `false`, `warning` |
| `APP_KEY` | dari `php artisan key:generate` (sekali saja, jangan diganti) |
| `APP_URL` | `https://sketyuk.my.id` |
| `DB_*` | koneksi database produksi |
| `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_SCHEME`, `MAIL_USERNAME`, `MAIL_PASSWORD` | SMTP asli. Bawaan `MAIL_MAILER=log` hanya menulis email ke log, tidak mengirim |
| `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` | alamat pengirim email |
| `GOOGLE_CLIENT_ID` | Web OAuth client ID untuk "Masuk dengan Google" |
| `GOOGLE_PLAY_PACKAGE_NAME` | applicationId aplikasi Android |
| `GOOGLE_PLAY_SERVICE_ACCOUNT_JSON` | path **absolut** ke file kunci service account Google Play. Simpan di luar folder web (bukan di `public/`) |
| `GOOGLE_PLAY_RTDN_TOKEN` | token rahasia di URL push Pub/Sub: `/api/v1/google-play/rtdn?token=...` |
| `GOOGLE_PLAY_REQUIRE_ACCOUNT_ID` | `true` |
| `ENTITLEMENT_SIGNING_KEY` | dari `php artisan security:entitlement-keygen` (sekali saja) |
| `CORS_ALLOWED_ORIGINS`, `SESSION_SECURE_COOKIE` | domain admin, dan `true` di HTTPS |

Penjelasan tiap kunci ada di `.env.example`, `config/services.php`, dan `config/security.php`.

## Deploy

Otomatis: setiap push ke `main` dites, lalu dipasang di server lewat GitHub Actions (`.github/workflows/ci.yml` dan `.github/scripts/deploy.sh`), termasuk migrasi baru. **Baca [CONTRIBUTING.md](CONTRIBUTING.md) sebelum push.**

Job deploy butuh Secrets `DEPLOY_HOST`, `DEPLOY_PORT`, `DEPLOY_USER`, `DEPLOY_PATH`, `DEPLOY_KNOWN_HOSTS`, dan `DEPLOY_SSH_KEY`.

- `migrate --force` hanya menjalankan migrasi baru, tidak menghapus data. `--force` diperlukan karena di produksi Laravel meminta konfirmasi.
- **Jangan pernah menjalankan `db:seed` di produksi.** Seeder membuat akun dengan password contoh.
- Setelah mengubah `.env`, jalankan lagi `php artisan config:cache`.
- Sekali saja di server baru: `php artisan storage:link` (lampiran publik).

## Yang harus selalu hidup di server

**Cron** untuk scheduler (expire paket tiap jam, hapus token kedaluwarsa, email pengingat H-3; lihat `routes/console.php`):

```
* * * * * cd /path/ke/proyek && php artisan schedule:run >> /dev/null 2>&1
```

**Queue worker** (`QUEUE_CONNECTION=database`), dijaga oleh Supervisor atau systemd agar hidup lagi kalau mati:

```bash
php artisan queue:work --tries=3
```
