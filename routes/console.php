<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Log;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Otomatis kembalikan user yang masa aktif Pro-nya habis ke paket Free (cek setiap jam)
Schedule::command('packages:expire-overdue')
    ->hourly()
    ->withoutOverlapping();

// Hapus token API Sanctum yang sudah kedaluwarsa (setiap hari)
Schedule::command('sanctum:prune-expired --hours=24')
    ->daily()
    ->withoutOverlapping();

// Kirim email pengingat H-3 sebelum paket Pro berakhir (setiap pagi 08:00 WIB)
Schedule::command('packages:remind-expiring --days=3')
    ->dailyAt('08:00')
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping();

// Hapus laporan error aplikasi (app_error) yang lebih tua dari 90 hari (AnalyticsEvent::prunable)
Schedule::command('model:prune', ['--model' => [\App\Models\AnalyticsEvent::class]])
    ->daily()
    ->withoutOverlapping();

// Kirim notifikasi HP untuk pengumuman terjadwal yang waktunya sudah tiba
Schedule::command('announcements:push')
    ->everyMinute()
    ->withoutOverlapping();
