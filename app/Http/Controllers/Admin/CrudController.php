<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

/**
 * med-expo's plain CRUD controller (index/table/create/store/edit/update/destroy,
 * inline validation, log_activity, alertState flash) for modules with no extra logic.
 * Subclasses set the properties and rules(); pages live in Pages/Admin/{page}/Index|Form.vue.
 */
abstract class CrudController extends Controller
{
    /** @var class-string<Model> */
    protected string $model;

    protected string $prefix;   // route name segment: admin.{prefix}.*

    protected string $page;     // Inertia page folder

    protected string $section;  // breadcrumb root

    protected string $title;

    protected string $noun;     // used in flash and log messages

    abstract protected function rules(?Model $record): array;

    protected function tableQuery(): Builder
    {
        return $this->model::query()->latest();
    }

    /** Extra props for the form page (select options, etc.). */
    protected function formProps(): array
    {
        return [];
    }

    protected function breadcrumbs(array $extra = []): array
    {
        $index = route("admin.{$this->prefix}.index");

        return $this->crumbs([$this->section => $index, $this->title => $index] + $extra);
    }

    public function index(): Response
    {
        return Inertia::render("Admin/{$this->page}/Index", ['breadcrumbs' => $this->breadcrumbs(), ...$this->formProps()]);
    }

    public function table(Request $request): JsonResponse
    {
        return $this->datatable($this->tableQuery(), $request);
    }

    public function create(): Response
    {
        return $this->form();
    }

    public function edit(): Response
    {
        return $this->form($this->record());
    }

    protected function form(?Model $record = null): Response
    {
        return Inertia::render("Admin/{$this->page}/Form", [
            'breadcrumbs' => $this->breadcrumbs([$record ? 'Edit' : 'Tambah' => url()->current()]),
            'record' => $record,
            ...$this->formProps(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $record = $this->model::create($request->validate($this->rules(null)));
        log_activity("Tambah {$this->noun} ".$this->label($record), $record, action: "{$this->prefix}.created");

        return $this->done("admin.{$this->prefix}.index", "{$this->noun} berhasil ditambahkan.");
    }

    public function update(Request $request): RedirectResponse
    {
        $record = $this->record();
        $record->update($request->validate($this->rules($record)));
        log_activity("Edit {$this->noun} ".$this->label($record), $record, action: "{$this->prefix}.updated");

        return $this->done("admin.{$this->prefix}.index", "{$this->noun} berhasil diperbarui.");
    }

    public function destroy(): RedirectResponse
    {
        $record = $this->record();
        $record->delete();
        log_activity("Hapus {$this->noun} ".$this->label($record), null, action: "{$this->prefix}.deleted");

        return $this->done("admin.{$this->prefix}.index", "{$this->noun} berhasil dihapus.");
    }

    /** The route's single {param}, resolved against $model (subclasses keep untyped signatures). */
    protected function record(): Model
    {
        $key = collect(Route::current()->parameters())->first();

        return $key instanceof Model ? $key : $this->model::findOrFail($key);
    }

    protected function label(Model $record): string
    {
        return (string) ($record->name ?? $record->title ?? $record->label ?? $record->config_key ?? $record->getKey());
    }

    /** ['value' => 'Label'] → [{label, value}] for Field/select. */
    protected static function options(array $map): array
    {
        return collect($map)->map(fn ($label, $value) => compact('label', 'value'))->values()->all();
    }
}
