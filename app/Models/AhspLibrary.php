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
 * One AHSP library version (GET /api/v1/ahsp). region_code null = nasional.
 * Draft (published_at null) is editable; a published library is frozen and is revised
 * by newVersion() (same code, version + 1). Item/component writes touch updated_at
 * so delta pulls (?updated_after=) pick the library up again.
 */
class AhspLibrary extends Model
{
    use HasDatatable, HasUuids;

    public array $searchable = ['code', 'name', 'region_code'];

    public array $filterable = ['is_active', 'region_code', 'code'];

    protected $fillable = ['code', 'name', 'region_code', 'year', 'version', 'overhead_pct', 'is_active', 'published_at'];

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'version' => 'integer',
            'overhead_pct' => 'float',
            'is_active' => 'boolean',
            'published_at' => 'datetime',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(AhspItem::class, 'library_id')->orderBy('sort')->orderBy('id');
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
        $this->loadMissing('items.components');

        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'region_code' => $this->region_code,
            'year' => (int) $this->year,
            'version' => (int) $this->version,
            'overhead_pct' => (float) $this->overhead_pct,
            'is_active' => (bool) $this->is_active,
            'published_at' => $this->published_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'items' => $this->items->map(fn (AhspItem $item) => $item->toApiArray())->all(),
        ];
    }

    public static function nextVersion(string $code): int
    {
        return (int) static::where('code', $code)->max('version') + 1;
    }

    /** Draft copy of this library (items and components included) as the next version of its code. */
    public function newVersion(): self
    {
        return DB::transaction(function (): self {
            $this->loadMissing('items.components');
            $copy = static::create([
                ...$this->only(['code', 'name', 'region_code', 'year', 'overhead_pct']),
                'version' => static::nextVersion($this->code),
                'is_active' => true,
                'published_at' => null,
            ]);

            Model::withoutTouching(function () use ($copy): void {
                foreach ($this->items as $item) {
                    $newItem = $copy->items()->create($item->only(['code', 'name', 'unit', 'work_keys', 'overhead_pct', 'sort', 'source', 'verified']));
                    foreach ($item->components as $component) {
                        $newItem->components()->create($component->only(['kind', 'name', 'unit', 'coefficient', 'price_key', 'price_factor', 'sort']));
                    }
                }
            });

            return $copy;
        });
    }

    /** Reasons this draft cannot be published yet (empty = ok). */
    public function publishProblems(): array
    {
        $this->loadMissing('items.components');
        if ($this->items->isEmpty()) {
            return ['Pustaka belum punya item.'];
        }

        return $this->items->filter(fn (AhspItem $i) => $i->components->isEmpty())
            ->map(fn (AhspItem $i) => "Item {$i->code} belum punya komponen.")
            ->values()->all();
    }
}
