<?php

namespace App\Http\Controllers\Admin;

use App\Models\AhspItem;
use App\Models\AhspLibrary;
use App\Models\Region;
use App\Services\Ahsp\AhspCsvImporter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Pustaka AHSP: drafts are edited here (header, items + components, CSV import), then
 * published for GET /api/v1/ahsp. A published library is frozen (enforced below, not only
 * in the UI); a revision is "Buat versi baru" = draft copy with version + 1.
 */
class AhspLibraryController extends CrudController
{
    protected string $model = AhspLibrary::class;

    protected string $prefix = 'ahsp';

    protected string $page = 'Ahsp';

    protected string $section = 'Master Data';

    protected string $title = 'Pustaka AHSP';

    protected string $noun = 'Pustaka AHSP';

    protected function tableQuery(): Builder
    {
        return AhspLibrary::query()->withCount('items')->orderBy('code')->orderByDesc('version');
    }

    protected function formProps(): array
    {
        return [
            'regions' => Region::selectOptions(),
            'workKeys' => collect(config('ahsp.work_keys'))
                ->map(fn ($def, $key) => ['value' => $key, 'label' => $def[1], 'unit' => $def[0]])->values()->all(),
            'kinds' => self::options(config('ahsp.component_kinds')),
        ];
    }

    protected function rules(?Model $record): array
    {
        return [
            'code' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9_.\-]+$/',
                Rule::unique('ahsp_libraries')->where('version', $record?->version ?? 0)->ignore($record?->getKey())],
            'name' => ['required', 'string', 'max:255'],
            'region_code' => ['nullable', 'string', Rule::exists('regions', 'code')],
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'overhead_pct' => ['required', 'numeric', 'min:0', 'max:100'],
        ];
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate($this->rules(null));
        $library = AhspLibrary::create([...$data, 'version' => AhspLibrary::nextVersion($data['code']), 'is_active' => true]);
        log_activity("Buat draf pustaka AHSP {$library->code} v{$library->version}", $library, action: 'ahsp.created');

        return $this->done('admin.ahsp.edit', 'Draf pustaka dibuat. Tambahkan item atau impor CSV.', ['ahspLibrary' => $library->id]);
    }

    public function edit(): Response
    {
        /** @var AhspLibrary $library */
        $library = $this->record();
        $library->load('items.components');

        return Inertia::render('Admin/Ahsp/Edit', [
            'breadcrumbs' => $this->breadcrumbs(["{$library->code} v{$library->version}" => url()->current()]),
            'record' => $library,
            'csvColumns' => AhspCsvImporter::COLUMNS,
            'versions' => AhspLibrary::where('code', $library->code)->orderByDesc('version')
                ->get(['id', 'version', 'published_at', 'is_active']),
            ...$this->formProps(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        /** @var AhspLibrary $library */
        $library = $this->record();
        $this->ensureDraft($library);
        $library->update($request->validate($this->rules($library)));
        log_activity("Edit header pustaka AHSP {$library->code} v{$library->version}", $library, action: 'ahsp.updated');

        return $this->back('Header pustaka disimpan.');
    }

    public function destroy(): RedirectResponse
    {
        /** @var AhspLibrary $library */
        $library = $this->record();
        $this->ensureDraft($library, 'Pustaka yang sudah terbit tidak bisa dihapus. Nonaktifkan saja.');
        $library->delete();
        log_activity("Hapus draf pustaka AHSP {$library->code} v{$library->version}", null, action: 'ahsp.deleted');

        return $this->done('admin.ahsp.index', 'Draf pustaka dihapus.');
    }

    // ---- Items & components (draft only) ----

    public function storeItem(Request $request, AhspLibrary $ahspLibrary): RedirectResponse
    {
        $this->ensureDraft($ahspLibrary);
        $data = $request->validate($this->itemRules($ahspLibrary, null));
        $item = $this->saveItem($ahspLibrary, new AhspItem(['sort' => (int) $ahspLibrary->items()->max('sort') + 1]), $data);
        log_activity("Tambah item AHSP {$item->code} di {$ahspLibrary->code} v{$ahspLibrary->version}", $ahspLibrary, action: 'ahsp.item-saved');

        return $this->back("Item {$item->code} ditambahkan.");
    }

    public function updateItem(Request $request, AhspLibrary $ahspLibrary, AhspItem $item): RedirectResponse
    {
        $this->ensureOwnItem($ahspLibrary, $item);
        $this->ensureDraft($ahspLibrary);
        $data = $request->validate($this->itemRules($ahspLibrary, $item));
        $this->saveItem($ahspLibrary, $item, $data);
        log_activity("Edit item AHSP {$item->code} di {$ahspLibrary->code} v{$ahspLibrary->version}", $ahspLibrary, action: 'ahsp.item-saved');

        return $this->back("Item {$item->code} disimpan.");
    }

    public function destroyItem(AhspLibrary $ahspLibrary, AhspItem $item): RedirectResponse
    {
        $this->ensureOwnItem($ahspLibrary, $item);
        $this->ensureDraft($ahspLibrary);
        $item->delete();
        log_activity("Hapus item AHSP {$item->code} di {$ahspLibrary->code} v{$ahspLibrary->version}", $ahspLibrary, action: 'ahsp.item-deleted');

        return $this->back("Item {$item->code} dihapus.");
    }

    private function itemRules(AhspLibrary $library, ?AhspItem $item): array
    {
        return [
            'code' => ['required', 'string', 'max:64', Rule::unique('ahsp_items')->where('library_id', $library->id)->ignore($item?->id)],
            'name' => ['required', 'string', 'max:500'],
            'unit' => ['required', 'string', 'max:30'],
            'work_keys' => ['present', 'array'],
            'work_keys.*' => ['distinct', Rule::in(array_keys(config('ahsp.work_keys')))],
            'overhead_pct' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'components' => ['required', 'array', 'min:1'],
            'components.*.kind' => ['required', Rule::in(array_keys(config('ahsp.component_kinds')))],
            'components.*.name' => ['required', 'string', 'max:255'],
            'components.*.unit' => ['required', 'string', 'max:30'],
            'components.*.coefficient' => ['required', 'numeric', 'gt:0'],
            'components.*.price_key' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9_.\-]+$/'],
            'components.*.price_factor' => ['nullable', 'numeric', 'gt:0'],
        ];
    }

    private function saveItem(AhspLibrary $library, AhspItem $item, array $data): AhspItem
    {
        DB::transaction(function () use ($library, $item, $data): void {
            Model::withoutTouching(function () use ($library, $item, $data): void {
                $item->fill([
                    'library_id' => $library->id,
                    'code' => $data['code'],
                    'name' => $data['name'],
                    'unit' => $data['unit'],
                    'work_keys' => array_values($data['work_keys'] ?? []),
                    'overhead_pct' => $data['overhead_pct'] ?? null,
                ])->save();
                $item->components()->delete();
                foreach (array_values($data['components']) as $i => $c) {
                    $item->components()->create([
                        'kind' => $c['kind'],
                        'name' => $c['name'],
                        'unit' => $c['unit'],
                        'coefficient' => $c['coefficient'],
                        'price_key' => $c['price_key'],
                        'price_factor' => $c['price_factor'] ?? 1,
                        'sort' => $i + 1,
                    ]);
                }
            });
            $library->touch();
        });

        return $item;
    }

    // ---- CSV import (draft only) ----

    public function importPreview(Request $request, AhspLibrary $ahspLibrary, AhspCsvImporter $importer): JsonResponse
    {
        if ($ahspLibrary->isPublished()) {
            return response()->json(['message' => 'Pustaka sudah terbit dan terkunci.'], 409);
        }
        $request->validate(['file' => ['required', 'file', 'max:5120']]);
        $result = $importer->parse((string) file_get_contents($request->file('file')->getRealPath()));
        $existing = $ahspLibrary->items()->pluck('code')->all();

        return response()->json([
            'rows' => $result['rows'],
            'errors' => $result['errors'],
            'items' => collect($result['items'])->values()->map(fn ($i) => [
                'code' => $i['code'], 'name' => $i['name'], 'unit' => $i['unit'], 'work_keys' => $i['work_keys'],
                'components' => count($i['components']), 'exists' => in_array($i['code'], $existing, true),
            ]),
            'component_count' => collect($result['items'])->sum(fn ($i) => count($i['components'])),
        ]);
    }

    public function import(Request $request, AhspLibrary $ahspLibrary, AhspCsvImporter $importer): RedirectResponse
    {
        $this->ensureDraft($ahspLibrary);
        $request->validate(['file' => ['required', 'file', 'max:5120'], 'replace' => ['boolean']]);
        $result = $importer->parse((string) file_get_contents($request->file('file')->getRealPath()));
        if ($result['errors']) {
            return $this->failed('CSV masih punya '.count($result['errors']).' baris bermasalah. Periksa pratinjau lalu perbaiki filenya.');
        }
        $stats = $importer->apply($ahspLibrary, $result['items'], $request->boolean('replace'));
        log_activity("Impor CSV ke pustaka AHSP {$ahspLibrary->code} v{$ahspLibrary->version}", $ahspLibrary, $stats, action: 'ahsp.imported');

        return $this->back("Impor selesai: {$stats['created']} item baru, {$stats['updated']} diperbarui, {$stats['deleted']} dihapus.");
    }

    // ---- Lifecycle ----

    public function publish(AhspLibrary $ahspLibrary): RedirectResponse
    {
        $this->ensureDraft($ahspLibrary, 'Pustaka ini sudah terbit.');
        if ($problems = $ahspLibrary->publishProblems()) {
            return $this->failed('Belum bisa terbit: '.implode(' ', array_slice($problems, 0, 5)));
        }
        $ahspLibrary->update(['published_at' => now()]);
        log_activity("Terbitkan pustaka AHSP {$ahspLibrary->code} v{$ahspLibrary->version}", $ahspLibrary, action: 'ahsp.published');

        return $this->back('Pustaka diterbitkan dan terkunci. Revisi berikutnya lewat "Buat versi baru".');
    }

    public function newVersion(AhspLibrary $ahspLibrary): RedirectResponse
    {
        $draft = AhspLibrary::where('code', $ahspLibrary->code)->whereNull('published_at')->orderByDesc('version')->first();
        if ($draft) {
            return redirect()->route('admin.ahsp.edit', ['ahspLibrary' => $draft->id])
                ->with('alertState', 'warning')->with('alertMessage', "Sudah ada draf v{$draft->version} untuk kode ini. Lanjutkan draf tersebut.");
        }
        $copy = $ahspLibrary->newVersion();
        log_activity("Buat versi baru pustaka AHSP {$copy->code} v{$copy->version} dari v{$ahspLibrary->version}", $copy, action: 'ahsp.new-version');

        return $this->done('admin.ahsp.edit', "Draf v{$copy->version} dibuat dari v{$ahspLibrary->version}.", ['ahspLibrary' => $copy->id]);
    }

    public function toggleActive(AhspLibrary $ahspLibrary): RedirectResponse
    {
        $ahspLibrary->update(['is_active' => ! $ahspLibrary->is_active]);
        $state = $ahspLibrary->is_active ? 'diaktifkan' : 'dinonaktifkan';
        log_activity("Pustaka AHSP {$ahspLibrary->code} v{$ahspLibrary->version} {$state}", $ahspLibrary, action: 'ahsp.toggled');

        return $this->back("Pustaka {$state}.");
    }

    // ---- Guards ----

    /** Published libraries are frozen: every write path calls this first. */
    private function ensureDraft(AhspLibrary $library, string $message = 'Pustaka sudah terbit dan terkunci. Buat versi baru untuk merevisi.'): void
    {
        if ($library->isPublished()) {
            throw new HttpResponseException($this->failed($message));
        }
    }

    private function ensureOwnItem(AhspLibrary $library, AhspItem $item): void
    {
        abort_unless($item->library_id === $library->id, 404);
    }

    private function back(string $message): RedirectResponse
    {
        return redirect()->back()->with('alertState', 'success')->with('alertMessage', $message);
    }
}
