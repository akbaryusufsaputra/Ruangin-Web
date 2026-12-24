<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Menu "Pengumuman": pop up in the app and a phone notification. Existing rows keep both off. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('content_items', function (Blueprint $table) {
            $table->boolean('popup')->default(false)->after('status');
            $table->boolean('push')->default(false)->after('popup');
            $table->timestamp('push_sent_at')->nullable()->after('push');
            $table->string('push_error')->nullable()->after('push_sent_at');
        });
    }

    public function down(): void
    {
        Schema::table('content_items', function (Blueprint $table) {
            $table->dropColumn(['popup', 'push', 'push_sent_at', 'push_error']);
        });
    }
};
