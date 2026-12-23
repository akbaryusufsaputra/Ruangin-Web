<?php

namespace App\Models;

use App\Models\Concerns\HasDatatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * One item on the in-app "Masukan & Lapor Bug" board. Ideas and suggestions are public:
 * every mobile user sees items that are not hidden, can upvote and comment on them.
 * Bug reports are private to their author (and the admins).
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
        'account_payment' => 'Akun & Pembayaran',
        'support_ticket' => 'Tiket Pribadi',
    ];

    public const STATUSES = [
        'new' => 'Baru',
        'reviewing' => 'Ditinjau',
        'in_progress' => 'Dikerjakan',
        'done' => 'Selesai',
    ];

    public const PRIORITIES = [
        'low' => 'Rendah',
        'normal' => 'Normal',
        'high' => 'Tinggi',
    ];

    public const REPORTER_ROLES = [
        'contractor' => 'Kontraktor',
        'foreman' => 'Tukang / Mandor',
        'architect' => 'Arsitek / Desainer',
        'homeowner' => 'Pemilik Rumah',
    ];

    public array $searchable = ['title', 'description', 'user.name', 'user.email'];

    public array $filterable = ['status', 'category', 'is_hidden', 'priority', 'assigned_to'];

    /** Readable only by their author and the admins; attachments live on the private `local` disk. */
    public const PRIVATE_CATEGORIES = ['bug_report', 'account_payment', 'support_ticket'];

    /** "Tiket Pribadi": listed in its own admin menu, not under "Masukan & Bug". */
    public const TICKET_CATEGORY = 'support_ticket';

    public const MAX_ATTACHMENTS = 3;

    protected $fillable = [
        'user_id',
        'client_uuid',
        'attachments',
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
        'priority',
        'assigned_to',
        'internal_note',
    ];

    protected $attributes = [
        'status' => 'new',
        'is_hidden' => false,
        'priority' => 'normal',
        'upvotes_count' => 0,
        'comments_count' => 0,
    ];

    protected function casts(): array
    {
        return [
            'is_hidden' => 'boolean',
            'attachments' => 'array',
            'upvotes_count' => 'integer',
            'comments_count' => 'integer',
            'status_changed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    /** Admin in charge (PIC). */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(FeedbackComment::class);
    }

    public function reports(): MorphMany
    {
        return $this->morphMany(ContentReport::class, 'reportable');
    }

    public function voters(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'feedback_votes')->withPivot('created_at');
    }

    public function scopeTickets(Builder $query): Builder
    {
        return $query->where('category', self::TICKET_CATEGORY);
    }

    /** Everything on the "Masukan & Bug" admin menu. */
    public function scopeWithoutTickets(Builder $query): Builder
    {
        return $query->where('category', '!=', self::TICKET_CATEGORY);
    }

    /** Items a mobile user may see: public items not hidden, plus all of their own. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $query->where(fn ($q) => $q
            ->where(fn ($q) => $q->where('is_hidden', false)->whereNotIn('category', self::PRIVATE_CATEGORIES))
            ->orWhere('user_id', $user->id));
    }

    /** Items a user may vote or comment on: not hidden, and public or their own. */
    public function scopeInteractableBy(Builder $query, User $user): Builder
    {
        return $query->where('is_hidden', false)
            ->where(fn ($q) => $q->whereNotIn('category', self::PRIVATE_CATEGORIES)->orWhere('user_id', $user->id));
    }

    /** Adds open_reports_count: unresolved reports on the item plus on its comments. */
    public function scopeWithOpenReportsCount(Builder $query): Builder
    {
        return $query->addSelect(['open_reports_count' => ContentReport::query()
            ->selectRaw('count(*)')
            ->whereNull('resolved_at')
            ->where(fn ($q) => $q
                ->where(fn ($q) => $q->where('reportable_type', self::class)->whereColumn('reportable_id', 'feedback.id'))
                ->orWhere(fn ($q) => $q->where('reportable_type', FeedbackComment::class)->whereIn(
                    'reportable_id',
                    FeedbackComment::withTrashed()->select('id')->whereColumn('feedback_comments.feedback_id', 'feedback.id')
                ))),
        ]);
    }

    public function scopeHasOpenReports(Builder $query): Builder
    {
        $open = fn ($q) => $q->whereNull('resolved_at');

        return $query->where(fn ($q) => $q
            ->whereHas('reports', $open)
            ->orWhereHas('comments', fn ($c) => $c->whereHas('reports', $open)));
    }

    /** Admin reviewed the reports on this item and its comments. */
    public function resolveReports(): int
    {
        return ContentReport::whereNull('resolved_at')
            ->where(fn ($q) => $q
                ->where(fn ($q) => $q->where('reportable_type', self::class)->where('reportable_id', $this->id))
                ->orWhere(fn ($q) => $q->where('reportable_type', FeedbackComment::class)
                    ->whereIn('reportable_id', $this->comments()->withTrashed()->select('id'))))
            ->update(['resolved_at' => now()]);
    }

    public function isTicket(): bool
    {
        return $this->category === self::TICKET_CATEGORY;
    }

    public function isPrivate(): bool
    {
        return in_array($this->category, self::PRIVATE_CATEGORIES, true);
    }

    public function attachmentDisk(): string
    {
        return $this->isPrivate() ? 'local' : 'public';
    }

    /** @return list<string> URLs of the attached screenshots; private ones are signed and expire in 30 minutes */
    public function attachmentUrls(): array
    {
        $disk = Storage::disk($this->attachmentDisk());

        return array_map(
            fn (string $path) => $this->isPrivate() ? $disk->temporaryUrl($path, now()->addMinutes(30)) : $disk->url($path),
            $this->attachments ?? []
        );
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

    /**
     * @param  ?string  $clientUuid  the app's id for a resendable comment; a second insert with the same
     *                               (user, client_uuid) throws UniqueConstraintViolationException and counts nothing
     */
    public function addComment(?User $author, string $body, bool $staff = false, ?string $clientUuid = null): FeedbackComment
    {
        $comment = DB::transaction(function () use ($author, $body, $staff, $clientUuid) {
            $comment = $this->comments()->create([
                'user_id' => $author?->id, 'client_uuid' => $clientUuid, 'body' => $body, 'is_staff' => $staff,
            ]);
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
            'is_private' => $this->isPrivate(),
            'attachments' => $this->attachmentUrls(),
            'author' => ['name' => $this->user?->trashed() ? 'Pengguna SketYuk!' : ($this->user?->name ?? 'Pengguna SketYuk!')],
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
