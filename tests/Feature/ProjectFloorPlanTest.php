<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\User;
use App\Services\ProjectPlan;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Admin project page: 2D floor plan drawn from the synced app snapshot. */
class ProjectFloorPlanTest extends TestCase
{
    use RefreshDatabase;

    private function sample(): string
    {
        return (string) file_get_contents(base_path('tests/Fixtures/project_payload_sample.json'));
    }

    public function test_plan_groups_rooms_per_floor_in_level_order_with_areas(): void
    {
        $plan = ProjectPlan::fromPayload($this->sample());

        $this->assertSame(['Lantai 1', 'Lantai 2'], array_column($plan['floors'], 'name'));
        $ground = $plan['floors'][0];
        $this->assertSame(['Ruang Tamu', 'Kamar'], array_column($ground['rooms'], 'name'));
        $this->assertEqualsWithDelta(12.0, $ground['rooms'][0]['area'], 0.001);
        $this->assertEqualsWithDelta(9.0, $ground['rooms'][1]['area'], 0.001);
        $this->assertSame(['min_x' => 0.0, 'min_y' => 0.0, 'max_x' => 7.0, 'max_y' => 3.0], $ground['bounds']);
        $this->assertCount(1, $ground['rooms'][1]['columns']);
    }

    public function test_openings_sit_on_their_wall_from_the_wall_start(): void
    {
        $rooms = ProjectPlan::fromPayload($this->sample())['floors'][0]['rooms'];

        // Ruang Tamu door: wall (4,3)->(0,3), 1.0 m from the start, 0.9 m wide.
        $door = collect($rooms[0]['openings'])->firstWhere('type', 'door');
        $this->assertSame(['singleDoor', 3.0, 3.0, 2.1, 3.0], [$door['style'], $door['x1'], $door['y1'], $door['x2'], $door['y2']]);

        // Kamar door keeps its hinge and swing from configJson.
        $door2 = collect($rooms[1]['openings'])->firstWhere('type', 'door');
        $this->assertTrue($door2['hinge_at_end']);
        $this->assertFalse($door2['swings_left']);

        $styles = collect(ProjectPlan::fromPayload($this->sample())['floors'][1]['rooms'][0]['openings'])->pluck('style')->sort()->values()->all();
        $this->assertSame(['doubleDoor', 'slidingDoor', 'ventilation'], $styles);
    }

    public function test_plan_leaves_out_private_room_data_and_rejects_bad_payloads(): void
    {
        $this->assertStringNotContainsString('jangan bocor', json_encode(ProjectPlan::fromPayload($this->sample())));

        $this->assertNull(ProjectPlan::fromPayload(null));
        $this->assertNull(ProjectPlan::fromPayload('not json'));
        $this->assertNull(ProjectPlan::fromPayload(json_encode(['v' => 2, 'floors' => []])));
    }

    public function test_admin_project_page_carries_the_plan(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::where('email', 'admin@sketyuk.local')->firstOrFail();
        $owner = User::factory()->create(['user_type' => 'mobile']);
        $project = Project::create([
            'user_id' => $owner->id, 'client_uuid' => 'p-sample', 'name' => 'Rumah Contoh',
            'payload_json' => $this->sample(), 'synced_at' => now(),
        ]);
        $empty = Project::create(['user_id' => $owner->id, 'client_uuid' => 'p-empty', 'name' => 'Kosong']);

        $this->actingAs($admin)->get(route('admin.projects.show', $project))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Project/Show')
                ->missing('project.payload_json')
                ->has('plan.floors', 2)
                ->where('plan.floors.0.rooms.0.name', 'Ruang Tamu'));

        $this->actingAs($admin)->get(route('admin.projects.show', $empty))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('plan', null));
    }

    public function test_sync_stores_the_app_scene_and_admin_serves_it(): void
    {
        $this->seed(DatabaseSeeder::class);
        $staff = User::where('email', 'staff@sketyuk.local')->firstOrFail();
        $token = $staff->createToken('test-phone')->plainTextToken;
        $scene = json_encode(['v' => 1, 'floors' => [['id' => 'f1', 'name' => 'Lantai 1', 'level' => 0, 'z' => 0, 'h' => 3, 'surfaces' => []]]]);
        $push = fn (array $extra) => $this->withToken($token)->postJson('/api/v1/projects/sync', ['projects' => [
            ['client_uuid' => 'p-3d', 'name' => 'Rumah 3D', 'payload_json' => $this->sample()] + $extra,
        ]])->assertOk()->assertJsonPath('synced_count', 1);

        $push(['scene_json' => $scene]);
        $project = Project::where('client_uuid', 'p-3d')->firstOrFail();
        $this->assertSame($scene, $project->scene_json);
        $this->assertNotNull($project->scene_updated_at);

        // Older app builds do not send the key: the stored scene stays.
        $push([]);
        $this->assertSame($scene, $project->fresh()->scene_json);

        // The scene is never pulled back to the app.
        $this->withToken($token)->getJson('/api/v1/projects')->assertOk()
            ->assertJsonMissingPath('projects.0.scene_json');

        $admin = User::where('email', 'admin@sketyuk.local')->firstOrFail();
        $this->actingAs($admin)->get(route('admin.projects.show', $project))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('sceneUrl', route('admin.projects.scene', $project))
                ->missing('project.scene_json'));
        $this->actingAs($admin)->get(route('admin.projects.scene', $project))
            ->assertOk()->assertHeader('Content-Type', 'application/json')
            ->assertJsonPath('floors.0.name', 'Lantai 1');

        // Not a Scene3DData v1 document, or an explicit null: cleared.
        $this->app['auth']->forgetGuards();
        $push(['scene_json' => '{"v":2,"floors":[]}']);
        $this->assertNull($project->fresh()->scene_json);
        $this->actingAs($admin)->get(route('admin.projects.scene', $project))->assertNotFound();
    }

    public function test_scene_route_needs_project_access(): void
    {
        $this->seed(DatabaseSeeder::class);
        $owner = User::where('email', 'staff@sketyuk.local')->firstOrFail();
        $project = Project::create(['user_id' => $owner->id, 'client_uuid' => 'p-x', 'name' => 'X', 'scene_json' => '{"v":1,"floors":[]}']);

        $this->get(route('admin.projects.scene', $project))->assertRedirect();
        $mobile = User::factory()->create(['user_type' => 'mobile']);
        $this->actingAs($mobile)->get(route('admin.projects.scene', $project))->assertStatus(403);
    }
}
