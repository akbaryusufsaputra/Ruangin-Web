<?php

namespace App\Http\Controllers\Admin;

use App\Models\PriceList;
use App\Models\PriceListEntry;
use App\Models\Region;
use App\Services\Ahsp\PriceListCsvImporter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Daftar Harga (HSPK) per wilayah: draft -> entries / CSV import -> publish (frozen) for
 * GET /api/v1/price-lists. A revision is "Buat versi baru" = draft copy of the entries.
 */
class PriceListController extends CrudController
{
    protected string $model = PriceList::class;

    protected string $prefix = 'price-lists';

    protected string $page = 'PriceList';

    protected string $section = 'Master Data';

    protected string $title = 'Daftar Harga (HSPK)';

    protected string $noun = 'Daftar Harga';

    protected function tableQuery(): Builder
    {
        return PriceList::query()->with('region:code,name')->withCount('entries')
            ->orderBy('region_code')->orderByDesc('year')->latest();
    }

    protected function formProps(): array
    {
        return ['regions' => Region::selectOptions()];
    }

    protected function rules(?Model $record): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'region_code' => ['required', 'string', Rule::exists('regions', 'code')],
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
        ];
    }

    public function store(Request $request): RedirectResponse
    {
        $list = PriceList::create([...$request->validate($this->rules(null)), 'is_active' => true]);
        log_activity("Buat draf daftar harga {$list->name}", $list, action: 'price-lists.created');

        return $this->done('admin.price-lists.edit', 'Draf daftar harga dibuat. Tambahkan harga atau impor CSV.', ['priceList' => $list->id]);
    }

    public function edit(): Response
    {
        /** @var PriceList $list */
        $list = $this->record();
        $list->load(['entries', 'region:code,name']);

        return Inertia::render('Admin/PriceList/Edit', [
            'breadcrumbs' => $this->breadcrumbs([$list->name => url()->current()]),
            'record' => $list,
            'csvColumns' => PriceListCsvImporter::COLUMNS,
            ...$this->formProps(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        /** @var PriceList $list */
        $list = $this->record();
        $this->ensureDraft($list);
        $list->update($request->validate($this->rules($list)));
        log_activity("Edit header daftar harga {$list->name}", $list, action: 'price-lists.updated');

        return $this->back('Header daftar harga disimpan.');
    }

    public function destroy(): RedirectResponse
    {
        /** @var PriceList $list */
        $list = $this->record();
        $this->ensureDraft($list, 'Daftar harga yang sudah terbit tidak bisa dihapus. Nonaktifkan saja.');
        $list->delete();
        log_activity("Hapus draf daftar harga {$list->name}", null, action: 'price-lists.deleted');

        return $this->done('admin.price-lists.index', 'Draf daftar harga dihapus.');
    }

    // ---- Entries (draft only) ----

    public function storeEntry(Request $request, PriceList $priceList): RedirectResponse
    {
        $this->ensureDraft($priceList);
        $entry = $priceList->entries()->create($request->validate($this->entryRules($priceList, null)));
        log_activity("Tambah harga {$entry->price_key} di {$priceList->name}", $priceList, action: 'price-lists.entry-saved');

        return $this->back("Harga {$entry->price_key} ditambahkan.");
    }

    public function updateEntry(Request $request, PriceList $priceList, PriceListEntry $entry): RedirectResponse
    {
        abort_unless($entry->price_list_id === $priceList->id, 404);
        $this->ensureDraft($priceList);
        $entry->update($request->validate($this->entryRules($priceList, $entry)));
        log_activity("Edit harga {$entry->price_key} di {$priceList->name}", $priceList, action: 'price-lists.entry-saved');

        return $this->back("Harga {$entry->price_key} disimpan.");
    }

    public function destroyEntry(PriceList $priceList, PriceListEntry $entry): RedirectResponse
    {
        abort_unless($entry->price_list_id === $priceList->id, 404);
        $this->ensureDraft($priceList);
        $entry->delete();
        log_activity("Hapus harga {$entry->price_key} di {$priceList->name}", $priceList, action: 'price-lists.entry-deleted');

        return $this->back("Harga {$entry->price_key} dihapus.");
    }

    private function entryRules(PriceList $list, ?PriceListEntry $entry): array
    {
        return [
            'price_key' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9_.\-]+$/',
                Rule::unique('price_list_entries')->where('price_list_id', $list->id)->ignore($entry?->id)],
            'label' => ['required', 'string', 'max:255'],
            'unit' => ['required', 'string', 'max:30'],
            'price_idr' => ['required', 'integer', 'min:0'],
        ];
    }

    // ---- CSV import (draft only) ----

    public function importPreview(Request $request, PriceList $priceList, PriceListCsvImporter $importer): JsonResponse
    {
        if ($priceList->isPublished()) {
            return response()->json(['message' => 'Daftar harga sudah terbit dan terkunci.'], 409);
        }
        $request->validate(['file' => ['required', 'file', 'max:5120']]);
        $result = $importer->parse((string) file_get_contents($request->file('file')->getRealPath()));
        $existing = $priceList->entries()->pluck('price_key')->all();

        return response()->json([
            'rows' => $result['rows'],
            'errors' => $result['errors'],
            'entries' => collect($result['entries'])->values()->map(fn ($e) => [
                ...collect($e)->except('line')->all(), 'exists' => in_array($e['price_key'], $existing, true),
            ]),
        ]);
    }

    public function import(Request $request, PriceList $priceList, PriceListCsvImporter $importer): RedirectResponse
    {
        $this->ensureDraft($priceList);
        $request->validate(['file' => ['required', 'file', 'max:5120'], 'replace' => ['boolean']]);
        $result = $importer->parse((string) file_get_contents($request->file('file')->getRealPath()));
        if ($result['errors']) {
            return $this->failed('CSV masih punya '.count($result['errors']).' baris bermasalah. Periksa pratinjau lalu perbaiki filenya.');
        }
        $stats = $importer->apply($priceList, $result['entries'], $request->boolean('replace'));
        log_activity("Impor CSV ke daftar harga {$priceList->name}", $priceList, $stats, action: 'price-lists.imported');

        return $this->back("Impor selesai: {$stats['created']} harga baru, {$stats['updated']} diperbarui, {$stats['deleted']} dihapus.");
    }

    // ---- Lifecycle ----

    public function publish(PriceList $priceList): RedirectResponse
    {
        $this->ensureDraft($priceList, 'Daftar harga ini sudah terbit.');
        if (! $priceList->entries()->exists()) {
            return $this->failed('Belum bisa terbit: daftar harga belum punya entri.');
        }
        $priceList->update(['published_at' => now()]);
        log_activity("Terbitkan daftar harga {$priceList->name}", $priceList, action: 'price-lists.published');

        return $this->back('Daftar harga diterbitkan dan terkunci. Revisi berikutnya lewat "Buat versi baru".');
    }

    public function duplicate(PriceList $priceList): RedirectResponse
    {
        $copy = $priceList->duplicate();
        log_activity("Buat versi baru daftar harga {$copy->name} dari {$priceList->id}", $copy, action: 'price-lists.duplicated');

        return $this->done('admin.price-lists.edit', 'Draf baru dibuat dari daftar harga ini.', ['priceList' => $copy->id]);
    }

    public function toggleActive(PriceList $priceList): RedirectResponse
    {
        $priceList->update(['is_active' => ! $priceList->is_active]);
        $state = $priceList->is_active ? 'diaktifkan' : 'dinonaktifkan';
        log_activity("Daftar harga {$priceList->name} {$state}", $priceList, action: 'price-lists.toggled');

        return $this->back("Daftar harga {$state}.");
    }

    /** Published lists are frozen: every write path calls this first. */
    private function ensureDraft(PriceList $list, string $message = 'Daftar harga sudah terbit dan terkunci. Buat versi baru untuk merevisi.'): void
    {
        if ($list->isPublished()) {
            throw new HttpResponseException($this->failed($message));
        }
    }

    private function back(string $message): RedirectResponse
    {
        return redirect()->back()->with('alertState', 'success')->with('alertMessage', $message);
    }
}
