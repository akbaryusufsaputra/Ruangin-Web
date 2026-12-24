<?php

namespace Tests\Feature;

use App\Mail\PackageUpgradedMail;
use App\Models\Package;
use App\Models\Transaction;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\FakesGooglePlay;
use Tests\TestCase;

class GooglePlayBillingTest extends TestCase
{
    use FakesGooglePlay, RefreshDatabase;

    private User $user;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->seed(DatabaseSeeder::class);
        $this->fakeGooglePlay();

        $res = $this->postJson('/api/v1/auth/register', [
            'name' => 'Rina Kontraktor', 'email' => 'rina@example.test', 'password' => 'password123',
        ])->assertCreated();
        $this->user = User::findOrFail($res->json('user.id'));
        $this->token = $res->json('token');
    }

    private function buy(string $productId, string $purchaseToken)
    {
        return $this->withToken($this->token)->postJson('/api/v1/purchases/google-play', [
            'product_id' => $productId, 'purchase_token' => $purchaseToken,
        ]);
    }

    public function test_me_exposes_obfuscated_account_id_and_catalog_is_play_ready(): void
    {
        $this->withToken($this->token)->getJson('/api/v1/auth/me')
            ->assertJsonPath('user.play_obfuscated_account_id', $this->user->playAccountId());

        $packages = collect($this->getJson('/api/v1/packages')->assertOk()->json('packages'))->keyBy('code');
        $this->assertArrayNotHasKey('whatsapp_upgrade_url', $packages['ruangin_pro_monthly']);
        $this->assertSame('subs', $packages['ruangin_pro_monthly']['play_product_type']);
        $this->assertTrue($packages['ruangin_pro_monthly']['purchasable']);
        $this->assertSame('inapp', $packages['pro_pass_2d']['play_product_type']);
        $this->assertFalse($packages['free']['purchasable']);
    }

    public function test_subscription_purchase_activates_pro_until_play_expiry_and_counts_as_revenue(): void
    {
        $expiry = now()->addDays(30)->startOfSecond();
        $this->playSubscription('tok-sub', 'ruangin_pro_monthly', 'SUBSCRIPTION_STATE_ACTIVE', $expiry->toIso8601ZuluString(), 'GPA.1111-0000', $this->user->playAccountId());

        $this->buy('ruangin_pro_monthly', 'tok-sub')
            ->assertOk()
            ->assertJsonPath('transaction.status', 'approved')
            ->assertJsonPath('transaction.order_id', 'GPA.1111-0000')
            ->assertJsonPath('user.entitlement.is_pro', true)
            ->assertJsonPath('user.entitlement.package_code', 'ruangin_pro_monthly');

        $user = $this->user->fresh();
        $this->assertTrue($user->package_expires_at->equalTo($expiry));
        $trx = Transaction::where('purchase_token', 'tok-sub')->sole();
        $this->assertSame('google_play', $trx->source);
        $this->assertSame(39000, $trx->amount_paid_idr);
        $this->assertNotNull($trx->acknowledged_at);
        $this->assertTrue($this->playCalled('/purchases/subscriptions/ruangin_pro_monthly/tokens/tok-sub:acknowledge'));
        Mail::assertSent(PackageUpgradedMail::class);

        // Restore purchases: same token again → same transaction, no duplicate.
        $this->buy('ruangin_pro_monthly', 'tok-sub')->assertOk();
        $this->assertSame(1, Transaction::where('purchase_token', 'tok-sub')->count());

        $admin = User::where('email', 'admin@sketyuk.local')->firstOrFail();
        $this->actingAs($admin)->get('/backend/dashboard?month='.now()->format('Y-m'))
            ->assertInertia(fn (Assert $page) => $page->where('revenue.total', 39000));
    }

    public function test_renewal_via_rtdn_creates_new_order_and_extends_access(): void
    {
        $this->playSubscription('tok-sub', 'ruangin_pro_monthly', 'SUBSCRIPTION_STATE_ACTIVE', now()->addDays(30)->toIso8601ZuluString(), 'GPA.2222-0000', $this->user->playAccountId());
        $this->buy('ruangin_pro_monthly', 'tok-sub')->assertOk();

        $renewedUntil = now()->addDays(60)->startOfSecond();
        $this->playSubscription('tok-sub', 'ruangin_pro_monthly', 'SUBSCRIPTION_STATE_ACTIVE', $renewedUntil->toIso8601ZuluString(), 'GPA.2222-0000..0', $this->user->playAccountId());

        $this->postJson('/api/v1/google-play/rtdn?token=rtdn-secret', $this->rtdn([
            'subscriptionNotification' => ['notificationType' => 2, 'purchaseToken' => 'tok-sub', 'subscriptionId' => 'ruangin_pro_monthly'],
        ]))->assertNoContent();

        $this->assertSame(2, Transaction::where('purchase_token', 'tok-sub')->where('status', 'approved')->count());
        $this->assertTrue($this->user->fresh()->package_expires_at->equalTo($renewedUntil));

        // Wrong secret is refused.
        $this->postJson('/api/v1/google-play/rtdn?token=nope', $this->rtdn([]))->assertForbidden();
    }

    public function test_refund_marks_transaction_refunded_and_downgrades(): void
    {
        $this->playProduct('tok-life', ['orderId' => 'GPA.3333', 'obfuscatedExternalAccountId' => $this->user->playAccountId()]);
        $this->buy('ruangin_pro_lifetime', 'tok-life')->assertOk();
        $this->assertSame('ruangin_pro_lifetime', $this->user->fresh()->package->code);
        $this->assertTrue($this->playCalled('/products/ruangin_pro_lifetime/tokens/tok-life:acknowledge'));

        $this->postJson('/api/v1/google-play/rtdn?token=rtdn-secret', $this->rtdn([
            'voidedPurchaseNotification' => ['purchaseToken' => 'tok-life', 'orderId' => 'GPA.3333', 'productType' => 2],
        ]))->assertNoContent();

        $trx = Transaction::where('purchase_token', 'tok-life')->sole();
        $this->assertSame('refunded', $trx->status);
        $this->assertSame('free', $this->user->fresh()->package->code);
        $this->assertSame(0, Transaction::revenue()->count());
    }

    public function test_pass_is_consumed_so_it_can_be_bought_again(): void
    {
        $this->playProduct('tok-pass', ['orderId' => 'GPA.4444']);
        $this->buy('ruangin_pro_pass_2d', 'tok-pass')->assertOk();

        $this->assertTrue($this->playCalled('/products/ruangin_pro_pass_2d/tokens/tok-pass:consume'));
        $this->assertTrue($this->user->fresh()->package_expires_at->between(now()->addDays(2)->subMinute(), now()->addDays(2)->addMinute()));
    }

    public function test_rejects_foreign_account_pending_and_unknown_purchases(): void
    {
        // Bought by another SketYuk! account (obfuscated id differs).
        $this->playProduct('tok-other', ['orderId' => 'GPA.5555', 'obfuscatedExternalAccountId' => 'someone-else']);
        $this->buy('ruangin_pro_lifetime', 'tok-other')->assertForbidden();

        // Pending cash payment: recorded as pending, no access yet.
        $this->playProduct('tok-pending', ['purchaseState' => 2]);
        $this->buy('ruangin_pro_lifetime', 'tok-pending')->assertStatus(202)->assertJsonPath('transaction.status', 'pending');
        $this->assertSame('free', $this->user->fresh()->package->code);

        // Token Google does not know.
        $this->buy('ruangin_pro_lifetime', 'tok-missing')->assertUnprocessable();

        // Product id not mapped to any package.
        $this->buy('unknown_sku', 'tok-x')->assertUnprocessable();

        // A token already redeemed by another user.
        $other = User::factory()->create();
        Transaction::create([
            'user_id' => $other->id, 'package_id' => Package::where('code', 'ruangin_pro_lifetime')->value('id'),
            'source' => 'google_play', 'status' => 'approved', 'purchase_token' => 'tok-taken', 'requested_at' => now(),
        ]);
        $this->buy('ruangin_pro_lifetime', 'tok-taken')->assertStatus(409);
    }

    public function test_test_purchases_do_not_count_as_revenue(): void
    {
        $this->playProduct('tok-test', ['orderId' => 'GPA.6666', 'purchaseType' => 0]);
        $this->buy('ruangin_pro_lifetime', 'tok-test')->assertOk();

        $this->assertSame(0, Transaction::where('purchase_token', 'tok-test')->value('amount_paid_idr'));
        $this->assertSame('ruangin_pro_lifetime', $this->user->fresh()->package->code);
    }

    public function test_expiry_cron_asks_google_before_downgrading_a_subscriber(): void
    {
        $this->playSubscription('tok-sub', 'ruangin_pro_monthly', 'SUBSCRIPTION_STATE_ACTIVE', now()->addDays(30)->toIso8601ZuluString(), 'GPA.7777-0000');
        $this->buy('ruangin_pro_monthly', 'tok-sub')->assertOk();

        // Period lapses locally, but Play renewed it (RTDN was missed).
        $this->user->fresh()->update(['package_expires_at' => now()->subMinute()]);
        $this->playSubscription('tok-sub', 'ruangin_pro_monthly', 'SUBSCRIPTION_STATE_ACTIVE', now()->addDays(30)->toIso8601ZuluString(), 'GPA.7777-0000..0');

        Artisan::call('packages:expire-overdue');
        $this->assertSame('ruangin_pro_monthly', $this->user->fresh()->package->code);
        $this->assertTrue($this->user->fresh()->package_expires_at->isFuture());

        // Now it really expired on Play.
        $this->user->fresh()->update(['package_expires_at' => now()->subMinute()]);
        $this->playSubscription('tok-sub', 'ruangin_pro_monthly', 'SUBSCRIPTION_STATE_EXPIRED', now()->subMinute()->toIso8601ZuluString(), 'GPA.7777-0000..0');

        Artisan::call('packages:expire-overdue');
        $this->assertSame('free', $this->user->fresh()->package->code);
    }

    public function test_purchase_endpoint_answers_503_when_play_is_not_configured(): void
    {
        config(['services.google_play.service_account_json' => null]);
        $this->app->forgetInstance(\App\Services\GooglePlay\GooglePlayClient::class);

        $this->buy('ruangin_pro_monthly', 'tok-any')->assertStatus(503);
    }

    private function buyLifetime(string $token, string $orderId)
    {
        $this->playProduct($token, ['orderId' => $orderId, 'obfuscatedExternalAccountId' => $this->user->playAccountId()]);

        return $this->buy('ruangin_pro_lifetime', $token);
    }

    public function test_catalog_reports_founder_slots_and_lifetime_founder_package(): void
    {
        $res = $this->getJson('/api/v1/packages')->assertOk()
            ->assertJsonPath('founder', ['quota' => 250, 'sold' => 0, 'remaining' => 250, 'sold_out' => false])
            ->assertJsonPath('support_whatsapp_number', '6289638345157');

        $lifetime = collect($res->json('packages'))->firstWhere('code', 'ruangin_pro_lifetime');
        $this->assertSame('Lifetime Founder', $lifetime['name']);
        $this->assertSame(899000, $lifetime['price_idr']);
        $this->assertSame('Rp899.000 (1× bayar)', $lifetime['price_label']);

        // A paid purchase takes a slot; license-test purchases and admin grants do not.
        $this->buyLifetime('tok-life', 'GPA.8001')->assertOk();
        $other = User::factory()->create();
        $other->assignPackageManually(Package::where('code', 'ruangin_pro_lifetime')->firstOrFail(), amountPaidIdr: 0, paymentMethod: 'promo_admin');

        $this->getJson('/api/v1/packages')->assertJsonPath('founder', ['quota' => 250, 'sold' => 1, 'remaining' => 249, 'sold_out' => false]);
    }

    public function test_lifetime_disappears_from_catalog_when_founder_slots_are_sold_out(): void
    {
        \App\Models\AppSetting::setValue('founder_quota', '1');
        $this->buyLifetime('tok-life', 'GPA.8002')->assertOk();

        $res = $this->getJson('/api/v1/packages')->assertOk()
            ->assertJsonPath('founder', ['quota' => 1, 'sold' => 1, 'remaining' => 0, 'sold_out' => true]);
        $codes = collect($res->json('packages'))->pluck('code');
        $this->assertNotContains('ruangin_pro_lifetime', $codes);
        $this->assertContains('ruangin_pro_yearly', $codes);
    }

    public function test_redeem_refuses_new_lifetime_when_sold_out_but_accepts_the_same_token_again(): void
    {
        \App\Models\AppSetting::setValue('founder_quota', '1');
        $this->buyLifetime('tok-life', 'GPA.8003')->assertOk();

        // Restore of the token that took the slot still works.
        $this->buy('ruangin_pro_lifetime', 'tok-life')->assertOk();
        $this->assertSame(1, Transaction::where('purchase_token', 'tok-life')->count());

        // A new Lifetime purchase is refused before it is granted or acknowledged.
        $this->buyLifetime('tok-late', 'GPA.8004')
            ->assertStatus(409)
            ->assertJsonPath('message', 'Slot Founder sudah habis.');
        $this->assertDatabaseMissing('transactions', ['purchase_token' => 'tok-late']);
        $this->assertFalse($this->playCalled('/products/ruangin_pro_lifetime/tokens/tok-late:acknowledge'));

        // Other packages are still on sale.
        $this->playSubscription('tok-sub', 'ruangin_pro_monthly', 'SUBSCRIPTION_STATE_ACTIVE', now()->addDays(30)->toIso8601ZuluString(), 'GPA.8005-0000', $this->user->playAccountId());
        $this->buy('ruangin_pro_monthly', 'tok-sub')->assertOk();

        // A refund frees the slot again.
        $this->postJson('/api/v1/google-play/rtdn?token=rtdn-secret', $this->rtdn([
            'voidedPurchaseNotification' => ['purchaseToken' => 'tok-life', 'orderId' => 'GPA.8003', 'productType' => 2],
        ]))->assertNoContent();
        $this->getJson('/api/v1/packages')->assertJsonPath('founder.remaining', 1);
    }

    public function test_priority_support_is_unlocked_by_lifetime_only(): void
    {
        $packages = collect($this->getJson('/api/v1/packages')->json('packages'))->keyBy('code');
        $this->assertContains('priority_support', $packages['ruangin_pro_lifetime']['unlocked_features']);
        foreach (['free', 'pro_pass_2d', 'quick_calc_unlock', 'ruangin_pro_monthly', 'ruangin_pro_yearly'] as $code) {
            $this->assertNotContains('priority_support', $packages[$code]['unlocked_features'], $code);
        }

        $this->buyLifetime('tok-life', 'GPA.8006')->assertOk()
            ->assertJsonPath('user.entitlement.package_code', 'ruangin_pro_lifetime')
            ->assertJsonPath('user.entitlement.is_lifetime', true);
        $this->assertContains('priority_support', $this->withToken($this->token)->getJson('/api/v1/auth/me')->json('user.entitlement.unlocked_features'));
    }

    public function test_admin_sets_founder_quota_and_filters_founder_feedback(): void
    {
        $this->buyLifetime('tok-life', 'GPA.8007')->assertOk();
        $admin = User::where('email', 'admin@sketyuk.local')->firstOrFail();
        $this->actingAs($admin)->get('/backend/whatsapp-settings')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('settings.founder_quota', '250')
                ->where('settings.admin_whatsapp_number', '6289638345157')
                ->where('founder.remaining', 249));

        $this->actingAs($admin)->put('/backend/whatsapp-settings', [
            'admin_whatsapp_number' => '6289638345157', 'admin_notification_email' => 'admin@sketyuk.local', 'founder_quota' => 10,
        ])->assertRedirect();
        $this->assertSame(10, \App\Services\FounderSlots::quota());

        $founderFeedback = \App\Models\Feedback::create(['user_id' => $this->user->id, 'category' => 'feature_idea', 'title' => 'Dari Founder', 'description' => 'Ide dari pemilik Lifetime']);
        \App\Models\Feedback::create(['user_id' => User::factory()->create()->id, 'category' => 'feature_idea', 'title' => 'Dari Free', 'description' => 'Ide dari pengguna gratis']);

        $rows = $this->actingAs($admin)->getJson('/backend/feedback/table?founder=1')->assertOk()->json('data');
        $this->assertSame([$founderFeedback->id], collect($rows)->pluck('id')->all());
        $this->assertSame('ruangin_pro_lifetime', $rows[0]['user']['package']['code']);
    }

    public function test_upgrade_request_endpoints_are_gone(): void
    {
        $this->withToken($this->token)->postJson('/api/v1/upgrade-requests', ['package_code' => 'ruangin_pro_monthly'])->assertNotFound();
        $admin = User::where('email', 'admin@sketyuk.local')->firstOrFail();
        $this->actingAs($admin)->get('/backend/upgrade-requests')->assertNotFound();
    }

    private function buyQuickCalc(): void
    {
        $this->playProduct('tok-qc', ['orderId' => 'GPA.QC01', 'obfuscatedExternalAccountId' => $this->user->playAccountId()]);
        $this->buy('ruangin_quick_calc_unlock', 'tok-qc')->assertOk();
    }

    public function test_quick_calc_unlock_opens_the_specialist_calculators(): void
    {
        $this->user->update(['package_id' => Package::where('code', 'free')->value('id'), 'package_expires_at' => null]);
        $this->buyQuickCalc();

        $this->assertSame('quick_calc_unlock', $this->user->fresh()->package->code);
        $this->assertContains('quick_calc_pro_modules', $this->user->fresh()->unlockedFeatureCodes());
        $this->assertNotContains('excel_export', $this->user->fresh()->unlockedFeatureCodes());
    }

    public function test_quick_calc_bought_during_pro_survives_the_end_of_pro(): void
    {
        $pass = Package::where('code', 'pro_pass_2d')->firstOrFail();
        $this->user->update(['package_id' => $pass->id, 'package_expires_at' => now()->addDay()]);
        $this->buyQuickCalc();
        $this->assertSame('pro_pass_2d', $this->user->fresh()->package->code);

        $this->travel(2)->days();
        // Right after expiry, before the cron has run.
        $this->assertSame('quick_calc_unlock', $this->user->fresh()->effectivePackage()->code);

        Artisan::call('packages:expire-overdue');
        $user = $this->user->fresh();
        $this->assertSame('quick_calc_unlock', $user->package->code);
        $this->assertNull($user->package_expires_at);
    }

    public function test_quick_calc_owned_before_pro_survives_the_end_of_pro(): void
    {
        $this->user->update(['package_id' => Package::where('code', 'free')->value('id'), 'package_expires_at' => null]);
        $this->buyQuickCalc();
        $this->user->refresh()->assignPackageManually(Package::where('code', 'pro_pass_2d')->firstOrFail(), amountPaidIdr: 0);

        $this->travel(3)->days();
        Artisan::call('packages:expire-overdue');
        $this->assertSame('quick_calc_unlock', $this->user->fresh()->package->code);
    }

    public function test_refunded_quick_calc_is_not_kept(): void
    {
        $this->user->update(['package_id' => Package::where('code', 'free')->value('id'), 'package_expires_at' => null]);
        $this->buyQuickCalc();
        $this->postJson('/api/v1/google-play/rtdn?token=rtdn-secret', $this->rtdn([
            'voidedPurchaseNotification' => ['purchaseToken' => 'tok-qc', 'orderId' => 'GPA.QC01', 'productType' => 2],
        ]))->assertNoContent();

        $this->assertSame('free', $this->user->fresh()->package->code);
    }

    public function test_restore_returns_quick_calc_to_an_account_that_fell_to_free(): void
    {
        $this->buyQuickCalc();
        $this->user->refresh()->update(['package_id' => Package::where('code', 'free')->value('id'), 'package_expires_at' => null]);
        $this->app['auth']->forgetGuards(); // the next request reads the account again

        $this->buy('ruangin_quick_calc_unlock', 'tok-qc')->assertOk();
        $this->assertSame('quick_calc_unlock', $this->user->fresh()->package->code);
    }
}
