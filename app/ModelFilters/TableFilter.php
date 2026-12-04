<?php

namespace App\ModelFilters;

use EloquentFilter\ModelFilter;

/**
 * The query parameters med-expo's Datatables.vue sends — search, sortOrder — plus
 * `filters[column]=value` for the filter selects. One generic filter instead of one
 * file per model; each model lists its columns in $searchable / $filterable
 * (see App\Models\Concerns\HasDatatable).
 */
class TableFilter extends ModelFilter
{
    public function search($value): void
    {
        $columns = $this->getModel()->searchable ?? [];

        $this->where(function ($q) use ($columns, $value) {
            foreach ($columns as $column) {
                str_contains($column, '.')
                    ? $q->orWhereHas(strtok($column, '.'), fn ($r) => $r->where(substr($column, strpos($column, '.') + 1), 'like', "%{$value}%"))
                    : $q->orWhere($column, 'like', "%{$value}%");
            }
        });
    }

    public function filters($values): void
    {
        $allowed = $this->getModel()->filterable ?? [];

        foreach ((array) $values as $column => $value) {
            if (in_array($column, $allowed, true) && $value !== null && $value !== '') {
                $this->where($column, $value);
            }
        }
    }

    public function sortOrder($sortOrder): void
    {
        foreach ((array) $sortOrder as $sort) {
            $column = $sort['column'] ?? '';
            // Column names come from the client: allow plain identifiers only.
            if (preg_match('/^[a-z_]+$/', $column)) {
                $this->reorder()->orderBy($column, ($sort['order'] ?? 'asc') === 'desc' ? 'desc' : 'asc');
            }
        }
    }
}
