<?php

namespace App\Http\Controllers\Admin;

use App\Models\PricebookEntry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/** PricebookEntry::booted sets updated_by and logs price changes. */
class PricebookEntryController extends CrudController
{
    protected string $model = PricebookEntry::class;

    protected string $prefix = 'pricebook';

    protected string $page = 'Pricebook';

    protected string $section = 'Master Data';

    protected string $title = 'Pricebook';

    protected string $noun = 'Harga Material';

    protected function tableQuery(): Builder
    {
        return PricebookEntry::with('editor:id,name')->orderBy('category')->orderBy('label');
    }

    protected function formProps(): array
    {
        return ['categories' => self::options(PricebookEntry::categoryOptions())];
    }

    protected function rules(?Model $record): array
    {
        return [
            'label' => ['required', 'string', 'max:255'],
            'key' => ['required', 'string', 'max:100', 'alpha_dash', Rule::unique('pricebook_entries')->ignore($record?->getKey())],
            'category' => ['required', Rule::in(array_keys(PricebookEntry::categoryOptions()))],
            'unit' => ['required', 'string', 'max:30'],
            'price_idr' => ['required', 'integer', 'min:0'],
            'is_active' => ['boolean'],
        ];
    }
}
