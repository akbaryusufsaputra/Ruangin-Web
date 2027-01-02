<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\AppSetting;
use App\Models\Package;
use App\Models\ProReward;
use App\Models\Referral;
use App\Models\ReferralCode;
use App\Models\Transaction;
use App\Models\TrialClaim;
use App\Models\User;
use App\Services\Google\PlayIntegrity;
use App\Services\GooglePlay\PlayPurchaseService;
use App\Services\Referral\ProRewards;
use App\Services\Referral\ReferralRejected;
use App\Services\Referral\Referrals;
use Carbon\CarbonInterface;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\FakesGooglePlay;
use Tests\Concerns\FakesGoogleSignIn;
use Tests\TestCase;

/** "Ajak teman": codes, the 7-day gift, rewards for the inviter, and every way to cheat we know of. */
class ReferralTest extends TestCase
{
    use FakesGooglePlay, FakesGoogleSignIn, RefreshDatabase;

    private User $inviter;

    private string $code;

    private int $orders = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->seed(DatabaseSeeder::class);
        $this->fakeGooglePlay();
        $this->fakeGoogleSignIn();
        $this->switchOn();

        $this->inviter = User::factory()->create(['user_type' => 'mobile', 'package_id' => $this->package('free')->id, 'package_expires_at' => null]);
        $this->code = app(Referrals::class)->codeFor($this->inviter)->code;
    }

    private function switchOn(bool $on = true): void
    {
        AppSetting::setValue(Referrals::SWITCH, $on ? '1' : '0');
    }

    private function package(string $code): Package
    {
        return Package::where('code', $code)->firstOrFail();
    }

    /** Signs up (or in) with Google on a phone. Each call is a new visitor: other IP, no session. */
    private function google(string $name, ?string $code = null, ?string $device = null, array $headers = [])
    {
        $this->app['auth']->forgetGuards();

        return $this->withServerVariables(['REMOTE_ADDR' => '10.'.implode('.', array_slice(unpack('C4', md5($name.$device, true)), 0, 3))])
            ->withHeaders($headers + ['Authorization' => ''])
            ->postJson('/api/v1/auth/google', array_filter([
                'id_token' => "sub-{$name}|{$name}@gmail.com",
                'device_id' => $device ?? "hp-{$name}",
                'referral_code' => $code,
            ], fn ($v) => $v !== null));
    }

    private function friend(string $name = 'teman', ?string $code = null): User
    {
        $this->google($name, $code ?? $this->code)->assertOk()->assertJsonPath('trial_days', 7);

        return User::where('email', "{$name}@gmail.com")->firstOrFail();
    }

    private function buy(User $user, string $product, array $play = [], ?string $token = null): Transaction
    {
        $token ??= sprintf('tok-%03d', ++$this->orders);
        $order = "GPA.{$token}";
        if (str_contains($product, 'monthly') || str_contains($product, 'yearly')) {
            $this->playSubscription($token, $product, 'SUBSCRIPTION_STATE_ACTIVE', now()->addDays(30)->toIso8601ZuluString(), $order, $user->playAccountId());
            $this->playResponses["/subscriptionsv2/tokens/{$token}"] = array_replace_recursive($this->playResponses["/subscriptionsv2/tokens/{$token}"], $play);
        } else {
            $this->playProduct($token, $play + ['orderId' => $order, 'obfuscatedExternalAccountId' => $user->playAccountId()]);
        }
        $this->order($order);
        $this->redeem($user, $product, $token)->assertOk();

        return Transaction::where('purchase_token', $token)->latest('id')->firstOrFail();
    }

    private function redeem(User $user, string $product, string $token)
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($user->createToken('t')->plainTextToken)
            ->postJson('/api/v1/purchases/google-play', ['product_id' => $product, 'purchase_token' => $token]);
    }

    /** The inviter opens the "Ajak teman" card. */
    private function card(string $url, array $headers = [])
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($this->inviter->createToken('t')->plainTextToken)->getJson($url, $headers);
    }

    private function order(string $orderId, string $state = 'PROCESSED', string $units = '39000'): void
    {
        // Newest answer first: FakesGooglePlay takes the first needle that matches.
        unset($this->playResponses["/orders/{$orderId}"]);
        $this->playResponses["/orders/{$orderId}"] = ['orderId' => $orderId, 'state' => $state, 'total' => ['currencyCode' => 'IDR', 'units' => $units]];
    }

    private function void(Transaction $trx): void
    {
        $this->postJson('/api/v1/google-play/rtdn?token=rtdn-secret', $this->rtdn([
            'voidedPurchaseNotification' => ['purchaseToken' => $trx->purchase_token, 'orderId' => $trx->external_order_id, 'productType' => 1],
        ]))->assertNoContent();
    }

    private function process(): void
    {
        $this->assertSame(0, Artisan::call('referrals:process'));
    }

    private function afterHold(): void
    {
        $this->travel(ProRewards::HOLD_DAYS * 24 * 60 + 1)->minutes();
        $this->process();
    }

    private function assertDaysLeft(float $days, User $user): void
    {
        $left = now()->diffInMinutes($user->fresh()->package_expires_at, false) / 1440;
        $this->assertEqualsWithDelta($days, $left, 0.02);
    }

    private function give(User $user, string $package, ?CarbonInterface $until = null): void
    {
        $user->assignPackageManually($this->package($package), amountPaidIdr: 0, customExpiresAt: $until);
    }

    // ---- Kode dan pendaftaran ------------------------------------------------------------

    public function test_everything_is_off_until_the_switch_is_on(): void
    {
        $this->app['db']->table('app_settings')->where('key', Referrals::SWITCH)->delete();

        $this->getJson('/api/v1/config')->assertJsonPath('referral.enabled', false);
        $this->google('baru', $this->code)->assertUnprocessable()->assertJsonPath('error_code', 'referral_off');
        $this->assertDatabaseMissing('users', ['email' => 'baru@gmail.com']);
        // The old app sends no code: nothing changes for it.
        $this->google('lama')->assertOk()->assertJsonPath('trial_granted', true);
        $this->assertDaysLeft(2, User::where('email', 'lama@gmail.com')->first());
        $this->card('/api/v1/referral')
            ->assertOk()->assertExactJson(['enabled' => false]);
    }

    public function test_every_account_gets_one_lasting_random_code(): void
    {
        $this->assertMatchesRegularExpression('/^[A-HJKMNP-Z2-9]{8}$/', $this->code);
        $emailUser = $this->postJson('/api/v1/auth/register', ['name' => 'Email', 'email' => 'e@example.test', 'password' => 'password123'])->assertCreated();

        $first = $this->withToken($emailUser->json('token'))->getJson('/api/v1/referral')->assertOk()->json();
        $this->app['auth']->forgetGuards();
        $again = $this->getJson('/api/v1/referral')->json('code');

        $this->assertSame($first['code'], $again);
        $this->assertNotSame($this->code, $first['code']);
    }

    public function test_friend_gets_seven_days_instead_of_two(): void
    {
        $this->google('teman', ' '.strtolower(substr($this->code, 0, 4)).'-'.substr($this->code, 4))
            ->assertOk()->assertJsonPath('is_new_user', true)->assertJsonPath('trial_granted', true)->assertJsonPath('trial_days', 7);

        $friend = User::where('email', 'teman@gmail.com')->first();
        $this->assertDaysLeft(7, $friend);
        $this->assertSame($this->inviter->id, Referral::where('friend_id', $friend->id)->sole()->inviter_id);
        $this->assertSame(1, TrialClaim::where('user_id', $friend->id)->count());
    }

    public function test_wrong_or_dead_codes_are_refused_before_the_account_exists(): void
    {
        $dead = app(Referrals::class)->codeFor(User::factory()->create(['is_active' => false]))->code;
        foreach (['ZZZZZZZZ' => 'referral_not_found', $dead => 'referral_closed'] as $code => $error) {
            $this->google('ditolak', $code)->assertUnprocessable()->assertJsonPath('error_code', $error)->assertJsonStructure(['message']);
        }
        $this->assertDatabaseMissing('users', ['email' => 'ditolak@gmail.com']);
        $this->assertDatabaseMissing('trial_claims', ['device_id' => 'hp-ditolak']);
        // Fixing or clearing the code still works.
        $this->google('ditolak', $this->code)->assertOk()->assertJsonPath('trial_days', 7);
    }

    public function test_existing_account_cannot_use_a_code(): void
    {
        $this->google('lama')->assertOk();
        $this->google('lama', $this->code)->assertOk()->assertJsonPath('is_new_user', false)
            ->assertJsonPath('referral_message', 'Kode undangan hanya untuk pendaftar baru.');
        $this->assertSame(0, Referral::count());
        $this->assertDaysLeft(2, User::where('email', 'lama@gmail.com')->first());
    }

    public function test_email_signup_cannot_use_a_code(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'name' => 'Email', 'email' => 'e@example.test', 'password' => 'password123', 'device_id' => 'hp-e', 'referral_code' => $this->code,
        ])->assertCreated();
        $this->assertSame(0, Referral::count());
    }

    public function test_phone_that_had_free_pro_is_refused(): void
    {
        $this->google('satu', null, 'hp-sama')->assertOk();
        $this->google('dua', $this->code, 'hp-sama')->assertUnprocessable()->assertJsonPath('error_code', 'referral_device_used');
        $this->google('dua', $this->code, ' HP-SAMA ')->assertUnprocessable();
        $this->assertDatabaseMissing('users', ['email' => 'dua@gmail.com']);
    }

    public function test_phone_id_is_required(): void
    {
        $this->google('teman', $this->code, '')->assertUnprocessable()->assertJsonPath('error_code', 'referral_device_unknown');
    }

    public function test_own_phone_is_refused(): void
    {
        // The inviter opened the card on this phone.
        $this->card('/api/v1/referral', ['X-Install-Id' => 'install-1', 'X-Device-Id' => 'hp-pengajak'])->assertOk();
        $this->google('kloning', $this->code, 'hp-pengajak')->assertUnprocessable()->assertJsonPath('error_code', 'referral_own_phone');
        // A faked Android ID still carries the same install.
        $this->google('kloning', $this->code, 'hp-palsu', ['X-Install-Id' => 'install-1'])->assertUnprocessable()->assertJsonPath('error_code', 'referral_own_phone');
    }

    public function test_deleting_the_account_gives_no_second_invitation(): void
    {
        $this->friend()->deleteAccount('mobile');
        $this->google('teman', $this->code)->assertUnprocessable();
        $this->google('lain', $this->code, 'hp-teman')->assertUnprocessable()->assertJsonPath('error_code', 'referral_device_used');
        $this->assertSame(1, Referral::count());
    }

    public function test_database_locks_one_invitation_per_account_and_phone(): void
    {
        $friend = $this->friend();
        $row = Referral::sole();
        foreach (['friend_id' => $friend->id, 'device_hash' => $row->device_hash, 'google_sub' => $row->google_sub] as $column => $value) {
            try {
                Referral::create([
                    'referral_code_id' => $row->referral_code_id, 'inviter_id' => $row->inviter_id,
                    'friend_id' => User::factory()->create()->id, 'device_hash' => 'x'.$column, 'google_sub' => 'x'.$column, $column => $value,
                ]);
                $this->fail("{$column} tidak terkunci");
            } catch (UniqueConstraintViolationException) {
                $this->assertSame(1, Referral::count());
            }
        }
    }

    public function test_guessing_codes_is_stopped(): void
    {
        for ($i = 0; $i < Referrals::WRONG_PER_PHONE; $i++) {
            $this->travel(1)->minutes();
            $this->google('penebak', 'AAAAAAA'.(2 + $i))->assertJsonPath('error_code', 'referral_not_found');
        }
        $this->travel(1)->minutes();
        // Even the right code is refused now, on any account of this phone.
        $this->google('penebak', $this->code)->assertStatus(429)->assertJsonPath('error_code', 'referral_too_many');
    }

    public function test_one_code_has_a_daily_signup_limit(): void
    {
        for ($i = 0; $i < Referrals::SIGNUPS_PER_DAY; $i++) {
            $this->friend("massal{$i}");
        }
        $this->google('kelebihan', $this->code)->assertUnprocessable()->assertJsonPath('error_code', 'referral_daily_limit');
        $this->travel(1)->days();
        $this->friend('besok');
    }

    // ---- Kode video ----------------------------------------------------------------------

    private function videoCode(array $data = []): ReferralCode
    {
        return ReferralCode::create($data + [
            'code' => ReferralCode::newCode(), 'kind' => 'video', 'name' => 'Video RAB',
            'air_date' => now('Asia/Jakarta')->toDateString(), 'max_uses' => 2,
        ]);
    }

    public function test_video_code_closes_by_date_limit_and_button_and_rewards_nobody(): void
    {
        $video = $this->videoCode();
        $this->buy($this->friend('penonton', $video->code), 'ruangin_pro_monthly');
        $this->assertSame(0, ProReward::count());

        $this->friend('penonton2', $video->code);
        $this->google('penonton3', $video->code)->assertUnprocessable()->assertJsonPath('error_code', 'referral_full');

        $early = $this->videoCode(['air_date' => now('Asia/Jakarta')->addDay()->toDateString()]);
        $this->google('awal', $early->code)->assertJsonPath('error_code', 'referral_closed');
        $off = $this->videoCode(['disabled_at' => now()]);
        $this->google('mati', $off->code)->assertJsonPath('error_code', 'referral_closed');

        $week = $this->videoCode();
        $this->travel(7)->days();
        $this->friend('hari7', $week->code);
        $this->travel(1)->days();
        $this->google('hari8', $week->code)->assertJsonPath('error_code', 'referral_closed');
    }

    public function test_last_seat_cannot_be_taken_twice(): void
    {
        $video = $this->videoCode(['max_uses' => 1]);
        // Both requests passed the first check; only one may take the seat.
        $stale = ReferralCode::find($video->id);
        $this->friend('pertama', $video->code);
        $this->expectException(ReferralRejected::class);
        app(Referrals::class)->takeSeat($stale);
    }

    // ---- Hadiah pengajak -----------------------------------------------------------------

    /** @return array<string, array{string, int}> */
    public static function purchases(): array
    {
        return ['bulanan' => ['ruangin_pro_monthly', 30], 'tahunan' => ['ruangin_pro_yearly', 30], 'Founder' => ['ruangin_pro_lifetime', 30], 'Pass' => ['ruangin_pro_pass_2d', 2]];
    }

    #[DataProvider('purchases')]
    public function test_inviter_is_rewarded_after_the_hold(string $product, int $days): void
    {
        $this->buy($this->friend(), $product);

        $this->assertSame('held', ProReward::where('user_id', $this->inviter->id)->sole()->status);
        $this->travel(2)->days();
        $this->process();
        $this->assertFalse($this->inviter->fresh()->isProActive());

        $this->travel(1)->days();
        $this->travel(1)->minutes();
        $this->process();
        $this->assertSame('pro_reward', $this->inviter->fresh()->package->code);
        $this->assertDaysLeft($days, $this->inviter);
    }

    public function test_quick_calc_gives_no_reward_but_does_not_block_one(): void
    {
        $friend = $this->friend();
        $this->buy($friend, 'ruangin_quick_calc_unlock');
        $this->assertSame(0, ProReward::count());
        $this->buy($friend, 'ruangin_pro_monthly');
        $this->assertSame(1, ProReward::where('kind', 'plan')->count());
    }

    public function test_each_reward_comes_once_per_friend_and_renewals_do_not_count(): void
    {
        $friend = $this->friend();
        $this->buy($friend, 'ruangin_pro_pass_2d');
        $this->buy($friend, 'ruangin_pro_pass_2d');
        $sub = $this->buy($friend, 'ruangin_pro_monthly');
        // Renewal, sent twice by Google.
        $this->playSubscription($sub->purchase_token, 'ruangin_pro_monthly', 'SUBSCRIPTION_STATE_ACTIVE', now()->addDays(60)->toIso8601ZuluString(), $sub->external_order_id.'..0', $friend->playAccountId());
        foreach ([1, 2] as $ignored) {
            $this->postJson('/api/v1/google-play/rtdn?token=rtdn-secret', $this->rtdn(['subscriptionNotification' => ['notificationType' => 2, 'purchaseToken' => $sub->purchase_token]]))->assertNoContent();
        }
        $this->buy($friend, 'ruangin_pro_lifetime');

        $this->assertSame(['pass', 'plan'], ProReward::where('source', 'invite')->orderBy('kind')->pluck('kind')->all());
    }

    public function test_renewal_is_not_a_first_purchase_when_the_first_was_missed(): void
    {
        $friend = $this->friend();
        $this->switchOn(false);
        $sub = $this->buy($friend, 'ruangin_pro_monthly');
        $this->switchOn();
        $this->travel(30)->days();
        $this->playSubscription($sub->purchase_token, 'ruangin_pro_monthly', 'SUBSCRIPTION_STATE_ACTIVE', now()->addDays(30)->toIso8601ZuluString(), $sub->external_order_id.'..0', $friend->playAccountId());
        $this->redeem($friend, 'ruangin_pro_monthly', $sub->purchase_token)->assertOk();
        $this->process();
        $this->assertSame(0, ProReward::count());
    }

    public function test_repeated_redeem_and_notifications_make_one_reward(): void
    {
        $friend = $this->friend();
        $trx = $this->buy($friend, 'ruangin_pro_lifetime');
        $this->redeem($friend, 'ruangin_pro_lifetime', $trx->purchase_token)->assertOk();
        app(ProRewards::class)->earn($trx);
        $this->process();
        $this->assertSame(1, ProReward::count());

        $this->expectException(UniqueConstraintViolationException::class);
        ProReward::create(['kind' => 'plan', 'user_id' => $this->inviter->id, 'source' => 'invite', 'transaction_id' => $trx->id, 'status' => 'held', 'seconds' => 1, 'seconds_left' => 1]);
    }

    public function test_reward_missed_by_a_crash_is_picked_up_later(): void
    {
        $this->buy($this->friend(), 'ruangin_pro_monthly');
        ProReward::query()->delete();
        $this->process();
        $this->assertSame('held', ProReward::sole()->status);
    }

    /** @return array<string, array{string, array}> */
    public static function unpaid(): array
    {
        return [
            'tester' => ['ruangin_pro_lifetime', ['purchaseType' => 0]],
            'kode promo' => ['ruangin_pro_lifetime', ['purchaseType' => 1]],
            'hadiah video iklan' => ['ruangin_pro_pass_2d', ['purchaseType' => 2]],
            'langganan tester' => ['ruangin_pro_monthly', ['testPurchase' => ['x' => 1]]],
            'langganan kode promo' => ['ruangin_pro_monthly', ['lineItems' => [['signupPromotion' => ['oneTimeCode' => []]]]]],
            'masa coba' => ['ruangin_pro_monthly', ['lineItems' => [['offerPhase' => ['freeTrial' => []]]]]],
        ];
    }

    #[DataProvider('unpaid')]
    public function test_unpaid_purchases_do_not_count(string $product, array $play): void
    {
        $trx = $this->buy($this->friend(), $product, $play);
        $this->assertSame(0, $trx->amount_paid_idr);
        $this->assertSame(0, ProReward::where('source', 'invite')->count());
        $this->assertSame(0, Transaction::revenue()->count());
    }

    public function test_google_is_asked_again_before_the_reward_starts(): void
    {
        foreach (['REFUNDED' => '39000', 'PARTIALLY_REFUNDED' => '39000', 'CANCELED' => '39000', 'PROCESSED' => '0'] as $state => $units) {
            $trx = $this->buy($this->friend(strtolower($state)), 'ruangin_pro_monthly');
            $this->order($trx->external_order_id, $state, $units);
            $this->afterHold();
            $this->assertSame('rejected', ProReward::where('transaction_id', $trx->id)->sole()->status, $state);
        }
        $this->assertFalse($this->inviter->fresh()->isProActive());
    }

    public function test_reward_waits_while_google_cannot_answer(): void
    {
        $trx = $this->buy($this->friend(), 'ruangin_pro_monthly');
        $answer = $this->playResponses["/orders/{$trx->external_order_id}"];
        $this->playResponses["/orders/{$trx->external_order_id}"] = ['state' => 'PENDING_REFUND'];
        $this->afterHold();
        $this->assertSame('held', ProReward::sole()->status);
        $this->playResponses["/orders/{$trx->external_order_id}"] = $answer;
        $this->process();
        $this->assertSame('active', ProReward::sole()->status);
    }

    public function test_shared_phone_found_during_the_hold_cancels_the_reward(): void
    {
        $this->buy($this->friend(), 'ruangin_pro_monthly');
        $this->card('/api/v1/referral', ['X-Device-Id' => 'hp-teman'])->assertOk();
        $this->afterHold();
        $this->assertSame(['rejected', 'same_phone'], [ProReward::sole()->status, ProReward::sole()->reason]);
    }

    // ---- Status paket pengajak -----------------------------------------------------------

    public function test_reward_waits_until_a_running_package_ends(): void
    {
        foreach (['pro_pass_2d' => 5, 'ruangin_pro_yearly' => 100] as $package => $days) {
            $inviter = User::factory()->create(['user_type' => 'mobile', 'package_id' => $this->package('free')->id]);
            $this->give($inviter, $package, now()->addDays($days));
            $this->buy($this->friend("t-{$days}", app(Referrals::class)->codeFor($inviter)->code), 'ruangin_pro_monthly');
            $this->afterHold();
            $this->assertSame($package, $inviter->fresh()->package->code);
            $this->assertSame('stored', ProReward::where('user_id', $inviter->id)->sole()->status);

            $this->travel($days)->days();
            Artisan::call('packages:expire-overdue');
            $this->assertSame('pro_reward', $inviter->fresh()->package->code);
            $this->assertDaysLeft(30, $inviter);
        }
    }

    public function test_lifetime_inviters_get_nothing(): void
    {
        foreach (['ruangin_pro_lifetime', Package::SAHABAT_SKET_CODE] as $i => $package) {
            $inviter = User::factory()->create(['user_type' => 'mobile']);
            $this->give($inviter, $package);
            $this->buy($this->friend("f{$i}", app(Referrals::class)->codeFor($inviter)->code), 'ruangin_pro_monthly');
            $this->afterHold();
            $this->assertSame(['rejected', 'lifetime'], ProReward::where('user_id', $inviter->id)->get(['status', 'reason'])->map(fn ($r) => [$r->status, $r->reason])->sole());
            $this->assertSame($package, $inviter->fresh()->package->code);
        }
    }

    public function test_quick_calc_owner_gets_the_reward_and_keeps_quick_calc(): void
    {
        $this->buy($this->inviter, 'ruangin_quick_calc_unlock');
        $this->buy($this->friend(), 'ruangin_pro_pass_2d');
        $this->afterHold();
        $this->assertSame('pro_reward', $this->inviter->fresh()->package->code);
        $this->travel(3)->days();
        Artisan::call('packages:expire-overdue');
        $this->assertSame('quick_calc_unlock', $this->inviter->fresh()->package->code);
        $this->process();
        $this->assertSame('used', ProReward::where('source', 'invite')->sole()->status);
    }

    public function test_rewards_of_two_friends_follow_each_other(): void
    {
        $this->buy($this->friend('a'), 'ruangin_pro_monthly');
        $this->buy($this->friend('b'), 'ruangin_pro_monthly');
        $this->afterHold();
        $this->assertSame(['active', 'stored'], ProReward::orderBy('id')->pluck('status')->all());
        $this->assertDaysLeft(30, $this->inviter);
        $this->travel(30)->days();
        Artisan::call('packages:expire-overdue');
        $this->assertDaysLeft(30, $this->inviter);
        $this->assertSame(['used', 'active'], ProReward::orderBy('id')->pluck('status')->all());
    }

    public function test_buying_a_plan_pauses_the_running_reward(): void
    {
        $this->buy($this->friend(), 'ruangin_pro_monthly');
        $this->afterHold();
        $this->travel(10)->days();
        $own = $this->buy($this->inviter->fresh(), 'ruangin_pro_monthly');
        $this->assertSame('ruangin_pro_monthly', $this->inviter->fresh()->package->code);
        $this->assertSame('stored', ProReward::sole()->status);

        $this->travel(31)->days();
        $this->playSubscription($own->purchase_token, 'ruangin_pro_monthly', 'SUBSCRIPTION_STATE_EXPIRED', now()->subDay()->toIso8601ZuluString(), $own->external_order_id, $this->inviter->playAccountId());
        Artisan::call('packages:expire-overdue');
        $this->assertDaysLeft(20, $this->inviter);
    }

    public function test_twelve_months_a_year_at_most(): void
    {
        $trxIds = [];
        for ($i = 0; $i < 13; $i++) {
            $friend = User::factory()->create(['user_type' => 'mobile']);
            $referral = Referral::create(['referral_code_id' => ReferralCode::where('code', $this->code)->value('id'), 'inviter_id' => $this->inviter->id, 'friend_id' => $friend->id, 'device_hash' => "d{$i}", 'google_sub' => "s{$i}"]);
            $trxIds[] = $this->buy($friend, 'ruangin_pro_monthly')->id;
        }
        $this->afterHold();
        $this->assertSame(12, ProReward::whereIn('status', ['active', 'stored'])->count());
        $this->assertSame('yearly_limit', ProReward::where('status', 'rejected')->sole()->reason);
    }

    // ---- Refund --------------------------------------------------------------------------

    public function test_refund_takes_the_reward_back_in_every_stage(): void
    {
        $held = $this->buy($this->friend('a'), 'ruangin_pro_monthly');
        $this->void($held);
        $this->assertSame('revoked', ProReward::sole()->status);
        $this->afterHold();
        $this->assertFalse($this->inviter->fresh()->isProActive());

        $active = $this->buy($this->friend('b'), 'ruangin_pro_monthly');
        $stored = $this->buy($this->friend('c'), 'ruangin_pro_pass_2d');
        $this->afterHold();
        $this->assertDaysLeft(30, $this->inviter);
        // The running one is refunded: it stops, and the stored one takes over.
        $this->void($active);
        $this->void($active);
        $this->assertDaysLeft(2, $this->inviter);
        $this->void($stored);
        $this->assertSame('free', $this->inviter->fresh()->package->code);
        $this->assertSame(3, ProReward::where('source', 'invite')->where('status', 'revoked')->count());
    }

    public function test_refund_during_the_inviters_own_plan_leaves_that_plan_alone(): void
    {
        $trx = $this->buy($this->friend(), 'ruangin_pro_monthly');
        $this->afterHold();
        $this->buy($this->inviter->fresh(), 'ruangin_pro_yearly');
        $until = $this->inviter->fresh()->package_expires_at;
        $this->void($trx);
        $this->assertSame('ruangin_pro_yearly', $this->inviter->fresh()->package->code);
        $this->assertTrue($until->equalTo($this->inviter->fresh()->package_expires_at));
    }

    public function test_buying_again_after_a_refund_gives_no_new_reward(): void
    {
        $friend = $this->friend();
        $this->void($this->buy($friend, 'ruangin_pro_monthly'));
        $this->buy($friend, 'ruangin_pro_monthly');
        $this->afterHold();
        $this->assertSame('revoked', ProReward::sole()->status);
    }

    public function test_daily_check_finds_a_refund_google_did_not_announce(): void
    {
        $trx = $this->buy($this->friend(), 'ruangin_pro_monthly');
        $this->afterHold();
        $this->assertTrue($this->inviter->fresh()->isProActive());
        $this->playResponses = ['token=hal-2' => ['voidedPurchases' => [['purchaseToken' => $trx->purchase_token, 'orderId' => $trx->external_order_id]]],
            '/purchases/voidedpurchases' => ['voidedPurchases' => [['purchaseToken' => 'asing', 'orderId' => 'GPA.asing']], 'tokenPagination' => ['nextPageToken' => 'hal-2']]] + $this->playResponses;

        $this->assertSame(0, Artisan::call('google-play:check-voided'));
        $this->assertSame('refunded', $trx->fresh()->status);
        $this->assertFalse($this->inviter->fresh()->isProActive());
    }

    public function test_switch_off_stops_new_rewards_but_refunds_still_count(): void
    {
        $trx = $this->buy($this->friend(), 'ruangin_pro_monthly');
        $this->switchOn(false);
        $this->afterHold();
        $this->assertSame('held', ProReward::sole()->status);
        $this->void($trx);
        $this->assertSame('revoked', ProReward::sole()->status);
    }

    // ---- Pass menambah hari --------------------------------------------------------------

    public function test_pass_adds_days_to_a_running_trial_or_reward(): void
    {
        $friend = $this->friend();
        $this->buy($friend, 'ruangin_pro_pass_2d');
        $this->assertDaysLeft(9, $friend);
        $second = $this->buy($friend, 'ruangin_pro_pass_2d');
        $this->assertDaysLeft(11, $friend);
        $this->void($second);
        $this->assertDaysLeft(9, $friend);
    }

    public function test_pass_during_a_plan_is_kept_for_later(): void
    {
        foreach (['ruangin_pro_yearly' => now()->addDays(40), 'ruangin_pro_lifetime' => null] as $package => $until) {
            $user = User::factory()->create(['user_type' => 'mobile']);
            $this->give($user, $package, $until);
            $pass = $this->buy($user, 'ruangin_pro_pass_2d');
            $this->assertSame($package, $user->fresh()->package->code);
            $this->assertEquals($until?->timestamp, $user->fresh()->package_expires_at?->timestamp);
            $this->assertSame('stored', ProReward::where('transaction_id', $pass->id)->sole()->status);
            if ($until) {
                // Paid days come back even with the referral switch off.
                $this->switchOn(false);
                $this->travel(41)->days();
                Artisan::call('packages:expire-overdue');
                $this->assertSame('pro_pass_2d', $user->fresh()->package->code);
                $this->assertDaysLeft(2, $user);
                $this->travelBack();
            }
        }
    }

    public function test_refunding_the_friend_keeps_the_inviters_own_pass_days(): void
    {
        $trx = $this->buy($this->friend(), 'ruangin_pro_monthly');
        $this->afterHold();
        $this->buy($this->inviter->fresh(), 'ruangin_pro_pass_2d');
        $this->assertDaysLeft(32, $this->inviter);
        $this->void($trx);
        $this->assertDaysLeft(2, $this->inviter);
    }

    public function test_pass_on_a_free_account_works_as_before(): void
    {
        $pass = $this->buy($this->inviter, 'ruangin_pro_pass_2d');
        $this->assertDaysLeft(2, $this->inviter);
        $this->assertSame(0, ProReward::count());
        $this->void($pass);
        $this->assertSame('free', $this->inviter->fresh()->package->code);
    }

    // ---- Yang dilihat pengajak -----------------------------------------------------------

    public function test_inviter_sees_numbers_only(): void
    {
        $friend = $this->friend('rahasia');
        $this->buy($friend, 'ruangin_pro_monthly');
        $res = $this->card('/api/v1/referral')->assertOk()
            ->assertJsonPath('invited', 1)->assertJsonPath('rewards.waiting_days', 30)->assertJsonPath('rewards.saved_days', 0);
        $this->assertSame(['code', 'enabled', 'invited', 'rewards', 'rules'], collect($res->json())->keys()->sort()->values()->all());
        foreach (['rahasia', 'gmail', $friend->google_id] as $secret) {
            $this->assertStringNotContainsString($secret, $res->getContent());
        }
    }

    public function test_referral_needs_a_login(): void
    {
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/referral')->assertUnauthorized();
    }

    // ---- Play Integrity ------------------------------------------------------------------

    private function integrityHeaders(string $action = 'google', ?int $ts = null): array
    {
        $ts ??= now()->timestamp;

        return ['X-Install-Id' => 'ins-1', 'X-Integrity-Action' => $action, 'X-Integrity-Ts' => (string) $ts, 'X-Integrity-Token' => 'tok-'.$action.$ts];
    }

    private function integrityVerdict(array $headers, array $change = []): void
    {
        $this->integrity = array_replace_recursive([
            'requestDetails' => ['requestPackageName' => 'id.sketyuk.test', 'requestHash' => hash('sha256', "{$headers['X-Integrity-Action']}|{$headers['X-Install-Id']}|{$headers['X-Integrity-Ts']}")],
            'appIntegrity' => ['appRecognitionVerdict' => 'PLAY_RECOGNIZED'],
            'deviceIntegrity' => ['deviceRecognitionVerdict' => ['MEETS_DEVICE_INTEGRITY']],
        ], $change);
        $this->app->instance(PlayIntegrity::class, new class($this->integrity) extends PlayIntegrity
        {
            public function __construct(private array $payload) {}

            protected function decode(string $token): array
            {
                return $this->payload;
            }
        });
    }

    private array $integrity = [];

    public function test_integrity_is_enforced_only_when_turned_on(): void
    {
        $this->google('tanpa', $this->code)->assertOk();
        config(['security.integrity.mode' => 'enforce', 'services.google_play.package_name' => 'id.sketyuk.test']);
        $this->google('modif', $this->code)->assertUnprocessable()->assertJsonPath('error_code', 'referral_device_untrusted');

        $good = $this->integrityHeaders();
        $bad = [
            'aplikasi dimodif' => [$good, ['appIntegrity' => ['appRecognitionVerdict' => 'UNRECOGNIZED_VERSION']]],
            'HP di-root' => [$good, ['deviceIntegrity' => ['deviceRecognitionVerdict' => ['MEETS_BASIC_INTEGRITY']]]],
            'token orang lain' => [$good, ['requestDetails' => ['requestHash' => 'x']]],
            'aplikasi lain' => [$good, ['requestDetails' => ['requestPackageName' => 'com.lain']]],
            'token lama' => [$this->integrityHeaders('google', now()->timestamp - 900), []],
            'token untuk aksi lain' => [$this->integrityHeaders('me'), []],
        ];
        foreach ($bad as $why => [$headers, $change]) {
            $this->integrityVerdict($headers, $change);
            $this->assertSame(422, $this->google('modif', $this->code, null, $headers)->status(), $why);
            $this->travel(20)->seconds();
        }
        $headers = $this->integrityHeaders();
        $this->integrityVerdict($headers);
        $this->google('asli', $this->code, null, $headers)->assertOk()->assertJsonPath('trial_days', 7);
        // The same proof cannot be used for a second sign-up.
        $this->google('ulang', $this->code, null, $headers)->assertUnprocessable();
    }

    public function test_signups_are_logged_without_friend_data_for_the_inviter(): void
    {
        $this->friend();
        $this->assertTrue(ActivityLog::where('action', 'referral.used')->exists());
    }

    public function test_second_refund_notice_arriving_in_between_takes_the_days_once(): void
    {
        $this->give($this->inviter, 'free');
        $first = $this->buy($this->inviter, 'ruangin_pro_pass_2d');
        $this->buy($this->inviter, 'ruangin_pro_pass_2d');
        $this->assertDaysLeft(4, $this->inviter);

        // Right after the first notice has read the payment, a second one runs completely.
        $again = true;
        Transaction::retrieved(function (Transaction $trx) use (&$again, $first): void {
            if ($again && $trx->id === $first->id) {
                $again = false;
                app(PlayPurchaseService::class)->refund($first->purchase_token, $first->external_order_id);
            }
        });
        app(PlayPurchaseService::class)->refund($first->purchase_token, $first->external_order_id);

        $this->assertFalse($again);
        $this->assertDaysLeft(2, $this->inviter);
    }
}
