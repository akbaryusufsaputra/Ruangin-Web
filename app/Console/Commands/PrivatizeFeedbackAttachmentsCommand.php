<?php

namespace App\Console\Commands;

use App\Models\Feedback;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * One-off move of screenshots on private feedback (bug reports, account & payment) from the
 * public disk to the private `local` disk, keeping the same path. Safe to run again: a file
 * already moved is skipped, and the public copy is deleted only after the private copy's
 * checksum matches.
 */
class PrivatizeFeedbackAttachmentsCommand extends Command
{
    protected $signature = 'feedback:privatize-attachments';

    protected $description = 'Pindahkan lampiran masukan privat (Lapor Bug, Akun & Pembayaran) dari disk public ke local. Aman dijalankan ulang.';

    public function handle(): int
    {
        $public = Storage::disk('public');
        $local = Storage::disk('local');
        $moved = $failed = 0;

        Feedback::withTrashed()->whereIn('category', Feedback::PRIVATE_CATEGORIES)->whereNotNull('attachments')
            ->chunkById(100, function ($items) use ($public, $local, &$moved, &$failed) {
                foreach ($items as $feedback) {
                    foreach ($feedback->attachments ?? [] as $path) {
                        if (! $public->exists($path)) {
                            continue; // already moved
                        }
                        $sum = $public->checksum($path);
                        if (! $local->exists($path) || $local->checksum($path) !== $sum) {
                            $local->put($path, $public->get($path));
                        }
                        if ($local->exists($path) && $local->checksum($path) === $sum) {
                            $public->delete($path);
                            $moved++;
                        } else {
                            $failed++;
                            $this->error("Gagal memindahkan {$path} (masukan #{$feedback->id}); file asli tidak dihapus.");
                        }
                    }
                }
            });

        $this->info("{$moved} lampiran dipindahkan ke disk privat, {$failed} gagal.");

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
