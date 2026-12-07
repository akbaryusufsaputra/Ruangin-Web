<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * client_uuid: the app's offline outbox resends a submission until it gets an answer,
 *              so the same (user, client_uuid) must create the item only once.
 * attachments: screenshot paths on the public disk (max 3).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('feedback', function (Blueprint $table) {
            $table->string('client_uuid', 64)->nullable()->after('user_id');
            $table->json('attachments')->nullable()->after('device_model');
            $table->unique(['user_id', 'client_uuid']);
        });
    }

    public function down(): void
    {
        Schema::table('feedback', function (Blueprint $table) {
            $table->dropUnique(['user_id', 'client_uuid']);
            $table->dropColumn(['client_uuid', 'attachments']);
        });
    }
};
