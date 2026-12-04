<?php

namespace App\Http\Controllers\Admin;

use App\Models\Feature;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

class FeatureController extends CrudController
{
    protected string $model = Feature::class;

    protected string $prefix = 'features';

    protected string $page = 'Feature';

    protected string $section = 'Monetization';

    protected string $title = 'Features';

    protected string $noun = 'Fitur';

    protected function tableQuery(): Builder
    {
        return Feature::withCount('packages')->orderBy('sort_order');
    }

    protected function formProps(): array
    {
        return ['categories' => self::options(Feature::categoryOptions())];
    }

    protected function rules(?Model $record): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'feature_code' => ['required', 'string', 'max:100', 'alpha_dash', Rule::unique('features')->ignore($record?->getKey())],
            'category' => ['required', Rule::in(array_keys(Feature::categoryOptions()))],
            'min_app_version' => ['nullable', 'string', 'max:20'],
            'description' => ['nullable', 'string', 'max:2000'],
            'sort_order' => ['required', 'integer'],
            'is_active' => ['boolean'],
        ];
    }
}
