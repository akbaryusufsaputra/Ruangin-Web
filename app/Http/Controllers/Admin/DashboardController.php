<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AnalyticsEvent;
use App\Models\Feedback;
use App\Models\Package;
use App\Models\PackageHistory;
use App\Models\PricebookEntry;
use App\Models\Project;
use App\Models\QuickCalcItem;
use App\Models\Transaction;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(Request $request): Response
    {
        $month = $this->resolveMonth($request->query('month'));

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
                'manualRevenue' => (int) Transaction::revenue()->sum('amount_paid_idr'),
                'pendingTransactions' => Transaction::where('status', 'pending')->count(),
                'projects' => Project::count(),
                'totalArea' => (float) Project::sum('total_area_m2'),
                'totalRab' => (int) Project::sum('estimated_budget_idr') + (int) QuickCalcItem::sum('total_estimated_idr'),
                'pricebookCount' => PricebookEntry::where('is_active', true)->count(),
                // Same rule as the "Masukan & Bug" menu badge (HandleInertiaRequests).
                'newFeedback' => Feedback::where('status', 'new')->where('is_hidden', false)->count(),
                'openBugReports' => Feedback::where('category', 'bug_report')->where('status', '!=', 'done')->count(),
                'openTickets' => Feedback::where('category', 'support_ticket')->where('status', '!=', 'done')->count(),
                'fatalErrors7d' => AnalyticsEvent::where('event_name', AnalyticsEvent::APP_ERROR)
                    ->where('properties_json->fatal', true)
                    ->where('created_at', '>=', now()->subDays(7))
                    ->count(),
            ],
            'revenue' => $this->monthlyRevenue($month),
            'latestUpgrades' => auth()->user()->hasAccess('module.packages.index')
                ? PackageHistory::with(['user:id,name', 'toPackage:id,name', 'admin:id,name'])->latest()->limit(5)->get()
                : [],
        ]);
    }

    /** "2026-12" from the month picker; anything else falls back to the current month. */
    private function resolveMonth(mixed $value): CarbonImmutable
    {
        if (is_string($value) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $value)) {
            return CarbonImmutable::createFromFormat('!Y-m', $value)->startOfMonth();
        }

        return CarbonImmutable::now()->startOfMonth();
    }

    /**
     * Revenue booked in a month — approved transactions dated by approved_at
     * (when the admin ACC'd the upgrade) — plus the 12-month trend ending at that month.
     */
    private function monthlyRevenue(CarbonImmutable $month): array
    {
        $start = $month->startOfMonth();
        $end = $month->endOfMonth();

        $rows = Transaction::revenue()
            ->with('package:id,name')
            ->whereBetween('approved_at', [$start, $end])
            ->get(['id', 'package_id', 'amount_paid_idr']);

        $byPackage = $rows->groupBy('package_id')
            ->map(fn ($group) => [
                'package' => $group->first()->package?->name ?? '-',
                'count' => $group->count(),
                'total' => (int) $group->sum('amount_paid_idr'),
            ])
            ->sortByDesc('total')
            ->values();

        $trendStart = $start->subMonths(11);
        $totals = Transaction::revenue()
            ->whereBetween('approved_at', [$trendStart, $end])
            ->get(['approved_at', 'amount_paid_idr'])
            ->groupBy(fn (Transaction $t) => $t->approved_at->format('Y-m'))
            ->map(fn ($group) => (int) $group->sum('amount_paid_idr'));

        $trend = collect(range(0, 11))->map(function (int $i) use ($trendStart, $totals): array {
            $m = $trendStart->addMonths($i);

            return [
                'month' => $m->format('Y-m'),
                'label' => $m->locale('id')->translatedFormat('M Y'),
                'short' => $m->locale('id')->translatedFormat('M'),
                'total' => $totals->get($m->format('Y-m'), 0),
            ];
        });

        $previous = $trend->get(10)['total'];
        $total = (int) $rows->sum('amount_paid_idr');

        return [
            'month' => $start->format('Y-m'),
            'label' => $start->locale('id')->translatedFormat('F Y'),
            'total' => $total,
            'count' => $rows->count(),
            'previousTotal' => $previous,
            'changePercent' => $previous > 0 ? round(($total - $previous) / $previous * 100, 1) : null,
            'byPackage' => $byPackage,
            'trend' => $trend,
        ];
    }
}
