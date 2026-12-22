<?php

namespace Tests\Feature;

use App\Models\Package;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SahabatSketPackageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_sahabat_sket_is_not_sold_or_listed(): void
    {
        $codes = collect($this->getJson('/api/v1/packages')->assertOk()->json('packages'))->pluck('code');
        $this->assertNotContains(Package::SAHABAT_SKET_CODE, $codes);
        $this->assertContains('ruangin_pro_lifetime', $codes);

        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('packages', fn ($packages) => ! collect($packages)->contains('code', Package::SAHABAT_SKET_CODE)));
    }

    public function test_migration_creates_it_on_an_existing_database_with_lifetime_features(): void
    {
        $lifetime = Package::where('code', 'ruangin_pro_lifetime')->firstOrFail();
        $sahabat = Package::where('code', Package::SAHABAT_SKET_CODE)->firstOrFail();
        $sahabat->entitledFeatures()->detach();
        $sahabat->delete();
        $lifetime->update(['code' => 'ruangin_pro_lifetime']); // its code when this migration first ran

        (require database_path('migrations/2026_12_14_090000_create_sahabat_sket_package.php'))->up();

        $created = Package::where('code', Package::SAHABAT_SKET_CODE)->firstOrFail();
        $this->assertSame(Package::ADMIN_GIFT_TYPE, $created->product_type);
        $this->assertTrue($created->isLifetime());
        $this->assertEqualsCanonicalizing(
            $lifetime->entitledFeatures()->pluck('features.id')->all(),
            $created->entitledFeatures()->pluck('features.id')->all(),
        );
    }

    public function test_admin_gives_sahabat_sket_as_lifetime_pro_with_priority_support(): void
    {
        $res = $this->postJson('/api/v1/auth/register', [
            'name' => 'Tester Beta', 'email' => 'tester@example.test', 'password' => 'password123',
        ])->assertCreated();
        $tester = User::findOrFail($res->json('user.id'));
        $sahabat = Package::where('code', Package::SAHABAT_SKET_CODE)->firstOrFail();

        $admin = User::where('email', 'admin@sketyuk.local')->firstOrFail();
        $this->actingAs($admin)->post(route('admin.mobile-users.assign-package', $tester), [
            'package_id' => $sahabat->id, 'payment_method' => 'promo_admin', 'amount_paid_idr' => 0,
        ])->assertSessionHasNoErrors();

        $this->app['auth']->forgetGuards(); // ask /auth/me as the tester, not the admin
        $this->withToken($res->json('token'))->getJson('/api/v1/auth/me')->assertOk()
            ->assertJsonPath('user.entitlement.package_code', Package::SAHABAT_SKET_CODE)
            ->assertJsonPath('user.entitlement.package_name', 'Sahabat Sket')
            ->assertJsonPath('user.entitlement.is_pro', true)
            ->assertJsonPath('user.entitlement.is_lifetime', true)
            ->assertJsonPath('user.entitlement.unlocked_features', fn ($codes) => in_array('priority_support', $codes, true));
    }
}
