<?php

namespace App\Filament\Widgets;

use App\Models\Package;
use App\Models\PackageHistory;
use App\Models\PricebookEntry;
use App\Models\Project;
use App\Models\QuickCalcItem;
use App\Models\User;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class AuthAccessOverview extends BaseWidget
{
    protected static ?int $sort = 1;

    protected function getStats(): array
    {
        $users = User::with('package')->get();
        $totalUsers = $users->count();
        $activeUsers = $users->where('is_active', true)->count();
        $proUsers = $users->filter(fn (User $u): bool => $u->isProActive())->count();
        $freeUsers = $totalUsers - $proUsers;

        $totalManualRevenue = (int) PackageHistory::sum('amount_paid_idr');
        $totalProjects = Project::count();
        $totalArea = (float) Project::sum('total_area_m2');
        $totalRab = (int) Project::sum('estimated_budget_idr') + (int) QuickCalcItem::sum('total_estimated_idr');
        $pricebookCount = PricebookEntry::where('is_active', true)->count();
        $packageCount = Package::where('is_active', true)->count();

        return [
            Stat::make('Total Pengguna Tim', (string) $totalUsers)
                ->description("{$activeUsers} akun aktif · {$proUsers} Pro · {$freeUsers} Free")
                ->descriptionIcon('heroicon-m-users')
                ->color('primary'),

            Stat::make('User Paket Pro Aktif', "{$proUsers} User")
                ->description("{$packageCount} Master Package tersedia")
                ->descriptionIcon('heroicon-m-sparkles')
                ->color('success'),

            Stat::make('Rekap Pembayaran Manual', 'Rp' . number_format($totalManualRevenue, 0, ',', '.'))
                ->description('Konfirmasi upgrade via WhatsApp')
                ->descriptionIcon('heroicon-m-banknotes')
                ->color('warning'),

            Stat::make('Proyek Tersinkronisasi', "{$totalProjects} Proyek")
                ->description('Total luas: ' . number_format($totalArea, 1, ',', '.') . ' m²')
                ->descriptionIcon('heroicon-m-building-office-2')
                ->color('info'),

            Stat::make('Total Estimasi RAB Tim', 'Rp' . number_format($totalRab, 0, ',', '.'))
                ->description('Akumulasi Proyek & Quick Calc')
                ->descriptionIcon('heroicon-m-calculator')
                ->color('success'),

            Stat::make('Master Pricebook Aktif', "{$pricebookCount} Material")
                ->description('Siap disinkronkan ke aplikasi Mobile')
                ->descriptionIcon('heroicon-m-currency-dollar')
                ->color('gray'),
        ];
    }
}
