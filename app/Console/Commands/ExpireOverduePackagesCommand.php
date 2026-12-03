<?php

namespace App\Console\Commands;

use App\Mail\PackageExpiredMail;
use App\Models\ActivityLog;
use App\Models\Package;
use App\Models\PackageHistory;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class ExpireOverduePackagesCommand extends Command
{
    protected $signature = 'packages:expire-overdue';

    protected $description = 'Otomatis mengembalikan user yang masa aktif paket Pro-nya sudah habis ke paket Free.';

    public function handle(): int
    {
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

        foreach ($overdueUsers as $user) {
            $previousPackage = $user->package;

            $user->update([
                'package_id' => $freePackage->id,
                'package_started_at' => now(),
                'package_expires_at' => null,
                'package_expiry_reminded_at' => null,
                'package_note' => 'Otomatis kembali ke Free (masa aktif habis)',
            ]);

            PackageHistory::create([
                'user_id' => $user->id,
                'from_package_id' => $previousPackage?->id,
                'to_package_id' => $freePackage->id,
                'changed_by' => null,
                'amount_paid_idr' => 0,
                'payment_method' => 'system_expired',
                'started_at' => now(),
                'expires_at' => null,
                'notes' => 'Auto-downgrade oleh cron karena masa aktif berakhir.',
            ]);

            ActivityLog::record(
                action: 'package.expired',
                description: "Masa aktif paket {$previousPackage?->name} milik {$user->name} habis — otomatis dikembalikan ke Free.",
                actor: null,
                subject: $user,
                properties: [
                    'previous_package' => $previousPackage?->code,
                    'new_package' => $freePackage->code,
                ]
            );

            if ($user->email && $previousPackage) {
                try {
                    Mail::to($user->email)->send(new PackageExpiredMail($user, $previousPackage));
                } catch (\Throwable $e) {
                    Log::warning("Gagal mengirim email expired ke {$user->email}: {$e->getMessage()}");
                }
            }

            $downgradedCount++;
        }

        $this->info("Selesai: {$downgradedCount} user dikembalikan ke paket Free.");

        return self::SUCCESS;
    }
}
