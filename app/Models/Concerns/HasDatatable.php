<?php

namespace App\Models\Concerns;

use App\ModelFilters\TableFilter;
use EloquentFilter\Filterable;

/**
 * Makes a model listable by the admin Datatables. The model declares
 * `public array $searchable` (columns, or "relation.column") and optionally
 * `public array $filterable` (columns accepted from filters[...]).
 */
trait HasDatatable
{
    use Filterable;

    public function modelFilter(): string
    {
        return TableFilter::class;
    }
}
