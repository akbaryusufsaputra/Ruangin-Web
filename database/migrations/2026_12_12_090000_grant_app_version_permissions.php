<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** "Versi Aplikasi" menu (min / latest build): same split as RoleAndAdminSeeder, for databases seeded before it existed. */
return new class extends Migration
{
    private const PERMISSIONS = ['module.app-version.index', 'module.app-version.edit'];

    public function up(): void
    {
        foreach (DB::table('roles')->whereIn('slug', ['super-admin', 'admin', 'product-manager'])->get(['id', 'permissions']) as $role) {
            $permissions = json_decode($role->permissions ?? '[]', true) ?: [];
            DB::table('roles')->where('id', $role->id)
                ->update(['permissions' => json_encode(array_values(array_unique([...$permissions, ...self::PERMISSIONS])))]);
        }
    }

    public function down(): void
    {
        foreach (DB::table('roles')->get(['id', 'permissions']) as $role) {
            $permissions = array_values(array_diff(json_decode($role->permissions ?? '[]', true) ?: [], self::PERMISSIONS));
            DB::table('roles')->where('id', $role->id)->update(['permissions' => json_encode($permissions)]);
        }
    }
};
