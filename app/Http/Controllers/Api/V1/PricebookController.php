<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\PricebookEntry;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PricebookController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        // Full pull: active entries. Delta pull (?updated_after=): every changed entry, including
        // ones an admin deactivated, so the app can drop them (is_active=false).
        $query = PricebookEntry::query()
            ->orderBy('category')
            ->orderBy('label');
        $isDelta = false;

        if ($request->filled('category')) {
            $query->where('category', (string) $request->query('category'));
        }

        if ($request->filled('updated_after')) {
            try {
                $since = Carbon::parse((string) $request->query('updated_after'));
                $query->where('updated_at', '>=', $since);
                $isDelta = true;
            } catch (\Throwable) {
                // Ignore invalid timestamp filter
            }
        }

        if (! $isDelta) {
            $query->where('is_active', true);
        }

        $entries = $query->get()->map(fn (PricebookEntry $entry): array => [
            'key' => $entry->key,
            'category' => $entry->category,
            'label' => $entry->label,
            'unit' => $entry->unit,
            'price_idr' => $entry->price_idr,
            'is_active' => (bool) $entry->is_active,
            'updated_at' => $entry->updated_at?->toIso8601String(),
        ]);

        return response()->json([
            'entries' => $entries,
            'count' => $entries->count(),
            'synced_at' => now()->toIso8601String(),
        ]);
    }
}
