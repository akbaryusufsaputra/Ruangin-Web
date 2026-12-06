<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One version of a suggestion exactly as the app sent it. (suggestion, version) is unique. */
class MaterialSuggestionRevision extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['material_suggestion_id', 'version', 'material_json', 'install_uuid', 'app_version'];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'material_json' => 'array',
        ];
    }

    public function suggestion(): BelongsTo
    {
        return $this->belongsTo(MaterialSuggestion::class, 'material_suggestion_id');
    }
}
