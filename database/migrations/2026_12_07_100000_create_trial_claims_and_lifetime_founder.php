<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Paket H (Ruangin repo, docs/plans/PAKET_H_FOUNDER_TRIAL.md):
 * - trial_claims: one free 2-day Pro trial per Google account and per device. Rows outlive
 *   the account (user_id nullOnDelete), so deleting and re-registering gives no second trial.
 * - ruangin_pro_lifetime becomes "Lifetime Founder" (Rp899.000, 250 slots) with the
 *   priority_support feature, mapped to Lifetime only.
 * - Settings: founder_quota, and the real support WhatsApp number in place of the placeholder.
 */
return new class extends Migration
{
    private const PLACEHOLDER_WA = '6281200000001';

    public function up(): void
    {
        Schema::create('trial_claims', function (Blueprint $table) {
            $table->id();
            $table->string('google_sub', 255)->nullable()->unique();
            $table->string('device_id', 128)->nullable()->index();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('claimed_at');
            $table->timestamps();
        });

        $now = now();

        DB::table('packages')->where('code', 'ruangin_pro_lifetime')->update([
            'name' => 'Lifetime Founder',
            'price_idr' => 899000,
            'price_label' => 'Rp899.000 (1× bayar)',
            'description' => 'Sekali bayar, Pro selamanya. Hanya 250 slot Founder, plus Bantuan Prioritas lewat WhatsApp.',
            'features' => json_encode([
                'Akses Penuh Sketyuk Pro Selamanya',
                'Tanpa Tagihan Bulanan / Tahunan',
                'Bantuan Prioritas Founder via WhatsApp',
                'Hanya 250 slot, setelah itu ditutup',
            ]),
            'updated_at' => $now,
        ]);

        $featureId = DB::table('features')->where('feature_code', 'priority_support')->value('id')
            ?? DB::table('features')->insertGetId([
                'feature_code' => 'priority_support',
                'name' => 'Bantuan Prioritas Founder',
                'category' => 'support',
                'sort_order' => 23,
                'min_app_version' => '1.0.0',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

        $lifetimeId = DB::table('packages')->where('code', 'ruangin_pro_lifetime')->value('id');
        DB::table('package_feature')->where('feature_id', $featureId)
            ->when($lifetimeId, fn ($q) => $q->where('package_id', '!=', $lifetimeId))
            ->delete();
        if ($lifetimeId && ! DB::table('package_feature')->where(['package_id' => $lifetimeId, 'feature_id' => $featureId])->exists()) {
            DB::table('package_feature')->insert([
                'package_id' => $lifetimeId, 'feature_id' => $featureId, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        $this->setDefault('founder_quota', '250');
        $wa = DB::table('app_settings')->where('key', 'admin_whatsapp_number')->value('value');
        if ($wa === null || $wa === self::PLACEHOLDER_WA) {
            DB::table('app_settings')->updateOrInsert(['key' => 'admin_whatsapp_number'], ['value' => '6289638345157', 'updated_at' => $now, 'created_at' => $now]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('trial_claims');

        DB::table('features')->where('feature_code', 'priority_support')->delete();
        DB::table('app_settings')->where('key', 'founder_quota')->delete();
        DB::table('packages')->where('code', 'ruangin_pro_lifetime')->update([
            'name' => 'Pro Lifetime',
            'price_idr' => 449000,
            'price_label' => 'Rp449.000 (1× bayar)',
            'description' => 'Sekali bayar untuk akses Sketyuk Pro selamanya tanpa biaya perpanjangan.',
        ]);
    }

    private function setDefault(string $key, string $value): void
    {
        if (! DB::table('app_settings')->where('key', $key)->exists()) {
            DB::table('app_settings')->insert(['key' => $key, 'value' => $value, 'created_at' => now(), 'updated_at' => now()]);
        }
    }
};
