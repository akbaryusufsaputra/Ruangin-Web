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

        $admin = User::where('email', 'admin@ruangin.local')->firstOrFail();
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
        // Bought by another Ruangin account (obfuscated id differs).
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

    public function test_upgrade_request_endpoints_are_gone(): void
    {
        $this->withToken($this->token)->postJson('/api/v1/upgrade-requests', ['package_code' => 'ruangin_pro_monthly'])->assertNotFound();
        $admin = User::where('email', 'admin@ruangin.local')->firstOrFail();
        $this->actingAs($admin)->get('/backend/upgrade-requests')->assertNotFound();
    }
}
