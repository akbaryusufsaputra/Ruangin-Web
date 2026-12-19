<?php

namespace Tests\Feature;

use App\Models\Package;
use App\Models\Transaction;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DashboardRevenueTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Transaction::query()->delete();
    }

    private function trx(string $status, ?string $approvedAt, int $paid, Package $package, string $source = 'upgrade_request'): void
    {
        Transaction::create([
            'user_id' => User::where('email', 'admin@ruangin.local')->value('id'),
            'package_id' => $package->id,
            'source' => $source,
            'status' => $status,
            'amount_idr' => $package->price_idr,
            'amount_paid_idr' => $status === 'approved' ? $paid : null,
            'requested_at' => '2026-10-01 00:00:00',
            'approved_at' => $approvedAt,
        ]);
    }

    public function test_revenue_is_grouped_by_approval_month(): void
    {
        $pro = Package::where('is_pro', true)->orderBy('id')->firstOrFail();
        $this->trx('approved', '2026-10-31 23:59:59', 50000, $pro);  // previous month
        $this->trx('approved', '2026-11-01 00:00:00', 15000, $pro);  // selected month
        $this->trx('approved', '2026-11-30 12:00:00', 35000, $pro);  // selected month
        $this->trx('approved', '2026-11-15 12:00:00', 0, $pro);      // complimentary, not revenue
        $this->trx('approved', '2026-11-20 12:00:00', 75000, $pro, 'admin_manual'); // assigned by admin: free
        $this->trx('pending', null, 0, $pro);                        // not paid yet
        $this->trx('rejected', null, 0, $pro);
        $this->trx('approved', '2026-12-01 00:00:00', 99000, $pro);  // next month

        $admin = User::where('email', 'admin@ruangin.local')->firstOrFail();

        $this->actingAs($admin)
            ->get('/backend/dashboard?month=2026-11')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Dashboard')
                ->where('stats.manualRevenue', 199000)
                ->where('stats.pendingTransactions', 1)
                ->where('revenue.month', '2026-11')
                ->where('revenue.total', 50000)
                ->where('revenue.count', 2)
                ->where('revenue.previousTotal', 50000)
                ->where('revenue.changePercent', 0)
                ->where('revenue.byPackage.0.total', 50000)
                ->has('revenue.trend', 12)
                ->where('revenue.trend.11.month', '2026-11')
                ->where('revenue.trend.11.total', 50000)
                ->where('revenue.trend.10.total', 50000)
            );
    }

    public function test_invalid_month_falls_back_to_current_month(): void
    {
        $admin = User::where('email', 'admin@ruangin.local')->firstOrFail();

        $this->actingAs($admin)
            ->get('/backend/dashboard?month=bogus')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('revenue.month', now()->format('Y-m'))
                ->where('revenue.total', 0)
                ->where('revenue.changePercent', null)
            );
    }
}
