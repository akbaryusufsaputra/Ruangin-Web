<?php

namespace App\Http\Controllers\Admin;

use App\Models\Installation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Read-only list; delete is granted to super admin only (module.installations.delete). */
class InstallationController extends CrudController
{
    protected string $model = Installation::class;

    protected string $prefix = 'installations';

    protected string $page = 'Installation';

    protected string $section = 'User & Device';

    protected string $title = 'Installations';

    protected string $noun = 'Installation';

    protected function tableQuery(): Builder
    {
        return Installation::with('user:id,name')->withCount('events')->latest('last_seen_at');
    }

    protected function label(Model $record): string
    {
        return $record->install_uuid;
    }

    protected function rules(?Model $record): array
    {
        return [];
    }
}
