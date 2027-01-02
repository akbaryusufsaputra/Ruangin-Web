<?php

namespace App\Console\Commands;

use App\Models\ProReward;
use App\Services\GooglePlay\GooglePlayClient;
use App\Services\GooglePlay\PlayPurchaseService;
use App\Services\Referral\Referrals;
use Illuminate\Console\Command;

class CheckVoidedPurchasesCommand extends Command
{
    protected $signature = 'google-play:check-voided';

    protected $description = 'Mencocokkan daftar refund Google Play 30 hari terakhir, kalau-kalau ada pemberitahuan yang tidak sampai.';

    public function handle(GooglePlayClient $play, PlayPurchaseService $purchases): int
    {
        if (! $play->isConfigured() || (! Referrals::enabled() && ProReward::doesntExist())) {
            return self::SUCCESS;
        }

        $found = 0;
        $page = null;
        do {
            $res = $play->voidedPurchases(now()->subDays(29)->getTimestampMs(), $page);
            foreach ($res['voidedPurchases'] ?? [] as $void) {
                if (! empty($void['purchaseToken'])) {
                    $found += $purchases->refund((string) $void['purchaseToken'], $void['orderId'] ?? null);
                }
            }
            $page = $res['tokenPagination']['nextPageToken'] ?? null;
        } while ($page);

        $this->info("Selesai: {$found} refund baru ditemukan.");

        return self::SUCCESS;
    }
}
