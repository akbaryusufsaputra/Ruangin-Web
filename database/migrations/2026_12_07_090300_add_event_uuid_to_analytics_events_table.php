<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * event_uuid: set by the app's offline outbox so a batch resent after a lost response
 * is not counted twice. Nullable: older builds send no uuid.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('analytics_events', function (Blueprint $table) {
            $table->string('event_uuid', 64)->nullable()->unique()->after('id');
        });
    }

    public function down(): void
    {
        Schema::table('analytics_events', function (Blueprint $table) {
            $table->dropUnique(['event_uuid']);
            $table->dropColumn('event_uuid');
        });
    }
};
