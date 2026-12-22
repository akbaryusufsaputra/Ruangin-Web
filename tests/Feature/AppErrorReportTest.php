<?php

namespace Tests\Feature;

use App\Models\AnalyticsEvent;
use App\Models\Feedback;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AppErrorReportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->admin = User::where('email', 'admin@sketyuk.local')->firstOrFail();
    }

    private function send(array $events, string $install = 'inst-1', string $version = '1.4.0'): void
    {
        $this->postJson('/api/v1/telemetry/events', [
            'install_uuid' => $install,
            'app_version' => $version,
            'device_model' => 'Pixel 8',
            'events' => $events,
        ])->assertCreated();
    }

    private function error(string $message, bool $fatal = false, array $extra = []): array
    {
        return ['event_name' => 'app_error', 'properties' => $extra + [
            'where' => 'session.save', 'type' => 'SqliteException', 'message' => $message, 'fatal' => $fatal, 'stack' => "#00 abs 0001\n#01 abs 0002",
        ]];
    }

    public function test_errors_are_grouped_with_fatal_and_most_frequent_first(): void
    {
        $this->send([$this->error('database is locked'), $this->error('database is locked')], 'inst-1', '1.4.0');
        $this->send([$this->error('database is locked'), $this->error('disk full', fatal: true)], 'inst-2', '1.5.0');
        $this->send([['event_name' => 'app_open']]);

        $this->actingAs($this->admin)->get('/backend/app-errors')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/AppError/Index')
                ->has('groups', 2)
                ->where('groups.0.message', 'disk full')
                ->where('groups.0.fatal', true)
                ->where('groups.0.count', 1)
                ->where('groups.1.message', 'database is locked')
                ->where('groups.1.fatal', false)
                ->where('groups.1.count', 3)
                ->where('groups.1.devices', 2)
                ->where('groups.1.versions', ['1.5.0', '1.4.0']));
    }

    public function test_detail_shows_stack_version_device_and_user(): void
    {
        $user = User::factory()->create(['user_type' => 'mobile']);
        $this->actingAs($user, 'sanctum');
        $this->send([$this->error('<script>alert(1)</script>', extra: ['screen' => 'editor'])]);
        $this->app['auth']->forgetGuards();

        $event = AnalyticsEvent::where('event_name', 'app_error')->firstOrFail();

        $this->actingAs($this->admin)->get("/backend/app-errors/{$event->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/AppError/Show')
                ->where('event.properties_json.stack', "#00 abs 0001\n#01 abs 0002")
                ->where('event.properties_json.message', '<script>alert(1)</script>')
                ->where('event.app_version', '1.4.0')
                ->where('event.installation.device_model', 'Pixel 8')
                ->where('event.user.id', $user->id)
                ->has('occurrences', 1));

        $other = AnalyticsEvent::create(['event_name' => 'app_open', 'event_time' => now(), 'created_at' => now()]);
        $this->actingAs($this->admin)->get("/backend/app-errors/{$other->id}")->assertNotFound();
    }

    public function test_viewer_without_permission_is_forbidden(): void
    {
        $viewer = User::factory()->create();
        $viewer->roles()->attach(Role::where('slug', 'analyst-viewer')->firstOrFail());

        $this->actingAs($viewer)->get('/backend/app-errors')->assertForbidden();
    }

    public function test_oversized_properties_are_trimmed_not_rejected(): void
    {
        $this->send([
            $this->error('big', extra: ['stack' => str_repeat("#00 abs ✓\n", 3000)]),
            ['event_name' => 'app_open', 'properties' => ['blob' => array_fill(0, 3000, 'x'), 'keep' => 'yes']],
        ]);

        foreach (AnalyticsEvent::all() as $event) {
            $this->assertLessThanOrEqual(8192, strlen(json_encode($event->properties_json)));
        }
        $error = AnalyticsEvent::where('event_name', 'app_error')->firstOrFail()->properties_json;
        $this->assertSame('big', $error['message']);
        $this->assertStringStartsWith('#00 abs ✓', $error['stack']);
        $this->assertGreaterThan(7000, strlen(json_encode($error))); // trimmed, not wiped
        $this->assertSame(['keep' => 'yes'], AnalyticsEvent::where('event_name', 'app_open')->firstOrFail()->properties_json);
    }

    public function test_app_errors_older_than_90_days_are_pruned(): void
    {
        $this->send([$this->error('old'), $this->error('new'), ['event_name' => 'app_open']]);
        DB::table('analytics_events')->whereIn('event_name', ['app_open'])->update(['created_at' => now()->subDays(120)]);
        DB::table('analytics_events')->where('properties_json', 'like', '%"old"%')->update(['created_at' => now()->subDays(91)]);

        $this->artisan('model:prune', ['--model' => [AnalyticsEvent::class]])->assertSuccessful();

        $this->assertEqualsCanonicalizing(['app_open', 'app_error'], AnalyticsEvent::pluck('event_name')->all());
        $this->assertSame('new', AnalyticsEvent::where('event_name', 'app_error')->sole()->properties_json['message']);
    }

    public function test_dashboard_counts_new_feedback_open_bugs_and_recent_fatal_errors(): void
    {
        Feedback::query()->delete();
        $user = User::factory()->create(['user_type' => 'mobile']);
        $make = fn (string $category, string $status, bool $hidden = false) => Feedback::create([
            'user_id' => $user->id, 'category' => $category, 'title' => 'T', 'description' => 'D', 'status' => $status, 'is_hidden' => $hidden,
        ]);
        $make('feature_idea', 'new');
        $make('feature_idea', 'new', hidden: true);
        $make('bug_report', 'new');
        $make('bug_report', 'in_progress');
        $make('bug_report', 'done');

        $this->send([$this->error('a', fatal: true), $this->error('b', fatal: true), $this->error('c')]);
        DB::table('analytics_events')->where('properties_json', 'like', '%"b"%')->update(['created_at' => now()->subDays(8)]);

        $this->actingAs($this->admin)->get('/backend/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('stats.newFeedback', 2)
                ->where('stats.openBugReports', 2)
                ->where('stats.fatalErrors7d', 1));
    }
}
