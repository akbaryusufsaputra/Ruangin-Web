<?php

namespace App\Models;

use App\Models\Concerns\HasDatatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AppConfig extends Model
{
    use HasDatatable;

    public array $searchable = ['config_key', 'description'];

    public array $filterable = ['data_type'];
    protected $fillable = [
        'config_key',
        'description',
        'data_type',
        'is_public',
        'current_version',
        'current_value',
    ];

    protected function casts(): array
    {
        return [
            'is_public' => 'boolean',
            'current_version' => 'integer',
        ];
    }

    public function versions(): HasMany
    {
        return $this->hasMany(ConfigVersion::class)->orderByDesc('version');
    }

    public function publishNewVersion(?string $value, ?string $changeNote = null, ?User $actor = null): ConfigVersion
    {
        $nextVersion = ((int) $this->versions()->max('version')) + 1;

        $version = $this->versions()->create([
            'version' => $nextVersion,
            'value' => $value,
            'change_note' => $changeNote,
            'published_by' => $actor?->id ?? auth()->id(),
            'published_at' => now(),
        ]);

        $this->update([
            'current_version' => $nextVersion,
            'current_value' => $value,
        ]);

        ActivityLog::record(
            action: 'config.published',
            description: "Konfigurasi {$this->config_key} dipublikasikan ke v{$nextVersion}.",
            actor: $actor,
            subject: $this,
            properties: [
                'version' => $nextVersion,
                'value' => $value,
                'change_note' => $changeNote,
            ]
        );

        return $version;
    }

    public function typedValue(): mixed
    {
        return match ($this->data_type) {
            'boolean' => filter_var($this->current_value, FILTER_VALIDATE_BOOLEAN),
            'integer' => (int) $this->current_value,
            'json' => json_decode((string) $this->current_value, true),
            default => $this->current_value,
        };
    }
}
