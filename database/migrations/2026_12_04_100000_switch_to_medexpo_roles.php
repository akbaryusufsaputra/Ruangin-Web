<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * spatie/laravel-permission → med-expo roles:
 *   roles(name, slug, type, description, permissions json, ...) + role_user + users.last_active_role_id.
 *
 * Existing roles, their permissions and user assignments are carried over.
 * A role without the old `access_admin_panel` permission becomes type `Mobile`,
 * which is not a panel type, so it can no longer sign in to /backend.
 */
return new class extends Migration
{
    /** Old spatie permission → new med-expo permission values. */
    private const MAP = [
        'users.view' => ['module.users.index'],
        'users.create' => ['module.users.create'],
        'users.update' => ['module.users.edit'],
        'users.delete' => ['module.users.delete'],
        'mobile_users.view' => ['module.mobile-users.index', 'module.installations.index'],
        'mobile_users.create' => ['module.mobile-users.create'],
        'mobile_users.update' => ['module.mobile-users.edit'],
        'mobile_users.delete' => ['module.mobile-users.delete'],
        'roles.view' => ['module.roles.index'],
        'roles.manage' => ['module.roles.index', 'module.roles.create', 'module.roles.edit', 'module.roles.delete'],
        'packages.view' => ['module.packages.index', 'module.features.index', 'module.upgrade-requests.index'],
        'packages.manage' => [
            'module.packages.create', 'module.packages.edit', 'module.packages.delete', 'module.packages.assign',
            'module.packages.run-expire', 'module.upgrade-requests.create', 'module.upgrade-requests.approve',
            'module.whatsapp-settings.index', 'module.whatsapp-settings.edit',
        ],
        'pricebook.view' => ['module.pricebook.index'],
        'pricebook.manage' => ['module.pricebook.create', 'module.pricebook.edit', 'module.pricebook.delete'],
        'projects.view_all' => ['module.projects.index'],
        'projects.manage' => ['module.projects.delete'],
        'activity_logs.view' => ['module.log-activity.index'],
        'features.manage' => ['module.features.index', 'module.features.create', 'module.features.edit', 'module.features.delete'],
        'app_configs.manage' => ['module.app-configs.index', 'module.app-configs.create', 'module.app-configs.edit', 'module.app-configs.publish'],
        'content.manage' => ['module.content-items.index', 'module.content-items.create', 'module.content-items.edit', 'module.content-items.delete'],
        'analytics.view' => ['module.installations.index', 'module.analytics-events.index'],
    ];

    private const LABELS = [
        'super_admin' => 'Super Admin',
        'admin' => 'Admin / Koordinator',
        'product_manager' => 'Product Manager',
        'finance_monetization' => 'Finance / Monetization',
        'marketing' => 'Marketing',
        'customer_support' => 'Customer Support',
        'analyst_viewer' => 'Analyst / Viewer',
        'staff' => 'Staff / Pengguna Mobile',
    ];

    public function up(): void
    {
        $oldRoles = Schema::hasTable('role_has_permissions')
            ? DB::table('roles')->get(['id', 'name'])->map(fn ($role) => [
                'name' => $role->name,
                'permissions' => DB::table('role_has_permissions')
                    ->join('permissions', 'permissions.id', '=', 'role_has_permissions.permission_id')
                    ->where('role_id', $role->id)->pluck('permissions.name')->all(),
                'users' => DB::table('model_has_roles')->where('role_id', $role->id)
                    ->where('model_type', 'App\\Models\\User')->pluck('model_id')->all(),
            ])
            : collect();

        Schema::dropIfExists('role_has_permissions');
        Schema::dropIfExists('model_has_roles');
        Schema::dropIfExists('model_has_permissions');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('roles');

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('type', 50)->default('Administrator')->index();
            $table->text('description')->nullable();
            $table->json('permissions')->nullable();
            $table->boolean('allow_mobile_login')->default(false);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->unsignedBigInteger('deleted_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('role_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('role_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['role_id', 'user_id']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('last_active_role_id')->nullable()->after('user_type')
                ->constrained('roles')->nullOnDelete();
        });

        $all = user_access_permissions('Administrator');

        foreach ($oldRoles as $old) {
            $isPanel = $old['name'] === 'super_admin' || in_array('access_admin_panel', $old['permissions'], true);
            $permissions = $old['name'] === 'super_admin'
                ? $all
                : collect($old['permissions'])->flatMap(fn ($p) => self::MAP[$p] ?? [])->unique()->values()->all();

            if ($isPanel && $permissions) {
                $permissions = array_values(array_unique(['module.dashboard.index', ...$permissions]));
            }

            $roleId = DB::table('roles')->insertGetId([
                'name' => self::LABELS[$old['name']] ?? ucwords(str_replace('_', ' ', $old['name'])),
                'slug' => str_replace('_', '-', $old['name']),
                'type' => $isPanel ? 'Administrator' : 'Mobile',
                'permissions' => json_encode($isPanel ? $permissions : []),
                'allow_mobile_login' => ! $isPanel,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            foreach ($old['users'] as $userId) {
                DB::table('role_user')->insert(['role_id' => $roleId, 'user_id' => $userId, 'created_at' => now(), 'updated_at' => now()]);
                DB::table('users')->where('id', $userId)->whereNull('last_active_role_id')->update(['last_active_role_id' => $roleId]);
            }
        }
    }

    public function down(): void
    {
        // shortcut: one-way data migration; restore from backup to go back to spatie.
        throw new RuntimeException('Irreversible: restore the database backup taken before this migration.');
    }
};
