<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\Package;
use App\Models\Transaction;
use App\Services\FounderSlots;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PackageController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $founder = FounderSlots::status();

        $packages = Package::query()
            ->with('entitledFeatures')
            ->where('is_active', true)
            ->listedForSale()
            // Lifetime Founder closes for good once its slots are sold.
            ->when($founder['sold_out'], fn ($q) => $q->where('code', '!=', FounderSlots::PACKAGE_CODE))
            ->orderBy('sort_order')
            ->get()
            ->map(fn (Package $pkg): array => [
                'id' => $pkg->id,
                'code' => $pkg->code,
                'product_type' => $pkg->product_type,
                'store_product_id' => $pkg->store_product_id,
                'name' => $pkg->name,
                'price_idr' => $pkg->price_idr,
                'price_label' => $pkg->formattedPrice(),
                'duration_days' => $pkg->duration_days,
                'duration_label' => $pkg->durationSummary(),
                'is_pro' => (bool) $pkg->is_pro,
                'description' => $pkg->description,
                'features' => $pkg->features ?? [],
                'unlocked_features' => $pkg->entitledFeatures->where('is_active', true)->pluck('feature_code')->values()->all(),
                'limits' => [
                    'max_projects' => $pkg->max_projects,
                    'max_rooms_per_project' => $pkg->max_rooms_per_project,
                    'max_floors_per_project' => $pkg->max_floors_per_project,
                    'max_wa_shares_per_day' => $pkg->max_wa_shares_per_day,
                ],
                // Google Play: "subs" for subscriptions, "inapp" for passes / lifetime / unlocks.
                'play_product_type' => $pkg->product_type === 'subscription' ? 'subs' : 'inapp',
                'purchasable' => $pkg->price_idr > 0 && filled($pkg->store_product_id),
            ])
            ->values();

        return response()->json([
            'packages' => $packages,
            'founder' => $founder,
            'support_whatsapp_number' => AppSetting::adminWhatsappNumber(),
        ]);
    }

    /** The user's payment history: every upgrade transaction, newest first. */
    public function myTransactions(Request $request): JsonResponse
    {
        $transactions = Transaction::query()
            ->with('package:id,code,name')
            ->where('user_id', $request->user()->id)
            ->latest('requested_at')
            ->latest('id')
            ->limit(50)
            ->get()
            ->map(fn (Transaction $trx): array => $trx->toApiArray());

        return response()->json([
            'transactions' => $transactions,
            'count' => $transactions->count(),
        ]);
    }
}
