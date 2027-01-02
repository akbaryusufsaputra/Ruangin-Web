<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * "Ajak teman" (off until the admin turns on `referral_enabled`): invitation codes, who used
 * them, and the Pro days they earn. The unique keys are the real lock against double use.
 * Also the two-step verification columns for the panel (Laravel Fortify's names).
 */
return new class extends Migration
{
    private const PERMISSIONS = ['module.referral-codes.index', 'module.referral-codes.create', 'module.referral-codes.edit'];

    private const ROLES = ['super-admin', 'admin'];

    public function up(): void
    {
        Schema::create('referral_codes', function (Blueprint $table) {
            $table->id();
            $table->string('code', 8)->unique();
            $table->string('kind', 10); // user | video
            $table->foreignId('user_id')->nullable()->unique()->constrained()->cascadeOnDelete(); // owner of a user code
            $table->string('name', 120)->nullable();           // video title
            $table->date('air_date')->nullable();              // video: open from this day, closes 7 days later
            $table->unsignedInteger('max_uses')->nullable();   // video: how many people may use it
            $table->unsignedInteger('uses')->default(0);
            $table->timestamp('disabled_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['kind', 'created_at']);
        });

        Schema::create('referrals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('referral_code_id')->constrained();
            $table->foreignId('inviter_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('friend_id')->unique()->constrained('users')->cascadeOnDelete();
            // One invitation per phone and per Google account, also after the account is deleted.
            $table->char('device_hash', 64)->unique();
            $table->string('google_sub', 191)->unique();
            $table->timestamps();
            $table->index(['referral_code_id', 'created_at']);
        });

        // Pro days waiting for, running on or taken from an account.
        Schema::create('pro_rewards', function (Blueprint $table) {
            $table->id();
            $table->string('source', 10); // invite (reward for an invitation) | own (a pass the user bought during Pro)
            $table->string('kind', 10);   // plan | pass
            $table->foreignId('user_id')->constrained()->cascadeOnDelete(); // who gets the days
            $table->foreignId('referral_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('transaction_id')->constrained();
            $table->string('status', 10)->index(); // held → stored → active → used | rejected | revoked
            $table->string('reason', 40)->nullable();
            $table->unsignedInteger('seconds');
            $table->unsignedInteger('seconds_left');
            $table->timestamp('available_at')->nullable(); // end of the hold
            $table->timestamp('released_at')->nullable();
            $table->timestamp('starts_at')->nullable();    // while active: the part of the package period it covers
            $table->timestamp('ends_at')->nullable();
            $table->timestamps();
            $table->unique(['transaction_id', 'source']); // one payment, one reward
            $table->unique(['referral_id', 'kind']);      // each kind once per friend
            $table->index(['user_id', 'status']);
        });

        // Hashed phone ids per account, to refuse inviting yourself on your own phone.
        Schema::create('user_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->char('hash', 64)->index();
            $table->timestamps();
            $table->unique(['user_id', 'hash']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->text('two_factor_secret')->nullable();
            $table->text('two_factor_recovery_codes')->nullable();
            $table->timestamp('two_factor_confirmed_at')->nullable();
        });

        $now = now();
        DB::table('trial_claims')->whereNotNull('user_id')->whereNotNull('device_id')->orderBy('id')->chunk(500, function ($claims) use ($now): void {
            DB::table('user_devices')->insertOrIgnore($claims->map(fn ($c) => [
                'user_id' => $c->user_id, 'hash' => hash('sha256', 'device:'.strtolower(trim($c->device_id))), 'created_at' => $now, 'updated_at' => $now,
            ])->all());
        });

        // On a fresh database (no packages yet) the seeder creates it instead.
        $proId = DB::table('packages')->where('code', 'pro_pass_2d')->value('id');
        if ($proId && DB::table('packages')->where('code', 'pro_reward')->doesntExist()) {
            $id = DB::table('packages')->insertGetId([
                'code' => 'pro_reward', 'product_type' => 'admin_gift', 'store_product_id' => null, 'name' => 'Pro Hadiah Ajak Teman',
                'price_idr' => 0, 'price_label' => 'Hadiah (tidak dijual)', 'duration_days' => 30, 'is_pro' => true,
                'description' => 'Hari Pro dari mengajak teman. Diberikan otomatis oleh sistem.',
                'features' => json_encode(['Semua fitur Pro selama masa hadiah']),
                'is_active' => true, 'sort_order' => 8, 'created_at' => $now, 'updated_at' => $now,
            ]);
            DB::table('package_feature')->insert(DB::table('package_feature')->where('package_id', $proId)->pluck('feature_id')->map(fn ($f) => [
                'package_id' => $id, 'feature_id' => $f, 'created_at' => $now, 'updated_at' => $now,
            ])->all());
        }

        $this->permissions(fn (array $perms) => array_values(array_unique([...$perms, ...self::PERMISSIONS])));
    }

    /** The package row stays: accounts and histories may point at it. */
    public function down(): void
    {
        $this->permissions(fn (array $perms) => array_values(array_diff($perms, self::PERMISSIONS)));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at']));
        foreach (['user_devices', 'pro_rewards', 'referrals', 'referral_codes'] as $table) {
            Schema::dropIfExists($table);
        }
        DB::table('app_settings')->where('key', 'referral_enabled')->delete();
    }

    private function permissions(callable $change): void
    {
        foreach (DB::table('roles')->whereIn('slug', self::ROLES)->get(['id', 'permissions']) as $role) {
            $perms = json_decode((string) $role->permissions, true) ?: [];
            DB::table('roles')->where('id', $role->id)->update(['permissions' => json_encode($change($perms))]);
        }
    }
};
