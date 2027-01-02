<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * med-expo style roles: permissions are values from config/user-access.php.
 * super-admin always receives the whole catalogue, so re-run this after adding a permission.
 */
class RoleAndAdminSeeder extends Seeder
{
    public function run(): void
    {
        $crud = fn (string $key, array $only = ['index', 'create', 'edit', 'delete']) => array_map(fn ($a) => "module.{$key}.{$a}", $only);

        $roles = [
            'super-admin' => ['Super Admin', user_access_permissions('Administrator')],
            'admin' => ['Admin / Koordinator', [
                ...$crud('users', ['index', 'create', 'edit']),
                ...$crud('mobile-users'),
                'module.installations.index', 'module.analytics-events.index',
                'module.roles.index',
                ...$crud('packages'), 'module.packages.assign', 'module.packages.run-expire',
                ...$crud('features'),
                'module.transactions.index',
                ...$crud('referral-codes', ['index', 'create', 'edit']),
                ...$crud('app-configs', ['index', 'create', 'edit']), 'module.app-configs.publish', 'module.app-version.index', 'module.app-version.edit', 'module.app-errors.index',
                ...$crud('content-items'), ...$crud('contest', ['index', 'edit']),
                ...$crud('feedback', ['index', 'edit', 'delete']),
                ...$crud('pricebook'),
                ...$crud('material-suggestions', ['index', 'edit']),
                'module.regions.index', 'module.regions.edit',
                ...$crud('ahsp'), 'module.ahsp.publish', ...$crud('price-lists'), 'module.price-lists.publish',
                'module.projects.index', 'module.projects.delete',
                'module.log-activity.index',
                'module.whatsapp-settings.index', 'module.whatsapp-settings.edit',
            ]],
            'product-manager' => ['Product Manager', [
                ...$crud('features'), ...$crud('packages'), 'module.packages.assign', 'module.packages.run-expire',
                'module.transactions.index',
                ...$crud('app-configs', ['index', 'create', 'edit']), 'module.app-configs.publish', 'module.app-version.index', 'module.app-version.edit', 'module.app-errors.index',
                ...$crud('content-items'), ...$crud('contest', ['index', 'edit']), ...$crud('pricebook'), ...$crud('material-suggestions', ['index', 'edit']),
                'module.regions.index', 'module.regions.edit',
                ...$crud('ahsp'), 'module.ahsp.publish', ...$crud('price-lists'), 'module.price-lists.publish',
                ...$crud('feedback', ['index', 'edit']),
                'module.installations.index', 'module.analytics-events.index',
                'module.whatsapp-settings.index', 'module.whatsapp-settings.edit',
            ]],
            'finance-monetization' => ['Finance / Monetization', [
                ...$crud('packages'), 'module.packages.assign', 'module.packages.run-expire', 'module.features.index',
                'module.transactions.index',
                'module.mobile-users.index', 'module.installations.index', 'module.analytics-events.index',
                'module.log-activity.index', 'module.whatsapp-settings.index', 'module.whatsapp-settings.edit',
            ]],
            'marketing' => ['Marketing', [
                ...$crud('content-items'), 'module.installations.index', 'module.analytics-events.index', 'module.feedback.index',
                'module.mobile-users.index', 'module.packages.index', 'module.features.index',
            ]],
            'customer-support' => ['Customer Support', [
                ...$crud('feedback', ['index', 'edit']),
                'module.mobile-users.index', 'module.installations.index', 'module.packages.index', 'module.features.index',
                'module.projects.index', 'module.log-activity.index',
            ]],
            'analyst-viewer' => ['Analyst / Viewer', [
                'module.feedback.index',
                'module.installations.index', 'module.analytics-events.index', 'module.projects.index',
                'module.packages.index', 'module.features.index', 'module.mobile-users.index',
            ]],
        ];

        foreach ($roles as $slug => [$name, $permissions]) {
            Role::withTrashed()->updateOrCreate(['slug' => $slug], [
                'name' => $name,
                'type' => 'Administrator',
                'permissions' => array_values(array_unique(['module.dashboard.index', ...$permissions])),
                'deleted_at' => null,
            ]);
        }

        /* Mobile-app accounts: not a panel type, no permissions. */
        Role::withTrashed()->updateOrCreate(['slug' => 'staff'], [
            'name' => 'Staff / Pengguna Mobile',
            'type' => 'Mobile',
            'permissions' => [],
            'allow_mobile_login' => true,
            'deleted_at' => null,
        ]);

        $this->seedUser('admin@sketyuk.local', 'Super Admin SketYuk!', '081200000001', 'admin', 'super-admin');
        $this->seedUser('koordinator@sketyuk.local', 'Koordinator Produksi', '081200000002', 'admin', 'admin');
        $this->seedUser('staff@sketyuk.local', 'Surveyor Lapangan 1', '081200000003', 'mobile', 'staff');
    }

    private function seedUser(string $email, string $name, string $phone, string $type, string $roleSlug): void
    {
        $role = Role::where('slug', $roleSlug)->firstOrFail();

        $user = User::updateOrCreate(['email' => $email], [
            'name' => $name,
            'phone' => $phone,
            'user_type' => $type,
            'is_active' => true,
            'email_verified_at' => now(),
            'password' => 'password123',
        ]);

        $user->roles()->sync([$role->id]);
        $user->forceFill(['last_active_role_id' => $role->id])->saveQuietly();
    }
}
