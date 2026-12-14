<?php

namespace App\Http\Controllers\Admin;

use App\Models\Region;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;

/** Kemendagri regions (seeded by RegionSeeder). Admins only switch them on/off; GET /api/v1/regions serves them. */
class RegionController extends CrudController
{
    protected string $model = Region::class;

    protected string $prefix = 'regions';

    protected string $page = 'Region';

    protected string $section = 'Master Data';

    protected string $title = 'Wilayah';

    protected string $noun = 'Wilayah';

    protected function tableQuery(): Builder
    {
        return Region::query()->orderBy('code');
    }

    protected function formProps(): array
    {
        return ['levels' => self::options(Region::LEVELS)];
    }

    public function toggleActive(Region $region): RedirectResponse
    {
        $region->update(['is_active' => ! $region->is_active]);
        $state = $region->is_active ? 'diaktifkan' : 'dinonaktifkan';
        log_activity("Wilayah {$region->code} {$region->name} {$state}", $region, action: 'regions.toggled');

        return redirect()->back()->with('alertState', 'success')->with('alertMessage', "Wilayah {$region->name} {$state}.");
    }

    protected function rules(?Model $record): array
    {
        return [];
    }
}
