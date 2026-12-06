<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Admin-approved community material, served to the app by GET /api/v1/materials/global. */
class GlobalMaterial extends Model
{
    protected $fillable = ['material_uuid', 'version', 'name', 'basis', 'waste_pct', 'items', 'is_active'];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'waste_pct' => 'float',
            'items' => 'array',
            'is_active' => 'boolean',
        ];
    }

    /** The app's material object (docs/api/material_suggestions_api.md), plus is_active for delta pulls. */
    public function toApiArray(): array
    {
        return [
            'id' => $this->material_uuid,
            'version' => $this->version,
            'name' => $this->name,
            'basis' => $this->basis,
            'waste_pct' => $this->waste_pct,
            'items' => $this->items,
            'updated_at' => $this->updated_at?->toIso8601String(),
            'is_active' => $this->is_active,
        ];
    }
}
