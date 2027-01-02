<?php

namespace App\Services\GooglePlay;

use App\Models\ActivityLog;
use App\Models\Package;
use App\Models\ProReward;
use App\Models\Transaction;
use App\Models\User;
use App\Services\FounderSlots;
use App\Services\Referral\ProRewards;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Turns Google Play purchases into transactions and package access.
 *
 *   redeem()      the app just bought (or restores) something → verify, record, activate
 *   syncToken()   Play told us something changed (RTDN) or the cron double-checks → re-read state
 *   refund()      Play voided a purchase → mark refunded, take access away
 *
 * One transaction row per Play order: a subscription renewal is a new order on the same token.
 */
class PlayPurchaseService
{
    public function __construct(
        private readonly GooglePlayClient $play,
        private readonly ProRewards $rewards,
    ) {}

    public function redeem(User $user, string $productId, string $token): Transaction
    {
        $package = $this->packageFor($productId)
            ?? throw new PlayPurchaseException('Produk tidak dikenal. Pastikan store_product_id paket sama dengan ID produk di Play Console.');

        $owner = Transaction::where('purchase_token', $token)->value('user_id');
        if ($owner && $owner !== $user->id) {
            throw new PlayPurchaseException('Pembelian ini sudah terhubung ke akun SketYuk! lain.', 409);
        }

        // Lifetime Founder is closed once the slots are gone. A token we already know
        // (restore, pending payment finishing) still goes through.
        if ($package->code === FounderSlots::PACKAGE_CODE && $owner === null && FounderSlots::soldOut()) {
            throw new PlayPurchaseException('Slot Founder sudah habis.', 409);
        }

        $purchase = $this->fetch($package, $productId, $token);

        if ($purchase->accountId !== null && ! hash_equals($user->playAccountId(), $purchase->accountId)) {
            throw new PlayPurchaseException('Pembelian ini dibuat dari akun SketYuk! lain.', 403);
        }
        // A token not yet linked to this account must carry its obfuscatedExternalAccountId,
        // otherwise a leaked token could be redeemed by any account.
        if ($purchase->accountId === null && $owner === null && config('services.google_play.require_account_id', true)) {
            throw new PlayPurchaseException('Pembelian ini tidak terikat ke akun SketYuk! ini. Perbarui aplikasi lalu coba lagi.', 403);
        }
        if ($purchase->state === PlayPurchase::CANCELED) {
            throw new PlayPurchaseException('Pembelian dibatalkan atau tidak selesai di Google Play.');
        }

        return $this->apply($user, $this->packageFor($purchase->productId) ?? $package, $purchase)
            ?? throw new PlayPurchaseException('Langganan ini sudah tidak aktif di Google Play.');
    }

    /** Re-read a token we already know (RTDN, cron). Unknown tokens wait for the app to redeem them. */
    public function syncToken(string $token): ?Transaction
    {
        $known = Transaction::with(['user', 'package'])->where('purchase_token', $token)->latest('id')->first();
        if (! $known?->user || ! $known->package) {
            return null;
        }

        $purchase = $this->fetch($known->package, (string) $known->store_product_id, $token);

        return $this->apply($known->user, $this->packageFor($purchase->productId) ?? $known->package, $purchase);
    }

    /** Voided purchase (refund, chargeback, revoke). */
    public function refund(string $token, ?string $orderId = null): int
    {
        $rows = Transaction::with(['user', 'package'])
            ->where('purchase_token', $token)
            ->where('status', 'approved')
            ->when($orderId, fn ($q) => $q->where('external_order_id', $orderId))
            ->get();

        $done = 0;
        foreach ($rows as $row) {
            DB::transaction(function () use ($row, &$done): void {
                // Google sends the same refund more than once, sometimes at the same moment.
                // The lock comes first: MySQL then shows what the other one already saved.
                User::withTrashed()->whereKey($row->user_id)->lockForUpdate()->first();
                $trx = Transaction::with(['user', 'package'])->whereKey($row->id)->lockForUpdate()->first();
                if ($trx?->status !== 'approved') {
                    return;
                }
                $wasCurrent = $this->isCurrentGrant($trx);
                $trx->update(['status' => 'refunded', 'refunded_at' => now()]);

                $this->rewards->revoke($trx);
                if ($trx->package?->product_type === 'pass') {
                    // A Pass that was added to running days has its own reward row, handled above.
                    if (ProReward::where('transaction_id', $trx->id)->where('source', ProReward::OWN)->doesntExist()) {
                        $this->rewards->refundPass($trx);
                    }
                } elseif ($trx->user && $wasCurrent) {
                    $trx->user->downgradeToFree('google_play_refund', "Pembelian Google Play {$trx->external_order_id} di-refund.");
                }

                ActivityLog::record(
                    action: 'payment.google_play_refunded',
                    description: "Transaksi {$trx->code} di-refund oleh Google Play.",
                    subject: $trx,
                    properties: ['order_id' => $trx->external_order_id],
                );
                $done++;
            }, attempts: 3);
        }

        return $done;
    }

