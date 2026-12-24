<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/** One tester's entry in "Lomba Desain Rumah". Files stay on the private disk. */
class ContestEntry extends Model
{
    public const DISK = 'local';

    protected $fillable = [
        'user_id', 'files', 'result', 'auto_score', 'adjustment', 'judge_note', 'is_valid',
        'is_disqualified', 'last_upload_at', 'final_rank', 'prize_status',
    ];

    protected $attributes = ['auto_score' => 0, 'adjustment' => 0, 'is_valid' => false, 'is_disqualified' => false];

    protected function casts(): array
    {
        return [
            'files' => 'array',
            'result' => 'array',
            'auto_score' => 'float',
            'adjustment' => 'float',
            'is_valid' => 'boolean',
            'is_disqualified' => 'boolean',
            'last_upload_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::deleted(fn (ContestEntry $entry) => Storage::disk(self::DISK)->deleteDirectory($entry->folder()));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function folder(): string
    {
        return "contest/{$this->user_id}";
    }

    public function finalScore(): float
    {
        return round(max(0, min(100, $this->auto_score + $this->adjustment)), 1);
    }

    /** Takes part in the ranking and gets the participant prize. */
    public function counts(): bool
    {
        return $this->is_valid && ! $this->is_disqualified;
    }
}
