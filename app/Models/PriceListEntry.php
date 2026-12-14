<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One price of a price list, keyed like the app's Master Pricebook (price_key). */
class PriceListEntry extends Model
{
    protected $touches = ['priceList'];

    protected $fillable = ['price_list_id', 'price_key', 'label', 'unit', 'price_idr'];

    protected function casts(): array
    {
        return ['price_idr' => 'integer'];
    }

    public function priceList(): BelongsTo
    {
        return $this->belongsTo(PriceList::class);
    }

    public function toApiArray(): array
    {
        return [
            'price_key' => $this->price_key,
            'label' => $this->label,
            'unit' => $this->unit,
            'price_idr' => (int) $this->price_idr,
        ];
    }
}
