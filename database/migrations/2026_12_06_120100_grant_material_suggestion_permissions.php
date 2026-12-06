<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Gives the review screen for material suggestions to the roles that already manage the pricebook. */
return new class extends Migration
{
    private const PERMISSIONS = ['module.material-suggestions.index', 'module.material-suggestions.edit'];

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
