<?php

namespace App\Services\Referral;

use App\Models\ActivityLog;
use App\Models\Package;
use App\Models\ProReward;
use App\Models\Referral;
use App\Models\Transaction;
use App\Models\User;
use App\Models\UserDevice;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Pro days next to the normal packages: rewards for inviting friends, and a Pass bought while
 * Pro was already running. They only run on an account that would otherwise be Free.
 *
 * Running days are kept as spans of the user's package period (starts_at..ends_at), so a refund
 * takes back exactly its own unused days.
 */
class ProRewards
{
    public const PACKAGE_CODE = 'pro_reward';

    public const DAYS = ['plan' => 30, 'pass' => 2];

    public const HOLD_DAYS = 3;

    /** 12 months a year for one inviter. */
    public const YEARLY_DAYS = 360;

    private const DAY = 86400;

    private const KINDS = ['subscription' => 'plan', 'lifetime' => 'plan', 'pass' => 'pass'];

    /** Packages whose end date is ours to move; a subscription follows Google, lifetime has none. */
    private const MOVABLE = ['pro_pass_2d', self::PACKAGE_CODE];

    /** A friend paid: hold a reward for the inviter. Safe to call again for the same payment. */
    public function earn(Transaction $trx): ?ProReward
    {
        $kind = self::KINDS[$trx->package?->product_type] ?? null;
        if (! Referrals::enabled() || $kind === null || $trx->source !== 'google_play' || $trx->status !== 'approved'
            || $trx->amount_paid_idr <= 0 || $trx->external_order_id === null) {
            return null;
        }
        $referral = Referral::where('friend_id', $trx->user_id)->whereNotNull('inviter_id')->first();
        if ($referral === null || $this->paidBefore($trx, $kind)) {
            return null;
        }

        try {
            return ProReward::firstOrCreate(['referral_id' => $referral->id, 'kind' => $kind], [
                'source' => ProReward::INVITE,
                'user_id' => $referral->inviter_id,
                'transaction_id' => $trx->id,
                'status' => 'held',
                'seconds' => self::DAYS[$kind] * self::DAY,
                'seconds_left' => self::DAYS[$kind] * self::DAY,
                'available_at' => now()->addDays(self::HOLD_DAYS),
            ]);
        } catch (UniqueConstraintViolationException) {
            return null; // the app and Google's notification arrived together
        }
    }

    /** Renewals, and everything after the first real payment of this kind (refunded ones included). */
    private function paidBefore(Transaction $trx, string $kind): bool
    {
        return Transaction::where('user_id', $trx->user_id)->where('id', '<', $trx->id)
            ->where('source', 'google_play')->whereIn('status', ['approved', 'refunded'])
            ->where(fn ($q) => $q
                ->where('purchase_token', $trx->purchase_token)
                ->orWhere(fn ($q) => $q->where('amount_paid_idr', '>', 0)
                    ->whereHas('package', fn ($p) => $p->whereIn('product_type', array_keys(self::KINDS, $kind, true)))))
            ->exists();
    }

    /** End of the hold. $paid is Google's fresh answer about the friend's payment. */
    public function release(ProReward $reward, bool $paid): void
    {
        DB::transaction(function () use ($reward, $paid): void {
            $inviter = User::withTrashed()->whereKey($reward->user_id)->lockForUpdate()->first();
            $reward = ProReward::with(['referral.friend', 'transaction'])->whereKey($reward->id)->lockForUpdate()->first();
            if ($reward?->status !== 'held') {
                return;
            }
            $friend = $reward->referral?->friend;
            $reason = match (true) {
                ! $paid || $reward->transaction->status !== 'approved' => 'not_paid',
                $inviter === null || $inviter->trashed() => 'inviter_deleted',
                $friend === null || $friend->trashed() => 'friend_deleted',
                $this->samePhone($inviter, $friend) => 'same_phone',
                (bool) $inviter->effectivePackage()?->isLifetime() => 'lifetime',
                $this->releasedThisYear($inviter) + $reward->seconds > self::YEARLY_DAYS * self::DAY => 'yearly_limit',
                default => null,
            };
            $reward->update(['status' => $reason ? 'rejected' : 'stored', 'reason' => $reason, 'released_at' => now()]);
            ActivityLog::record(
                action: $reason ? 'referral.reward_rejected' : 'referral.reward_ready',
                description: "Hadiah ajak teman #{$reward->id} ".($reason ? "ditolak ({$reason})." : 'lolos pengecekan.'),
                subject: $inviter,
                properties: ['reward_id' => $reward->id, 'reason' => $reason],
            );
        }, attempts: 3);
    }

