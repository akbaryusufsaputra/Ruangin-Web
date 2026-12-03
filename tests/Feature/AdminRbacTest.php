<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RoleAndAdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminRbacTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndAdminSeeder::class);
    }

    public function test_guest_is_redirected_to_admin_login(): void
    {
        $this->get('/')->assertRedirect('/admin');
        $this->get('/admin')->assertRedirect('/admin/login');
        $this->get('/admin/login')->assertOk();
    }

    public function test_super_admin_can_access_dashboard_users_roles_and_permissions(): void
    {
        $superAdmin = User::where('email', 'admin@ruangin.local')->firstOrFail();

        $this->actingAs($superAdmin)
            ->get('/admin')
            ->assertOk();

        $this->actingAs($superAdmin)
            ->get('/admin/users')
            ->assertOk();

        $this->actingAs($superAdmin)
            ->get('/admin/roles')
            ->assertOk();

        $this->actingAs($superAdmin)
            ->get('/admin/permissions')
            ->assertOk();

        // Super admin cannot delete themselves
        $this->assertFalse($superAdmin->can('delete', $superAdmin));
    }

    public function test_admin_role_boundaries_are_enforced(): void
    {
        $admin = User::where('email', 'koordinator@ruangin.local')->firstOrFail();
        $superAdmin = User::where('email', 'admin@ruangin.local')->firstOrFail();
        $staff = User::where('email', 'staff@ruangin.local')->firstOrFail();

        $this->actingAs($admin)
            ->get('/admin')
            ->assertOk();

        $this->actingAs($admin)
            ->get('/admin/users')
            ->assertOk();

        // Admin can edit staff, cannot edit super_admin, cannot delete users, cannot create roles
        $this->assertTrue($admin->can('update', $staff));
        $this->assertFalse($admin->can('update', $superAdmin));
        $this->assertFalse($admin->can('delete', $staff));
        $this->assertFalse($admin->can('roles.manage'));
    }

    public function test_staff_cannot_access_admin_panel_by_default(): void
    {
        $staff = User::where('email', 'staff@ruangin.local')->firstOrFail();

        $this->actingAs($staff)
            ->get('/admin')
            ->assertForbidden();
    }

    public function test_deactivating_user_revokes_tokens_and_blocks_access(): void
    {
        $admin = User::where('email', 'koordinator@ruangin.local')->firstOrFail();
        $admin->createToken('mobile-device');
        $this->assertSame(1, $admin->tokens()->count());

        $admin->update(['is_active' => false]);

        $this->assertSame(0, $admin->tokens()->count());
        $this->actingAs($admin->fresh())
            ->get('/admin')
            ->assertForbidden();
    }
}
