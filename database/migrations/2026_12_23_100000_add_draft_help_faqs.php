<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Help FAQs from the backend handover (item 6), in Indonesian and English, saved as DRAFT:
 * Morte reviews them in the admin Content menu and sets each to Published. Only published
 * items reach the app (GET /api/v1/config), so nothing shows until then.
 *
 * Button and menu names match the app's own labels (lib/l10n/app_id.arb, app_en.arb).
 * Follow-up questions go to the in-app private ticket, not WhatsApp.
 * Existing titles are skipped, so running it again adds nothing.
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        foreach (self::faqs() as $i => $faq) {
            if (DB::table('content_items')->where('title', $faq['title'])->exists()) {
                continue;
            }
            DB::table('content_items')->insert([
                'content_type' => 'faq',
                'category' => $faq['category'],
                'lang' => $faq['lang'],
                'title' => $faq['title'],
                'body' => $faq['body'],
                'status' => 'draft',
                'publish_at' => null,
                // After the two FAQs already live (sort_order 1 and 2).
                'sort_order' => 10 + ($i % 6),
                'created_by' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        // Only drafts nobody has published yet.
        DB::table('content_items')->where('content_type', 'faq')->where('status', 'draft')
            ->whereIn('title', array_column(self::faqs(), 'title'))->delete();
    }

    /** @return list<array{lang: string, category: string, title: string, body: string}> */
    private static function faqs(): array
    {
        return [
            [
                'lang' => 'id',
                'category' => 'Pembayaran & Pro',
                'title' => 'Bagaimana cara membeli atau memulihkan SketYuk! Pro?',
                'body' => "Di Beranda, ketuk Upgrade Akun, pilih paket, lalu bayar lewat Google Play. Pro aktif di akun SketYuk! yang sedang kamu pakai saat membeli.\n\n"
                    .'Sudah pernah beli, lalu ganti HP atau pasang ulang aplikasi? Masuk dengan akun SketYuk! yang sama, buka Upgrade Akun, lalu ketuk "Sudah Pernah Beli? Pulihkan Pembelian". Pastikan Play Store memakai akun Google yang sama seperti saat membeli.',
            ],
            [
                'lang' => 'id',
                'category' => 'Pembayaran & Pro',
                'title' => 'Bagaimana cara berhenti berlangganan?',
                'body' => "Langganan dibatalkan di Google Play, bukan di aplikasi: buka Play Store, ketuk foto profil, pilih Pembayaran & langganan → Langganan → SketYuk!, lalu Batalkan langganan. Kamu juga bisa membukanya lewat tombol Kelola langganan di halaman Upgrade Akun.\n\n"
                    .'Setelah dibatalkan, Pro tetap aktif sampai akhir masa yang sudah dibayar. Menghapus aplikasi atau akun tidak menghentikan langganan. Paket Lifetime Founder dibayar sekali, jadi tidak perlu dibatalkan.',
            ],
            [
                'lang' => 'id',
                'category' => 'Pembayaran & Pro',
                'title' => 'Pro belum aktif setelah bayar, apa yang harus dilakukan?',
                'body' => "1. Pastikan HP tersambung internet, lalu tunggu beberapa menit. Beberapa metode pembayaran perlu waktu diproses Google Play.\n"
                    ."2. Pastikan kamu masuk dengan akun SketYuk! yang sama seperti saat membeli.\n"
                    ."3. Buka Upgrade Akun, lalu ketuk \"Sudah Pernah Beli? Pulihkan Pembelian\".\n\n"
                    .'Kalau masih belum aktif, kirim tiket pribadi dari menu FAQ & Bantuan. Sertakan nomor pesanan dari email tanda terima Google Play (diawali GPA.).',
            ],
            [
                'lang' => 'id',
                'category' => 'Akun & Backup',
                'title' => 'Bagaimana cara pindah ke HP baru?',
                'body' => "Pasang SketYuk! di HP baru, lalu masuk dengan akun yang sama. Sket yang sudah tersinkron ke cloud muncul kembali. Paket Pro dipulihkan lewat Upgrade Akun → \"Sudah Pernah Beli? Pulihkan Pembelian\".\n\n"
                    .'Sinkron cloud mengikuti kuota paketmu, jadi sket di luar kuota hanya ada di HP lama. Pindahkan sket itu lewat Backup & Restore Data (.zip) di Profil Saya (fitur Pro). Jangan hapus aplikasi di HP lama sebelum semua sket muncul di HP baru.',
            ],
            [
                'lang' => 'id',
                'category' => 'Akun & Backup',
                'title' => 'Lupa password, bagaimana cara masuk lagi?',
                'body' => "Di layar masuk, ketuk \"Lupa password?\", lalu isi email akunmu. Kami mengirim tautan untuk membuat password baru. Tautan berlaku 60 menit; cek juga folder Spam.\n\n"
                    .'Setelah password diganti, masuk lagi dari aplikasi. Demi keamanan, akunmu otomatis keluar dari semua HP. Kalau email tidak juga datang, kirim tiket pribadi dari menu FAQ & Bantuan.',
            ],
            [
                'lang' => 'id',
                'category' => 'Proyek & Sket',
                'title' => 'HP apa saja yang mendukung AR?',
                'body' => "Fitur \"Tangkap Bentuk via ARCore 3D\" butuh HP Android yang didukung Google Play Services for AR (ARCore). Daftar resminya ada di developers.google.com/ar/devices. Kalau HP-mu tidak mendukung, aplikasi menampilkan \"HP Ini Tidak Mendukung ARCore\".\n\n"
                    .'Tanpa AR, kamu tetap bisa menangkap bentuk ruangan lewat mode Live Kamera (Gyro) atau Foto Bentuk, atau menggambar denah langsung lalu mengisi ukurannya dari meteran.',
            ],
            [
                'lang' => 'en',
                'category' => 'Payment & Pro',
                'title' => 'How do I buy or restore SketYuk! Pro?',
                'body' => "On Home, tap Upgrade Account, choose a plan, and pay through Google Play. Pro is activated on the SketYuk! account you are signed in with when you buy.\n\n"
                    .'Bought before, then changed phones or reinstalled the app? Sign in with the same SketYuk! account, open Upgrade Account, and tap "Already Purchased? Restore Purchases". Make sure the Play Store uses the same Google account you bought with.',
            ],
            [
                'lang' => 'en',
                'category' => 'Payment & Pro',
                'title' => 'How do I cancel my subscription?',
                'body' => "Subscriptions are cancelled in Google Play, not in the app: open the Play Store, tap your profile picture, choose Payments & subscriptions → Subscriptions → SketYuk!, then Cancel subscription. You can also get there from the Manage subscription button on the Upgrade Account page.\n\n"
                    .'After you cancel, Pro stays active until the end of the period you paid for. Uninstalling the app or deleting your account does not stop the subscription. Lifetime Founder is a one-time payment, so there is nothing to cancel.',
            ],
            [
                'lang' => 'en',
                'category' => 'Payment & Pro',
                'title' => 'I paid but Pro is not active. What should I do?',
                'body' => "1. Make sure your phone is online, then wait a few minutes. Some payment methods take time for Google Play to process.\n"
                    ."2. Make sure you are signed in to the same SketYuk! account you bought with.\n"
                    ."3. Open Upgrade Account and tap \"Already Purchased? Restore Purchases\".\n\n"
                    .'If Pro is still not active, send a private ticket from the FAQ & Help menu. Include the order number from your Google Play receipt email (it starts with GPA.).',
            ],
            [
                'lang' => 'en',
                'category' => 'Account & Backup',
                'title' => 'How do I move to a new phone?',
                'body' => "Install SketYuk! on the new phone and sign in with the same account. Sketches already synced to the cloud come back. Restore Pro from Upgrade Account → \"Already Purchased? Restore Purchases\".\n\n"
                    .'Cloud sync follows your plan\'s quota, so sketches beyond it exist only on the old phone. Move them with Backup & Restore Data (.zip) in My Profile (a Pro feature). Keep the app on the old phone until every sketch shows up on the new one.',
            ],
            [
                'lang' => 'en',
                'category' => 'Account & Backup',
                'title' => 'I forgot my password. How do I sign in again?',
                'body' => "On the sign-in screen, tap \"Forgot password?\" and enter your account email. We send a link to set a new password. The link works for 60 minutes; check your Spam folder too.\n\n"
                    .'After changing your password, sign in again from the app. For your security, your account is signed out on every phone. If the email never arrives, send a private ticket from the FAQ & Help menu.',
            ],
            [
                'lang' => 'en',
                'category' => 'Projects & Sketches',
                'title' => 'Which phones support AR?',
                'body' => "\"Capture Shape via ARCore 3D\" needs an Android phone supported by Google Play Services for AR (ARCore). The official list is at developers.google.com/ar/devices. If your phone is not supported, the app shows \"This Phone Doesn't Support ARCore\".\n\n"
                    .'Without AR you can still capture the room shape with Live Camera (Gyro) or Photo Shape, or draw the floor plan directly and enter measurements from a tape measure.',
            ],
        ];
    }
};
