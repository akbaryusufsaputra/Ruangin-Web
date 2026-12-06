<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\GlobalMaterial;
use App\Models\MaterialSuggestion;
use App\Models\MaterialSuggestionRevision;
use App\Models\User;
use App\Services\Materials\MaterialFormula;
use Carbon\Carbon;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * "Material Saya" suggestions from the app and the approved community catalogue.
 * Contract: docs/api/material_suggestions_api.md in the app repository.
 */
class MaterialSuggestionController extends Controller
{
    /**
     * Idempotent on (suggestion_id, version): a resend answers 200 and stores nothing.
     * A new version of the same suggestion_id is a revision of the same suggestion.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'suggestion_id' => ['required', 'uuid'],
            'version' => ['required', 'integer', 'min:1'],
            'install_uuid' => ['nullable', 'string', 'max:100'],
            'app_version' => ['nullable', 'string', 'max:30'],
            'material' => ['required', 'array'],
            'material.id' => ['required', 'string', 'max:64'],
            'material.version' => ['required', 'integer', 'min:1'],
            'material.name' => ['required', 'string', 'max:120'],
            'material.basis' => ['required', 'string', Rule::in(array_keys(MaterialSuggestion::BASES))],
            'material.waste_pct' => ['required', 'numeric', 'between:0,100'],
            'material.items' => ['required', 'array', 'min:1', 'max:50'],
            'material.items.*.id' => ['required', 'string', 'max:64'],
            'material.items.*.name' => ['required', 'string', 'max:120'],
            'material.items.*.unit' => ['required', 'string', 'max:30'],
            'material.items.*.per_basis' => ['required', 'numeric', 'min:0'],
            'material.items.*.pack_size' => ['required', 'numeric', 'gt:0'],
            'material.items.*.price_idr' => ['nullable', 'integer', 'min:1'],
            'material.items.*.formula' => ['nullable', 'string', function (string $attribute, mixed $value, Closure $fail): void {
                $error = MaterialFormula::validate((string) $value);
                if ($error) {
                    $fail($error->getMessage());
                }
            }],
            'material.updated_at' => ['nullable', 'date'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $version = (int) $validated['version'];
        $material = $this->normalizedMaterial($validated['material']);

        try {
            $created = DB::transaction(function () use ($user, $validated, $version, $material): bool {
                $suggestion = MaterialSuggestion::query()
                    ->where('user_id', $user->id)
                    ->where('suggestion_id', $validated['suggestion_id'])
                    ->lockForUpdate()
                    ->first();

                if ($suggestion && $suggestion->revisions()->where('version', $version)->exists()) {
                    return false;
                }

                $meta = [
                    'install_uuid' => $validated['install_uuid'] ?? null,
                    'app_version' => $validated['app_version'] ?? null,
                ];

                if (! $suggestion) {
                    $suggestion = MaterialSuggestion::create([
                        'user_id' => $user->id,
                        'suggestion_id' => $validated['suggestion_id'],
                        'latest_version' => $version,
                        'name' => $material['name'],
                        'basis' => $material['basis'],
                        'material_json' => $material,
                        'status' => MaterialSuggestion::STATUS_PENDING,
                    ] + $meta);
                } elseif ($version > $suggestion->latest_version) {
                    // A late, older version is kept as history but never replaces the newest one.
                    $suggestion->update([
                        'latest_version' => $version,
                        'name' => $material['name'],
                        'basis' => $material['basis'],
                        'material_json' => $material,
                        'status' => MaterialSuggestion::STATUS_PENDING,
                    ] + $meta);
                }

                MaterialSuggestionRevision::create([
                    'material_suggestion_id' => $suggestion->id,
                    'version' => $version,
                    'material_json' => $material,
                ] + $meta);

                return true;
            });
        } catch (UniqueConstraintViolationException) {
            $created = false; // the same version arrived twice at once
        }

        return response()->json(['status' => 'queued'], $created ? 201 : 200);
    }

    /**
     * Approved materials. Full pull: active only. Delta pull (?updated_since=): every changed
     * material, including withdrawn ones (is_active=false) so the app can drop them.
     */
    public function global(Request $request): JsonResponse
    {
        $query = GlobalMaterial::query()->orderBy('updated_at')->orderBy('id');
        $since = null;
        if ($request->filled('updated_since')) {
            try {
                $since = Carbon::parse((string) $request->query('updated_since'));
            } catch (\Throwable) {
                $since = null; // invalid filter: full pull
            }
        }

        $since ? $query->where('updated_at', '>=', $since) : $query->where('is_active', true);

        return response()->json([
            'materials' => $query->get()->map(fn (GlobalMaterial $m): array => $m->toApiArray())->values(),
            'server_time' => now()->toIso8601String(),
        ]);
    }

    /** Keeps only the contract's fields, with numbers in their contract types. */
    private function normalizedMaterial(array $m): array
    {
        return [
            'id' => (string) $m['id'],
            'version' => (int) $m['version'],
            'name' => trim((string) $m['name']),
            'basis' => (string) $m['basis'],
            'waste_pct' => (float) $m['waste_pct'],
            'items' => array_map(fn (array $item): array => [
                'id' => (string) $item['id'],
                'name' => trim((string) $item['name']),
                'unit' => trim((string) $item['unit']),
                'per_basis' => (float) $item['per_basis'],
                'pack_size' => (float) $item['pack_size'],
                'price_idr' => isset($item['price_idr']) ? (int) $item['price_idr'] : null,
                'formula' => isset($item['formula']) && trim((string) $item['formula']) !== '' ? trim((string) $item['formula']) : null,
            ], array_values($m['items'])),
            'updated_at' => $m['updated_at'] ?? null,
        ];
    }
}
