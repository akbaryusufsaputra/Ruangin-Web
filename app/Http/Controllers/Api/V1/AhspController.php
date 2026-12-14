<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AhspLibrary;
use App\Models\PriceList;
use App\Models\Region;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * AHSP per daerah for the app (contract: regions, published AHSP libraries, published HSPK
 * price lists). Same delta rule as /pricebook: a full pull returns active rows only;
 * ?updated_after= returns every row changed since then, including is_active=false ones,
 * so the app can drop them. Drafts are never returned.
 */
class AhspController extends Controller
{
    public function regions(Request $request): JsonResponse
    {
        $regions = $this->delta(Region::query()->orderBy('code'), $request)
            ->get()->map(fn (Region $r) => $r->toApiArray());

        return $this->respond(['regions' => $regions]);
    }

    public function libraries(Request $request): JsonResponse
    {
        $query = AhspLibrary::published()->with('items.components')->orderBy('code')->orderBy('version');
        $libraries = $this->delta($query, $request)->get()->map(fn (AhspLibrary $l) => $l->toApiArray());

        return $this->respond(['libraries' => $libraries]);
    }

    public function priceLists(Request $request): JsonResponse
    {
        $query = PriceList::published()->with('entries')->orderBy('region_code')->orderBy('year');

        $codes = collect(explode(',', (string) $request->query('region_codes', '')))
            ->map(fn ($c) => trim($c))->filter()->unique()->values();
        if ($codes->isNotEmpty()) {
            $query->whereIn('region_code', $codes->all());
        }

        $lists = $this->delta($query, $request)->get()->map(fn (PriceList $p) => $p->toApiArray());

        return $this->respond(['price_lists' => $lists]);
    }

    private function delta(Builder $query, Request $request): Builder
    {
        if ($request->filled('updated_after')) {
            try {
                // An unencoded "+07:00" arrives as " 07:00".
                $raw = preg_replace('/ (\d{2}:?\d{2})$/', '+$1', trim((string) $request->query('updated_after')));
                $since = Carbon::parse($raw)->setTimezone(config('app.timezone'));

                return $query->where('updated_at', '>=', $since);
            } catch (\Throwable) {
                // Invalid timestamp: fall back to a full pull.
            }
        }

        return $query->where('is_active', true);
    }

    private function respond(array $data): JsonResponse
    {
        // Keep 70.0 / 1.0 as floats in JSON, as in the contract.
        return response()->json([...$data, 'synced_at' => now()->toIso8601String()], 200, [], JSON_PRESERVE_ZERO_FRACTION);
    }
}
