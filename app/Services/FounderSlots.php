<?php

namespace App\Services;

use App\Models\AppSetting;
use App\Models\Transaction;

/**
 * "Lifetime Founder": ruangin_pro_lifetime sells a limited number of slots (AppSetting
 * founder_quota, default 250). A slot is taken by a paid, still-approved Google Play
 * purchase; admin-assigned Lifetime, license-test purchases and refunds do not count.
 */
class FounderSlots
{
    public const PACKAGE_CODE = 'ruangin_pro_lifetime';

    public const DEFAULT_QUOTA = 250;

    public static function quota(): int
    {
        return max(0, (int) AppSetting::getValue('founder_quota', (string) self::DEFAULT_QUOTA));
    }

    public static function sold(): int
    {
        return Transaction::revenue()
            ->where('source', 'google_play')
            ->whereHas('package', fn ($q) => $q->where('code', self::PACKAGE_CODE))
            ->distinct()
            ->count('purchase_token');
    }

    /** @return array{quota: int, sold: int, remaining: int, sold_out: bool} */
    public static function status(): array
    {
        $quota = self::quota();
        $sold = self::sold();
        $remaining = max(0, $quota - $sold);

        return ['quota' => $quota, 'sold' => $sold, 'remaining' => $remaining, 'sold_out' => $remaining === 0];
    }

    public static function soldOut(): bool
    {
        return self::status()['sold_out'];
    }
}
