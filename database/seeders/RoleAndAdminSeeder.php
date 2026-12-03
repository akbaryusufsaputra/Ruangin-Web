<?php

namespace Database\Seeders;

use App\Models\User;
use App\Support\RbacDefinitions;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RoleAndAdminSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $allPermissionNames = array_keys(RbacDefinitions::permissions());

        foreach ($allPermissionNames as $permName) {
            Permission::firstOrCreate([
                'name' => $permName,
                'guard_name' => 'web',
            ]);
        }

        // 1. Super Admin — all permissions
        $superAdminRole = Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
        $superAdminRole->syncPermissions($allPermissionNames);

        // 2. Admin / Koordinator — operational management & manual package upgrade, except deleting admin users or editing roles
        $adminRole = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $adminRole->syncPermissions([
            'access_admin_panel',
            'users.view',
            'users.create',
            'users.update',
            'mobile_users.view',
            'mobile_users.create',
            'mobile_users.update',
            'mobile_users.delete',
            'roles.view',
            'packages.view',
            'packages.manage',
            'pricebook.view',
            'pricebook.manage',
            'projects.view_all',
            'projects.manage',
            'projects.sync_own',
            'activity_logs.view',
        ]);

        // 3. Staff / Surveyor Lapangan — mobile usage & personal project sync
        $staffRole = Role::firstOrCreate(['name' => 'staff', 'guard_name' => 'web']);
        $staffRole->syncPermissions([
            'pricebook.view',
            'projects.sync_own',
        ]);

        // Seed default Super Admin account
        $superAdmin = User::updateOrCreate(
            ['email' => 'admin@ruangin.local'],
            [
                'name' => 'Super Admin Ruangin',
                'phone' => '081200000001',
                'user_type' => 'admin',
                'is_active' => true,
                'email_verified_at' => now(),
                'password' => 'password123',
            ]
        );
        $superAdmin->syncRoles([$superAdminRole]);

        // Seed sample Admin Koordinator
        $koordinator = User::updateOrCreate(
            ['email' => 'koordinator@ruangin.local'],
            [
                'name' => 'Koordinator Produksi',
                'phone' => '081200000002',
                'user_type' => 'admin',
                'is_active' => true,
                'email_verified_at' => now(),
                'password' => 'password123',
            ]
        );
        $koordinator->syncRoles([$adminRole]);

        // Seed sample Staff Lapangan (Mobile User)
        $staff = User::updateOrCreate(
            ['email' => 'staff@ruangin.local'],
            [
                'name' => 'Surveyor Lapangan 1',
                'phone' => '081200000003',
                'user_type' => 'mobile',
                'is_active' => true,
                'email_verified_at' => now(),
                'password' => 'password123',
            ]
        );
        $staff->syncRoles([$staffRole]);
    }
}
