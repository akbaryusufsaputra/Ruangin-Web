<?php

namespace App\Http\Controllers;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

abstract class Controller
{
    /** JSON page for Datatables.vue (Laravel paginator shape), as med-expo's table() actions return. */
    protected function datatable(Builder $query, Request $request, ?callable $map = null): JsonResponse
    {
        $perPage = min(max($request->integer('per_page', 10), 1), 100);
        $page = $query->filter($request->all())->paginateFilter($perPage);

        return response()->json($map ? $page->through($map) : $page);
    }

    /** med-expo flash contract: alertState + alertMessage, read by AdminLayout. */
    protected function done(string $route, string $message = 'Data berhasil disimpan.', array $params = []): RedirectResponse
    {
        return redirect()->route($route, $params)->with('alertState', 'success')->with('alertMessage', $message);
    }

    protected function failed(string $message): RedirectResponse
    {
        return redirect()->back()->withInput()->with('alertState', 'error')->with('alertMessage', $message);
    }

    /** @return list<array{text: string, route: string}> */
    protected function crumbs(array $items): array
    {
        return collect($items)->map(fn ($route, $text) => ['text' => $text, 'route' => $route])->values()->all();
    }
}
