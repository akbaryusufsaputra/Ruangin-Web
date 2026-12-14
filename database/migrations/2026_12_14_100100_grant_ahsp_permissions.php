<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Wilayah, Pustaka AHSP and Daftar Harga (HSPK): same split as RoleAndAdminSeeder, for databases seeded before they existed. */
return new class extends Migration
{
    private const PERMISSIONS = [
        'module.regions.index', 'module.regions.edit',
        'module.ahsp.index', 'module.ahsp.create', 'module.ahsp.edit', 'module.ahsp.delete', 'module.ahsp.publish',
        'module.price-lists.index', 'module.price-lists.create', 'module.price-lists.edit', 'module.price-lists.delete', 'module.price-lists.publish',
    ];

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
