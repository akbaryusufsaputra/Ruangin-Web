<?php

namespace Tests\Feature;

use App\Models\GlobalMaterial;
use App\Models\MaterialSuggestion;
use App\Models\Package;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Contract: docs/api/material_suggestions_api.md (app repository). */
class MaterialSuggestionApiTest extends TestCase
{
    use RefreshDatabase;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->seed(DatabaseSeeder::class);
        $this->staff = User::where('email', 'staff@ruangin.local')->firstOrFail();
    }

    private function payload(string $id, int $version = 1, array $override = []): array
    {
        return [
            'suggestion_id' => $id,
            'version' => $version,
            'install_uuid' => 'c0a8f1d2-0000-4000-8000-000000000001',
            'app_version' => '0.1.0',
            'material' => array_replace([
                'id' => $id,
                'version' => $version,
                'name' => 'Lantai epoxy garasi',
                'basis' => 'luas_lantai',
                'waste_pct' => 5,
                'items' => [
                    ['id' => (string) Str::uuid(), 'name' => 'Epoxy', 'unit' => 'kaleng', 'per_basis' => 0.5, 'pack_size' => 4, 'price_idr' => 350000, 'formula' => null],
                    ['id' => (string) Str::uuid(), 'name' => 'Lis', 'unit' => 'batang', 'per_basis' => 0, 'pack_size' => 3, 'price_idr' => null, 'formula' => 'keliling * 1 + jumlah_pintu * -0.8'],
                ],
                'updated_at' => '2026-12-05T08:30:00.000Z',
            ], $override),
        ];
    }

    public function test_pro_packages_unlock_custom_materials_and_quick_calc_pro(): void
    {
        $pro = Package::where('code', 'ruangin_pro_monthly')->firstOrFail();
        $this->staff->update(['package_id' => $pro->id, 'package_expires_at' => now()->addMonth()]);
        $token = $this->staff->createToken('hp')->plainTextToken;

        $unlocked = $this->withToken($token)->getJson('/api/v1/auth/me')->assertOk()
            ->json('user.entitlement.unlocked_features');

        $this->assertContains('custom_materials', $unlocked);
        $this->assertContains('quick_calc_pro_modules', $unlocked);

        // Quick Calc unlock (one-time) is not the full Pro set.
        $this->assertFalse(Package::where('code', 'quick_calc_unlock')->firstOrFail()
            ->entitledFeatures()->where('feature_code', 'custom_materials')->exists());
    }

    public function test_requires_login(): void
    {
        $this->postJson('/api/v1/material-suggestions', $this->payload((string) Str::uuid()))->assertUnauthorized();
        $this->getJson('/api/v1/materials/global')->assertUnauthorized();
    }

    public function test_store_is_idempotent_and_new_version_is_a_revision(): void
    {
        Sanctum::actingAs($this->staff);
        $id = (string) Str::uuid();

        $this->postJson('/api/v1/material-suggestions', $this->payload($id))
            ->assertCreated()->assertJsonPath('status', 'queued');
        $this->postJson('/api/v1/material-suggestions', $this->payload($id))
            ->assertOk()->assertJsonPath('status', 'queued');

        $this->assertSame(1, MaterialSuggestion::count());
        $suggestion = MaterialSuggestion::firstOrFail();
        $this->assertSame(1, $suggestion->revisions()->count());
        $this->assertSame('luas_lantai', $suggestion->basis);
        $this->assertSame('pending', $suggestion->status);
        $this->assertSame(350000, $suggestion->material_json['items'][0]['price_idr']);

        // Rejected v1, then the user edits it: v2 is the same suggestion, back in the queue.
        $suggestion->reject(User::where('email', 'admin@ruangin.local')->firstOrFail(), 'kurang jelas');
        $this->postJson('/api/v1/material-suggestions', $this->payload($id, 2, ['name' => 'Lantai epoxy garasi 2 lapis']))
            ->assertCreated();

        $suggestion->refresh();
        $this->assertSame(1, MaterialSuggestion::count());
        $this->assertSame(2, $suggestion->revisions()->count());
        $this->assertSame(2, $suggestion->latest_version);
        $this->assertSame('Lantai epoxy garasi 2 lapis', $suggestion->name);
        $this->assertSame('pending', $suggestion->status);

        // A late v1 resend changes nothing.
        $this->postJson('/api/v1/material-suggestions', $this->payload($id))->assertOk();
        $this->assertSame(2, $suggestion->fresh()->latest_version);
    }

    public function test_invalid_data_and_bad_formula_answer_422(): void
    {
        Sanctum::actingAs($this->staff);
        $id = (string) Str::uuid();

        $bad = $this->payload($id);
        $bad['material']['items'][1]['formula'] = 'luas_kamar * 2';
        $this->postJson('/api/v1/material-suggestions', $bad)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['material.items.1.formula'])
            ->assertJsonStructure(['message', 'errors']);

        $this->postJson('/api/v1/material-suggestions', $this->payload($id, 1, ['basis' => 'luas_atap', 'items' => []]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['material.basis', 'material.items']);

        $bad = $this->payload($id);
        $bad['material']['items'][0]['pack_size'] = 0;
        $bad['material']['waste_pct'] = 120;
        $this->postJson('/api/v1/material-suggestions', $bad)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['material.items.0.pack_size', 'material.waste_pct']);

        $this->assertSame(0, MaterialSuggestion::count());
    }

    public function test_approved_material_appears_in_global_catalogue_and_withdraw_hides_it(): void
    {
        $admin = User::where('email', 'admin@ruangin.local')->firstOrFail();
        Sanctum::actingAs($this->staff);
        $id = (string) Str::uuid();
        $this->postJson('/api/v1/material-suggestions', $this->payload($id))->assertCreated();
        $suggestion = MaterialSuggestion::firstOrFail();

        $this->getJson('/api/v1/materials/global')->assertOk()->assertJsonCount(0, 'materials');

        // Admin review screen
        $this->actingAs($admin)->get('/backend/material-suggestions')->assertOk();
        $this->actingAs($admin)->getJson('/backend/material-suggestions/table')->assertOk()->assertJsonPath('data.0.suggestion_id', $id);
        $this->actingAs($admin)->get("/backend/material-suggestions/{$suggestion->id}")->assertOk();
        $this->actingAs($admin)->post("/backend/material-suggestions/{$suggestion->id}/approve", ['note' => 'mantap'])
            ->assertSessionHas('alertState', 'success');

        $this->assertSame('approved', $suggestion->fresh()->status);

        Sanctum::actingAs($this->staff);
        $res = $this->getJson('/api/v1/materials/global')->assertOk()
            ->assertJsonCount(1, 'materials')
            ->assertJsonPath('materials.0.id', $id)
            ->assertJsonPath('materials.0.version', 1)
            ->assertJsonPath('materials.0.basis', 'luas_lantai')
            ->assertJsonPath('materials.0.items.1.formula', 'keliling * 1 + jumlah_pintu * -0.8')
            ->assertJsonPath('materials.0.is_active', true)
            ->assertJsonStructure(['materials' => [['id', 'version', 'name', 'basis', 'waste_pct', 'items', 'updated_at']], 'server_time']);
        $since = $res->json('server_time');

        // Approving a newer revision updates the same community material.
        $this->postJson('/api/v1/material-suggestions', $this->payload($id, 2, ['waste_pct' => 7]))->assertCreated();
        $suggestion->fresh()->approve($admin);
        $this->assertSame(1, GlobalMaterial::count());
        $this->getJson('/api/v1/materials/global')->assertJsonPath('materials.0.version', 2)->assertJsonPath('materials.0.waste_pct', 7);

        // Withdraw: gone from the full pull, reported as inactive in a delta pull.
        $this->actingAs($admin)->post("/backend/material-suggestions/{$suggestion->id}/withdraw")
            ->assertSessionHas('alertState', 'success');
        Sanctum::actingAs($this->staff);
        $this->getJson('/api/v1/materials/global')->assertJsonCount(0, 'materials');
        $this->getJson('/api/v1/materials/global?updated_since='.urlencode($since))
            ->assertJsonCount(1, 'materials')
            ->assertJsonPath('materials.0.is_active', false);
    }

    public function test_reject_needs_a_note(): void
    {
        $admin = User::where('email', 'admin@ruangin.local')->firstOrFail();
        Sanctum::actingAs($this->staff);
        $this->postJson('/api/v1/material-suggestions', $this->payload((string) Str::uuid()))->assertCreated();
        $suggestion = MaterialSuggestion::firstOrFail();

        $this->actingAs($admin)->post("/backend/material-suggestions/{$suggestion->id}/reject", ['note' => ''])
            ->assertSessionHasErrors('note');
        $this->actingAs($admin)->post("/backend/material-suggestions/{$suggestion->id}/reject", ['note' => 'harga tidak wajar'])
            ->assertSessionHas('alertState', 'success');

        $this->assertSame('rejected', $suggestion->fresh()->status);
        $this->assertSame(0, GlobalMaterial::count());
    }
}
