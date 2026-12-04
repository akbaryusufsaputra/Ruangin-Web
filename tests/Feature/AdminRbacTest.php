<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleAndAdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AdminRbacTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndAdminSeeder::class);
    }

    private function user(string $email): User
    {
        return User::where('email', $email)->firstOrFail();
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Landing/Index')->has('packages'));
        $this->get('/backend/dashboard')->assertRedirect('/login');
        $this->get('/login')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Admin/Auth/Login'));
    }

    public function test_admin_can_sign_in_and_mobile_user_cannot(): void
    {
        $this->post('/login', ['email' => 'admin@ruangin.local', 'password' => 'password123'])
            ->assertRedirect('/backend/dashboard');
        $this->assertAuthenticated();

        auth()->logout();

        // staff@ holds only the Mobile-type role, which is not a panel type.
        $this->post('/login', ['email' => 'staff@ruangin.local', 'password' => 'password123'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_super_admin_can_open_every_module(): void
    {
        $superAdmin = $this->user('admin@ruangin.local');

        foreach (config('main-menu.menu') as $item) {
            if ($item['type'] === 'menu') {
                $this->actingAs($superAdmin)->get(route($item['route']))->assertOk();
            }
        }

        $this->actingAs($superAdmin)->get('/backend/roles')
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Role/Index')
                ->where('currentUser.role.slug', 'super-admin')
                ->has('mainMenu'));
    }

    public function test_admin_role_boundaries_are_enforced(): void
    {
        $admin = $this->user('koordinator@ruangin.local');
        $superAdmin = $this->user('admin@ruangin.local');

        $this->actingAs($admin)->get('/backend/dashboard')->assertOk();
        $this->actingAs($admin)->get('/backend/users')->assertOk();

        // No user delete, no role create, cannot touch the super admin account.
        $this->actingAs($admin)->delete("/backend/users/{$superAdmin->id}")->assertForbidden();
        $this->actingAs($admin)->get('/backend/roles/create')->assertForbidden();
        $this->actingAs($admin)->put("/backend/users/{$superAdmin->id}", ['name' => 'x'])->assertForbidden();
        $this->actingAs($admin)->get('/backend/roles/create')
            ->assertInertia(fn (Assert $page) => $page->component('Error/Forbidden'));
    }

    public function test_role_without_permissions_gets_forbidden_page(): void
    {
        $role = Role::create(['name' => 'Kosong', 'type' => 'Administrator', 'permissions' => []]);
        $user = User::factory()->create(['user_type' => 'admin']);
        $user->roles()->attach($role);

        $this->actingAs($user)->get('/backend/dashboard')->assertForbidden();
    }

    public function test_non_super_admin_cannot_grant_super_admin_role(): void
    {
        $admin = $this->user('koordinator@ruangin.local');
        $admin->roles()->first()->update(['permissions' => [...$admin->activeRole()->permissions, 'module.users.create']]);

        $this->actingAs($admin)->post('/backend/users', [
            'name' => 'Baru', 'email' => 'baru@ruangin.local', 'password' => 'password123',
            'package_id' => \App\Models\Package::query()->value('id') ?? $this->seedPackage(),
            'roles' => [Role::superAdmin()->id], 'is_active' => true,
        ])->assertSessionHasErrors('roles.0');
    }

    public function test_deactivating_user_revokes_tokens_and_blocks_access(): void
    {
        $admin = $this->user('koordinator@ruangin.local');
        $admin->createToken('mobile-device');
        $this->assertSame(1, $admin->tokens()->count());

        $admin->update(['is_active' => false]);

        $this->assertSame(0, $admin->tokens()->count());
        $this->actingAs($admin->fresh())->get('/backend/dashboard')->assertRedirect('/login');
    }

    public function test_cannot_delete_or_deactivate_self(): void
    {
        $superAdmin = $this->user('admin@ruangin.local');

        $this->actingAs($superAdmin)->delete("/backend/users/{$superAdmin->id}")->assertSessionHas('alertState', 'error');
        $this->actingAs($superAdmin)->post("/backend/users/{$superAdmin->id}/toggle-active")->assertSessionHas('alertState', 'error');
        $this->assertTrue($superAdmin->fresh()->is_active);
    }

    private function seedPackage(): int
    {
        return \App\Models\Package::create(['code' => 'free', 'name' => 'Free', 'product_type' => 'free', 'price_idr' => 0])->id;
    }
}
