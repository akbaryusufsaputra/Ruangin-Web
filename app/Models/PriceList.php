<?php

namespace App\Models;

use App\Models\Concerns\HasDatatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * Regional price list (HSPK) for one region and year (GET /api/v1/price-lists).
 * Draft is editable; published is frozen and revised by duplicate(). Entry writes
 * touch updated_at so delta pulls pick the list up again.
 */
class PriceList extends Model
{
    use HasDatatable, HasUuids;

    public array $searchable = ['name', 'region_code'];

    public array $filterable = ['is_active', 'region_code', 'year'];

    protected $fillable = ['name', 'region_code', 'year', 'is_active', 'published_at'];

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'is_active' => 'boolean',
            'published_at' => 'datetime',
        ];
    }

    public function entries(): HasMany
    {
        return $this->hasMany(PriceListEntry::class)->orderBy('price_key');
    }

    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class, 'region_code', 'code');
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->whereNotNull('published_at');
    }

    public function isPublished(): bool
    {
        return $this->published_at !== null;
    }

    public function toApiArray(): array
    {
        $this->loadMissing('entries');

        return [
            'id' => $this->id,
            'name' => $this->name,
            'region_code' => $this->region_code,
            'year' => (int) $this->year,
            'is_active' => (bool) $this->is_active,
            'published_at' => $this->published_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'entries' => $this->entries->map(fn (PriceListEntry $e) => $e->toApiArray())->all(),
        ];
    }

    /** Draft copy with every entry, for the next revision of a published list. */
    public function duplicate(): self
    {
        return DB::transaction(function (): self {
            $copy = static::create([...$this->only(['name', 'region_code', 'year']), 'is_active' => true, 'published_at' => null]);
            Model::withoutTouching(function () use ($copy): void {
                foreach ($this->entries()->get() as $entry) {
                    $copy->entries()->create($entry->only(['price_key', 'label', 'unit', 'price_idr']));
                }
            });

            return $copy;
        });
    }
}
