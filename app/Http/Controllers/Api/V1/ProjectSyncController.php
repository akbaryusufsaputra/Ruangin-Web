<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Project;
use App\Models\QuickCalcItem;
use App\Models\User;
use App\Services\AppVersionPolicy;
use App\Services\ProjectPayloadGuard;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Offline-first sync for projects and Quick Calc items, keyed by the app's client_uuid.
 *
 * Deletes are soft (a tombstone with deleted_at). Delta pulls (?updated_after=...) return
 * tombstones too, so every device learns about a delete. A push of a record that was
 * deleted on the server is ignored unless the device edited it after the delete.
 *
 * Both sync writes sit behind the `app.build` middleware (426 for builds below
 * min_build). Project pushes without X-App-Build come from apps that predate
 * Kartu Ruangan and canvas notes, so ProjectPayloadGuard keeps those fields.
 *
 * `scene_json` (optional) is the app's Scene3DData for the admin 3D view. A push without
 * the key keeps the stored scene, so older apps do not wipe it; it is never pulled back.
 */
class ProjectSyncController extends Controller
{
    /** About 8 MB; a two-floor house with roof frame is well under 1 MB. */
    private const SCENE_MAX_CHARS = 8_000_000;

    public function index(Request $request): JsonResponse
    {
        $projects = $this->pull(Project::query(), $request, 'client_updated_at')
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
                'deleted_at' => $p->deleted_at?->toIso8601String(),
            ]);

        return response()->json([
            'projects' => $projects,
            'count' => $projects->count(),
            'server_time' => now()->toIso8601String(),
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
            'projects.*.scene_json' => ['nullable', 'string', 'max:'.self::SCENE_MAX_CHARS],
            'projects.*.client_updated_at' => ['nullable', 'date'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $now = now();
        $synced = [];
        $deleted = [];
        $rejected = [];

        // Package limit: projects already live on the server always sync; only a project that
        // would become a new live one (new, or revived from a delete) counts against max_projects.
        // Rejections ride on a 200 so the app does not treat them as a failed batch and retry forever.
        $maxProjects = $user->effectivePackage()?->max_projects;
        $liveCount = Project::where('user_id', $user->id)->count();
        $appBuild = AppVersionPolicy::buildFrom($request);
        $restored = 0;

        foreach ($validated['projects'] as $item) {
            $clientTime = ! empty($item['client_updated_at']) ? Carbon::parse($item['client_updated_at']) : $now;
            $project = Project::withTrashed()->firstOrNew(['user_id' => $user->id, 'client_uuid' => $item['client_uuid']]);

            if (! $this->acceptPush($project, $clientTime)) {
                $deleted[] = $item['client_uuid'];

                continue;
            }

            $becomesLive = ! $project->exists || $project->trashed();
            if ($becomesLive && $maxProjects !== null && $liveCount >= $maxProjects) {
                $rejected[] = ['client_uuid' => $item['client_uuid'], 'reason' => 'project_limit'];

                continue;
            }
            if ($becomesLive) {
                $liveCount++;
            }

            $payload = $item['payload_json'] ?? null;
            if ($appBuild === null && $project->exists) {
                $kept = ProjectPayloadGuard::keepNewRoomData($project->payload_json, $payload);
                $restored += $kept !== $payload ? 1 : 0;
                $payload = $kept;
            }

            $project->fill([
                'name' => $item['name'],
                'project_type' => $item['project_type'] ?? 'singleRoom',
                'default_unit' => $item['default_unit'] ?? 'm',
                'default_height_m' => $item['default_height_m'] ?? 3.0,
                'floors_count' => $item['floors_count'] ?? 1,
                'rooms_count' => $item['rooms_count'] ?? 0,
                'total_area_m2' => $item['total_area_m2'] ?? 0,
                'estimated_budget_idr' => $item['estimated_budget_idr'] ?? 0,
                'payload_json' => $payload,
                'client_updated_at' => $clientTime,
                'synced_at' => $now,
            ]);
            if (array_key_exists('scene_json', $item)) {
                $project->scene_json = self::validScene($item['scene_json']);
                $project->scene_updated_at = $project->scene_json === null ? null : $now;
            }
            $project->deleted_at = null;
            $project->save();

            $synced[] = $project->client_uuid;
        }

        ActivityLog::record(
            action: 'project.synced',
            description: "{$user->name} menyinkronkan ".count($synced).' proyek dari aplikasi Mobile.',
            actor: $user,
            properties: [
                'synced_count' => count($synced), 'skipped_deleted' => count($deleted), 'rejected_limit' => count($rejected),
                'app_build' => $appBuild, 'room_data_restored' => $restored,
            ],
        );

        return response()->json([
            'message' => 'Sinkronisasi proyek berhasil.',
            'synced_count' => count($synced),
            'synced_uuids' => $synced,
            'deleted_uuids' => $deleted,
            'rejected' => $rejected,
            'limits' => ['max_projects' => $maxProjects],
            'synced_at' => $now->toIso8601String(),
        ]);
    }

    public function destroyProject(Request $request, string $clientUuid): JsonResponse
    {
        return $this->destroy(Project::query(), $request, $clientUuid, 'Proyek');
    }

    public function quickCalcIndex(Request $request): JsonResponse
    {
        $items = $this->pull(QuickCalcItem::query(), $request, 'client_created_at')
            ->map(fn (QuickCalcItem $item): array => [
                'client_uuid' => $item->client_uuid,
                'client_project_uuid' => $item->client_project_uuid,
                'category' => $item->category,
                'label' => $item->label,
                'input_mode' => $item->input_mode,
                'area_m2' => $item->area_m2,
                'total_estimated_idr' => $item->total_estimated_idr,
                'config_json' => $item->config_json,
                'summary_json' => $item->summary_json,
                'client_created_at' => $item->client_created_at?->toIso8601String(),
                'synced_at' => $item->synced_at?->toIso8601String(),
                'deleted_at' => $item->deleted_at?->toIso8601String(),
            ]);

        return response()->json([
            'items' => $items,
            'count' => $items->count(),
            'server_time' => now()->toIso8601String(),
        ]);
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
            'items.*.client_updated_at' => ['nullable', 'date'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $now = now();
        $count = 0;
        $deleted = [];

        foreach ($validated['items'] as $item) {
            $createdAt = ! empty($item['client_created_at']) ? Carbon::parse($item['client_created_at']) : $now;
            $editedAt = ! empty($item['client_updated_at']) ? Carbon::parse($item['client_updated_at']) : $createdAt;
            $calc = QuickCalcItem::withTrashed()->firstOrNew(['user_id' => $user->id, 'client_uuid' => $item['client_uuid']]);

            if (! $this->acceptPush($calc, $editedAt)) {
                $deleted[] = $item['client_uuid'];

                continue;
            }

            $calc->fill([
                'client_project_uuid' => $item['client_project_uuid'] ?? null,
                'category' => $item['category'],
                'label' => $item['label'],
                'input_mode' => $item['input_mode'] ?? 'dimensions',
                'area_m2' => $item['area_m2'] ?? 0,
                'total_estimated_idr' => $item['total_estimated_idr'] ?? 0,
                'config_json' => $item['config_json'] ?? null,
                'summary_json' => $item['summary_json'] ?? null,
                'client_created_at' => $createdAt,
                'synced_at' => $now,
            ]);
            $calc->deleted_at = null;
            $calc->save();
            $count++;
        }

        return response()->json([
            'message' => 'Sinkronisasi Quick Calc berhasil.',
            'synced_count' => $count,
            'deleted_uuids' => $deleted,
            'synced_at' => $now->toIso8601String(),
        ]);
    }

    public function destroyQuickCalc(Request $request, string $clientUuid): JsonResponse
    {
        return $this->destroy(QuickCalcItem::query(), $request, $clientUuid, 'Quick Calc');
    }

    /** The scene as sent when it looks like Scene3DData v1 ({v, floors: [...]}); otherwise null. */
    private static function validScene(?string $scene): ?string
    {
        if (blank($scene)) {
            return null;
        }
        $data = json_decode($scene, true);

        return is_array($data) && is_array($data['floors'] ?? null) && (int) ($data['v'] ?? 1) === 1 ? $scene : null;
    }

    /** Full pull: live rows only. Delta pull (?updated_after=): changed rows, tombstones included. */
    private function pull(Builder $query, Request $request, string $orderColumn)
    {
        $query->where('user_id', $request->user()->id)->orderByDesc($orderColumn);

        if ($request->filled('updated_after')) {
            try {
                $since = Carbon::parse((string) $request->query('updated_after'));
                $query->withTrashed()->where(fn ($q) => $q->where('updated_at', '>=', $since)->orWhere('deleted_at', '>=', $since));
            } catch (\Throwable) {
                // Invalid timestamp: fall back to a full pull.
            }
        }

        return $query->get();
    }

    /** A tombstone wins over a push unless the device edited the record after it was deleted. */
    private function acceptPush(Model $record, Carbon $clientTime): bool
    {
        return ! $record->exists || ! $record->trashed() || $clientTime->gt($record->deleted_at);
    }

    private function destroy(Builder $query, Request $request, string $clientUuid, string $label): JsonResponse
    {
        $record = $query->where('user_id', $request->user()->id)->where('client_uuid', $clientUuid)->first();

        if (! $record) {
            return response()->json(['message' => "{$label} tidak ditemukan."], 404);
        }

        $record->delete();

        return response()->json([
            'message' => "{$label} berhasil dihapus dari server.",
            'deleted_at' => $record->deleted_at?->toIso8601String(),
        ]);
    }
}
