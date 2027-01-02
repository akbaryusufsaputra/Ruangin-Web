<?php

namespace App\Services\GooglePlay;

use Carbon\CarbonImmutable;

/** A Play purchase normalised from either the products (v1) or subscriptionsv2 API. */
final class PlayPurchase
{
    public const ENTITLED = 'entitled';   // paid, access granted (incl. canceled-but-not-yet-expired, grace period)

    public const PENDING = 'pending';     // payment not completed yet (e.g. cash at a convenience store)

    public const ENDED = 'ended';         // expired / on hold / paused: access stops, no refund

    public const REVOKED = 'revoked';     // refunded or revoked: access stops, money returned

    public const CANCELED = 'canceled';   // one-time purchase that never completed

    public function __construct(
        public readonly string $token,
        public readonly string $productId,
        public readonly bool $isSubscription,
        public readonly string $state,
        public readonly ?string $orderId,
        public readonly CarbonImmutable $purchasedAt,
        public readonly ?CarbonImmutable $expiresAt,
        public readonly bool $acknowledged,
        public readonly ?string $accountId,
        public readonly bool $isTest,
        public readonly ?string $linkedToken = null,
        /** Nothing was charged: promo code, rewarded ad or free trial. */
        public readonly bool $isFree = false,
    ) {}

    public static function fromProduct(string $productId, string $token, array $data): self
    {
        $state = match ((int) ($data['purchaseState'] ?? -1)) {
            0 => self::ENTITLED,
            2 => self::PENDING,
            default => self::CANCELED,
        };

        return new self(
            token: $token,
            productId: $data['productId'] ?? $productId,
            isSubscription: false,
            state: $state,
            orderId: $data['orderId'] ?? null,
            purchasedAt: isset($data['purchaseTimeMillis'])
                ? CarbonImmutable::createFromTimestampMs((int) $data['purchaseTimeMillis'])
                : CarbonImmutable::now(),
            expiresAt: null,
            acknowledged: (int) ($data['acknowledgementState'] ?? 0) === 1,
            accountId: $data['obfuscatedExternalAccountId'] ?? null,
            isTest: array_key_exists('purchaseType', $data) && (int) $data['purchaseType'] === 0,
            isFree: in_array((int) ($data['purchaseType'] ?? -1), [1, 2], true),
        );
    }

    public static function fromSubscription(string $token, array $data): self
    {
        $line = collect($data['lineItems'] ?? [])->sortByDesc('expiryTime')->first() ?? [];
        $expiresAt = isset($line['expiryTime']) ? CarbonImmutable::parse($line['expiryTime']) : null;

        $state = match ($data['subscriptionState'] ?? '') {
            'SUBSCRIPTION_STATE_ACTIVE', 'SUBSCRIPTION_STATE_IN_GRACE_PERIOD' => self::ENTITLED,
            // Canceled = auto-renew off; the paid period still runs until expiryTime.
            'SUBSCRIPTION_STATE_CANCELED' => $expiresAt?->isFuture() ? self::ENTITLED : self::ENDED,
            'SUBSCRIPTION_STATE_PENDING' => self::PENDING,
            'SUBSCRIPTION_STATE_REVOKED' => self::REVOKED,
            default => self::ENDED, // ON_HOLD, PAUSED, EXPIRED, PENDING_PURCHASE_CANCELED
        };

        return new self(
            token: $token,
            productId: (string) ($line['productId'] ?? ''),
            isSubscription: true,
            state: $state,
            orderId: $data['latestOrderId'] ?? null,
            purchasedAt: isset($data['startTime']) ? CarbonImmutable::parse($data['startTime']) : CarbonImmutable::now(),
            expiresAt: $expiresAt,
            acknowledged: ($data['acknowledgementState'] ?? '') === 'ACKNOWLEDGEMENT_STATE_ACKNOWLEDGED',
            accountId: $data['externalAccountIdentifiers']['obfuscatedExternalAccountId'] ?? null,
            isTest: isset($data['testPurchase']),
            linkedToken: $data['linkedPurchaseToken'] ?? null,
            // A promo code covers the first order only; renewals ("GPA.1234..0") are charged.
            isFree: isset($line['offerPhase']['freeTrial'])
                || (isset($line['signupPromotion']) && ! str_contains((string) ($data['latestOrderId'] ?? ''), '..')),
        );
    }
}
