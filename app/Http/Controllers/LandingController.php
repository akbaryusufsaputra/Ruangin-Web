<?php

namespace App\Http\Controllers;

use App\Models\AppSetting;
use App\Models\Package;
use App\Services\FounderSlots;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Public landing page at "/". Prices come from the active master packages,
 * so a change made in the admin panel shows here without a deploy.
 */
class LandingController extends Controller
{
    public function index(): Response
    {
        $packages = Package::query()
            ->where('is_active', true)
            ->listedForSale()
            ->when(FounderSlots::soldOut(), fn ($q) => $q->where('code', '!=', FounderSlots::PACKAGE_CODE))
            ->orderBy('sort_order')
            ->get(['code', 'product_type', 'name', 'price_idr', 'price_label', 'duration_days', 'is_pro', 'description', 'features'])
            ->map(fn (Package $p) => [
                'code' => $p->code,
                'type' => $p->product_type,
                'name' => $p->name,
                'price_idr' => $p->price_idr,
                'price_label' => $p->price_label,
                'duration_days' => $p->duration_days,
                'is_pro' => $p->is_pro,
                'description' => $p->description,
                'features' => $p->features ?? [],
            ])
            ->values();

        return Inertia::render('Landing/Index', [
            'packages' => $packages,
            'playStoreUrl' => AppSetting::playStoreUrl(),
            // WhatsApp is for Lifetime Founder only (in the app); everyone else uses email or a ticket.
            'contactEmail' => AppSetting::getValue('support_email') ?: null,
        ]);
    }
}
