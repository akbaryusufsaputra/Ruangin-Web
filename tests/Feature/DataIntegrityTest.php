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
        $this->admin = User::where('email', 'admin@ruangin.local')->firstOrFail();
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
        $this->assertSame(249000, (int) Transaction::revenue()->sum('amount_paid_idr'));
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
