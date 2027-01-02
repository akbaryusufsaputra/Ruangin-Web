<?php

namespace App\Console\Commands;

use App\Models\ProReward;
use App\Models\Referral;
use App\Models\Transaction;
use App\Services\GooglePlay\GooglePlayClient;
use App\Services\GooglePlay\PlayPurchaseService;
use App\Services\Referral\ProRewards;
use App\Services\Referral\Referrals;
use Illuminate\Console\Command;

class ProcessReferralsCommand extends Command
{
    protected $signature = 'referrals:process';

    protected $description = 'Mengecek hadiah ajak teman yang masa tahannya selesai dan menyalakan hari Pro yang tersimpan.';

    public function handle(GooglePlayClient $play, PlayPurchaseService $purchases, ProRewards $rewards): int
    {
        $released = 0;
        if (Referrals::enabled() && $play->isConfigured()) {
            // Payments whose reward was not written (the server stopped right after the purchase).
            Transaction::with('package')->where('source', 'google_play')->where('status', 'approved')
                ->where('amount_paid_idr', '>', 0)->where('approved_at', '>', now()->subDays(10))
                ->whereIn('user_id', Referral::whereNotNull('inviter_id')->select('friend_id'))
                ->whereNotIn('id', ProReward::where('source', ProReward::INVITE)->select('transaction_id'))
                ->orderBy('id')->each(fn (Transaction $trx) => $rewards->earn($trx));

            foreach (ProReward::with('transaction.package')->where('status', 'held')->where('available_at', '<=', now())->orderBy('id')->get() as $reward) {
                $paid = $purchases->stillPaid($reward->transaction);
                if ($paid === null) {
                    continue; // Google gave no clear answer: ask again next time
                }
                $rewards->release($reward, $paid);
                $released++;
            }
        }

        $started = 0;
        ProReward::with('user')->whereIn('status', ['stored', 'active'])->orderBy('id')->get()->unique('user_id')
            ->each(function (ProReward $reward) use ($rewards, &$started): void {
                $started += (int) ($reward->user !== null && $rewards->activateNext($reward->user) !== null);
            });

        $this->info("Selesai: {$released} hadiah dicek, {$started} mulai jalan.");

        return self::SUCCESS;
    }
}
