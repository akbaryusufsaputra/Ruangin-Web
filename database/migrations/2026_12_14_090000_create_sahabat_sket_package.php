<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * "Sahabat Sket": lifetime Pro + Bantuan Prioritas for the closed-beta testers. Type
 * admin_gift, so it is never sold or listed; an admin gives it via Users → Ubah Paket.
 * It gets the same features as Lifetime Founder, which itself is left unchanged.
 * On a fresh database (no packages yet) the seeder creates it instead.
 */
return new class extends Migration
{
    private const CODE = 'sahabat_sket';

    public function up(): void
    {
        $lifetimeId = DB::table('packages')->where('code', 'ruangin_pro_lifetime')->value('id');
        if (! $lifetimeId || DB::table('packages')->where('code', self::CODE)->exists()) {
            return;
        }

        $now = now();
        $id = DB::table('packages')->insertGetId([
            'code' => self::CODE,
            'product_type' => 'admin_gift',
            'store_product_id' => null,
            'name' => 'Sahabat Sket',
            'price_idr' => 0,
            'price_label' => 'Hadiah (tidak dijual)',
            'duration_days' => null,
            'is_pro' => true,
            'description' => 'Untuk tester Closed Beta: Pro selamanya plus Bantuan Prioritas lewat WhatsApp. Hanya diberikan admin.',
            'features' => json_encode(['Akses Penuh Sketyuk Pro Selamanya', 'Bantuan Prioritas via WhatsApp']),
            'is_active' => true,
            'sort_order' => 7,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $featureIds = DB::table('package_feature')->where('package_id', $lifetimeId)->pluck('feature_id');
        DB::table('package_feature')->insert($featureIds->map(fn ($featureId) => [
            'package_id' => $id, 'feature_id' => $featureId, 'created_at' => $now, 'updated_at' => $now,
        ])->all());
    }

    public function down(): void
    {
        $id = DB::table('packages')->where('code', self::CODE)->value('id');
        // Keep it once someone holds it or it has history (foreign keys restrict the delete).
        if (! $id || DB::table('users')->where('package_id', $id)->exists()
            || DB::table('transactions')->where('package_id', $id)->exists()
            || DB::table('package_histories')->where('to_package_id', $id)->orWhere('from_package_id', $id)->exists()) {
            return;
        }
        DB::table('package_feature')->where('package_id', $id)->delete();
        DB::table('packages')->where('id', $id)->delete();
    }
};
