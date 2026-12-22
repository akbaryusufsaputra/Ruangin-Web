<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** "Laporan Error" menu: same split as RoleAndAdminSeeder, for databases seeded before it existed. */
return new class extends Migration
{
    private const PERMISSIONS = ['module.app-errors.index'];

    private const ROLES = ['super-admin', 'admin', 'product-manager'];

    public function up(): void
    {
        $this->each(fn (array $perms) => array_values(array_unique([...$perms, ...self::PERMISSIONS])));
    }

    public function down(): void
    {
        $this->each(fn (array $perms) => array_values(array_diff($perms, self::PERMISSIONS)));
    }

    private function each(callable $change): void
    {
        foreach (DB::table('roles')->whereIn('slug', self::ROLES)->get(['id', 'permissions']) as $role) {
            $perms = json_decode((string) $role->permissions, true) ?: [];
            DB::table('roles')->where('id', $role->id)->update(['permissions' => json_encode($change($perms))]);
        }
    }
};
