<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Quick Calc Spesialis is sold as the specialist calculators, but its package never carried
 * quick_calc_pro_modules, so buyers did not get them. Idempotent.
 */
return new class extends Migration
{
    private const LABEL = '15 kalkulator spesialis (atap, plumbing, elektrikal, dll.)';

    public function up(): void
    {
        $package = DB::table('packages')->where('code', 'quick_calc_unlock')->first();
        $featureId = DB::table('features')->where('feature_code', 'quick_calc_pro_modules')->value('id');
        if ($package === null || $featureId === null) {
            return;
        }

        $link = ['package_id' => $package->id, 'feature_id' => $featureId];
        if (! DB::table('package_feature')->where($link)->exists()) {
            DB::table('package_feature')->insert($link + ['created_at' => now(), 'updated_at' => now()]);
        }

        $labels = json_decode($package->features ?? '[]', true) ?: [];
        if (! in_array(self::LABEL, $labels, true)) {
            DB::table('packages')->where('id', $package->id)
                ->update(['features' => json_encode([self::LABEL, ...$labels]), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        // Left in place: buyers have paid for these calculators.
    }
};
