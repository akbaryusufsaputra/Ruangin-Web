<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Project;
use App\Models\QuickCalcItem;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProjectSyncController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $projects = Project::query()
            ->where('user_id', $request->user()->id)
            ->orderByDesc('client_updated_at')
            ->get()
            ->map(fn (Project $p): array => [
                'client_uuid' => $p->client_uuid,
                'name' => $p->name,
                'project_type' => $p->project_type,
                'default_unit' => $p->default_unit,
                'default_height_m' => $p->default_height_m,
                'floors_count' => $p->floors_count,
                'rooms_count' => $p->rooms_count,
                'total_area_m2' => $p->total_area_m2,
                'estimated_budget_idr' => $p->estimated_budget_idr,
                'payload_json' => $p->payload_json,
                'client_updated_at' => $p->client_updated_at?->toIso8601String(),
                'synced_at' => $p->synced_at?->toIso8601String(),
            ]);

        return response()->json([
            'projects' => $projects,
            'count' => $projects->count(),
        ]);
    }

    public function syncProjects(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'projects' => ['required', 'array', 'max:100'],
            'projects.*.client_uuid' => ['required', 'string', 'max:100'],
            'projects.*.name' => ['required', 'string', 'max:255'],
            'projects.*.project_type' => ['nullable', 'string', 'max:50'],
            'projects.*.default_unit' => ['nullable', 'string', 'max:16'],
            'projects.*.default_height_m' => ['nullable', 'numeric', 'min:0'],
            'projects.*.floors_count' => ['nullable', 'integer', 'min:0'],
            'projects.*.rooms_count' => ['nullable', 'integer', 'min:0'],
            'projects.*.total_area_m2' => ['nullable', 'numeric', 'min:0'],
            'projects.*.estimated_budget_idr' => ['nullable', 'integer', 'min:0'],
            'projects.*.payload_json' => ['nullable', 'string'],
            'projects.*.client_updated_at' => ['nullable', 'date'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $syncedUuids = [];
        $now = now();

        foreach ($validated['projects'] as $item) {
            $project = Project::updateOrCreate(
                [
                    'user_id' => $user->id,
                    'client_uuid' => $item['client_uuid'],
                ],
                [
                    'name' => $item['name'],
                    'project_type' => $item['project_type'] ?? 'singleRoom',
                    'default_unit' => $item['default_unit'] ?? 'm',
                    'default_height_m' => $item['default_height_m'] ?? 3.0,
                    'floors_count' => $item['floors_count'] ?? 1,
                    'rooms_count' => $item['rooms_count'] ?? 0,
                    'total_area_m2' => $item['total_area_m2'] ?? 0,
                    'estimated_budget_idr' => $item['estimated_budget_idr'] ?? 0,
                    'payload_json' => $item['payload_json'] ?? null,
                    'client_updated_at' => ! empty($item['client_updated_at'])
                        ? Carbon::parse($item['client_updated_at'])
                        : $now,
                    'synced_at' => $now,
                ]
            );

            $syncedUuids[] = $project->client_uuid;
        }

        ActivityLog::record(
            action: 'project.synced',
            description: "{$user->name} menyinkronkan " . count($syncedUuids) . ' proyek dari aplikasi Mobile.',
            actor: $user,
            properties: ['synced_count' => count($syncedUuids)],
        );

        return response()->json([
            'message' => 'Sinkronisasi proyek berhasil.',
            'synced_count' => count($syncedUuids),
            'synced_uuids' => $syncedUuids,
            'synced_at' => $now->toIso8601String(),
        ]);
    }

    public function destroyProject(Request $request, string $clientUuid): JsonResponse
    {
        $deleted = Project::query()
            ->where('user_id', $request->user()->id)
            ->where('client_uuid', $clientUuid)
            ->delete();

        if (! $deleted) {
            return response()->json(['message' => 'Proyek tidak ditemukan.'], 404);
        }

        return response()->json(['message' => 'Proyek berhasil dihapus dari server.']);
    }

    public function syncQuickCalc(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'items' => ['required', 'array', 'max:200'],
            'items.*.client_uuid' => ['required', 'string', 'max:100'],
            'items.*.client_project_uuid' => ['nullable', 'string', 'max:100'],
            'items.*.category' => ['required', 'string', 'max:50'],
            'items.*.label' => ['required', 'string', 'max:255'],
            'items.*.input_mode' => ['nullable', 'string', 'max:50'],
            'items.*.area_m2' => ['nullable', 'numeric', 'min:0'],
            'items.*.total_estimated_idr' => ['nullable', 'integer', 'min:0'],
            'items.*.config_json' => ['nullable', 'string'],
            'items.*.summary_json' => ['nullable', 'string'],
            'items.*.client_created_at' => ['nullable', 'date'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $now = now();
        $count = 0;

        foreach ($validated['items'] as $item) {
            QuickCalcItem::updateOrCreate(
                [
                    'user_id' => $user->id,
                    'client_uuid' => $item['client_uuid'],
                ],
                [
                    'client_project_uuid' => $item['client_project_uuid'] ?? null,
                    'category' => $item['category'],
                    'label' => $item['label'],
                    'input_mode' => $item['input_mode'] ?? 'dimensions',
                    'area_m2' => $item['area_m2'] ?? 0,
                    'total_estimated_idr' => $item['total_estimated_idr'] ?? 0,
                    'config_json' => $item['config_json'] ?? null,
                    'summary_json' => $item['summary_json'] ?? null,
                    'client_created_at' => ! empty($item['client_created_at'])
                        ? Carbon::parse($item['client_created_at'])
                        : $now,
                    'synced_at' => $now,
                ]
            );
            $count++;
        }

        return response()->json([
            'message' => 'Sinkronisasi Quick Calc berhasil.',
            'synced_count' => $count,
            'synced_at' => $now->toIso8601String(),
        ]);
    }
}