    private function samePhone(User $a, User $b): bool
    {
        return UserDevice::where('user_id', $a->id)->whereIn('hash', UserDevice::where('user_id', $b->id)->select('hash'))->exists();
    }

    private function releasedThisYear(User $inviter): int
    {
        return (int) ProReward::where('user_id', $inviter->id)->where('source', ProReward::INVITE)
            ->whereIn('status', ['stored', 'active', 'used'])->where('released_at', '>', now()->subYear())->sum('seconds');
    }

    /** Starts the next saved days on an account without Pro. Bought passes go first. */
    public function activateNext(User $user): ?ProReward
    {
        if (ProReward::where('user_id', $user->id)->whereIn('status', ['stored', 'active'])->doesntExist()) {
            return null;
        }

        return DB::transaction(function () use ($user): ?ProReward {
            $user = User::with('package')->whereKey($user->id)->lockForUpdate()->first();
            if ($user === null || ! $user->is_active || $user->package?->is_pro) {
                return null; // an expired Pro package is first ended by packages:expire-overdue
            }
            ProReward::where('user_id', $user->id)->where('status', 'active')->update(['status' => 'used', 'seconds_left' => 0]);

            $next = ProReward::where('user_id', $user->id)->where('status', 'stored')
                ->when(! Referrals::enabled(), fn ($q) => $q->where('source', ProReward::OWN))
                ->orderByRaw('case when source = ? then 0 else 1 end', [ProReward::OWN])->orderBy('id')->first();
            $own = $next?->source === ProReward::OWN;
            $package = $next ? Package::where('code', $own ? 'pro_pass_2d' : self::PACKAGE_CODE)->first() : null;
            if ($package === null) {
                return null;
            }

            $ends = now()->addSeconds($next->seconds_left);
            $user->assignPackageManually(
                newPackage: $package, amountPaidIdr: 0, paymentMethod: $own ? 'google_play' : 'referral_reward',
                notes: $own ? 'Sisa hari Pass yang dibeli saat Pro masih jalan' : 'Hadiah ajak teman',
                customExpiresAt: $ends, sendMail: false,
            );
            // Not a purchase that runs out: no "segera habis" email.
            $user->forceFill(['package_expiry_reminded_at' => now()])->saveQuietly();
            $next->update(['status' => 'active', 'starts_at' => now(), 'ends_at' => $ends]);

            return $next;
        }, attempts: 3);
    }

    /** Another package replaces the running days: what is left is saved for later. */
    public function pause(User $user, Package $newPackage): void
    {
        foreach (ProReward::where('user_id', $user->id)->where('status', 'active')->get() as $reward) {
            $left = $reward->unusedSeconds();
            $reward->update(match (true) {
                $left <= 0 => ['status' => 'used', 'seconds_left' => 0],
                // An admin put the account back to Free on purpose.
                ! $newPackage->is_pro => ['status' => 'revoked', 'reason' => 'admin', 'seconds_left' => 0],
                default => ['status' => 'stored', 'seconds_left' => $left, 'starts_at' => null, 'ends_at' => null],
            });
        }
    }

