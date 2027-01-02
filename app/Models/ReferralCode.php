<?php

namespace App\Models;

use App\Models\Concerns\HasDatatable;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An invitation code. `user` codes belong to an account and earn it rewards; `video` codes are
 * made by an admin for one video, close by themselves and reward nobody.
 */
class ReferralCode extends Model
{
    use HasDatatable;

    /** No I, L, O, 0 or 1: codes are read aloud and typed by hand. */
    private const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public const LENGTH = 8;

    public const OPEN_DAYS = 7;

    public const TIMEZONE = 'Asia/Jakarta';

    public array $searchable = ['name', 'code'];

    protected $fillable = ['code', 'kind', 'user_id', 'name', 'air_date', 'max_uses', 'disabled_at', 'created_by'];

    protected function casts(): array
    {
        return ['air_date' => 'date:Y-m-d', 'max_uses' => 'integer', 'uses' => 'integer', 'disabled_at' => 'datetime'];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function referrals(): HasMany
    {
        return $this->hasMany(Referral::class);
    }

    public static function newCode(): string
    {
        do {
            $code = '';
            for ($i = 0; $i < self::LENGTH; $i++) {
                $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
        } while (static::where('code', $code)->exists());

        return $code;
    }

    /** "abcd-efgh " → "ABCDEFGH" */
    public static function normalise(string $typed): string
    {
        return strtoupper((string) preg_replace('/[\s\-]+/', '', $typed));
    }

    public function opensAt(): ?CarbonImmutable
    {
        return $this->air_date ? CarbonImmutable::parse($this->air_date->toDateString(), self::TIMEZONE)->startOfDay() : null;
    }

    /** The end of the seventh day after the video aired. */
    public function closesAt(): ?CarbonImmutable
    {
        return $this->opensAt()?->addDays(self::OPEN_DAYS)->endOfDay();
    }

    public function isFull(): bool
    {
        return $this->max_uses !== null && $this->uses >= $this->max_uses;
    }

    public function isOpen(): bool
    {
        if ($this->disabled_at !== null) {
            return false;
        }

        return $this->kind === 'video'
            ? now()->between($this->opensAt(), $this->closesAt())
            : (bool) $this->owner?->is_active; // a deleted owner is not found at all
    }

    /** active | waiting | full | ended | off, for the admin list. */
    public function state(): string
    {
        return match (true) {
            $this->disabled_at !== null => 'off',
            $this->opensAt()?->isFuture() ?? false => 'waiting',
            $this->closesAt()?->isPast() ?? false => 'ended',
            $this->isFull() => 'full',
            default => 'active',
        };
    }
}
