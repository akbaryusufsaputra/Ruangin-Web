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
        $query = PricebookEntry::query()
            ->where('is_active', true)
            ->orderBy('category')
            ->orderBy('label');

        if ($request->filled('category')) {
            $query->where('category', (string) $request->query('category'));
        }

        if ($request->filled('updated_after')) {
            try {
                $since = Carbon::parse((string) $request->query('updated_after'));
                $query->where('updated_at', '>=', $since);
            } catch (\Throwable) {
                // Ignore invalid timestamp filter
            }
        }

        $entries = $query->get()->map(fn (PricebookEntry $entry): array => [
            'key' => $entry->key,
            'category' => $entry->category,
            'label' => $entry->label,
            'unit' => $entry->unit,
            'price_idr' => $entry->price_idr,
            'updated_at' => $entry->updated_at?->toIso8601String(),
        ]);

        return response()->json([
            'entries' => $entries,
            'count' => $entries->count(),
            'synced_at' => now()->toIso8601String(),
        ]);
    }
}
