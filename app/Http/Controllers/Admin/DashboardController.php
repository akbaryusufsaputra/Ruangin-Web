<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Package;
use App\Models\PackageHistory;
use App\Models\PricebookEntry;
use App\Models\Project;
use App\Models\QuickCalcItem;
use App\Models\User;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(): Response
    {
        $totalUsers = User::count();
        // Same rule as User::isProActive(): a Pro package that has not expired.
        $proUsers = User::whereHas('package', fn ($q) => $q->where('is_pro', true))
            ->where(fn ($q) => $q->whereNull('package_expires_at')->orWhere('package_expires_at', '>', now()))
            ->count();

        return Inertia::render('Admin/Dashboard', [
            'breadcrumbs' => $this->crumbs(['Dashboard' => route('admin.dashboard.index')]),
            'stats' => [
                'totalUsers' => $totalUsers,
                'activeUsers' => User::where('is_active', true)->count(),
                'proUsers' => $proUsers,
                'freeUsers' => $totalUsers - $proUsers,
                'packageCount' => Package::where('is_active', true)->count(),
                'manualRevenue' => (int) PackageHistory::sum('amount_paid_idr'),
                'projects' => Project::count(),
                'totalArea' => (float) Project::sum('total_area_m2'),
                'totalRab' => (int) Project::sum('estimated_budget_idr') + (int) QuickCalcItem::sum('total_estimated_idr'),
                'pricebookCount' => PricebookEntry::where('is_active', true)->count(),
            ],
            'latestUpgrades' => auth()->user()->hasAccess('module.packages.index')
                ? PackageHistory::with(['user:id,name', 'toPackage:id,name', 'admin:id,name'])->latest()->limit(5)->get()
                : [],
        ]);
    }
}
