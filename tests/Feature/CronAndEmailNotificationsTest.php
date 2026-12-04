<?php

namespace Tests\Feature;

use App\Mail\PackageExpiredMail;
use App\Mail\PackageExpiringSoonMail;
use App\Mail\PackageUpgradedMail;
use App\Mail\UpgradeRequestedMail;
use App\Mail\WelcomeRegisteredMail;
use App\Models\Package;
use App\Models\UpgradeRequest;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class CronAndEmailNotificationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_cron_downgrades_overdue_pro_users_to_free_and_sends_expired_email(): void
    {
        Mail::fake();

        $staff = User::where('email', 'staff@ruangin.local')->firstOrFail();
        $superAdmin = User::where('email', 'admin@ruangin.local')->firstOrFail();
        $monthlyPro = Package::where('code', 'ruangin_pro_monthly')->firstOrFail();

        // Give staff an expired Pro Monthly subscription
        $staff->update([
            'package_id' => $monthlyPro->id,
            'package_started_at' => now()->subDays(35),
            'package_expires_at' => now()->subHour(),
        ]);

        // Run cron command
        $this->artisan('packages:expire-overdue')
            ->assertSuccessful();

        $staff->refresh();
        $superAdmin->refresh();

        // Staff downgraded to Free; Super Admin (Lifetime) untouched
        $this->assertSame('free', $staff->package->code);
        $this->assertNull($staff->package_expires_at);
        $this->assertSame('ruangin_pro_lifetime', $superAdmin->package->code);

        $this->assertDatabaseHas('package_histories', [
            'user_id' => $staff->id,
            'payment_method' => 'system_expired',
        ]);

        Mail::assertSent(PackageExpiredMail::class, fn (PackageExpiredMail $mail) => $mail->hasTo($staff->email));
    }

    public function test_cron_sends_expiring_soon_reminder_only_once(): void
    {
        Mail::fake();

        $staff = User::where('email', 'staff@ruangin.local')->firstOrFail();
        $monthlyPro = Package::where('code', 'ruangin_pro_monthly')->firstOrFail();

        $staff->update([
            'package_id' => $monthlyPro->id,
            'package_started_at' => now()->subDays(28),
            'package_expires_at' => now()->addDays(2),
            'package_expiry_reminded_at' => null,
        ]);

        $this->artisan('packages:remind-expiring --days=3')->assertSuccessful();
        $this->artisan('packages:remind-expiring --days=3')->assertSuccessful();

        // Sent exactly once because package_expiry_reminded_at is stamped
        Mail::assertSent(PackageExpiringSoonMail::class, 1);
        $this->assertNotNull($staff->fresh()->package_expiry_reminded_at);
    }

    public function test_upgrade_request_and_manual_approval_send_emails_and_activate_package(): void
    {
        Mail::fake();

        $staff = User::where('email', 'staff@ruangin.local')->firstOrFail();
        $admin = User::where('email', 'koordinator@ruangin.local')->firstOrFail();
        $yearlyPro = Package::where('code', 'ruangin_pro_yearly')->firstOrFail();

        $request = UpgradeRequest::submitForUser($staff, $yearlyPro, 'Sudah chat WA ya min');

        // 1 email to user + 1 email to admin
        Mail::assertSent(UpgradeRequestedMail::class, 2);

        $request->approve(
            admin: $admin,
            amountPaidIdr: 249000,
            paymentMethod: 'manual_wa',
            adminNote: 'TF BCA terverifikasi',
        );

        $this->assertSame('approved', $request->fresh()->status);
        $this->assertSame('ruangin_pro_yearly', $staff->fresh()->package->code);

        Mail::assertSent(PackageUpgradedMail::class, fn (PackageUpgradedMail $mail) => $mail->hasTo($staff->email));
    }

    public function test_welcome_registered_mail_and_upgrade_requests_admin_page_work(): void
    {
        $superAdmin = User::where('email', 'admin@ruangin.local')->firstOrFail();

        $mailable = new WelcomeRegisteredMail($superAdmin, 'temp12345');
        $mailable->assertSeeInHtml($superAdmin->name);
        $mailable->assertSeeInHtml('temp12345');

        $this->actingAs($superAdmin)
            ->get('/backend/upgrade-requests')
            ->assertOk();
    }
}
