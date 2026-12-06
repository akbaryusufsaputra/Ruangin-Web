<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * "Material Saya" from the app: user suggestions (one row per material, every version kept as a
 * revision) and the admin-approved community catalogue served by GET /api/v1/materials/global.
 *
 * Index names are given explicitly: MySQL caps identifiers at 64 characters, and the generated
 * name for the revisions unique key was 65.
 */
return new class extends Migration
{
    public function up(): void
    {
        // A first attempt on MySQL failed after creating these tables (DDL is not transactional there).
        // Clear those leftovers so the migration can simply be run again; tables holding data are kept.
        foreach (['material_suggestion_revisions', 'material_suggestions', 'global_materials'] as $table) {
            if (Schema::hasTable($table) && DB::table($table)->doesntExist()) {
                Schema::drop($table);
            }
        }

        Schema::create('global_materials', function (Blueprint $table) {
            $table->id();
            $table->string('material_uuid', 64)->unique(); // the "id" the app sees
            $table->unsignedInteger('version')->default(1);
            $table->string('name');
            $table->string('basis', 30);
            $table->decimal('waste_pct', 5, 2)->default(0);
            $table->json('items');
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
            $table->index('updated_at');
        });

        Schema::create('material_suggestions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('suggestion_id', 64);
            $table->unsignedInteger('latest_version');
            $table->string('name');
            $table->string('basis', 30);
            $table->json('material_json'); // latest version as sent by the app
            $table->string('install_uuid', 100)->nullable();
            $table->string('app_version', 30)->nullable();
            $table->string('status', 20)->default('pending')->index(); // pending | approved | rejected
            $table->text('review_note')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->unsignedInteger('reviewed_version')->nullable();
            $table->foreignId('global_material_id')->nullable()->constrained('global_materials')->nullOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'suggestion_id'], 'material_suggestions_user_suggestion_unique');
        });

        Schema::create('material_suggestion_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('material_suggestion_id');
            $table->unsignedInteger('version');
            $table->json('material_json');
            $table->string('install_uuid', 100)->nullable();
            $table->string('app_version', 30)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->unique(['material_suggestion_id', 'version'], 'material_suggestion_rev_version_unique');
            $table->foreign('material_suggestion_id', 'material_suggestion_rev_suggestion_fk')
                ->references('id')->on('material_suggestions')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('material_suggestion_revisions');
        Schema::dropIfExists('material_suggestions');
        Schema::dropIfExists('global_materials');
    }
};