    /**
     * Asks Google whether this payment is real money that stayed paid. Null = no clear answer
     * yet (network, missing permission, refund being handled): ask again later.
     */
    public function stillPaid(Transaction $trx): ?bool
    {
        try {
            $purchase = $this->fetch($trx->package, (string) $trx->store_product_id, (string) $trx->purchase_token);
            if ($purchase->isTest || $purchase->isFree || in_array($purchase->state, [PlayPurchase::REVOKED, PlayPurchase::CANCELED], true)) {
                return false;
            }
            $order = $this->play->getOrder((string) $trx->external_order_id);
        } catch (PlayPurchaseException) {
            return false;
        } catch (\Throwable $e) {
            Log::warning("Cek ulang pembayaran {$trx->code} ke Google Play gagal: {$e->getMessage()}");

            return null;
        }

        return match ($order['state'] ?? null) {
            'PROCESSED' => isset($order['total'])
                ? (int) ($order['total']['units'] ?? 0) > 0 || (int) ($order['total']['nanos'] ?? 0) > 0
                : null,
            'CANCELED', 'REFUNDED', 'PARTIALLY_REFUNDED' => false,
            default => null,
        };
    }

    /** Retry acknowledgements that failed earlier (Play refunds anything unacknowledged after 3 days). */
    public function acknowledgePending(): int
    {
        $done = 0;
        Transaction::where('source', 'google_play')->where('status', 'approved')
            ->whereNull('acknowledged_at')->whereNotNull('purchase_token')
            ->each(function (Transaction $trx) use (&$done): void {
                $done += (int) $this->acknowledge($trx, $trx->package);
            });

        return $done;
    }

    private function apply(User $user, Package $package, PlayPurchase $purchase): ?Transaction
    {
        return match ($purchase->state) {
            PlayPurchase::PENDING => $this->recordPending($user, $package, $purchase),
            PlayPurchase::ENTITLED => $this->grant($user, $package, $purchase),
            PlayPurchase::REVOKED => $this->revoke($purchase),
            PlayPurchase::CANCELED => $this->closePending($purchase),
            default => $this->end($user, $purchase),
        };
    }

    private function grant(User $user, Package $package, PlayPurchase $purchase): Transaction
    {
        $existing = $purchase->orderId
            ? Transaction::where('external_order_id', $purchase->orderId)->first()
            : Transaction::where('purchase_token', $purchase->token)->where('status', 'approved')->latest('id')->first();

        if ($existing?->status === 'refunded') {
            return $existing;
        }

        if ($existing?->status === 'approved') {
            // Same order seen again (restore, duplicate RTDN): keep the period in step with Play.
            if ($purchase->expiresAt && ! $existing->expires_at?->equalTo($purchase->expiresAt)) {
                $existing->update(['expires_at' => $purchase->expiresAt]);
                if ($this->isCurrentGrant($existing)) {
                    $user->update(['package_expires_at' => $purchase->expiresAt, 'package_expiry_reminded_at' => null]);
                }
            }
            // "Restore" also gives a permanent unlock back to an account that fell to Free.
            if ($package->product_type === 'one_time_unlock' && $user->package?->code === 'free') {
                $user->downgradeToFree('google_play', 'Paket sekali bayar dipulihkan.');
            }
            $this->acknowledge($existing, $package, $purchase);

            return $existing;
        }

        try {
            $trx = DB::transaction(function () use ($user, $package, $purchase, $existing): Transaction {
                User::whereKey($user->id)->lockForUpdate()->first();
                $user->refresh();
                $amount = $purchase->isTest || $purchase->isFree ? 0 : (int) $package->price_idr;
                $trx = $existing
                    ?? Transaction::where('purchase_token', $purchase->token)->where('status', 'pending')->first()
                    ?? new Transaction(['requested_at' => $purchase->purchasedAt]);

                $isRenewal = Transaction::where('purchase_token', $purchase->token)->where('status', 'approved')->exists();
                $approvedAt = $isRenewal || $purchase->isSubscription ? now() : $purchase->purchasedAt;

                // A one-time unlock bought by an active Pro user must not replace their Pro package.
                $history = null;
                $addsDays = $package->product_type === 'pass' && $user->isProActive();
                if (! $addsDays && ($package->is_pro || ! $user->isProActive())) {
                    $history = $user->assignPackageManually(
                        newPackage: $package,
                        amountPaidIdr: $amount,
                        paymentMethod: 'google_play',
                        notes: "Google Play {$purchase->orderId}".($purchase->isTest ? ' (TEST)' : ''),
                        customExpiresAt: $purchase->expiresAt,
                    );
                }

                $trx->fill([
                    'user_id' => $user->id,
                    'package_id' => $package->id,
                    'package_history_id' => $history?->id,
                    'source' => 'google_play',
                    'status' => 'approved',
                    'amount_idr' => (int) $package->price_idr,
                    'amount_paid_idr' => $amount,
                    'payment_method' => 'google_play',
                    'purchase_token' => $purchase->token,
                    'external_order_id' => $purchase->orderId,
                    'store_product_id' => $purchase->productId,
                    'approved_at' => $approvedAt,
                    'expires_at' => $purchase->expiresAt ?? $history?->expires_at,
                    'notes' => $purchase->isTest ? 'Pembelian tester (license testing) — tidak dihitung pendapatan.'
                        : ($purchase->isFree ? 'Gratis dari Google (kode promo / masa coba) — tidak dihitung pendapatan.' : ($isRenewal ? 'Perpanjangan otomatis' : null)),
                ])->save();

                if ($addsDays) {
                    $this->rewards->addPass($user, $package, $trx);
                }

                return $trx;
            });
        } catch (UniqueConstraintViolationException) {
            // The app and an RTDN raced on the same order; the other one recorded it.
            return Transaction::where('external_order_id', $purchase->orderId)->firstOrFail();
        }

        ActivityLog::record(
            action: 'payment.google_play_approved',
            description: "{$user->name} membeli {$package->name} via Google Play ({$trx->code}).",
            actor: $user,
            subject: $trx,
            properties: ['order_id' => $purchase->orderId, 'test' => $purchase->isTest],
        );

        try {
            $this->rewards->earn($trx->setRelation('package', $package));
        } catch (\Throwable $e) {
            report($e); // never in the way of a paid purchase; referrals:process picks it up
        }

        $this->acknowledge($trx, $package, $purchase);

        return $trx;
    }

