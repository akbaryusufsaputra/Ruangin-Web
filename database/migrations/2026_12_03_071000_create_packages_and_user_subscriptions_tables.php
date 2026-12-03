<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('packages', function (Blueprint $table) {
            $table->id();
            $table->string('code', 64)->unique(); // e.g. free, ruangin_pro_monthly, ruangin_pro_yearly, ruangin_pro_lifetime
            $table->string('name');
            $table->unsignedBigInteger('price_idr')->default(0);
            $table->string('price_label')->nullable(); // e.g. Rp39.000/bulan
            $table->unsignedInteger('duration_days')->nullable(); // null = Lifetime / Selamanya
            $table->boolean('is_pro')->default(false)->index();
            $table->unsignedInteger('max_projects')->nullable(); // null = Unlimited
            $table->unsignedInteger('max_rooms_per_project')->nullable(); // null = Unlimited
            $table->unsignedInteger('max_floors_per_project')->nullable(); // null = Unlimited
            $table->unsignedInteger('max_wa_shares_per_day')->nullable(); // null = Unlimited
            $table->text('description')->nullable();
            $table->json('features')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('package_id')
                ->nullable()
                ->after('is_active')
                ->constrained('packages')
                ->nullOnDelete();
            $table->timestamp('package_started_at')->nullable()->after('package_id');
            $table->timestamp('package_expires_at')->nullable()->after('package_started_at')->index();
            $table->string('package_note')->nullable()->after('package_expires_at');
        });

        Schema::create('package_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('from_package_id')->nullable()->constrained('packages')->nullOnDelete();
            $table->foreignId('to_package_id')->constrained('packages')->restrictOnDelete();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('amount_paid_idr')->default(0);
            $table->string('payment_method', 50)->default('manual_wa');
            $table->timestamp('started_at');
            $table->timestamp('expires_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('app_settings', function (Blueprint $table) {
            $table->string('key', 100)->primary();
            $table->text('value')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('app_settings');
        Schema::dropIfExists('package_histories');

        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('package_id');
            $table->dropColumn(['package_started_at', 'package_expires_at', 'package_note']);
        });

        Schema::dropIfExists('packages');
    }
};
