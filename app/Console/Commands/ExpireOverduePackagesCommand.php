<?php

namespace App\Console\Commands;

use App\Mail\PackageExpiredMail;
use App\Models\ActivityLog;
use App\Models\Package;
use App\Models\Transaction;
use App\Models\User;
use App\Services\GooglePlay\GooglePlayClient;
use App\Services\GooglePlay\PlayPurchaseService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class ExpireOverduePackagesCommand extends Command
{
    protected $signature = 'packages:expire-overdue';

    protected $description = 'Otomatis mengembalikan user yang masa aktif paket Pro-nya sudah habis ke paket Free.';

    private GooglePlayClient $play;

    private PlayPurchaseService $purchases;

    public function handle(GooglePlayClient $play, PlayPurchaseService $purchases): int
    {
        $this->play = $play;
        $this->purchases = $purchases;

        $freePackage = Package::query()->where('code', 'free')->first();

        if (! $freePackage) {
            $this->error('Master package dengan kode "free" tidak ditemukan.');

            return self::FAILURE;
        }

        $overdueUsers = User::query()
            ->with('package')
            ->whereNotNull('package_expires_at')
            ->where('package_expires_at', '<=', now())
            ->where('package_id', '!=', $freePackage->id)
            ->get();

        $downgradedCount = 0;
        $renewedCount = 0;

        foreach ($overdueUsers as $user) {
            $previousPackage = $user->package;

            // A Play subscription may have renewed without us hearing about it (missed RTDN):
            // ask Google before taking access away.
            if ($this->renewedOnGooglePlay($user)) {
                $renewedCount++;

                continue;
            }

            // Google may just have ended it, and saved Pro days may already be running.
            $user->refresh();
            if (! $user->hasExpiredPackage()) {
                $downgradedCount++;

                continue;
            }

            $user->downgradeToFree('system_expired', 'Otomatis turun dari Pro (masa aktif habis)');
            $newPackage = $user->fresh()->package;

            ActivityLog::record(
                action: 'package.expired',
                description: "Masa aktif paket {$previousPackage?->name} milik {$user->name} habis — otomatis dikembalikan ke {$newPackage?->name}.",
                actor: null,
                subject: $user,
                properties: [
                    'previous_package' => $previousPackage?->code,
                    'new_package' => $newPackage?->code,
                ]
            );

            if ($user->email && $previousPackage && ! $newPackage?->is_pro) {
                try {
                    Mail::to($user->email)->send(new PackageExpiredMail($user, $previousPackage));
                } catch (\Throwable $e) {
                    Log::warning("Gagal mengirim email expired ke {$user->email}: {$e->getMessage()}");
                }
            }

            $downgradedCount++;
        }

        $acknowledged = $this->play->isConfigured() ? $this->purchases->acknowledgePending() : 0;

        $this->info("Selesai: {$downgradedCount} user dikembalikan ke paket Free, {$renewedCount} diperpanjang Google Play, {$acknowledged} pembelian di-acknowledge ulang.");

        return self::SUCCESS;
    }

    private function renewedOnGooglePlay(User $user): bool
    {
        if (! $this->play->isConfigured()) {
            return false;
        }

        $token = Transaction::where('user_id', $user->id)
            ->where('source', 'google_play')
            ->where('status', 'approved')
            ->where('package_id', $user->package_id)
            ->latest('approved_at')
            ->value('purchase_token');

        if (! $token) {
            return false;
        }

        try {
            $this->purchases->syncToken($token);
        } catch (\Throwable $e) {
            Log::warning("Cek perpanjangan Google Play gagal untuk user {$user->id}: {$e->getMessage()}");

            return false;
        }

        $fresh = $user->fresh();

        return $fresh->package_id === $user->package_id && $fresh->package_expires_at?->isFuture();
    }
}
