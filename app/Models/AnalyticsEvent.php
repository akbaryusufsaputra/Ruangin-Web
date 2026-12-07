<?php

namespace App\Models;

use App\Models\Concerns\HasDatatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AnalyticsEvent extends Model
{
    use HasDatatable;

    public array $searchable = ['event_name', 'app_version', 'channel', 'user.name'];

    public array $filterable = ['event_name'];
    public $timestamps = false;

    protected $fillable = [
        'event_uuid',
        'installation_id',
        'user_id',
        'event_name',
        'app_version',
        'channel',
        'properties_json',
        'event_time',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'properties_json' => 'array',
            'event_time' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    public function installation(): BelongsTo
    {
        return $this->belongsTo(Installation::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }
}
