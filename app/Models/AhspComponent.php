<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Material / labor / equipment line of an AHSP item. Unit price in the app =
 * price(price_key) × price_factor; contribution = coefficient × that.
 */
class AhspComponent extends Model
{
    /** Touches the item, which in turn touches its library. */
    protected $touches = ['item'];

    protected $fillable = ['item_id', 'kind', 'name', 'unit', 'coefficient', 'price_key', 'price_factor', 'sort'];

    protected function casts(): array
    {
        return [
            'coefficient' => 'float',
            'price_factor' => 'float',
            'sort' => 'integer',
        ];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(AhspItem::class, 'item_id');
    }

    public function toApiArray(): array
    {
        return [
            'kind' => $this->kind,
            'name' => $this->name,
            'unit' => $this->unit,
            'coefficient' => (float) $this->coefficient,
            'price_key' => $this->price_key,
            'price_factor' => (float) $this->price_factor,
        ];
    }
}
