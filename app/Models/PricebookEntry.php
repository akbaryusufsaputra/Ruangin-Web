<?php

namespace App\Models;

use App\Models\Concerns\HasDatatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PricebookEntry extends Model
{
    use HasDatatable;

    public array $searchable = ['label', 'key'];

    public array $filterable = ['category', 'is_active'];
    protected $fillable = [
        'key',
        'category',
        'label',
        'unit',
        'price_idr',
        'is_active',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'price_idr' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (PricebookEntry $entry): void {
            if (auth()->check()) {
                $entry->updated_by = auth()->id();
            }
        });

        static::saved(function (PricebookEntry $entry): void {
            if ($entry->wasRecentlyCreated || $entry->wasChanged('price_idr')) {
                ActivityLog::record(
                    action: 'pricebook.updated',
                    description: "Update harga material {$entry->label} ({$entry->key}) menjadi Rp" . number_format($entry->price_idr, 0, ',', '.'),
                    subject: $entry,
                    properties: [
                        'key' => $entry->key,
                        'price_idr' => $entry->price_idr,
                        'unit' => $entry->unit,
                    ]
                );
            }
        });
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public static function categoryOptions(): array
    {
        return [
            'wall' => 'Dinding & Pasangan',
            'tile' => 'Lantai, Keramik & Granit',
            'ceiling' => 'Plafon & Partisi',
            'paint' => 'Pengecatan',
            'roof' => 'Atap & Baja Ringan',
            'plumbing' => 'Plumbing / Air',
            'electrical' => 'Elektrikal / Listrik',
            'other' => 'Lainnya / Upah',
        ];
    }
}
