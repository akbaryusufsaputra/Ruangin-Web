<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * FAQ category filter and language in the app (PR 4). Both optional: no category shows
 * under "Umum", no lang shows in every language. Existing rows keep null.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('content_items', function (Blueprint $table) {
            $table->string('category', 100)->nullable()->after('content_type');
            $table->string('lang', 5)->nullable()->after('category'); // id | en | null = all
        });
    }

    public function down(): void
    {
        Schema::table('content_items', function (Blueprint $table) {
            $table->dropColumn(['category', 'lang']);
        });
    }
};
