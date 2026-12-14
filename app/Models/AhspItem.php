<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One analysis line of an AHSP library, mapped to the app's work keys (config/ahsp.php). */
class AhspItem extends Model
{
    /** Saving/deleting an item bumps the library's updated_at (delta sync). */
    protected $touches = ['library'];

    protected $fillable = ['library_id', 'code', 'name', 'unit', 'work_keys', 'overhead_pct', 'sort', 'source', 'verified'];

    protected function casts(): array
    {
        return [
            'work_keys' => 'array',
            'overhead_pct' => 'float',
            'sort' => 'integer',
            'verified' => 'boolean',
        ];
    }

    public function library(): BelongsTo
    {
        return $this->belongsTo(AhspLibrary::class, 'library_id');
    }

    public function components(): HasMany
    {
        return $this->hasMany(AhspComponent::class, 'item_id')->orderBy('sort')->orderBy('id');
    }

    public function toApiArray(): array
    {
        return [
            'code' => $this->code,
            'name' => $this->name,
            'unit' => $this->unit,
            'work_keys' => array_values($this->work_keys ?? []),
            'overhead_pct' => $this->overhead_pct === null ? null : (float) $this->overhead_pct,
            'components' => $this->components->map(fn (AhspComponent $c) => $c->toApiArray())->all(),
        ];
    }
}
