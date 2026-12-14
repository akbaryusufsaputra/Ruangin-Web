<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * AHSP per daerah (curated by admin, pulled by the app): regions (Kemendagri codes),
 * AHSP libraries -> items -> components, and HSPK price lists -> entries.
 * Published libraries / price lists are frozen; a revision is a new row (version + 1).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('regions', function (Blueprint $table) {
            $table->string('code', 16)->primary();
            $table->string('name');
            $table->string('level', 16); // province | city
            $table->string('parent_code', 16)->nullable()->index();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index('updated_at');
        });

        Schema::create('ahsp_libraries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code', 64);
            $table->string('name');
            $table->string('region_code', 16)->nullable()->index();
            $table->unsignedSmallInteger('year');
            $table->unsignedInteger('version')->default(1);
            $table->decimal('overhead_pct', 6, 2)->default(10);
            $table->boolean('is_active')->default(true);
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->unique(['code', 'version']);
            $table->index('updated_at');
        });

        Schema::create('ahsp_items', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('library_id')->constrained('ahsp_libraries')->cascadeOnDelete();
            $table->string('code', 64);
            $table->string('name', 500);
            $table->string('unit', 30);
            $table->json('work_keys');
            $table->decimal('overhead_pct', 6, 2)->nullable();
            $table->unsignedInteger('sort')->default(0);
            // Provenance from the research seed (not sent to the app).
            $table->string('source', 500)->nullable();
            $table->boolean('verified')->default(false);
            $table->timestamps();
            $table->index(['library_id', 'sort']);
        });

        Schema::create('ahsp_components', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained('ahsp_items')->cascadeOnDelete();
            $table->string('kind', 16); // material | labor | equipment
            $table->string('name');
            $table->string('unit', 30);
            $table->decimal('coefficient', 20, 8);
            $table->string('price_key', 100);
            $table->decimal('price_factor', 20, 8)->default(1);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
            $table->index(['item_id', 'sort']);
        });

        Schema::create('price_lists', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('region_code', 16)->index();
            $table->unsignedSmallInteger('year');
            $table->boolean('is_active')->default(true);
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->index('updated_at');
        });

        Schema::create('price_list_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('price_list_id')->constrained('price_lists')->cascadeOnDelete();
            $table->string('price_key', 100);
            $table->string('label');
            $table->string('unit', 30);
            $table->unsignedBigInteger('price_idr');
            $table->timestamps();
            $table->unique(['price_list_id', 'price_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('price_list_entries');
        Schema::dropIfExists('price_lists');
        Schema::dropIfExists('ahsp_components');
        Schema::dropIfExists('ahsp_items');
        Schema::dropIfExists('ahsp_libraries');
        Schema::dropIfExists('regions');
    }
};
