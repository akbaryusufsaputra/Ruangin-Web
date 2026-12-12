<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AnalyticsEvent;
use App\Models\AppConfig;
use App\Models\ContentItem;
use App\Models\Installation;
use App\Services\AppVersionPolicy;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AppConfigAndTelemetryController extends Controller
{
    public function config(AppVersionPolicy $appVersions): JsonResponse
    {
        $configs = AppConfig::query()
            ->where('is_public', true)
            ->orderBy('config_key')
            ->get();

        $parameters = [];
        $versions = [];

        foreach ($configs as $cfg) {
            $parameters[$cfg->config_key] = $cfg->typedValue();
            $versions[$cfg->config_key] = $cfg->current_version;
        }

        $content = ContentItem::query()
            ->where('status', 'published')
            ->where(function ($q): void {
                $q->whereNull('publish_at')->orWhere('publish_at', '<=', now());
            })
            ->orderBy('sort_order')
            ->get()
            ->map(fn (ContentItem $item): array => [
                'id' => $item->id,
                'type' => $item->content_type,
                'title' => $item->title,
                'body' => $item->body,
                'publish_at' => $item->publish_at?->toIso8601String(),
            ])
            ->values();

        return response()->json([
            'config_versions' => $versions,
            'parameters' => $parameters,
            'content' => $content,
            'app' => $appVersions->configPayload(),
            'server_time' => now()->toIso8601String(),
        ]);
    }

    public function ingestEvents(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'install_uuid' => ['required', 'string', 'max:100'],
            'platform' => ['nullable', 'string', 'max:30'],
            'app_version' => ['nullable', 'string', 'max:30'],
            'device_model' => ['nullable', 'string', 'max:120'],
            'events' => ['required', 'array', 'min:1', 'max:100'],
            'events.*.event_uuid' => ['nullable', 'string', 'max:64'],
            'events.*.event_name' => ['required', 'string', 'max:100'],
            'events.*.channel' => ['nullable', 'string', 'max:50'],
            'events.*.properties' => ['nullable', 'array'],
            'events.*.event_time' => ['nullable', 'date'],
        ]);

        $user = $request->user('sanctum');
        $now = now();

        $installation = Installation::updateOrCreate(
            ['install_uuid' => $validated['install_uuid']],
            [
                'user_id' => $user?->id ?? Installation::where('install_uuid', $validated['install_uuid'])->value('user_id'),
                'platform' => $validated['platform'] ?? 'android',
                'app_version' => $validated['app_version'] ?? null,
                'device_model' => $validated['device_model'] ?? null,
                'last_seen_at' => $now,
            ]
        );

        // A resent batch (offline outbox) carries the same event_uuids: skip what is already stored.
        $seen = AnalyticsEvent::whereIn('event_uuid', array_filter(array_column($validated['events'], 'event_uuid')))
            ->pluck('event_uuid')->flip();

        $inserted = 0;
        foreach ($validated['events'] as $ev) {
            $uuid = $ev['event_uuid'] ?? null;
            if ($uuid !== null && $seen->has($uuid)) {
                continue;
            }
            if ($uuid !== null) {
                $seen[$uuid] = true;
            }

            AnalyticsEvent::create([
                'event_uuid' => $uuid,
                'installation_id' => $installation->id,
                'user_id' => $user?->id ?? $installation->user_id,
                'event_name' => $ev['event_name'],
                'app_version' => $validated['app_version'] ?? null,
                'channel' => $ev['channel'] ?? 'android_app',
                'properties_json' => $ev['properties'] ?? null,
                'event_time' => ! empty($ev['event_time']) ? Carbon::parse($ev['event_time']) : $now,
                'created_at' => $now,
            ]);
            $inserted++;
        }

        return response()->json([
            'message' => 'Telemetry events diterima.',
            'ingested_count' => $inserted,
        ], 201);
    }
}
