<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('user_type', 20)
                ->default('mobile')
                ->after('phone')
                ->index(); // 'admin' | 'mobile'
        });

        // Mark existing users who hold super_admin or admin role as 'admin'
        $adminUserIds = DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->whereIn('roles.name', ['super_admin', 'admin'])
            ->pluck('model_has_roles.model_id')
            ->unique()
            ->all();

        if (! empty($adminUserIds)) {
            DB::table('users')
                ->whereIn('id', $adminUserIds)
                ->update(['user_type' => 'admin']);
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('user_type');
        });
    }
};
