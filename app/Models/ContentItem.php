<?php

namespace App\Models;

use App\Models\Concerns\HasDatatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContentItem extends Model
{
    use HasDatatable;

    public array $searchable = ['title', 'body'];

    public array $filterable = ['content_type', 'status'];
    protected $fillable = [
        'content_type',
        'category',
        'lang',
        'title',
        'body',
        'status',
        'popup',
        'push',
        'publish_at',
        'sort_order',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'publish_at' => 'datetime',
            'sort_order' => 'integer',
            'popup' => 'boolean',
            'push' => 'boolean',
            'push_sent_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (ContentItem $item): void {
            if (! $item->created_by && auth()->check()) {
                $item->created_by = auth()->id();
            }
        });
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Published and past its publish time, so the app shows it now. */
    public function scopeLive(Builder $query): void
    {
        $query->where('status', 'published')
            ->where(fn (Builder $q) => $q->whereNull('publish_at')->orWhere('publish_at', '<=', now()));
    }

    /** Null lang means the item shows in every app language. */
    public static function langOptions(): array
    {
        return ['id' => 'Indonesia', 'en' => 'English'];
    }

    public static function typeOptions(): array
    {
        return [
            'faq' => 'FAQ (Tanya Jawab)',
            'banner' => 'Banner Promo / Info',
            'announcement' => 'Pengumuman Aplikasi',
            'release_note' => 'Catatan Rilis (Release Notes)',
        ];
    }
}
