<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class QuickCalcItem extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'user_id',
        'client_uuid',
        'client_project_uuid',
        'category',
        'label',
        'input_mode',
        'area_m2',
        'total_estimated_idr',
        'config_json',
        'summary_json',
        'client_created_at',
        'synced_at',
    ];

    protected function casts(): array
    {
        return [
            'area_m2' => 'float',
            'total_estimated_idr' => 'integer',
            'client_created_at' => 'datetime',
            'synced_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }
}
