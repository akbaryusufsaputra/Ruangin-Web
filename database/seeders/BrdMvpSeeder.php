<?php

namespace Database\Seeders;

use App\Models\AppConfig;
use App\Models\ContentItem;
use App\Models\Feature;
use App\Models\Package;
use App\Models\User;
use App\Support\RbacDefinitions;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class BrdMvpSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        // 1. Ensure all BRD permissions exist
        foreach (array_keys(RbacDefinitions::permissions()) as $perm) {
            Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'web']);
        }

        // Refresh super_admin & admin permissions
        $superAdminRole = Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
        $superAdminRole->syncPermissions(array_keys(RbacDefinitions::permissions()));

        $adminRole = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $adminRole->givePermissionTo(['features.manage', 'app_configs.manage', 'content.manage', 'analytics.view']);

        // Seed additional BRD Section 5 Actor Roles
        $brdRoles = [
            'product_manager' => [
                'access_admin_panel', 'features.manage', 'packages.view', 'packages.manage',
                'app_configs.manage', 'content.manage', 'pricebook.view', 'pricebook.manage', 'analytics.view',
            ],
            'finance_monetization' => [
                'access_admin_panel', 'packages.view', 'packages.manage', 'mobile_users.view', 'analytics.view', 'activity_logs.view',
            ],
            'marketing' => [
                'access_admin_panel', 'content.manage', 'analytics.view', 'mobile_users.view', 'packages.view',
            ],
            'customer_support' => [
                'access_admin_panel', 'mobile_users.view', 'packages.view', 'projects.view_all', 'activity_logs.view',
            ],
            'analyst_viewer' => [
                'access_admin_panel', 'analytics.view', 'projects.view_all', 'packages.view', 'mobile_users.view',
            ],
        ];

        foreach ($brdRoles as $roleName => $perms) {
            $role = Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
            $role->syncPermissions($perms);
        }

        // 2. Seed 20 Canonical Features matching AppFeature enum in ruangin_app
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
        ];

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
                'features' => ['Kalkulator HOK & Upah Tukang', 'Skenario Material & Kontrol Budget', 'Pricebook Permanen & Penawaran Klien'],
                'is_active' => true,
                'sort_order' => 3,
            ]
        );

        // Map all 20 features to full Pro packages
        $allFeatureIds = array_values($featureIdsByCode);
        foreach (['pro_pass_2d', 'ruangin_pro_monthly', 'ruangin_pro_yearly', 'ruangin_pro_lifetime'] as $proCode) {
            Package::where('code', $proCode)->first()?->entitledFeatures()->sync($allFeatureIds);
        }

        // Map contractor specialist features to quick_calc_unlock
        $quickCalcUnlock->entitledFeatures()->sync([
            $featureIdsByCode['custom_pricebook_permanent'],
            $featureIdsByCode['client_quote_margin'],
            $featureIdsByCode['labor_hok_calculator'],
            $featureIdsByCode['material_scenario_comparison'],
            $featureIdsByCode['shopping_list_budget_control'],
            $featureIdsByCode['whatsapp_share_unlimited'],
        ]);

        // 4. Seed Default App Configs with v1 history (FR-08)
        $admin = User::where('email', 'admin@ruangin.local')->first();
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
            ['title' => 'Apakah Ruangin bisa dipakai tanpa sinyal internet?'],
            [
                'content_type' => 'faq',
                'body' => 'Ya! Ruangin dirancang offline-first. Seluruh pengukuran ruangan, sketsa 2D/3D, dan kalkulasi kebutuhan material berjalan 100% di HP Anda tanpa internet.',
                'status' => 'published',
                'publish_at' => now(),
                'sort_order' => 1,
                'created_by' => $admin?->id,
            ]
        );

        ContentItem::firstOrCreate(
            ['title' => 'Bagaimana cara upgrade ke Ruangin Pro?'],
            [
                'content_type' => 'faq',
                'body' => 'Pilih paket yang diinginkan di menu Upgrade aplikasi, lalu klik tombol Request via WhatsApp Admin. Setelah konfirmasi pembayaran diterima, Admin akan langsung mengaktifkan paket Pro Anda.',
                'status' => 'published',
                'publish_at' => now(),
                'sort_order' => 2,
                'created_by' => $admin?->id,
            ]
        );

        ContentItem::firstOrCreate(
            ['title' => 'Ruangin v1.0.0 — Rilis Perdana'],
            [
                'content_type' => 'release_note',
                'body' => 'Rilis perdana aplikasi Ruangin: Sketsa 2D/3D, Quick Calc 22 sub-pekerjaan, Scan OCR Laser Meter gratis, serta sinkronisasi paket & Master Pricebook.',
                'status' => 'published',
                'publish_at' => now(),
                'sort_order' => 1,
                'created_by' => $admin?->id,
            ]
        );
    }
}
