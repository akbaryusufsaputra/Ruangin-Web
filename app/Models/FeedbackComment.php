<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A comment on a feedback item. is_staff = an admin replied from the panel ("Tim SketYuk!"). */
class FeedbackComment extends Model
{
    use SoftDeletes;

    public const STAFF_NAME = 'Tim SketYuk!';

    protected $fillable = ['feedback_id', 'user_id', 'client_uuid', 'is_staff', 'body', 'is_hidden'];

    protected $attributes = ['is_staff' => false, 'is_hidden' => false];

    protected function casts(): array
    {
        return ['is_staff' => 'boolean', 'is_hidden' => 'boolean'];
    }

    public function feedback(): BelongsTo
    {
        return $this->belongsTo(Feedback::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function reports(): MorphMany
    {
        return $this->morphMany(ContentReport::class, 'reportable');
    }

    public function authorName(): string
    {
        if ($this->is_staff) {
            return self::STAFF_NAME;
        }

        return $this->user && ! $this->user->trashed() ? $this->user->name : 'Pengguna SketYuk!';
    }

    public function toApiArray(User $viewer): array
    {
        return [
            'id' => $this->id,
            'body' => $this->body,
            'is_staff' => $this->is_staff,
            'is_mine' => ! $this->is_staff && $this->user_id === $viewer->id,
            'author' => ['name' => $this->authorName()],
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
