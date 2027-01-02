<?php

namespace Database\Seeders;

use App\Models\AppConfig;
use App\Models\ContentItem;
use App\Models\Feature;
use App\Models\Package;
use App\Models\User;
use App\Services\Referral\ProRewards;
use Illuminate\Database\Seeder;

class BrdMvpSeeder extends Seeder
{
    public function run(): void
    {
        // BRD actor roles now live in RoleAndAdminSeeder (med-expo role format).

        // 2. Seed 20 Canonical Features matching AppFeature enum in sketyuk_app
        $features = [
            ['feature_code' => 'unlimited_projects', 'name' => 'Proyek Tanpa Batas', 'category' => 'core', 'sort_order' => 1],
            ['feature_code' => 'unlimited_rooms', 'name' => 'Ruangan Tanpa Batas per Proyek', 'category' => 'core', 'sort_order' => 2],
            ['feature_code' => 'multi_floor_building', 'name' => 'Mode Bangunan Multi-Lantai & 3D', 'category' => 'core', 'sort_order' => 3],
            ['feature_code' => 'camera_measure', 'name' => 'Kamera Ukur & Kalibrasi Skala', 'category' => 'measurement', 'sort_order' => 4],
            ['feature_code' => 'camera_floor_trace', 'name' => 'AR & Live Camera Floor-Plan Tracing', 'category' => 'measurement', 'sort_order' => 5],
            ['feature_code' => 'photo_tracing', 'name' => 'Background Photo Tracing Denah', 'category' => 'measurement', 'sort_order' => 6],
            ['feature_code' => 'whatsapp_share_unlimited', 'name' => 'Share Rekap WhatsApp Tanpa Batas', 'category' => 'export', 'sort_order' => 7],
            ['feature_code' => 'white_label_branding', 'name' => 'White-Label Nama & Logo Usaha', 'category' => 'branding', 'sort_order' => 8],
            ['feature_code' => 'excel_export', 'name' => 'Export Excel RAB 4-Sheet (.xlsx)', 'category' => 'export', 'sort_order' => 9],
            ['feature_code' => 'dxf_cad_export', 'name' => 'Export AutoCAD 2D (.dxf)', 'category' => 'export', 'sort_order' => 10],
            ['feature_code' => 'model_3d_export', 'name' => 'Export 3D SketchUp (.obj)', 'category' => 'export', 'sort_order' => 11],
            ['feature_code' => 'pdf_quotation_export', 'name' => 'Export PDF Penawaran Resmi (SPH)', 'category' => 'export', 'sort_order' => 12],
            ['feature_code' => 'custom_pricebook_permanent', 'name' => 'Simpan Pricebook & Koefisien Permanen', 'category' => 'contractor', 'sort_order' => 13],
            ['feature_code' => 'client_quote_margin', 'name' => 'Mode Penawaran Klien & Margin', 'category' => 'contractor', 'sort_order' => 14],
            ['feature_code' => 'project_templates_and_duplicate', 'name' => 'Duplikat & Template Proyek', 'category' => 'core', 'sort_order' => 15],
            ['feature_code' => 'labor_hok_calculator', 'name' => 'Kalkulator Upah Tukang & HOK', 'category' => 'contractor', 'sort_order' => 16],
            ['feature_code' => 'material_scenario_comparison', 'name' => 'Perbandingan Skenario Material (Ekonomis/Standar/Premium)', 'category' => 'contractor', 'sort_order' => 17],
            ['feature_code' => 'shopping_list_budget_control', 'name' => 'Checklist Belanja & Kontrol Budget', 'category' => 'contractor', 'sort_order' => 18],
            ['feature_code' => 'survey_photo_annotation', 'name' => 'Foto Survei, Anotasi & Bundle Before', 'category' => 'measurement', 'sort_order' => 19],
            ['feature_code' => 'local_backup_restore', 'name' => 'Backup & Restore Lokal (.zip)', 'category' => 'branding', 'sort_order' => 20],
            ['feature_code' => 'custom_materials', 'name' => 'Material Saya (Material & Rumus Sendiri)', 'category' => 'contractor', 'sort_order' => 21],
            ['feature_code' => 'quick_calc_pro_modules', 'name' => 'Kalkulator Cepat Pro (Atap, Plumbing, Elektrikal)', 'category' => 'contractor', 'sort_order' => 22],
            ['feature_code' => 'priority_support', 'name' => 'Bantuan Prioritas Founder', 'category' => 'support', 'sort_order' => 23],
        ];

        // Lifetime Founder only, not the other Pro packages.
        $lifetimeOnly = ['priority_support'];

        $featureIdsByCode = [];
        foreach ($features as $f) {
            $model = Feature::updateOrCreate(
                ['feature_code' => $f['feature_code']],
                $f + ['min_app_version' => '1.0.0', 'is_active' => true]
            );
            $featureIdsByCode[$model->feature_code] = $model->id;
        }

        // 3. Align Master Packages with all 5 paid SKUs + Free from BRD Section 2
        $skuUpdates = [
            'free' => ['product_type' => 'free', 'store_product_id' => null, 'sort_order' => 1],
            'ruangin_pro_monthly' => ['product_type' => 'subscription', 'store_product_id' => 'ruangin_pro_monthly', 'sort_order' => 4],
            'ruangin_pro_yearly' => ['product_type' => 'subscription', 'store_product_id' => 'ruangin_pro_yearly', 'sort_order' => 5],
            'ruangin_pro_lifetime' => ['product_type' => 'lifetime', 'store_product_id' => 'ruangin_pro_lifetime', 'sort_order' => 6],
        ];

        foreach ($skuUpdates as $code => $attrs) {
            Package::where('code', $code)->update($attrs);
        }

        $proPass2d = Package::updateOrCreate(
            ['code' => 'pro_pass_2d'],
            [
                'product_type' => 'pass',
                'store_product_id' => 'ruangin_pro_pass_2d',
                'name' => 'Pro Pass 2 Hari',
                'price_idr' => 15000,
                'price_label' => 'Rp15.000 / 2 hari',
                'duration_days' => 2,
                'is_pro' => true,
                'description' => 'Akses cepat seluruh fitur Pro selama 48 jam untuk survei proyek mendadak.',
                'features' => ['Buka seluruh 20 fitur Pro selama 2 hari', 'Cocok untuk kebutuhan survei & export kilat'],
                'is_active' => true,
                'sort_order' => 2,
            ]
        );

        $quickCalcUnlock = Package::updateOrCreate(
            ['code' => 'quick_calc_unlock'],
            [
                'product_type' => 'one_time_unlock',
                'store_product_id' => 'ruangin_quick_calc_unlock',
                'name' => 'Quick Calc Spesialis Unlock',
                'price_idr' => 49000,
                'price_label' => 'Rp49.000 (1× bayar)',
                'duration_days' => null,
                'is_pro' => false,
                'max_projects' => 2,
                'max_rooms_per_project' => 2,
                'max_floors_per_project' => 1,
                'max_wa_shares_per_day' => null,
                'description' => 'Buka fitur kalkulator kontraktor spesialis & HOK selamanya tanpa langganan bulanan.',
                'features' => ['15 kalkulator spesialis (atap, plumbing, elektrikal, dll.)', 'Kalkulator HOK & Upah Tukang', 'Skenario Material & Kontrol Budget', 'Pricebook Permanen & Penawaran Klien'],
                'is_active' => true,
                'sort_order' => 3,
            ]
        );

        // Closed-beta testers: lifetime Pro given by an admin, never sold.
        Package::updateOrCreate(
            ['code' => Package::SAHABAT_SKET_CODE],
            [
                'product_type' => Package::ADMIN_GIFT_TYPE,
                'store_product_id' => null,
                'name' => 'Sahabat Sket',
                'price_idr' => 0,
                'price_label' => 'Hadiah (tidak dijual)',
                'duration_days' => null,
                'is_pro' => true,
                'description' => 'Untuk tester Closed Beta: Pro selamanya plus Bantuan Prioritas lewat WhatsApp. Hanya diberikan admin.',
                'features' => ['Akses Penuh Sketyuk Pro Selamanya', 'Bantuan Prioritas via WhatsApp'],
                'is_active' => true,
                'sort_order' => 7,
            ]
        );

        // Days earned by inviting friends ("Ajak teman"); given by the system, never sold.
        Package::updateOrCreate(
            ['code' => ProRewards::PACKAGE_CODE],
            [
                'product_type' => Package::ADMIN_GIFT_TYPE,
                'store_product_id' => null,
                'name' => 'Pro Hadiah Ajak Teman',
                'price_idr' => 0,
                'price_label' => 'Hadiah (tidak dijual)',
                'duration_days' => 30,
                'is_pro' => true,
                'description' => 'Hari Pro dari mengajak teman. Diberikan otomatis oleh sistem.',
                'features' => ['Semua fitur Pro selama masa hadiah'],
                'is_active' => true,
                'sort_order' => 8,
            ]
        );

        // Map every feature to the full Pro packages; the lifetime ones also get the priority extras.
        $proFeatureIds = array_values(array_diff_key($featureIdsByCode, array_flip($lifetimeOnly)));
        foreach (['pro_pass_2d', 'ruangin_pro_monthly', 'ruangin_pro_yearly', ProRewards::PACKAGE_CODE] as $proCode) {
            Package::where('code', $proCode)->first()?->entitledFeatures()->sync($proFeatureIds);
        }
        foreach (['ruangin_pro_lifetime', Package::SAHABAT_SKET_CODE] as $lifetimeCode) {
            Package::where('code', $lifetimeCode)->first()?->entitledFeatures()->sync(array_values($featureIdsByCode));
        }

        // Map contractor specialist features to quick_calc_unlock
        $quickCalcUnlock->entitledFeatures()->sync([
            $featureIdsByCode['quick_calc_pro_modules'],
            $featureIdsByCode['custom_pricebook_permanent'],
            $featureIdsByCode['client_quote_margin'],
            $featureIdsByCode['labor_hok_calculator'],
            $featureIdsByCode['material_scenario_comparison'],
            $featureIdsByCode['shopping_list_budget_control'],
            $featureIdsByCode['whatsapp_share_unlimited'],
        ]);

        // 4. Seed Default App Configs with v1 history (FR-08)
        $admin = User::where('email', 'admin@sketyuk.local')->first();
        $defaultConfigs = [
            ['config_key' => 'min_app_version', 'description' => 'Versi minimum aplikasi Android yang diizinkan', 'data_type' => 'string', 'is_public' => true, 'value' => '1.0.0'],
            ['config_key' => 'latest_app_version', 'description' => 'Versi rilis terbaru aplikasi Android di Play Store', 'data_type' => 'string', 'is_public' => true, 'value' => '1.0.0'],
            ['config_key' => 'maintenance_mode', 'description' => 'Tampilkan banner maintenance pada sinkronisasi online', 'data_type' => 'boolean', 'is_public' => true, 'value' => 'false'],
            ['config_key' => 'paywall_enabled', 'description' => 'Aktifkan batasan tier Free vs Pro di aplikasi mobile', 'data_type' => 'boolean', 'is_public' => true, 'value' => 'true'],
            ['config_key' => 'telemetry_enabled', 'description' => 'Aktifkan pengiriman analytics event dari perangkat mobile', 'data_type' => 'boolean', 'is_public' => true, 'value' => 'true'],
        ];

        foreach ($defaultConfigs as $cfg) {
            $model = AppConfig::firstOrCreate(
                ['config_key' => $cfg['config_key']],
                [
                    'description' => $cfg['description'],
                    'data_type' => $cfg['data_type'],
                    'is_public' => $cfg['is_public'],
                    'current_version' => 1,
                    'current_value' => $cfg['value'],
                ]
            );

            if ($model->versions()->count() === 0) {
                $model->versions()->create([
                    'version' => 1,
                    'value' => $cfg['value'],
                    'change_note' => 'Konfigurasi awal sistem',
                    'published_by' => $admin?->id,
                    'published_at' => now(),
                ]);
            }
        }

        // 5. Seed Sample FAQ & Release Note Content Items (FR-09)
        ContentItem::firstOrCreate(
            ['title' => 'Apakah SketYuk! bisa dipakai tanpa sinyal internet?'],
            [
                'content_type' => 'faq',
                'body' => 'Ya! SketYuk! dirancang offline-first. Seluruh pengukuran ruangan, sketsa 2D/3D, dan kalkulasi kebutuhan material berjalan 100% di HP Anda tanpa internet.',
                'status' => 'published',
                'publish_at' => now(),
                'sort_order' => 1,
                'created_by' => $admin?->id,
            ]
        );

        ContentItem::firstOrCreate(
            ['title' => 'Bagaimana cara upgrade ke SketYuk! Pro?'],
            [
                'content_type' => 'faq',
                'body' => 'Buka menu Upgrade di aplikasi, pilih paket, lalu bayar lewat Google Play. Paket Pro aktif otomatis setelah pembayaran berhasil. Kalau Pro belum aktif setelah pembayaran, hubungi kami lewat menu Bantuan.',
                'status' => 'published',
                'publish_at' => now(),
                'sort_order' => 2,
                'created_by' => $admin?->id,
            ]
        );

        ContentItem::firstOrCreate(
            ['title' => 'SketYuk! v1.0.0 — Rilis Perdana'],
            [
                'content_type' => 'release_note',
                'body' => 'Rilis perdana aplikasi SketYuk!: Sketsa 2D/3D, Quick Calc 22 sub-pekerjaan, Scan OCR Laser Meter gratis, serta sinkronisasi paket & Master Pricebook.',
                'status' => 'published',
                'publish_at' => now(),
                'sort_order' => 1,
                'created_by' => $admin?->id,
            ]
        );
    }
}
