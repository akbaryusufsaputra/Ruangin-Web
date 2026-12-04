<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * users: deleting an account no longer cascades away its transactions, package
 *        histories and projects (revenue must survive a deleted customer).
 * projects / quick_calc_items: a delete leaves a tombstone, so a second device
 *        syncing an old copy cannot bring the record back.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->softDeletes();
        });

        Schema::table('projects', function (Blueprint $table) {
            $table->softDeletes();
            $table->index(['user_id', 'updated_at']);
        });

        Schema::table('quick_calc_items', function (Blueprint $table) {
            $table->softDeletes();
            $table->index(['user_id', 'updated_at']);
            $table->index(['user_id', 'client_project_uuid']);
        });
    }

    public function down(): void
    {
        Schema::table('quick_calc_items', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'client_project_uuid']);
            $table->dropIndex(['user_id', 'updated_at']);
            $table->dropSoftDeletes();
        });

        Schema::table('projects', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'updated_at']);
            $table->dropSoftDeletes();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
    }
};
