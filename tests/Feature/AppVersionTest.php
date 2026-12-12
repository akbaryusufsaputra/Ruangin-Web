<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Minimum app version: GET /config `app.*`, 426 on sync, and room data kept from old apps. */
class AppVersionTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->seed(DatabaseSeeder::class);
        $id = $this->postJson('/api/v1/auth/register', ['name' => 'Rina', 'email' => 'rina@example.test', 'password' => 'password123'])
            ->assertCreated()->json('user.id');
        $this->user = User::findOrFail($id);
        $this->admin = User::where('email', 'admin@ruangin.local')->firstOrFail();
    }

    private function setVersions(int $min, int $latest, bool $block): void
    {
        AppSetting::setValue('app_min_build', (string) $min);
        AppSetting::setValue('app_latest_build', (string) $latest);
        AppSetting::setValue('app_sync_block_enabled', $block ? '1' : '0');
    }

    /** A ProjectSnapshot payload as the app sends it, with one room. */
    private function payload(array $room): string
    {
        return json_encode([
            'v' => 1,
            'project' => ['id' => 'p1', 'name' => 'Rumah Bu Rina'],
            'floors' => [['id' => 'f1', 'projectId' => 'p1']],
            'rooms' => [array_merge(['id' => 'r1', 'floorId' => 'f1', 'name' => 'Kamar 1', 'ceilingHeightM' => 3.0], $room)],
            'walls' => [],
            'openings' => [],
            'columns' => [],
            'floor_meta' => new \stdClass,
        ], JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
    }

    private function push(string $payload, ?int $build = null)
    {
        Sanctum::actingAs($this->user);
        $headers = $build === null ? [] : ['X-App-Build' => (string) $build, 'X-App-Platform' => 'android'];

        return $this->postJson('/api/v1/projects/sync', ['projects' => [[
            'client_uuid' => 'p1', 'name' => 'Rumah Bu Rina', 'payload_json' => $payload,
        ]]], $headers);
    }

    private function storedRoom(): array
    {
        return json_decode(Project::where('client_uuid', 'p1')->value('payload_json'), true)['rooms'][0];
    }

    public function test_config_exposes_app_versions(): void
    {
        $this->getJson('/api/v1/config')->assertOk()
            ->assertJsonPath('app.min_build', 0)
            ->assertJsonPath('app.latest_build', 0)
            ->assertJsonStructure(['app' => ['min_build', 'latest_build', 'update_url', 'message']]);

        $this->setVersions(12, 14, false);
        AppSetting::setValue('app_update_message', 'Update dulu ya.');

        $this->getJson('/api/v1/config')->assertOk()
            ->assertJsonPath('app.min_build', 12)
            ->assertJsonPath('app.latest_build', 14)
            ->assertJsonPath('app.message', 'Update dulu ya.');
    }

    public function test_sync_refuses_builds_below_minimum_only_when_block_is_on(): void
    {
        $payload = $this->payload([]);

        // Block off: thresholds are only advice for the app.
        $this->setVersions(12, 14, false);
        $this->push($payload, 11)->assertOk();

        $this->setVersions(12, 14, true);
        $this->push($payload, 11)->assertStatus(426)
            ->assertJsonPath('code', 'app_update_required')
            ->assertJsonPath('min_build', 12)
            ->assertJsonStructure(['message', 'update_url']);
        $this->push($payload, 12)->assertOk();
        $this->push($payload, 20)->assertOk();
        // No header: an app from before this check. Never refused.
        $this->push($payload)->assertOk();

        Sanctum::actingAs($this->user);
        $this->postJson('/api/v1/quick-calc/sync', ['items' => [['client_uuid' => 'q1', 'category' => 'lantai', 'label' => 'Lantai']]], ['X-App-Build' => '3'])
            ->assertStatus(426);
        $this->postJson('/api/v1/quick-calc/sync', ['items' => [['client_uuid' => 'q1', 'category' => 'lantai', 'label' => 'Lantai']]])
            ->assertOk();
    }

    public function test_old_app_push_keeps_room_card_area_id_and_notes(): void
    {
        $areas = json_encode([
            '*' => ['name' => 'Kamar', 'useTiles' => true, 'tilePreset' => 'size60x60', 'includePlint' => true,
                'areaId' => 'a-1', 'info' => ['function' => 'Kamar tidur', 'condition' => 'Retak']],
        ]);
        $notes = json_encode([['id' => 'n1', 'text' => 'Cek kebocoran']]);
        $this->push($this->payload(['floorMaterialConfigJson' => $areas, 'notesJson' => $notes]), 30)->assertOk();

        // Old app: renames the room, knows nothing of notesJson, info or areaId.
        $oldAreas = json_encode(['*' => ['name' => 'Kamar', 'useTiles' => false, 'tilePreset' => 'size60x60', 'includePlint' => true]]);
        $this->push($this->payload(['name' => 'Kamar Utama', 'floorMaterialConfigJson' => $oldAreas]))->assertOk();

        $room = $this->storedRoom();
        $this->assertSame('Kamar Utama', $room['name']);
        $this->assertSame($notes, $room['notesJson']);
        $area = json_decode($room['floorMaterialConfigJson'], true)['*'];
        $this->assertFalse($area['useTiles'], 'the old app\'s own edit is kept');
        $this->assertSame('a-1', $area['areaId']);
        $this->assertSame('Kamar tidur', $area['info']['function']);

        $stored = Project::where('client_uuid', 'p1')->value('payload_json');
        $this->assertStringContainsString('"floor_meta":{}', $stored, 'empty objects stay objects');
        $this->assertStringContainsString('"ceilingHeightM":3.0', $stored);
    }

    public function test_new_app_push_can_clear_notes_and_room_info(): void
    {
        $areas = json_encode(['*' => ['name' => 'Kamar', 'areaId' => 'a-1', 'info' => ['function' => 'Kamar tidur']]]);
        $this->push($this->payload(['floorMaterialConfigJson' => $areas, 'notesJson' => '[]']), 30)->assertOk();

        $cleared = json_encode(['*' => ['name' => 'Kamar', 'areaId' => 'a-1']]);
        $this->push($this->payload(['floorMaterialConfigJson' => $cleared, 'notesJson' => null]), 31)->assertOk();

        $room = $this->storedRoom();
        $this->assertNull($room['notesJson']);
        $this->assertArrayNotHasKey('info', json_decode($room['floorMaterialConfigJson'], true)['*']);
    }

    public function test_untouched_payload_is_stored_verbatim(): void
    {
        $this->push($this->payload(['notesJson' => null]), 30)->assertOk();
        $legacy = $this->payload(['name' => 'Dapur']);

        $this->push($legacy)->assertOk();

        $this->assertSame($legacy, Project::where('client_uuid', 'p1')->value('payload_json'));
    }

    public function test_admin_manages_versions_and_permission_gates_it(): void
    {
        $this->actingAs($this->admin)->get('/backend/app-version')->assertOk();

        $this->actingAs($this->admin)->put('/backend/app-version', [
            'app_min_build' => 14, 'app_latest_build' => 12, 'app_update_message' => '', 'app_sync_block_enabled' => false,
        ])->assertSessionHasErrors('app_latest_build');

        $this->actingAs($this->admin)->put('/backend/app-version', [
            'app_min_build' => 12, 'app_latest_build' => 14, 'app_update_message' => 'Update dulu.', 'app_sync_block_enabled' => true,
        ])->assertSessionHasNoErrors();

        $this->getJson('/api/v1/config')->assertJsonPath('app.min_build', 12)->assertJsonPath('app.message', 'Update dulu.');
        $this->assertSame('1', AppSetting::getValue('app_sync_block_enabled'));

        $viewer = User::factory()->create();
        $viewer->roles()->attach(Role::where('slug', 'analyst-viewer')->firstOrFail());
        $this->actingAs($viewer)->get('/backend/app-version')->assertForbidden();
        $this->actingAs($viewer)->put('/backend/app-version', ['app_min_build' => 1])->assertForbidden();
    }
}
