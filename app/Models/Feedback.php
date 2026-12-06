<?php

namespace App\Models;

use App\Models\Concerns\HasDatatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

/**
 * One item on the in-app "Masukan & Lapor Bug" board. The board is public: every
 * mobile user sees items that are not hidden, can upvote and comment on them.
 * upvotes_count / comments_count are counter caches kept by the methods below.
 */
class Feedback extends Model
{
    use HasDatatable, SoftDeletes;

    protected $table = 'feedback';

    public const CATEGORIES = [
        'feature_idea' => 'Ide Fitur',
        'bug_report' => 'Lapor Bug',
        'material_formula' => 'Rumus Material',
        'ui_ux' => 'Tampilan & UX',
    ];

    public const STATUSES = [
        'new' => 'Baru',
        'reviewing' => 'Ditinjau',
        'in_progress' => 'Dikerjakan',
        'done' => 'Selesai',
    ];

    public const REPORTER_ROLES = [
        'contractor' => 'Kontraktor',
        'foreman' => 'Tukang / Mandor',
        'architect' => 'Arsitek / Desainer',
        'homeowner' => 'Pemilik Rumah',
    ];

    public array $searchable = ['title', 'description', 'user.name', 'user.email'];

    public array $filterable = ['status', 'category', 'is_hidden'];

    protected $fillable = [
        'user_id',
        'category',
        'reporter_role',
        'title',
        'description',
        'status',
        'is_hidden',
        'app_version',
        'platform',
        'device_model',
        'status_changed_at',
    ];

    protected $attributes = [
        'status' => 'new',
        'is_hidden' => false,
        'upvotes_count' => 0,
        'comments_count' => 0,
    ];

    protected function casts(): array
    {
        return [
            'is_hidden' => 'boolean',
            'upvotes_count' => 'integer',
            'comments_count' => 'integer',
            'status_changed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function comments(): HasMany
    {
        return $this->hasMany(FeedbackComment::class);
    }

    public function voters(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'feedback_votes')->withPivot('created_at');
    }

    /** Items a mobile user may see: everything not hidden, plus their own hidden ones. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $query->where(fn ($q) => $q->where('is_hidden', false)->orWhere('user_id', $user->id));
    }

    public function upvote(User $user): void
    {
        DB::transaction(function () use ($user) {
            $added = DB::table('feedback_votes')->insertOrIgnore([
                'feedback_id' => $this->id, 'user_id' => $user->id, 'created_at' => now(),
            ]);
            if ($added) {
                static::whereKey($this->id)->increment('upvotes_count');
            }
        });
        $this->refreshCounters();
    }

    public function removeUpvote(User $user): void
    {
        DB::transaction(function () use ($user) {
            $removed = DB::table('feedback_votes')->where('feedback_id', $this->id)->where('user_id', $user->id)->delete();
            if ($removed) {
                static::whereKey($this->id)->where('upvotes_count', '>', 0)->decrement('upvotes_count');
            }
        });
        $this->refreshCounters();
    }

    public function addComment(?User $author, string $body, bool $staff = false): FeedbackComment
    {
        $comment = DB::transaction(function () use ($author, $body, $staff) {
            $comment = $this->comments()->create(['user_id' => $author?->id, 'body' => $body, 'is_staff' => $staff]);
            static::whereKey($this->id)->increment('comments_count');

            return $comment;
        });
        $this->refreshCounters();

        return $comment;
    }

    /** Hide or show a comment, keeping comments_count = visible comments. */
    public function setCommentHidden(FeedbackComment $comment, bool $hidden): void
    {
        if ($comment->is_hidden === $hidden) {
            return;
        }
        DB::transaction(function () use ($comment, $hidden) {
            $comment->update(['is_hidden' => $hidden]);
            $hidden
                ? static::whereKey($this->id)->where('comments_count', '>', 0)->decrement('comments_count')
                : static::whereKey($this->id)->increment('comments_count');
        });
        $this->refreshCounters();
    }

    public function hasUpvoteFrom(User $user): bool
    {
        return DB::table('feedback_votes')->where('feedback_id', $this->id)->where('user_id', $user->id)->exists();
    }

    private function refreshCounters(): void
    {
        $fresh = static::withTrashed()->whereKey($this->id)->first(['upvotes_count', 'comments_count', 'updated_at']);
        if ($fresh) {
            $this->upvotes_count = $fresh->upvotes_count;
            $this->comments_count = $fresh->comments_count;
            $this->syncOriginalAttributes(['upvotes_count', 'comments_count']);
        }
    }

    public static function option(array $map, ?string $code): ?array
    {
        return $code === null ? null : ['code' => $code, 'label' => $map[$code] ?? $code];
    }

    /** @param  bool|null  $upvoted  pass a precomputed value to avoid one query per row */
    public function toApiArray(User $viewer, ?bool $upvoted = null): array
    {
        $mine = $this->user_id === $viewer->id;

        return [
            'id' => $this->id,
            'category' => self::option(self::CATEGORIES, $this->category),
            'reporter_role' => self::option(self::REPORTER_ROLES, $this->reporter_role),
            'status' => self::option(self::STATUSES, $this->status),
            'title' => $this->title,
            'description' => $this->description,
            'upvotes_count' => $this->upvotes_count,
            'comments_count' => $this->comments_count,
            'has_upvoted' => $upvoted ?? $this->hasUpvoteFrom($viewer),
            'is_mine' => $mine,
            'is_hidden' => $mine ? $this->is_hidden : false,
            'author' => ['name' => $this->user?->trashed() ? 'Pengguna Ruangin' : ($this->user?->name ?? 'Pengguna Ruangin')],
            'status_changed_at' => $this->status_changed_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }

    /** Chip lists for the app (categories, statuses, reporter roles). */
    public static function apiFilters(): array
    {
        $list = fn (array $map) => collect($map)->map(fn ($label, $code) => compact('code', 'label'))->values()->all();

        return [
            'categories' => $list(self::CATEGORIES),
            'statuses' => $list(self::STATUSES),
            'reporter_roles' => $list(self::REPORTER_ROLES),
        ];
    }
}
