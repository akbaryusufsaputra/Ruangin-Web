<?php

namespace App\Models;

use App\Models\Concerns\HasDatatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Kemendagri region: province "32" or kab/kota "32.73" (level city). Seeded by RegionSeeder. */
class Region extends Model
{
    use HasDatatable;

    public const LEVELS = ['province' => 'Provinsi', 'city' => 'Kab/Kota'];

    protected $primaryKey = 'code';

    public $incrementing = false;

    protected $keyType = 'string';

    public array $searchable = ['code', 'name'];

    public array $filterable = ['level', 'is_active', 'parent_code'];

    protected $fillable = ['code', 'name', 'level', 'parent_code', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function toApiArray(): array
    {
        return [
            'code' => $this->code,
            'name' => $this->name,
            'level' => $this->level,
            'parent_code' => $this->parent_code,
            'is_active' => (bool) $this->is_active,
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }

    /** [{label, value}] for region pickers: "32.73 — Kota Bandung". Active regions only. */
    public static function selectOptions(): array
    {
        return static::query()->where('is_active', true)->orderBy('code')->get(['code', 'name'])
            ->map(fn (self $r) => ['label' => "{$r->code} — {$r->name}", 'value' => $r->code])
            ->all();
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
