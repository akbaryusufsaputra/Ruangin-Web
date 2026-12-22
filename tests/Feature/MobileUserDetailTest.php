<?php

namespace Tests\Feature;

use App\Models\AnalyticsEvent;
use App\Models\Feedback;
use App\Models\Installation;
use App\Models\Package;
use App\Models\Role;
use App\Models\Transaction;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** GET /backend/mobile-users/{user}: one page per user, each section behind its own module permission. */
class MobileUserDetailTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->user = User::factory()->create(['user_type' => 'mobile', 'name' => 'Budi Mobile']);
        Transaction::create([
            'user_id' => $this->user->id, 'package_id' => Package::where('is_pro', true)->value('id'),
            'source' => 'google_play', 'status' => 'approved', 'amount_idr' => 49000, 'amount_paid_idr' => 49000,
            'purchase_token' => 'secret-token', 'requested_at' => now(),
        ]);
        Installation::create(['user_id' => $this->user->id, 'install_uuid' => 'inst-1', 'app_version' => '1.4.0', 'device_model' => 'Pixel 8', 'last_seen_at' => now()]);
        Feedback::create(['user_id' => $this->user->id, 'category' => 'bug_report', 'title' => 'Crash saat simpan', 'description' => 'x']);
        AnalyticsEvent::create(['user_id' => $this->user->id, 'event_name' => 'app_error', 'app_version' => '1.4.0',
            'properties_json' => ['where' => 'session.save', 'type' => 'SqliteException', 'message' => 'database is locked', 'fatal' => false]]);
        AnalyticsEvent::create(['user_id' => $this->user->id, 'event_name' => 'app_open']);
    }

    private function adminWith(array $permissions): User
    {
        $admin = User::factory()->create(['user_type' => 'admin']);
        $admin->roles()->attach(Role::create(['name' => 'Tes '.uniqid(), 'type' => 'Administrator', 'permissions' => $permissions]));

        return $admin;
    }

    public function test_super_admin_sees_every_section(): void
    {
        $admin = User::where('email', 'admin@sketyuk.local')->firstOrFail();

        $this->actingAs($admin)->get("/backend/mobile-users/{$this->user->id}")->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/User/Show')
                ->where('user.name', 'Budi Mobile')
                ->has('transactions', 1)
                ->missing('transactions.0.purchase_token')
                ->where('installations.0.device_model', 'Pixel 8')
                ->where('feedback.0.title', 'Crash saat simpan')
                ->has('appErrors', 1)
                ->where('appErrors.0.properties_json.message', 'database is locked'));
    }

    public function test_sections_follow_module_permissions(): void
    {
        $admin = $this->adminWith(['module.mobile-users.index']);

        $this->actingAs($admin)->get("/backend/mobile-users/{$this->user->id}")->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/User/Show')
                ->where('user.name', 'Budi Mobile')
                ->where('transactions', null)
                ->where('installations', null)
                ->where('feedback', null)
                ->where('appErrors', null));

        $admin = $this->adminWith(['module.mobile-users.index', 'module.feedback.index']);
        $this->actingAs($admin)->get("/backend/mobile-users/{$this->user->id}")
            ->assertInertia(fn (Assert $page) => $page->has('feedback', 1)->where('transactions', null));
    }

    public function test_requires_mobile_users_access_and_a_mobile_account(): void
    {
        $this->actingAs($this->adminWith(['module.transactions.index']))
            ->get("/backend/mobile-users/{$this->user->id}")->assertForbidden();

        $admin = User::where('email', 'admin@sketyuk.local')->firstOrFail();
        $this->actingAs($admin)->get("/backend/mobile-users/{$admin->id}")->assertNotFound();
    }
}
