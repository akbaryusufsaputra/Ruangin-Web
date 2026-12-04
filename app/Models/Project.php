<?php

namespace App\Models;

use App\Models\Concerns\HasDatatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Project extends Model
{
    use HasDatatable, SoftDeletes;

    public array $searchable = ['name', 'project_type', 'user.name'];

    public array $filterable = ['user_id'];
    protected $fillable = [
        'user_id',
        'client_uuid',
        'name',
        'project_type',
        'default_unit',
        'default_height_m',
        'floors_count',
        'rooms_count',
        'total_area_m2',
        'estimated_budget_idr',
        'payload_json',
        'client_updated_at',
        'synced_at',
    ];

    protected function casts(): array
    {
        return [
            'default_height_m' => 'float',
            'floors_count' => 'integer',
            'rooms_count' => 'integer',
            'total_area_m2' => 'float',
            'estimated_budget_idr' => 'integer',
            'client_updated_at' => 'datetime',
            'synced_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }
}
