<?php

namespace App\Models;

use App\Models\Concerns\HasDatatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Feature extends Model
{
    use HasDatatable;

    public array $searchable = ['name', 'feature_code', 'description'];

    public array $filterable = ['category', 'is_active'];
    protected $fillable = [
        'feature_code',
        'name',
        'category',
        'description',
        'min_app_version',
        'is_active',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function packages(): BelongsToMany
    {
        return $this->belongsToMany(Package::class, 'package_feature')
            ->withPivot(['limit_value', 'limit_unit'])
            ->withTimestamps();
    }

    public static function categoryOptions(): array
    {
        return [
            'core' => 'Core & Kuota',
            'measurement' => 'Ukur Kamera / AR / Tracing',
            'export' => 'Export & Share',
            'contractor' => 'Kontraktor & RAB',
            'branding' => 'Branding & Backup',
        ];
    }
}
