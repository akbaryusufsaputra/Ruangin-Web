<?php

namespace App\Services\Referral;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/** A code that may not be used. `error_code` is stable, so the app can show its own translation. */
class ReferralRejected extends RuntimeException
{
    private const MESSAGES = [
        'referral_off' => 'Kode undangan sedang tidak bisa dipakai. Kosongkan kodenya untuk lanjut daftar.',
        'referral_not_found' => 'Kode undangan tidak ditemukan. Cek lagi hurufnya, atau kosongkan untuk lanjut daftar.',
        'referral_closed' => 'Kode undangan ini sudah tidak berlaku. Pakai kode lain, atau kosongkan untuk lanjut daftar.',
        'referral_full' => 'Kuota kode undangan ini sudah habis. Pakai kode lain, atau kosongkan untuk lanjut daftar.',
        'referral_daily_limit' => 'Kode undangan ini sudah terlalu banyak dipakai hari ini. Coba lagi besok, atau kosongkan untuk lanjut daftar.',
        'referral_device_unknown' => 'HP ini tidak bisa dikenali, jadi kode undangan tidak bisa dipakai. Kosongkan kodenya untuk lanjut daftar.',
        'referral_device_used' => 'HP ini sudah pernah dapat Pro gratis, jadi kode undangan tidak bisa dipakai. Kosongkan kodenya untuk lanjut daftar.',
        'referral_device_untrusted' => 'Kode undangan hanya bisa dipakai di aplikasi asli dari Play Store. Kosongkan kodenya untuk lanjut daftar.',
        'referral_own_phone' => 'Kode undangan tidak bisa dipakai di HP pemilik kodenya. Kosongkan kodenya untuk lanjut daftar.',
        'referral_too_many' => 'Terlalu banyak kode salah. Coba lagi nanti, atau kosongkan kodenya untuk lanjut daftar.',
    ];

    public function __construct(public readonly string $errorCode)
    {
        parent::__construct(self::MESSAGES[$errorCode]);
    }

    public function toResponse(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'error_code' => $this->errorCode,
            'errors' => ['referral_code' => [$this->getMessage()]],
        ], $this->errorCode === 'referral_too_many' ? 429 : 422);
    }
}
