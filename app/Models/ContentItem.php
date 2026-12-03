<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContentItem extends Model
{
    protected $fillable = [
        'content_type',
        'title',
        'body',
        'status',
        'publish_at',
        'sort_order',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'publish_at' => 'datetime',
            'sort_order' => 'integer',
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
