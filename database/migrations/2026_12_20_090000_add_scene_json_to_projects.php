<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 3D scene of a project, built by the app (Scene3DData JSON, the realistic viewer's input)
 * and sent along with the project sync. Only the admin project page reads it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->longText('scene_json')->nullable()->after('payload_json');
            $table->timestamp('scene_updated_at')->nullable()->after('scene_json');
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropColumn(['scene_json', 'scene_updated_at']);
        });
    }
};
