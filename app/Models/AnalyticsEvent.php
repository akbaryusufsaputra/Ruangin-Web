<?php

namespace App\Models;

use App\Models\Concerns\HasDatatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AnalyticsEvent extends Model
{
    use HasDatatable, MassPrunable;

    /** Crash reports from the app (Laporan Error); kept 90 days, see prunable(). */
    public const APP_ERROR = 'app_error';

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

    /** `php artisan model:prune` (scheduled daily in routes/console.php). */
    public function prunable(): Builder
    {
        return static::where('event_name', self::APP_ERROR)->where('created_at', '<', now()->subDays(90));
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
