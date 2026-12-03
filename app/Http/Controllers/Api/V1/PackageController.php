<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\Package;
use App\Models\UpgradeRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PackageController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var User|null $user */
        $user = $request->user('sanctum');

        $packages = Package::query()
            ->with('entitledFeatures')
            ->where('is_active', true)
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
                'whatsapp_upgrade_url' => $pkg->price_idr > 0
                    ? AppSetting::buildUpgradeWhatsappUrl($pkg, $user)
                    : null,
            ])
            ->values();

        return response()->json([
            'packages' => $packages,
            'admin_whatsapp_number' => AppSetting::adminWhatsappNumber(),
            'manual_payment_info' => AppSetting::getValue('manual_payment_info', ''),
        ]);
    }

    public function storeUpgradeRequest(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'package_code' => ['required', 'string', 'exists:packages,code'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $package = Package::query()
            ->where('code', $validated['package_code'])
            ->where('is_active', true)
            ->firstOrFail();

        if (! $package->is_pro) {
            return response()->json([
                'message' => 'Hanya paket Pro yang dapat diajukan untuk upgrade.',
            ], 422);
        }

        $upgradeRequest = UpgradeRequest::submitForUser($user, $package, $validated['note'] ?? null);

        return response()->json([
            'message' => 'Request upgrade berhasil dicatat. Silakan lanjutkan konfirmasi ke WhatsApp Admin.',
            'upgrade_request' => [
                'id' => $upgradeRequest->id,
                'status' => $upgradeRequest->status,
                'package_code' => $package->code,
                'package_name' => $package->name,
                'price_idr' => $package->price_idr,
                'created_at' => $upgradeRequest->created_at?->toIso8601String(),
            ],
            'manual_payment_info' => AppSetting::getValue('manual_payment_info', ''),
            'whatsapp_url' => AppSetting::buildUpgradeWhatsappUrl($package, $user),
        ], 201);
    }

    public function myUpgradeRequests(Request $request): JsonResponse
    {
        $requests = UpgradeRequest::query()
            ->with('requestedPackage')
            ->where('user_id', $request->user()->id)
            ->latest()
            ->limit(20)
            ->get()
            ->map(fn (UpgradeRequest $req): array => [
                'id' => $req->id,
                'status' => $req->status,
                'package_code' => $req->requestedPackage?->code,
                'package_name' => $req->requestedPackage?->name,
                'user_note' => $req->user_note,
                'admin_note' => $req->admin_note,
                'processed_at' => $req->processed_at?->toIso8601String(),
                'created_at' => $req->created_at?->toIso8601String(),
            ]);

        return response()->json([
            'upgrade_requests' => $requests,
        ]);
    }
}
