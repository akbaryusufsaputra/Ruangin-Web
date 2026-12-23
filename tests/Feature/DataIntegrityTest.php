<?php

namespace Tests\Feature;

use App\Models\Package;
use App\Models\PricebookEntry;
use App\Models\Project;
use App\Models\Transaction;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class DataIntegrityTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->seed(DatabaseSeeder::class);
        $this->admin = User::where('email', 'admin@sketyuk.local')->firstOrFail();
    }

    private function mobile(): array
    {
        $res = $this->postJson('/api/v1/auth/register', [
            'name' => 'Sari', 'email' => 'sari@example.test', 'password' => 'password123',
        ])->assertCreated();

        return [User::findOrFail($res->json('user.id')), $res->json('token')];
    }

    public function test_deleting_a_user_keeps_their_transactions_and_frees_the_email(): void
    {
        [$user, $token] = $this->mobile();
        $pro = Package::where('code', 'ruangin_pro_yearly')->firstOrFail();
        $this->actingAs($this->admin)->post("/backend/mobile-users/{$user->id}/assign-package", [
            'package_id' => $pro->id, 'payment_method' => 'transfer_bank', 'amount_paid_idr' => 249000,
        ])->assertSessionHasNoErrors();

        $this->actingAs($this->admin)->delete("/backend/mobile-users/{$user->id}")->assertSessionHas('alertState', 'success');

        $this->assertSoftDeleted('users', ['id' => $user->id]);
        $this->assertSame(249000, (int) Transaction::sum('amount_paid_idr'));
        // Assigned by an admin: kept in the ledger, but not counted as revenue.
        $this->assertSame(0, (int) Transaction::revenue()->sum('amount_paid_idr'));
        $this->assertSame('Sari', Transaction::with('user')->firstOrFail()->user->name);
        $this->assertDatabaseHas('package_histories', ['user_id' => $user->id]);

        // Old token is dead; the email can register again.
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/auth/me')->assertUnauthorized();
        $this->postJson('/api/v1/auth/register', ['name' => 'Sari Baru', 'email' => 'sari@example.test', 'password' => 'password123'])
            ->assertCreated();
    }

    public function test_package_with_history_cannot_be_deleted_but_gives_a_clear_message(): void
    {
        [$user] = $this->mobile();
        $pass = Package::where('code', 'pro_pass_2d')->firstOrFail();
        $this->actingAs($this->admin)->post("/backend/mobile-users/{$user->id}/assign-package", [
            'package_id' => $pass->id, 'payment_method' => 'promo_admin', 'amount_paid_idr' => 0,
        ]);
        $user->downgradeToFree('system_expired', 'test');

        $this->actingAs($this->admin)->delete("/backend/packages/{$pass->id}")
            ->assertSessionHas('alertState', 'error');
        $this->assertDatabaseHas('packages', ['id' => $pass->id]);
    }

    public function test_pricebook_delta_sync_includes_deactivated_entries(): void
    {
        [, $token] = $this->mobile();
        $since = now()->subSecond()->toIso8601String();
        $this->travel(2)->seconds();

        $entry = PricebookEntry::where('key', 'semen_pc_50kg')->firstOrFail();
        $entry->update(['is_active' => false]);

        $this->withToken($token)->getJson('/api/v1/pricebook?updated_after='.urlencode($since))
            ->assertOk()
            ->assertJsonFragment(['key' => 'semen_pc_50kg', 'is_active' => false]);

        $this->withToken($token)->getJson('/api/v1/pricebook')
            ->assertOk()
            ->assertJsonMissing(['key' => 'semen_pc_50kg']);
    }

    public function test_deleted_project_is_not_resurrected_by_a_stale_device(): void
    {
        [$user, $token] = $this->mobile();
        $project = fn (string $editedAt, string $name = 'Rumah Bu Sari') => ['projects' => [[
            'client_uuid' => 'p-1', 'name' => $name, 'client_updated_at' => $editedAt,
        ]]];

        Carbon::setTestNow('2026-12-01 10:00:00');
        $this->withToken($token)->postJson('/api/v1/projects/sync', $project('2026-12-01T10:00:00Z'))->assertOk();

        Carbon::setTestNow('2026-12-02 10:00:00');
        $this->withToken($token)->deleteJson('/api/v1/projects/p-1')->assertOk();

        // Device B still has the old copy and pushes it: ignored, reported back as deleted.
        $this->withToken($token)->postJson('/api/v1/projects/sync', $project('2026-12-01T10:00:00Z'))
            ->assertOk()
            ->assertJsonPath('synced_count', 0)
            ->assertJsonPath('deleted_uuids.0', 'p-1');
        $this->assertSoftDeleted('projects', ['client_uuid' => 'p-1']);

        // Delta pull tells every device about the tombstone; full pull hides it.
        $this->withToken($token)->getJson('/api/v1/projects?updated_after=2026-12-01T12:00:00Z')
            ->assertJsonPath('projects.0.client_uuid', 'p-1')
            ->assertJsonPath('projects.0.deleted_at', '2026-12-02T10:00:00+00:00');
        $this->withToken($token)->getJson('/api/v1/projects')->assertJsonPath('count', 0);

        // Edited after the delete: the user meant to keep it, so it comes back.
        Carbon::setTestNow('2026-12-03 10:00:00');
        $this->withToken($token)->postJson('/api/v1/projects/sync', $project('2026-12-03T09:00:00Z', 'Rumah Bu Sari v2'))
            ->assertJsonPath('synced_count', 1);
        $this->assertSame('Rumah Bu Sari v2', Project::where('client_uuid', 'p-1')->sole()->name);
        Carbon::setTestNow();
    }

    public function test_user_can_delete_own_account_from_the_app(): void
    {
        [$user, $token] = $this->mobile();
        $user->update(['phone' => '0811', 'address' => 'Jl. A', 'profession' => 'Kontraktor', 'business_name' => 'CV A']);
        $user->assignPackageManually(Package::where('code', 'ruangin_pro_monthly')->firstOrFail(), $this->admin, 39000, 'transfer_bank');
        $this->withToken($token)->postJson('/api/v1/projects/sync', ['projects' => [['client_uuid' => 'p-1', 'name' => 'Rumah']]])->assertOk();

        $this->withToken($token)->deleteJson('/api/v1/auth/account', [])->assertUnprocessable();
        $this->withToken($token)->deleteJson('/api/v1/auth/account', ['password' => 'salah'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('password');
        $this->assertNotSoftDeleted('users', ['id' => $user->id]);

        $this->withToken($token)->deleteJson('/api/v1/auth/account', ['password' => 'password123'])->assertOk();

        $this->assertSoftDeleted('users', ['id' => $user->id]);
        $row = User::withTrashed()->findOrFail($user->id);
        $this->assertSame('Akun dihapus', $row->name);
        $this->assertNull($row->phone);
        $this->assertNull($row->address);
        $this->assertNull($row->profession);
        $this->assertNull($row->business_name);
        $this->assertSoftDeleted('projects', ['client_uuid' => 'p-1']);
        $this->assertDatabaseHas('package_histories', ['user_id' => $user->id]);

        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/auth/me')->assertUnauthorized();
        $this->postJson('/api/v1/auth/login', ['email' => 'sari@example.test', 'password' => 'password123'])->assertUnprocessable();
    }

    public function test_public_privacy_and_account_deletion_pages(): void
    {
        [$user] = $this->mobile();

        $this->get('/privacy')->assertOk()->assertInertia(fn ($page) => $page->component('Legal/Privacy')->missing('whatsappNumber')->has('contactEmail'));
        $this->get('/hapus-akun')->assertOk()->assertInertia(fn ($page) => $page->component('Legal/DeleteAccount')->where('deleted', false));

        $this->post('/hapus-akun', ['email' => 'sari@example.test', 'password' => 'salah', 'confirm' => '1'])
            ->assertSessionHasErrors('email');
        $this->post('/hapus-akun', ['email' => 'sari@example.test', 'password' => 'password123'])
            ->assertSessionHasErrors('confirm');
        $this->assertNotSoftDeleted('users', ['id' => $user->id]);

        $this->post('/hapus-akun', ['email' => 'SARI@example.test', 'password' => 'password123', 'confirm' => '1'])
            ->assertRedirect('/hapus-akun');
        $this->assertSoftDeleted('users', ['id' => $user->id]);
        $this->get('/hapus-akun')->assertInertia(fn ($page) => $page->where('deleted', true));
    }

    public function test_free_user_cannot_sync_more_live_projects_than_the_package_allows(): void
    {
        [$user, $token] = $this->mobile();
        $push = fn (array $uuids) => $this->withToken($token)->postJson('/api/v1/projects/sync', [
            'projects' => array_map(fn ($u) => ['client_uuid' => $u, 'name' => "Proyek {$u}"], $uuids),
        ]);

        // Free = 2 projects: the third in the same batch is refused, the batch itself succeeds.
        $push(['p-1', 'p-2', 'p-3'])
            ->assertOk()
            ->assertJsonPath('synced_uuids', ['p-1', 'p-2'])
            ->assertJsonPath('rejected', [['client_uuid' => 'p-3', 'reason' => 'project_limit']])
            ->assertJsonPath('limits.max_projects', 2);
        $this->assertDatabaseMissing('projects', ['client_uuid' => 'p-3']);

        // Projects already on the server keep syncing while at the limit.
        $push(['p-1', 'p-2', 'p-3'])
            ->assertJsonPath('synced_uuids', ['p-1', 'p-2'])
            ->assertJsonPath('rejected.0.client_uuid', 'p-3');

        // Deleting one frees a slot.
        $this->withToken($token)->deleteJson('/api/v1/projects/p-2')->assertOk();
        $push(['p-3'])->assertJsonPath('synced_uuids', ['p-3'])->assertJsonPath('rejected', []);

        // Pro has no limit.
        $user->assignPackageManually(Package::where('code', 'ruangin_pro_monthly')->firstOrFail(), $this->admin);
        auth()->forgetGuards();
        $push(['p-4', 'p-5'])
            ->assertJsonPath('synced_uuids', ['p-4', 'p-5'])
            ->assertJsonPath('limits.max_projects', null);
    }

    public function test_quick_calc_can_be_pulled_and_deleted_with_tombstones(): void
    {
        [, $token] = $this->mobile();
        $this->withToken($token)->postJson('/api/v1/quick-calc/sync', ['items' => [[
            'client_uuid' => 'q-1', 'category' => 'cat_dinding', 'label' => 'Cat kamar',
        ]]])->assertOk();

        $this->withToken($token)->getJson('/api/v1/quick-calc')->assertJsonPath('items.0.client_uuid', 'q-1');
        $this->withToken($token)->deleteJson('/api/v1/quick-calc/q-1')->assertOk();
        $this->withToken($token)->getJson('/api/v1/quick-calc')->assertJsonPath('count', 0);
        $this->withToken($token)->getJson('/api/v1/quick-calc?updated_after=2000-01-01T00:00:00Z')
            ->assertJsonPath('items.0.client_uuid', 'q-1');
    }
}
