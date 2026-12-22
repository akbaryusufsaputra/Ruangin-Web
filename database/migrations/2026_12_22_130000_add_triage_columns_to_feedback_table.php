<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Admin-only triage on feedback: who handles it (assigned_to), how urgent (priority:
 * low / normal / high; Lifetime Founder reports start at high), and an internal note
 * that is never sent to the app.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('feedback', function (Blueprint $table) {
            $table->foreignId('assigned_to')->nullable()->after('status')->constrained('users')->nullOnDelete();
            $table->string('priority', 10)->default('normal')->after('assigned_to')->index();
            $table->text('internal_note')->nullable()->after('priority');
        });

        // Existing reports from Lifetime Founder owners start at high, like new ones.
        DB::table('feedback')->whereIn('user_id', DB::table('users')
            ->join('packages', 'packages.id', '=', 'users.package_id')
            ->where('packages.code', 'ruangin_pro_lifetime')
            ->select('users.id'))
            ->update(['priority' => 'high']);
    }

    public function down(): void
    {
        Schema::table('feedback', function (Blueprint $table) {
            $table->dropConstrainedForeignId('assigned_to');
            $table->dropIndex(['priority']);
            $table->dropColumn(['priority', 'internal_note']);
        });
    }
};
