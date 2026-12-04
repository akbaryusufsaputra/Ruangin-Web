<?php

namespace Tests\Feature;

use App\Models\AppConfig;
use App\Models\Package;
use App\Models\Role;
use App\Models\UpgradeRequest;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Endpoints that replaced the Filament action modals. */
class AdminModulesTest extends TestCase
{
    use RefreshDatabase;

    private User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->seed(DatabaseSeeder::class);
        $this->superAdmin = User::where('email', 'admin@ruangin.local')->firstOrFail();
    }

    public function test_assign_package_records_history_and_expiry(): void
    {
        $mobile = User::where('email', 'staff@ruangin.local')->firstOrFail();
        $pro = Package::where('code', 'ruangin_pro_monthly')->firstOrFail();

        $this->actingAs($this->superAdmin)->post("/backend/mobile-users/{$mobile->id}/assign-package", [
            'package_id' => $pro->id,
            'payment_method' => 'transfer_bank',
            'amount_paid_idr' => 39000,
            'notes' => 'TF BCA',
        ])->assertSessionHas('alertState', 'success');

        $mobile->refresh();
        $this->assertSame($pro->id, $mobile->package_id);
        $this->assertNotNull($mobile->package_expires_at);
        $this->assertDatabaseHas('package_histories', ['user_id' => $mobile->id, 'to_package_id' => $pro->id, 'amount_paid_idr' => 39000]);
    }

    public function test_upgrade_request_approve_and_reject(): void
    {
        $mobile = User::where('email', 'staff@ruangin.local')->firstOrFail();
        $pro = Package::where('code', 'ruangin_pro_yearly')->firstOrFail();

        $first = UpgradeRequest::submitForUser($mobile, $pro, 'mau upgrade');
        $this->actingAs($this->superAdmin)->post("/backend/upgrade-requests/{$first->id}/approve", [
            'amount_paid_idr' => $pro->price_idr,
            'payment_method' => 'manual_wa',
        ])->assertSessionHas('alertState', 'success');
        $this->assertSame('approved', $first->fresh()->status);
        $this->assertSame($pro->id, $mobile->fresh()->package_id);

        // Already processed: refused.
        $this->actingAs($this->superAdmin)->post("/backend/upgrade-requests/{$first->id}/reject", ['admin_note' => 'x'])
            ->assertSessionHas('alertState', 'error');

        $second = UpgradeRequest::submitForUser($mobile, $pro);
        $this->actingAs($this->superAdmin)->post("/backend/upgrade-requests/{$second->id}/reject", [])
            ->assertSessionHasErrors('admin_note');
        $this->actingAs($this->superAdmin)->post("/backend/upgrade-requests/{$second->id}/reject", ['admin_note' => 'Belum bayar'])
            ->assertSessionHas('alertState', 'success');
        $this->assertSame('rejected', $second->fresh()->status);
    }

    public function test_app_config_create_publish_and_rollback(): void
    {
        $this->actingAs($this->superAdmin)->post('/backend/app-configs', [
            'config_key' => 'test_flag', 'data_type' => 'boolean', 'current_value' => 'false', 'is_public' => true,
        ])->assertRedirect('/backend/app-configs');

        $config = AppConfig::where('config_key', 'test_flag')->firstOrFail();
        $this->assertSame(1, $config->versions()->count());

        $this->actingAs($this->superAdmin)->post("/backend/app-configs/{$config->id}/publish", ['value' => 'true', 'change_note' => 'nyalakan']);
        $this->assertSame('true', $config->fresh()->current_value);
        $this->assertSame(2, $config->fresh()->current_version);

        $v1 = $config->versions()->where('version', 1)->firstOrFail();
        $this->actingAs($this->superAdmin)->post("/backend/app-configs/{$config->id}/rollback/{$v1->id}");
        $this->assertSame('false', $config->fresh()->current_value);
        $this->assertSame(3, $config->fresh()->current_version);
    }

    public function test_role_permissions_are_limited_to_the_catalogue(): void
    {
        $this->actingAs($this->superAdmin)->post('/backend/roles', [
            'name' => 'Auditor', 'type' => 'Administrator', 'permissions' => ['module.dashboard.index', 'module.not-real.index'],
        ])->assertSessionHasErrors('permissions.1');

        $this->actingAs($this->superAdmin)->post('/backend/roles', [
            'name' => 'Auditor', 'type' => 'Administrator', 'permissions' => ['module.dashboard.index', 'module.log-activity.index'],
        ])->assertRedirect('/backend/roles');

        $role = Role::where('slug', 'auditor')->firstOrFail();
        $this->assertSame(['module.dashboard.index', 'module.log-activity.index'], $role->permissions);

        // Core roles cannot be deleted.
        $this->actingAs($this->superAdmin)->delete('/backend/roles/'.Role::superAdmin()->id)->assertSessionHas('alertState', 'error');
    }

    public function test_core_package_cannot_be_deleted_and_table_filters_work(): void
    {
        $free = Package::where('code', 'free')->firstOrFail();
        $this->actingAs($this->superAdmin)->delete("/backend/packages/{$free->id}")->assertSessionHas('alertState', 'error');
        $this->assertDatabaseHas('packages', ['id' => $free->id]);

        $this->actingAs($this->superAdmin)
            ->getJson('/backend/packages/table?filters[is_pro]=0&search=free')
            ->assertOk()
            ->assertJsonPath('data.0.code', 'free');

        // Client-supplied sort columns are restricted to plain identifiers.
        $this->actingAs($this->superAdmin)
            ->getJson('/backend/packages/table?sortOrder[0][column]=id;drop&sortOrder[0][order]=desc')
            ->assertOk();
    }

    public function test_switch_role_only_to_a_held_panel_role(): void
    {
        $admin = User::where('email', 'koordinator@ruangin.local')->firstOrFail();
        $pm = Role::where('slug', 'product-manager')->firstOrFail();
        $admin->roles()->attach($pm);

        $this->actingAs($admin)->post('/backend/switch-role', ['role_id' => $pm->id])->assertRedirect('/backend/dashboard');
        $this->assertSame($pm->id, $admin->fresh()->last_active_role_id);

        $this->actingAs($admin)->post('/backend/switch-role', ['role_id' => Role::superAdmin()->id])->assertNotFound();
    }
}
