<?php

namespace Tests\Feature;

use App\Models\AppConfig;
use App\Models\Package;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BrdMvpAlignmentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_all_brd_mvp_admin_pages_render(): void
    {
        $superAdmin = User::where('email', 'admin@ruangin.local')->firstOrFail();

        foreach ([
            '/backend/features',
            '/backend/packages',
            '/backend/app-configs',
            '/backend/content-items',
            '/backend/installations',
            '/backend/analytics-events',
        ] as $path) {
            $this->actingAs($superAdmin)
                ->get($path)
                ->assertOk();
        }
    }

    public function test_package_feature_mapping_is_exposed_via_auth_me(): void
    {
        $staff = User::where('email', 'staff@ruangin.local')->firstOrFail();
        $quickCalcPkg = Package::where('code', 'quick_calc_unlock')->firstOrFail();
        $staff->update(['package_id' => $quickCalcPkg->id, 'package_expires_at' => null]);

        $token = $staff->createToken('android-phone')->plainTextToken;

        $res = $this->withToken($token)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('user.entitlement.package_code', 'quick_calc_unlock')
            ->assertJsonPath('user.entitlement.product_type', 'one_time_unlock');

        $unlocked = $res->json('user.entitlement.unlocked_features');
        $this->assertContains('labor_hok_calculator', $unlocked);
        $this->assertNotContains('dxf_cad_export', $unlocked);
    }

    public function test_app_config_versioning_rollback_and_public_config_api(): void
    {
        $cfg = AppConfig::where('config_key', 'min_app_version')->firstOrFail();
        $this->assertSame(1, $cfg->current_version);

        $v2 = $cfg->publishNewVersion('1.2.0', 'Naikkan minimum versi');
        $this->assertSame(2, $v2->version);
        $this->assertSame('1.2.0', $cfg->fresh()->current_value);

        $this->getJson('/api/v1/config')
            ->assertOk()
            ->assertJsonPath('parameters.min_app_version', '1.2.0')
            ->assertJsonPath('config_versions.min_app_version', 2)
            ->assertJsonCount(3, 'content');
    }

    public function test_telemetry_events_create_installation_and_record_events(): void
    {
        $this->postJson('/api/v1/telemetry/events', [
            'install_uuid' => 'inst-android-001',
            'platform' => 'android',
            'app_version' => '1.0.0',
            'device_model' => 'Xiaomi Redmi Note 13',
            'events' => [
                ['event_name' => 'first_open', 'channel' => 'play_store'],
                ['event_name' => 'calculation_completed', 'properties' => ['category' => 'wall']],
            ],
        ])
            ->assertCreated()
            ->assertJsonPath('ingested_count', 2);

        $this->assertDatabaseHas('installations', [
            'install_uuid' => 'inst-android-001',
            'device_model' => 'Xiaomi Redmi Note 13',
        ]);

        $this->assertDatabaseCount('analytics_events', 2);
    }
}
