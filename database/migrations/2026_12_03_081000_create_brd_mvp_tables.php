<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Extend packages table with BRD SKU metadata (store_product_id, product_type)
        Schema::table('packages', function (Blueprint $table) {
            $table->string('product_type', 40)->default('subscription')->after('code')->index(); // free | pass | one_time_unlock | subscription | lifetime
            $table->string('store_product_id', 100)->nullable()->after('product_type');
        });

        // 2. Feature Master (FR-04)
        Schema::create('features', function (Blueprint $table) {
            $table->id();
            $table->string('feature_code', 100)->unique();
            $table->string('name');
            $table->string('category', 60)->default('core')->index(); // core | measurement | export | contractor | branding
            $table->text('description')->nullable();
            $table->string('min_app_version', 30)->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        // 3. Product-Feature Entitlement Mapping (FR-06)
        Schema::create('package_feature', function (Blueprint $table) {
            $table->id();
            $table->foreignId('package_id')->constrained('packages')->cascadeOnDelete();
            $table->foreignId('feature_id')->constrained('features')->cascadeOnDelete();
            $table->integer('limit_value')->nullable();
            $table->string('limit_unit', 50)->nullable();
            $table->timestamps();

            $table->unique(['package_id', 'feature_id']);
        });

        // 4. App Configurations & Versioning (FR-08)
        Schema::create('app_configs', function (Blueprint $table) {
            $table->id();
            $table->string('config_key', 100)->unique();
            $table->string('description')->nullable();
            $table->string('data_type', 30)->default('string'); // string | integer | boolean | json
            $table->boolean('is_public')->default(true)->index();
            $table->unsignedInteger('current_version')->default(1);
            $table->text('current_value')->nullable();
            $table->timestamps();
        });

        Schema::create('config_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('app_config_id')->constrained('app_configs')->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->text('value')->nullable();
            $table->string('change_note')->nullable();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->useCurrent();
            $table->timestamps();

            $table->unique(['app_config_id', 'version']);
        });

        // 5. Content, FAQ, Banners & Release Notes (FR-09)
        Schema::create('content_items', function (Blueprint $table) {
            $table->id();
            $table->string('content_type', 40)->default('faq')->index(); // faq | banner | announcement | release_note
            $table->string('title');
            $table->longText('body');
            $table->string('status', 30)->default('draft')->index(); // draft | published | archived
            $table->timestamp('publish_at')->nullable();
            $table->integer('sort_order')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // 6. Installations / Devices & Analytics Events (FR-13)
        Schema::create('installations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('install_uuid', 100)->unique();
            $table->string('platform', 30)->default('android')->index(); // android | ios | web
            $table->string('app_version', 30)->nullable();
            $table->string('device_model', 120)->nullable();
            $table->timestamp('last_seen_at')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('analytics_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('installation_id')->nullable()->constrained('installations')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event_name', 100)->index();
            $table->string('app_version', 30)->nullable();
            $table->string('channel', 50)->nullable();
            $table->json('properties_json')->nullable();
            $table->timestamp('event_time')->useCurrent()->index();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('analytics_events');
        Schema::dropIfExists('installations');
        Schema::dropIfExists('content_items');
        Schema::dropIfExists('config_versions');
        Schema::dropIfExists('app_configs');
        Schema::dropIfExists('package_feature');
        Schema::dropIfExists('features');

        Schema::table('packages', function (Blueprint $table) {
            $table->dropColumn(['product_type', 'store_product_id']);
        });
    }
};
