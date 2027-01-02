<?php

namespace App\Services\Referral;

use App\Models\ActivityLog;
use App\Models\AppSetting;
use App\Models\ProReward;
use App\Models\Referral;
use App\Models\ReferralCode;
use App\Models\TrialClaim;
use App\Models\User;
use App\Models\UserDevice;
use App\Services\Google\PlayIntegrity;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Invitation codes at sign-up. check() refuses a bad code before the account exists; attach()
 * runs in the same transaction as the new account and checks again what two requests could race for.
 */
class Referrals
{
    public const SWITCH = 'referral_enabled';

    /** Free Pro for a new account that used a code, instead of TrialClaim::DAYS. */
    public const FRIEND_DAYS = 7;

    public const WRONG_PER_PHONE = 5;

    /** Mobile networks share one IP between many phones, so the IP limits are loose. */
    public const WRONG_PER_IP = 30;

    public const SIGNUPS_PER_DAY = 10;

    public const SIGNUPS_PER_IP = 30;

    public function __construct(private readonly PlayIntegrity $integrity) {}

    public static function enabled(): bool
    {
        return AppSetting::getValue(self::SWITCH, '0') === '1';
    }

    public function codeFor(User $user): ReferralCode
    {
        $own = fn () => ReferralCode::where('user_id', $user->id)->first();

        try {
            return $own() ?? ReferralCode::create(['code' => ReferralCode::newCode(), 'kind' => 'user', 'user_id' => $user->id]);
        } catch (UniqueConstraintViolationException $e) {
            return $own() ?? throw $e; // two first visits at once
        }
    }

    /** @throws ReferralRejected */
    public function check(string $typed, string $googleSub, Request $request): ReferralCode
    {
        if (! self::enabled()) {
            throw new ReferralRejected('referral_off');
        }

        ['device' => $device, 'install' => $install] = UserDevice::fromRequest($request);
        if ($device === null) {
            throw new ReferralRejected('referral_device_unknown');
        }

        $guesses = ["referral-wrong:{$device}" => self::WRONG_PER_PHONE, 'referral-wrong-sub:'.$googleSub => self::WRONG_PER_PHONE, 'referral-wrong-ip:'.$request->ip() => self::WRONG_PER_IP];
        foreach ($guesses as $key => $max) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                throw new ReferralRejected('referral_too_many');
            }
        }

        $code = ReferralCode::with('owner')->where('code', ReferralCode::normalise($typed))->first();
        if ($code === null) {
            foreach (array_keys($guesses) as $key) {
                RateLimiter::hit($key, 3600);
            }
            throw new ReferralRejected('referral_not_found');
        }
        $this->assertUsable($code);

        if ($code->user_id !== null && UserDevice::where('user_id', $code->user_id)->whereIn('hash', array_filter([$device, $install]))->exists()) {
            throw new ReferralRejected('referral_own_phone');
        }
        if (TrialClaim::alreadyClaimed($googleSub, strtolower(trim((string) $request->input('device_id'))))
            || Referral::where('device_hash', $device)->orWhere('google_sub', $googleSub)->exists()) {
            throw new ReferralRejected('referral_device_used');
        }
        if (RateLimiter::tooManyAttempts('referral-signup-ip:'.$request->ip(), self::SIGNUPS_PER_IP)) {
            throw new ReferralRejected('referral_daily_limit');
        }
        if (! $this->integrity->allows($request, 'google')) {
            throw new ReferralRejected('referral_device_untrusted');
        }

        return $code;
    }

    /** Call inside the transaction that creates the account, with a code from takeSeat(). */
    public function attach(ReferralCode $code, User $friend, string $googleSub, Request $request): Referral
    {
        RateLimiter::hit('referral-signup-ip:'.$request->ip(), 86400);

        try {
            $referral = Referral::create([
                'referral_code_id' => $code->id,
                'inviter_id' => $code->user_id,
                'friend_id' => $friend->id,
                'device_hash' => UserDevice::fromRequest($request)['device'],
                'google_sub' => $googleSub,
            ]);
        } catch (UniqueConstraintViolationException) {
            throw new ReferralRejected('referral_device_used');
        }

        ActivityLog::record(
            action: 'referral.used',
            description: "{$friend->name} mendaftar dengan kode undangan {$code->code}.",
            actor: $friend,
            subject: $code,
        );

        return $referral;
    }

    /**
     * Counts one use under a row lock, so the last seat goes to one person. Must be the first query
     * of the transaction: MySQL counts from the moment of the first read, and would miss others.
     */
    public function takeSeat(ReferralCode $code): ReferralCode
    {
        $locked = ReferralCode::whereKey($code->id)->lockForUpdate()->firstOrFail();
        $this->assertUsable($locked);
        $locked->increment('uses');

        return $locked;
    }

    private function assertUsable(ReferralCode $code): void
    {
        if (! $code->isOpen()) {
            throw new ReferralRejected('referral_closed');
        }
        if ($code->isFull()) {
            throw new ReferralRejected('referral_full');
        }
        $today = now(ReferralCode::TIMEZONE)->startOfDay()->utc();
        if ($code->kind === 'user' && $code->referrals()->where('created_at', '>=', $today)->count() >= self::SIGNUPS_PER_DAY) {
            throw new ReferralRejected('referral_daily_limit');
        }
    }

    /** For the "Ajak teman" card. Numbers only: nothing that tells which friend did what. */
    public function summary(User $user): array
    {
        $days = fn (array $statuses, string $column) => (int) round(ProReward::where('user_id', $user->id)
            ->where('source', ProReward::INVITE)->whereIn('status', $statuses)->sum($column) / 86400);

        return [
            'enabled' => true,
            'code' => $this->codeFor($user)->code,
            'invited' => Referral::where('inviter_id', $user->id)->count(),
            'rewards' => [
                'waiting_days' => $days(['held'], 'seconds'),
                'saved_days' => $days(['stored'], 'seconds_left'),
                'received_days' => $days(['active', 'used'], 'seconds'),
            ],
            'rules' => [
                'friend_days' => self::FRIEND_DAYS,
                'plan_days' => ProRewards::DAYS['plan'],
                'pass_days' => ProRewards::DAYS['pass'],
                'hold_days' => ProRewards::HOLD_DAYS,
            ],
        ];
    }
}