    /**
     * A Pass bought while Pro is running adds its days instead of replacing the package: at once
     * behind a pass, trial or reward; after the plan for a subscription or lifetime.
     */
    public function addPass(User $user, Package $pass, Transaction $trx): void
    {
        $seconds = (int) $pass->duration_days * self::DAY;
        $row = ['source' => ProReward::OWN, 'kind' => 'pass', 'user_id' => $user->id, 'transaction_id' => $trx->id, 'seconds' => $seconds, 'seconds_left' => $seconds, 'released_at' => now()];

        if (! $this->movable($user)) {
            ProReward::create($row + ['status' => 'stored']);

            return;
        }
        $starts = $user->package_expires_at->copy();
        $ends = $starts->copy()->addSeconds($seconds);
        ProReward::create($row + ['status' => 'active', 'starts_at' => $starts, 'ends_at' => $ends]);
        $user->update(['package_expires_at' => $ends, 'package_expiry_reminded_at' => null]);
        $trx->update(['expires_at' => $ends]);
    }

    /** The payment behind a reward was refunded, at any time. */
    public function revoke(Transaction $trx): void
    {
        foreach (ProReward::where('transaction_id', $trx->id)->pluck('user_id', 'id') as $id => $userId) {
            // Account first, then the reward: the same order as release(), so they cannot block each other.
            User::withTrashed()->whereKey($userId)->lockForUpdate()->first();
            $reward = ProReward::whereKey($id)->lockForUpdate()->first();
            if ($reward !== null && ! in_array($reward->status, ['rejected', 'revoked'], true)) {
                $this->revokeReward($reward, $trx);
            }
        }
    }

    private function revokeReward(ProReward $reward, Transaction $trx): void
    {
        $left = $reward->status === 'active' ? $reward->unusedSeconds() : 0;
        $after = $reward->ends_at;
        $reward->update(['status' => 'revoked', 'reason' => 'refunded', 'seconds_left' => 0]);
        if ($left > 0) {
            $this->removeDays($reward->user, $left, $after, 'Hari Pro dicabut: pembayarannya di-refund.');
        }
        ActivityLog::record(
            action: 'referral.reward_revoked',
            description: "Hari Pro tambahan #{$reward->id} dicabut karena pembayaran {$trx->code} di-refund.",
            subject: $reward->user,
            properties: ['reward_id' => $reward->id, 'unused_days' => round($left / self::DAY, 1)],
        );
    }

    /** Refund of a Pass: its unused days go, days from anything else stay. */
    public function refundPass(Transaction $trx): void
    {
        $left = $trx->expires_at ? (int) now()->diffInSeconds($trx->expires_at, false) : 0;
        $left = min($left, (int) $trx->package->duration_days * self::DAY);
        if ($left > 0 && $trx->user) {
            $this->removeDays($trx->user, $left, $trx->expires_at, "Pembelian Google Play {$trx->external_order_id} di-refund.");
        }
    }

    private function removeDays(User $user, int $seconds, CarbonInterface $after, string $note): void
    {
        $user = User::with('package')->whereKey($user->id)->lockForUpdate()->first();
        if ($user === null || ! $this->movable($user)) {
            return;
        }
        foreach (ProReward::where('user_id', $user->id)->where('status', 'active')->where('starts_at', '>=', $after)->lockForUpdate()->get() as $later) {
            $later->update(['starts_at' => $later->starts_at->copy()->subSeconds($seconds), 'ends_at' => $later->ends_at->copy()->subSeconds($seconds)]);
        }
        $ends = $user->package_expires_at->copy()->subSeconds($seconds);
        if ($ends->lte(now()->addSeconds(5))) {
            $user->downgradeToFree('google_play_refund', $note);
        } else {
            $user->update(['package_expires_at' => $ends]);
        }
    }

    private function movable(User $user): bool
    {
        return in_array($user->package?->code, self::MOVABLE, true) && (bool) $user->package_expires_at?->isFuture();
    }
}
