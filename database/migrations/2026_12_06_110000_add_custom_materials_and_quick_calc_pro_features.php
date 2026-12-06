<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Feature codes the app gates on but the server never sent: Pro users were locked out of
 * "Material Saya" and the Quick Calc Pro modules. Creates them and attaches them to the
 * full Pro packages. Idempotent, so it is safe next to BrdMvpSeeder.
 */
return new class extends Migration
{
    private const FEATURES = [
        ['feature_code' => 'custom_materials', 'name' => 'Material Saya (Material & Rumus Sendiri)', 'sort_order' => 21],
        ['feature_code' => 'quick_calc_pro_modules', 'name' => 'Kalkulator Cepat Pro (Atap, Plumbing, Elektrikal)', 'sort_order' => 22],
    ];

    private const PRO_PACKAGES = ['pro_pass_2d', 'ruangin_pro_monthly', 'ruangin_pro_yearly', 'ruangin_pro_lifetime'];

    public function up(): void
    {
        $now = now();
        $packageIds = DB::table('packages')->whereIn('code', self::PRO_PACKAGES)->pluck('id');

        foreach (self::FEATURES as $feature) {
            $featureId = DB::table('features')->where('feature_code', $feature['feature_code'])->value('id');
            if ($featureId === null) {
                $featureId = DB::table('features')->insertGetId($feature + [
                    'category' => 'contractor',
                    'min_app_version' => '1.0.0',
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            foreach ($packageIds as $packageId) {
                $linked = DB::table('package_feature')
                    ->where('package_id', $packageId)
                    ->where('feature_id', $featureId)
                    ->exists();
                if (! $linked) {
                    DB::table('package_feature')->insert([
                        'package_id' => $packageId,
                        'feature_id' => $featureId,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        DB::table('features')
            ->whereIn('feature_code', array_column(self::FEATURES, 'feature_code'))
            ->delete();
    }
};
