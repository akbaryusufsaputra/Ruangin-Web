<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pricebook_entries', function (Blueprint $table) {
            $table->id();
            $table->string('key', 100)->unique();
            $table->string('category', 50)->default('wall')->index();
            $table->string('label');
            $table->string('unit', 50);
            $table->unsignedBigInteger('price_idr')->default(0);
            $table->boolean('is_active')->default(true)->index();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('client_uuid', 100);
            $table->string('name');
            $table->string('project_type', 50)->default('singleRoom');
            $table->string('default_unit', 16)->default('m');
            $table->decimal('default_height_m', 8, 2)->default(3.00);
            $table->unsignedInteger('floors_count')->default(1);
            $table->unsignedInteger('rooms_count')->default(0);
            $table->decimal('total_area_m2', 12, 2)->default(0);
            $table->unsignedBigInteger('estimated_budget_idr')->default(0);
            $table->longText('payload_json')->nullable();
            $table->timestamp('client_updated_at')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'client_uuid']);
        });

        Schema::create('quick_calc_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('client_uuid', 100);
            $table->string('client_project_uuid', 100)->nullable();
            $table->string('category', 50)->index();
            $table->string('label');
            $table->string('input_mode', 50)->default('dimensions');
            $table->decimal('area_m2', 12, 2)->default(0);
            $table->unsignedBigInteger('total_estimated_idr')->default(0);
            $table->longText('config_json')->nullable();
            $table->longText('summary_json')->nullable();
            $table->timestamp('client_created_at')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'client_uuid']);
        });

        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 100)->index();
            $table->string('subject_type', 100)->nullable();
            $table->string('subject_id', 100)->nullable();
            $table->string('description');
            $table->json('properties')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_logs');
        Schema::dropIfExists('quick_calc_items');
        Schema::dropIfExists('projects');
        Schema::dropIfExists('pricebook_entries');
    }
};
