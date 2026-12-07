<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** A user's report on a feedback item or comment ("Laporkan" in the app). */
class ContentReport extends Model
{
    public const REASONS = [
        'spam' => 'Spam / iklan',
        'abusive' => 'Kasar / menyinggung',
        'personal_info' => 'Data pribadi orang lain',
        'other' => 'Lainnya',
    ];

    protected $fillable = ['user_id', 'reason', 'note', 'resolved_at'];

    protected function casts(): array
    {
        return ['resolved_at' => 'datetime'];
    }

    public function reportable(): MorphTo
    {
        return $this->morphTo();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function toAdminArray(): array
    {
        return [
            'id' => $this->id,
            'reason' => self::REASONS[$this->reason] ?? $this->reason,
            'note' => $this->note,
            'reporter' => $this->user?->name,
            'reporter_email' => $this->user?->email,
            'resolved_at' => $this->resolved_at,
            'created_at' => $this->created_at,
        ];
    }
}
