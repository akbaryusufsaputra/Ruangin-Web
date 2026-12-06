<?php

namespace App\Http\Controllers\Admin;

use App\Models\MaterialSuggestion;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Review queue for "Material Saya" suggestions sent by the app. Approving publishes the
 * latest version to GET /api/v1/materials/global; withdrawing hides it again.
 */
class MaterialSuggestionController extends CrudController
{
    protected string $model = MaterialSuggestion::class;

    protected string $prefix = 'material-suggestions';

    protected string $page = 'MaterialSuggestion';

    protected string $section = 'Master Data';

    protected string $title = 'Usulan Material';

    protected string $noun = 'Usulan material';

    protected function tableQuery(): Builder
    {
        return MaterialSuggestion::with('user:id,name,email')
            ->orderByRaw("case when status = 'pending' then 0 else 1 end")
            ->latest('updated_at');
    }

    protected function formProps(): array
    {
        return [
            'statuses' => self::options(MaterialSuggestion::statusOptions()),
            'bases' => self::options(MaterialSuggestion::BASES),
        ];
    }

    public function show(MaterialSuggestion $materialSuggestion): Response
    {
        $materialSuggestion->load([
            'user:id,name,email',
            'reviewer:id,name',
            'globalMaterial',
            'revisions' => fn ($q) => $q->orderByDesc('version'),
        ]);

        return Inertia::render('Admin/MaterialSuggestion/Show', [
            'breadcrumbs' => $this->breadcrumbs(['Detail' => route('admin.material-suggestions.show', $materialSuggestion)]),
            'suggestion' => $materialSuggestion,
            ...$this->formProps(),
        ]);
    }

    public function approve(Request $request, MaterialSuggestion $materialSuggestion): RedirectResponse
    {
        $note = $request->validate(['note' => ['nullable', 'string', 'max:1000']])['note'] ?? null;
        /** @var User $admin */
        $admin = $request->user();
        $global = DB::transaction(fn () => $materialSuggestion->approve($admin, $note));
        log_activity("Setujui usulan material {$materialSuggestion->name} (v{$materialSuggestion->latest_version})", $global, action: 'material-suggestions.approved');

        return $this->done('admin.material-suggestions.show', 'Usulan disetujui dan tampil di Material Komunitas.', ['materialSuggestion' => $materialSuggestion->id]);
    }

    public function reject(Request $request, MaterialSuggestion $materialSuggestion): RedirectResponse
    {
        $note = $request->validate(['note' => ['required', 'string', 'max:1000']])['note'];
        /** @var User $admin */
        $admin = $request->user();
        $materialSuggestion->reject($admin, $note);
        log_activity("Tolak usulan material {$materialSuggestion->name} (v{$materialSuggestion->latest_version})", $materialSuggestion, action: 'material-suggestions.rejected');

        return $this->done('admin.material-suggestions.show', 'Usulan ditolak.', ['materialSuggestion' => $materialSuggestion->id]);
    }

    /** Hides the published material from the app (delta pulls report is_active=false). */
    public function withdraw(MaterialSuggestion $materialSuggestion): RedirectResponse
    {
        $global = $materialSuggestion->globalMaterial;
        if (! $global || ! $global->is_active) {
            return $this->failed('Material ini tidak sedang tampil di Material Komunitas.');
        }
        $global->update(['is_active' => false]);
        log_activity("Tarik material komunitas {$global->name}", $global, action: 'material-suggestions.withdrawn');

        return $this->done('admin.material-suggestions.show', 'Material ditarik dari Material Komunitas.', ['materialSuggestion' => $materialSuggestion->id]);
    }

    protected function rules(?Model $record): array
    {
        return [];
    }
}
