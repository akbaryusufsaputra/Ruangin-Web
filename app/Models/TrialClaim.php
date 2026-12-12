<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One free 2-day Pro trial per device, and per Google account for Google sign-ups
 * (google_sub is null for email sign-ups). Kept after the account is deleted (user_id is
 * nulled), so delete + re-register does not earn a second trial.
 */
class TrialClaim extends Model
{
    public const PACKAGE_CODE = 'pro_pass_2d';

    public const DAYS = 2;

    protected $fillable = ['google_sub', 'device_id', 'user_id', 'claimed_at'];

    protected function casts(): array
    {
        return ['claimed_at' => 'datetime'];
    }

    public static function alreadyClaimed(?string $googleSub, ?string $deviceId): bool
    {
        if ($googleSub === null && $deviceId === null) {
            return false;
        }

        return static::query()
            ->where(function ($q) use ($googleSub, $deviceId): void {
                $q->when($googleSub !== null, fn ($q) => $q->orWhere('google_sub', $googleSub))
                    ->when($deviceId !== null, fn ($q) => $q->orWhere('device_id', $deviceId));
            })
            ->exists();
    }
}
