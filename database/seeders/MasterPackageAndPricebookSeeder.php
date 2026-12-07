<?php

namespace Database\Seeders;

use App\Models\AppSetting;
use App\Models\Package;
use App\Models\PricebookEntry;
use App\Models\User;
use App\Services\FounderSlots;
use Illuminate\Database\Seeder;

class MasterPackageAndPricebookSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Support WhatsApp number shown in the app (payments go through Google Play) and the
        //    Lifetime Founder slot count. Values an admin already changed are kept.
        foreach (['admin_whatsapp_number' => AppSetting::DEFAULT_SUPPORT_WHATSAPP, 'founder_quota' => (string) FounderSlots::DEFAULT_QUOTA] as $key => $default) {
            if (AppSetting::getValue($key) === null) {
                AppSetting::setValue($key, $default);
            }
        }

        // 2. Seed 4 Master Packages matching ruangin_app mobile plans
        $packages = [
            [
                'code' => 'free',
                'name' => 'Sketyuk Gratis (Free)',
                'price_idr' => 0,
                'price_label' => 'Gratis (Rp0)',
                'duration_days' => null,
                'is_pro' => false,
                'max_projects' => 2,
                'max_rooms_per_project' => 2,
                'max_floors_per_project' => 1,
                'max_wa_shares_per_day' => 1,
                'description' => 'Paket dasar gratis untuk coba ukur ruangan, Quick Calc, dan Scan OCR tanpa batas.',
                'features' => [
                    'Maksimal 2 Proyek & 2 Ruangan/Proyek',
                    'Bangunan 1 Lantai',
                    'Kuota Share WhatsApp 1x/hari',
                    'Scan OCR Laser Meter 100% Gratis',
                ],
                'is_active' => true,
                'sort_order' => 1,
            ],
            [
                'code' => 'ruangin_pro_monthly',
                'name' => 'Pro Bulanan',
                'price_idr' => 39000,
                'price_label' => 'Rp39.000/bulan',
                'duration_days' => 30,
                'is_pro' => true,
                'max_projects' => null,
                'max_rooms_per_project' => null,
                'max_floors_per_project' => null,
                'max_wa_shares_per_day' => null,
                'description' => 'Akses penuh seluruh fitur Sketyuk Pro selama 30 hari untuk kebutuhan proyek bulanan.',
                'features' => [
                    'Unlimited Proyek, Ruangan & Multi-Lantai',
                    'Export Excel RAB, PDF SPH, AutoCAD (.dxf) & 3D (.obj)',
                    'AR / Live Camera Floor Trace & White-Label Usaha',
                    'Kalkulator Upah HOK & Kontrol Budget Belanja',
                ],
                'is_active' => true,
                'sort_order' => 2,
            ],
            [
                'code' => 'ruangin_pro_yearly',
                'name' => 'Pro Tahunan',
                'price_idr' => 249000,
                'price_label' => 'Rp249.000/tahun',
                'duration_days' => 365,
                'is_pro' => true,
                'max_projects' => null,
                'max_rooms_per_project' => null,
                'max_floors_per_project' => null,
                'max_wa_shares_per_day' => null,
                'description' => 'Pilihan paling hemat untuk kontraktor & tim produksi aktif sepanjang tahun.',
                'features' => [
                    'Semua Fitur Pro Bulanan selama 365 Hari',
                    'Hemat lebih dari 45% dibanding bulanan',
                    'Sinkronisasi Proyek & Pricebook Tim',
                ],
                'is_active' => true,
                'sort_order' => 3,
            ],
            [
                'code' => 'ruangin_pro_lifetime',
                'name' => 'Lifetime Founder',
                'price_idr' => 899000,
                'price_label' => 'Rp899.000 (1× bayar)',
                'duration_days' => null,
                'is_pro' => true,
                'max_projects' => null,
                'max_rooms_per_project' => null,
                'max_floors_per_project' => null,
                'max_wa_shares_per_day' => null,
                'description' => 'Sekali bayar, Pro selamanya. Hanya 250 slot Founder, plus Bantuan Prioritas lewat WhatsApp.',
                'features' => [
                    'Akses Penuh Sketyuk Pro Selamanya',
                    'Tanpa Tagihan Bulanan / Tahunan',
                    'Bantuan Prioritas Founder via WhatsApp',
                    'Hanya 250 slot, setelah itu ditutup',
                ],
                'is_active' => true,
                'sort_order' => 4,
            ],
        ];

        $packageMap = [];
        foreach ($packages as $pkgData) {
            $pkg = Package::updateOrCreate(['code' => $pkgData['code']], $pkgData);
            $packageMap[$pkg->code] = $pkg;
        }

        // 3. Connect default users to initial packages
        $superAdmin = User::where('email', 'admin@ruangin.local')->first();
        if ($superAdmin && ! $superAdmin->package_id) {
            $superAdmin->update([
                'package_id' => $packageMap['ruangin_pro_lifetime']->id,
                'package_started_at' => now(),
                'package_expires_at' => null,
                'package_note' => 'Akun Owner / Super Admin',
            ]);
        }

        $koordinator = User::where('email', 'koordinator@ruangin.local')->first();
        if ($koordinator && ! $koordinator->package_id) {
            $koordinator->assignPackageManually(
                newPackage: $packageMap['ruangin_pro_yearly'],
                admin: $superAdmin,
                amountPaidIdr: 0,
                paymentMethod: 'promo_admin',
                notes: 'Lisensi internal Koordinator Produksi',
            );
        }

        $staff = User::where('email', 'staff@ruangin.local')->first();
        if ($staff && ! $staff->package_id) {
            $staff->update([
                'package_id' => $packageMap['free']->id,
                'package_started_at' => now(),
                'package_expires_at' => null,
                'package_note' => 'Siap di-upgrade manual via WA',
            ]);
        }

        // 4. Seed Master Pricebook matching canonical SKUs in ruangin_app
        $materials = [
            ['key' => 'semen_pc_50kg', 'category' => 'wall', 'label' => 'Semen PC 50 kg', 'unit' => 'sak', 'price_idr' => 68000],
            ['key' => 'bata_merah', 'category' => 'wall', 'label' => 'Bata Merah Standar', 'unit' => 'buah', 'price_idr' => 950],
            ['key' => 'hebel_10_pcs', 'category' => 'wall', 'label' => 'Bata Ringan / Hebel 10 cm', 'unit' => 'buah', 'price_idr' => 8500],
            ['key' => 'mortar_hebel_40kg', 'category' => 'wall', 'label' => 'Semen Mortar Perekat Hebel 40 kg', 'unit' => 'sak', 'price_idr' => 85000],
            ['key' => 'batako', 'category' => 'wall', 'label' => 'Batako Press 40x20 cm', 'unit' => 'buah', 'price_idr' => 3800],
            ['key' => 'pasir_pasang', 'category' => 'wall', 'label' => 'Pasir Pasang', 'unit' => 'm³', 'price_idr' => 285000],
            ['key' => 'pasir_plester_halus', 'category' => 'wall', 'label' => 'Pasir Plester Halus / Ayak', 'unit' => 'm³', 'price_idr' => 310000],
            ['key' => 'pasir_beton', 'category' => 'tile', 'label' => 'Pasir Beton Cor', 'unit' => 'm³', 'price_idr' => 330000],
            ['key' => 'batu_split', 'category' => 'tile', 'label' => 'Batu Split Cor 1/2', 'unit' => 'm³', 'price_idr' => 340000],
            ['key' => 'granit_60x60_dus', 'category' => 'tile', 'label' => 'Granit Lantai 60x60 cm (1.44 m²)', 'unit' => 'dus', 'price_idr' => 165000],
            ['key' => 'semen_perekat_keramik_40kg', 'category' => 'tile', 'label' => 'Semen Perekat Keramik 40 kg', 'unit' => 'sak', 'price_idr' => 115000],
            ['key' => 'nat_keramik_1kg', 'category' => 'tile', 'label' => 'Pengisi Nat Keramik 1 kg', 'unit' => 'bungkus', 'price_idr' => 16000],
            ['key' => 'hollow_4x4_4m', 'category' => 'ceiling', 'label' => 'Hollow Galvalum 4x4 cm (4m)', 'unit' => 'batang', 'price_idr' => 24000],
            ['key' => 'hollow_2x4_4m', 'category' => 'ceiling', 'label' => 'Hollow Galvalum 2x4 cm (4m)', 'unit' => 'batang', 'price_idr' => 18500],
            ['key' => 'kompon_sekrup_20kg', 'category' => 'ceiling', 'label' => 'Kompon Gypsum 20 kg', 'unit' => 'sak', 'price_idr' => 72000],
            ['key' => 'sekrup_gypsum_kotak', 'category' => 'ceiling', 'label' => 'Sekrup Gypsum Hitam', 'unit' => 'kotak', 'price_idr' => 35000],
            ['key' => 'paint_sealer_2_5l', 'category' => 'paint', 'label' => 'Cat Dasar Alkali Sealer 2.5L', 'unit' => 'galon', 'price_idr' => 145000],
            ['key' => 'plamir_tembok_5kg', 'category' => 'paint', 'label' => 'Plamir Tembok Jadi 5 kg', 'unit' => 'pail', 'price_idr' => 65000],
            ['key' => 'baja_ringan_c75_6m', 'category' => 'roof', 'label' => 'Kanal C75 Baja Ringan 0.75mm (6m)', 'unit' => 'batang', 'price_idr' => 92000],
            ['key' => 'reng_baja_ringan_6m', 'category' => 'roof', 'label' => 'Reng Baja Ringan 0.45mm (6m)', 'unit' => 'batang', 'price_idr' => 42000],
            ['key' => 'sekrup_roofing_kotak', 'category' => 'roof', 'label' => 'Sekrup Baja Ringan / Roofing', 'unit' => 'kotak', 'price_idr' => 65000],
            ['key' => 'kabel_nym_2x15_50m', 'category' => 'electrical', 'label' => 'Kabel NYM 2x1.5 mm (Roll 50m)', 'unit' => 'roll', 'price_idr' => 435000],
            ['key' => 'kabel_nym_3x25_50m', 'category' => 'electrical', 'label' => 'Kabel NYM 3x2.5 mm (Roll 50m)', 'unit' => 'roll', 'price_idr' => 785000],
            ['key' => 'saklar_dinding', 'category' => 'electrical', 'label' => 'Saklar Dinding Standar SNI', 'unit' => 'buah', 'price_idr' => 22000],
            ['key' => 'stop_kontak_dinding', 'category' => 'electrical', 'label' => 'Stop Kontak Arde Standar SNI', 'unit' => 'buah', 'price_idr' => 25000],
        ];

        PricebookEntry::withoutEvents(function () use ($materials): void {
            foreach ($materials as $item) {
                PricebookEntry::updateOrCreate(
                    ['key' => $item['key']],
                    $item + ['is_active' => true]
                );
            }
        });
    }
}
