<?php

namespace App\Console\Commands;

use App\Mail\PackageExpiringSoonMail;
use App\Models\ActivityLog;
use App\Models\TrialClaim;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class RemindExpiringPackagesCommand extends Command
{
    protected $signature = 'packages:remind-expiring {--days=3 : Jumlah hari sebelum expired untuk dikirim pengingat}';

    protected $description = 'Mengirim email pengingat H-3 ke user yang masa aktif paket Pro-nya akan segera habis.';

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $now = now();
        $threshold = $now->copy()->addDays($days);

        $users = User::query()
            ->with('package')
            ->where('is_active', true)
            ->whereNotNull('package_expires_at')
            ->whereNull('package_expiry_reminded_at')
            ->whereBetween('package_expires_at', [$now, $threshold])
            ->whereHas('package', fn ($q) => $q->where('is_pro', true))
            // The free sign-up trial lasts 2 days; a reminder right after sign-up is noise.
            ->whereNot(fn ($q) => $q
                ->whereHas('package', fn ($p) => $p->where('code', TrialClaim::PACKAGE_CODE))
                ->whereIn('id', TrialClaim::query()->whereNotNull('user_id')->select('user_id')))
            ->get();

        $sentCount = 0;

        foreach ($users as $user) {
            $package = $user->package;
            if (! $package || ! $user->email) {
                continue;
            }

            $daysRemaining = max(1, (int) ceil($now->diffInHours($user->package_expires_at) / 24));

            try {
                Mail::to($user->email)->send(new PackageExpiringSoonMail($user, $package, $daysRemaining));

                $user->forceFill(['package_expiry_reminded_at' => now()])->saveQuietly();

                ActivityLog::record(
                    action: 'package.expiry_reminded',
                    description: "Pengingat H-{$daysRemaining} terkirim ke {$user->name} ({$user->email}) untuk paket {$package->name}.",
                    actor: null,
                    subject: $user,
                );

                $sentCount++;
            } catch (\Throwable $e) {
                Log::warning("Gagal mengirim email pengingat expired ke {$user->email}: {$e->getMessage()}");
            }
        }

        $this->info("Selesai: {$sentCount} email pengingat H-{$days} terkirim.");

        return self::SUCCESS;
    }
}
