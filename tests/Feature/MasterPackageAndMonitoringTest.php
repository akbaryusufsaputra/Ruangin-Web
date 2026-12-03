<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\AppSetting;
use App\Models\Package;
use App\Models\PricebookEntry;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MasterPackageAndMonitoringTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_theme_switcher_and_all_fase_3_admin_pages_render(): void
    {
        $superAdmin = User::where('email', 'admin@ruangin.local')->firstOrFail();

        $this->get('/admin/login')
            ->assertOk()
            ->assertSee('Light Mode', false)
            ->assertSee('Dark Mode', false);

        foreach ([
            '/admin',
            '/admin/packages',
            '/admin/pricebook-entries',
            '/admin/projects',
            '/admin/activity-logs',
            '/admin/manage-whatsapp-settings',
        ] as $path) {
            $this->actingAs($superAdmin)
                ->get($path)
                ->assertOk();
        }
    }

    public function test_manual_package_upgrade_by_admin_records_history_and_expiry(): void
    {
        $admin = User::where('email', 'koordinator@ruangin.local')->firstOrFail();
        $staff = User::where('email', 'staff@ruangin.local')->firstOrFail();
        $monthlyPro = Package::where('code', 'ruangin_pro_monthly')->firstOrFail();

        $this->assertFalse($staff->isProActive());

        $history = $staff->assignPackageManually(
            newPackage: $monthlyPro,
            admin: $admin,
            amountPaidIdr: 39000,
            paymentMethod: 'manual_wa',
            notes: 'Konfirmasi via WA 0812xxx transfer BCA',
        );

        $staff->refresh();
        $this->assertTrue($staff->isProActive());
        $this->assertSame($monthlyPro->id, $staff->package_id);
        $this->assertNotNull($staff->package_expires_at);
        $this->assertSame(39000, $history->amount_paid_idr);
        $this->assertDatabaseHas('activity_logs', [
            'action' => 'package.assigned',
            'subject_type' => 'User',
            'subject_id' => (string) $staff->id,
        ]);

        // Simulate expired subscription -> automatically falls back to Free entitlement
        $staff->update(['package_expires_at' => now()->subDay()]);
        $staff->refresh();
        $this->assertTrue($staff->hasExpiredPackage());
        $this->assertFalse($staff->isProActive());
        $this->assertSame('free', $staff->effectivePackage()?->code);
    }

    public function test_whatsapp_upgrade_url_uses_configured_number_and_template(): void
    {
        AppSetting::setValue('admin_whatsapp_number', '081299998888');
        $staff = User::where('email', 'staff@ruangin.local')->firstOrFail();
        $yearly = Package::where('code', 'ruangin_pro_yearly')->firstOrFail();

        $url = AppSetting::buildUpgradeWhatsappUrl($yearly, $staff);

        $this->assertStringStartsWith('https://wa.me/6281299998888?text=', $url);
        $this->assertStringContainsString(rawurlencode('Pro Tahunan'), $url);
    }

    public function test_pricebook_is_seeded_and_logs_price_updates(): void
    {
        $superAdmin = User::where('email', 'admin@ruangin.local')->firstOrFail();
        $cement = PricebookEntry::where('key', 'semen_pc_50kg')->firstOrFail();

        $this->actingAs($superAdmin);
        $cement->update(['price_idr' => 71500]);

        $this->assertSame(
            1,
            ActivityLog::where('action', 'pricebook.updated')
                ->where('subject_id', (string) $cement->id)
                ->count()
        );
    }
}
