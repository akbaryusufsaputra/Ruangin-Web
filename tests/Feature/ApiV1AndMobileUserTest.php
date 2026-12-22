<?php

namespace Tests\Feature;

use App\Mail\PackageUpgradedMail;
use App\Mail\WelcomeRegisteredMail;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ApiV1AndMobileUserTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_mobile_register_creates_mobile_user_sends_welcome_email_and_returns_free_entitlement(): void
    {
        Mail::fake();

        $res = $this->postJson('/api/v1/auth/register', [
            'name' => 'Budi Kontraktor',
            'email' => 'budi@kontraktor.id',
            'phone' => '081234567890',
            'password' => 'secret1234',
            'device_name' => 'Samsung A55',
        ]);

        $res->assertCreated()
            ->assertJsonPath('user.user_type', 'mobile')
            ->assertJsonPath('user.entitlement.is_pro', false)
            ->assertJsonPath('user.entitlement.package_code', 'free')
            ->assertJsonStructure(['token', 'token_type', 'user' => ['id', 'name', 'email', 'entitlement']]);

        Mail::assertSent(WelcomeRegisteredMail::class, fn (WelcomeRegisteredMail $m) => $m->hasTo('budi@kontraktor.id'));

        $this->assertDatabaseHas('users', [
            'email' => 'budi@kontraktor.id',
            'user_type' => 'mobile',
        ]);
    }

    public function test_mobile_login_me_upgrade_request_and_kill_switch_flow(): void
    {
        Mail::fake();

        // 1. Login as seeded mobile user
        $login = $this->postJson('/api/v1/auth/login', [
            'email' => 'staff@sketyuk.local',
            'password' => 'password123',
        ])->assertOk();

        $token = $login->json('token');

        // 2. Check packages catalog (Free + 5 paid BRD SKUs = 6 packages)
        $this->withToken($token)
            ->getJson('/api/v1/packages')
            ->assertOk()
            ->assertJsonCount(6, 'packages');

        // 3. Pro gets activated (Google Play flow: GooglePlayBillingTest; here an admin assigns it)
        $admin = User::where('email', 'koordinator@sketyuk.local')->firstOrFail();
        $staff = User::where('email', 'staff@sketyuk.local')->firstOrFail();
        $staff->assignPackageManually(
            newPackage: \App\Models\Package::where('code', 'ruangin_pro_monthly')->firstOrFail(),
            admin: $admin,
            amountPaidIdr: 39000,
            paymentMethod: 'promo_admin',
        );

        Mail::assertSent(PackageUpgradedMail::class);

        $this->withToken($token)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('user.entitlement.is_pro', true)
            ->assertJsonPath('user.entitlement.package_code', 'ruangin_pro_monthly');

        // 5. Kill-switch: Admin deactivates mobile user -> API immediately rejects with 401/403
        $staff = User::where('email', 'staff@sketyuk.local')->firstOrFail();
        $staff->update(['is_active' => false]);
        auth()->forgetGuards();

        $this->withToken($token)
            ->getJson('/api/v1/auth/me')
            ->assertUnauthorized();
    }

    public function test_role_allow_mobile_login_gates_app_login_and_signup(): void
    {
        // Panel roles are seeded with allow_mobile_login = false.
        $this->postJson('/api/v1/auth/login', ['email' => 'admin@sketyuk.local', 'password' => 'password123'])
            ->assertForbidden();

        \App\Models\Role::where('slug', 'staff')->update(['allow_mobile_login' => false]);

        $this->postJson('/api/v1/auth/login', ['email' => 'staff@sketyuk.local', 'password' => 'password123'])
            ->assertForbidden();
        $this->postJson('/api/v1/auth/register', [
            'name' => 'Baru', 'email' => 'baru@example.test', 'password' => 'password123',
        ])->assertForbidden();
        $this->assertDatabaseMissing('users', ['email' => 'baru@example.test']);

        \App\Models\Role::where('slug', 'staff')->update(['allow_mobile_login' => true]);

        $this->postJson('/api/v1/auth/login', ['email' => 'staff@sketyuk.local', 'password' => 'password123'])
            ->assertOk();
    }

    public function test_mobile_user_can_update_own_profile_but_not_email(): void
    {
        $token = $this->postJson('/api/v1/auth/login', [
            'email' => 'staff@sketyuk.local',
            'password' => 'password123',
        ])->json('token');

        $this->withToken($token)
            ->patchJson('/api/v1/auth/profile', [
                'name' => 'Nama Baru',
                'phone' => '08123456789',
                'address' => 'Jl. Merdeka 1, Bandung',
                'profession' => 'Kontraktor',
                'business_name' => 'CV Bangun Jaya',
                'email' => 'hacker@example.com',
            ])
            ->assertOk()
            ->assertJsonPath('user.name', 'Nama Baru')
            ->assertJsonPath('user.phone', '08123456789')
            ->assertJsonPath('user.address', 'Jl. Merdeka 1, Bandung')
            ->assertJsonPath('user.profession', 'Kontraktor')
            ->assertJsonPath('user.business_name', 'CV Bangun Jaya')
            ->assertJsonPath('user.email', 'staff@sketyuk.local');

        // Older app builds: "role" is the profession, "" clears a field.
        $this->withToken($token)
            ->patchJson('/api/v1/auth/profile', ['role' => 'Arsitek / Desainer', 'business_name' => ''])
            ->assertOk()
            ->assertJsonPath('user.profession', 'Arsitek / Desainer')
            ->assertJsonPath('user.business_name', null)
            ->assertJsonPath('user.name', 'Nama Baru');

        $this->withToken($token)
            ->patchJson('/api/v1/auth/profile', ['name' => ''])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('name');

        $this->assertDatabaseHas('users', ['email' => 'staff@sketyuk.local', 'name' => 'Nama Baru']);
    }

    public function test_mobile_pricebook_and_project_quickcalc_sync(): void
    {
        $staff = User::where('email', 'staff@sketyuk.local')->firstOrFail();
        $token = $staff->createToken('test-phone')->plainTextToken;

        // Pull pricebook
        $this->withToken($token)
            ->getJson('/api/v1/pricebook')
            ->assertOk()
            ->assertJsonPath('count', 25);

        // Sync projects
        $this->withToken($token)
            ->postJson('/api/v1/projects/sync', [
                'projects' => [
                    [
                        'client_uuid' => 'proj-uuid-001',
                        'name' => 'Renovasi Rumah Pak Hendra',
                        'project_type' => 'multiFloor',
                        'floors_count' => 2,
                        'rooms_count' => 5,
                        'total_area_m2' => 124.5,
                        'estimated_budget_idr' => 45800000,
                        'payload_json' => '{"floors":[]}',
                    ],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('synced_count', 1);

        $this->withToken($token)
            ->getJson('/api/v1/projects')
            ->assertOk()
            ->assertJsonPath('count', 1)
            ->assertJsonPath('projects.0.name', 'Renovasi Rumah Pak Hendra');

        // Sync Quick Calc
        $this->withToken($token)
            ->postJson('/api/v1/quick-calc/sync', [
                'items' => [
                    [
                        'client_uuid' => 'qc-uuid-001',
                        'category' => 'wall',
                        'label' => 'Dinding Ruang Tamu',
                        'area_m2' => 24.0,
                        'total_estimated_idr' => 3200000,
                    ],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('synced_count', 1);

        // Delete synced project
        $this->withToken($token)
            ->deleteJson('/api/v1/projects/proj-uuid-001')
            ->assertOk();
    }

    public function test_admin_panel_separates_admin_users_and_mobile_users_with_rbac(): void
    {
        $superAdmin = User::where('email', 'admin@sketyuk.local')->firstOrFail();
        $koordinator = User::where('email', 'koordinator@sketyuk.local')->firstOrFail();

        // Admin users table lists admin users, NOT mobile users
        $this->actingAs($superAdmin)->get('/backend/users')->assertOk();
        $this->actingAs($superAdmin)
            ->getJson('/backend/users/table')
            ->assertOk()
            ->assertSee('Super Admin SketYuk!')
            ->assertDontSee('Surveyor Lapangan 1');

        // Mobile users table lists mobile users, NOT admin users
        $this->actingAs($superAdmin)
            ->getJson('/backend/mobile-users/table')
            ->assertOk()
            ->assertSee('Surveyor Lapangan 1')
            ->assertDontSee('koordinator@sketyuk.local');

        // A mobile user cannot be opened through the admin-user screen
        $mobile = User::where('email', 'staff@sketyuk.local')->firstOrFail();
        $this->actingAs($superAdmin)->get("/backend/users/{$mobile->id}/edit")->assertNotFound();

        // Koordinator has mobile_users.* permissions -> can access mobile-users create/index
        $this->flushSession();
        $this->actingAs($koordinator)
            ->get('/backend/mobile-users')
            ->assertOk();

        $this->actingAs($koordinator)
            ->get('/backend/mobile-users/create')
            ->assertOk();
    }
}
