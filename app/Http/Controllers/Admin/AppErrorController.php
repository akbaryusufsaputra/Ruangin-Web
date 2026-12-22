<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AnalyticsEvent;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/**
 * "Laporan Error": app_error events from POST /api/v1/telemetry/events, grouped by
 * properties where + type + message. The payload comes from a public endpoint:
 * the pages render it with text interpolation only.
 */
class AppErrorController extends Controller
{
    // shortcut: groups are built in PHP from the latest WINDOW errors (JSON GROUP BY differs between MySQL and SQLite); move to SQL if that stops covering 90 days.
    private const WINDOW = 10000;

    private function breadcrumbs(): array
    {
        return $this->crumbs(['App Management' => route('admin.app-errors.index'), 'Laporan Error' => route('admin.app-errors.index')]);
    }

    public function index(): Response
    {
        // Selecting the JSON fields (not the whole properties, which carries the stack) keeps the window light.
        $rows = AnalyticsEvent::where('event_name', AnalyticsEvent::APP_ERROR)
            ->latest('id')
            ->limit(self::WINDOW)
            ->get(['id', 'installation_id', 'app_version', 'event_time',
                'properties_json->where as err_where', 'properties_json->type as err_type',
                'properties_json->message as err_message', 'properties_json->fatal as err_fatal']);

        $groups = $rows
            ->groupBy(fn ($r) => json_encode([$r->err_where, $r->err_type, $r->err_message]))
            ->map(fn (Collection $g) => [
                'latest_id' => $g->first()->id,
                'where' => $g->first()->err_where,
                'type' => $g->first()->err_type,
                'message' => $g->first()->err_message,
                // MySQL unquotes JSON true to "true", SQLite returns 1.
                'fatal' => $g->contains(fn ($r) => in_array($r->err_fatal, [true, 1, '1', 'true'], true)),
                'count' => $g->count(),
                'devices' => $g->pluck('installation_id')->filter()->unique()->count(),
                'versions' => $g->pluck('app_version')->filter()->unique()->sort('version_compare')->reverse()->values(),
                'last_seen' => $g->max('event_time'),
            ])
            ->sortBy([['fatal', 'desc'], ['count', 'desc'], ['last_seen', 'desc']])
            ->values();

        return Inertia::render('Admin/AppError/Index', [
            'breadcrumbs' => $this->breadcrumbs(),
            'groups' => $groups,
            'truncated' => $rows->count() >= self::WINDOW,
        ]);
    }

    public function show(AnalyticsEvent $analyticsEvent): Response
    {
        abort_unless($analyticsEvent->event_name === AnalyticsEvent::APP_ERROR, 404);
        // Non-scalar values (hostile payloads) cannot be matched; the group then lists nothing.
        $p = array_map(fn ($v) => is_scalar($v) ? $v : null, $analyticsEvent->properties_json ?? []);

        // Other occurrences of the same group, to compare versions and stacks.
        $occurrences = AnalyticsEvent::with(['user:id,name,email', 'installation:id,device_model'])
            ->where('event_name', AnalyticsEvent::APP_ERROR)
            ->where('properties_json->where', $p['where'] ?? null)
            ->where('properties_json->type', $p['type'] ?? null)
            ->where('properties_json->message', $p['message'] ?? null)
            ->latest('id')
            ->limit(20)
            ->get(['id', 'user_id', 'installation_id', 'app_version', 'event_time']);

        return Inertia::render('Admin/AppError/Show', [
            'breadcrumbs' => [...$this->breadcrumbs(), ['text' => 'Detail', 'route' => route('admin.app-errors.show', $analyticsEvent)]],
            'event' => $analyticsEvent->load(['user:id,name,email', 'installation:id,install_uuid,platform,device_model']),
            'occurrences' => $occurrences,
        ]);
    }
}
