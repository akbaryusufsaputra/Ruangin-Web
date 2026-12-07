<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Profile fields edited from the app's Profile screen. "profession" is the user's
 * trade (Kontraktor, Arsitek, ...), unrelated to the RBAC roles relation.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('address', 500)->nullable()->after('phone');
            $table->string('profession', 100)->nullable()->after('address');
            $table->string('business_name')->nullable()->after('profession');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['address', 'profession', 'business_name']);
        });
    }
};