    private function revoke(PlayPurchase $purchase): ?Transaction
    {
        $this->refund($purchase->token);

        return null;
    }

    private function recordPending(User $user, Package $package, PlayPurchase $purchase): Transaction
    {
        return Transaction::firstOrCreate(
            ['purchase_token' => $purchase->token, 'status' => 'pending'],
            [
                'user_id' => $user->id,
                'package_id' => $package->id,
                'source' => 'google_play',
                'amount_idr' => (int) $package->price_idr,
                'payment_method' => 'google_play',
                'store_product_id' => $purchase->productId,
                'requested_at' => $purchase->purchasedAt,
                'notes' => 'Menunggu pembayaran selesai di Google Play.',
            ],
        );
    }

    private function closePending(PlayPurchase $purchase): ?Transaction
    {
        Transaction::where('purchase_token', $purchase->token)->where('status', 'pending')
            ->update(['status' => 'rejected', 'rejected_at' => now(), 'notes' => 'Pembayaran dibatalkan di Google Play.']);

        return null;
    }

    /** Subscription expired / on hold / paused: access stops now, the payment itself stands. */
    private function end(User $user, PlayPurchase $purchase): ?Transaction
    {
        $latest = Transaction::where('purchase_token', $purchase->token)->where('status', 'approved')->latest('id')->first();

        if ($latest && $this->isCurrentGrant($latest)) {
            $user->downgradeToFree('google_play_expired', 'Langganan Google Play berakhir / ditangguhkan.');
        }

        return null;
    }

    /** Is this transaction what gives the user their current package? */
    private function isCurrentGrant(Transaction $trx): bool
    {
        $user = $trx->user()->first();
        if (! $user || $user->package_id !== $trx->package_id) {
            return false;
        }

        $latest = Transaction::where('user_id', $user->id)->where('package_id', $trx->package_id)
            ->where('status', 'approved')->latest('approved_at')->latest('id')->first();

        return $latest?->purchase_token === $trx->purchase_token;
    }

    private function acknowledge(Transaction $trx, ?Package $package, ?PlayPurchase $purchase = null): bool
    {
        if ($trx->acknowledged_at || ! $trx->purchase_token || ! $package) {
            return false;
        }
        if ($purchase?->acknowledged && $package->product_type !== 'pass') {
            $trx->update(['acknowledged_at' => now()]);

            return true;
        }

        try {
            $productId = (string) ($trx->store_product_id ?? $package->store_product_id);
            match (true) {
                $package->product_type === 'subscription' => $this->play->acknowledgeSubscription($productId, $trx->purchase_token),
                $package->product_type === 'pass' => $this->play->consumeProduct($productId, $trx->purchase_token),
                default => $this->play->acknowledgeProduct($productId, $trx->purchase_token),
            };
            $trx->update(['acknowledged_at' => now()]);

            return true;
        } catch (\Throwable $e) {
            Log::warning("Gagal acknowledge Google Play {$trx->code}: {$e->getMessage()}");

            return false;
        }
    }

    private function fetch(Package $package, string $productId, string $token): PlayPurchase
    {
        try {
            return $package->product_type === 'subscription'
                ? PlayPurchase::fromSubscription($token, $this->play->getSubscription($token))
                : PlayPurchase::fromProduct($productId ?: (string) $package->store_product_id, $token, $this->play->getProductPurchase($productId ?: (string) $package->store_product_id, $token));
        } catch (RequestException $e) {
            if (in_array($e->response->status(), [400, 404, 410], true)) {
                throw new PlayPurchaseException('Token pembelian tidak valid menurut Google Play.');
            }
            throw $e;
        }
    }

    private function packageFor(string $productId): ?Package
    {
        return $productId === '' ? null : Package::where('store_product_id', $productId)->first();
    }
}
