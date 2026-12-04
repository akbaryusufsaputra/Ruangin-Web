<?php

namespace Tests\Feature;

use App\Models\Package;
use App\Models\Transaction;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Admin-side ledger: manual assignments and the Transaksi page. Google Play: GooglePlayBillingTest. */
class TransactionLedgerTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Package $pro;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->seed(DatabaseSeeder::class);
        $this->admin = User::where('email', 'admin@ruangin.local')->firstOrFail();
        $this->pro = Package::where('is_pro', true)->where('is_active', true)->orderBy('id')->firstOrFail();
    }

    private function mobileUser(): User
    {
        $res = $this->postJson('/api/v1/auth/register', [
            'name' => 'Budi Mobile', 'email' => 'budi.'.uniqid().'@example.test', 'password' => 'password123',
        ])->assertCreated();

        return User::findOrFail($res->json('user.id'));
    }

    public function test_manual_pro_assignment_is_recorded_but_downgrade_is_not(): void
    {
        $user = $this->mobileUser();
        $free = Package::where('code', 'free')->firstOrFail();

        $this->actingAs($this->admin)->post("/backend/mobile-users/{$user->id}/assign-package", [
            'package_id' => $this->pro->id, 'payment_method' => 'manual_wa', 'amount_paid_idr' => 20000,
        ])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post("/backend/mobile-users/{$user->id}/assign-package", [
            'package_id' => $free->id, 'payment_method' => 'promo_admin', 'amount_paid_idr' => 0,
        ])->assertSessionHasNoErrors();

        $trx = Transaction::where('user_id', $user->id)->sole();
        $this->assertSame('admin_manual', $trx->source);
        $this->assertSame('approved', $trx->status);
        $this->assertSame(20000, $trx->amount_paid_idr);
        $this->assertNotNull($trx->approved_at);
        $this->assertSame($this->admin->id, $trx->processed_by);
    }

    public function test_transactions_page_and_api_list_the_ledger(): void
    {
        $user = $this->mobileUser();
        Transaction::create([
            'user_id' => $user->id, 'package_id' => $this->pro->id, 'source' => 'google_play', 'status' => 'pending',
            'amount_idr' => $this->pro->price_idr, 'purchase_token' => 'secret-token', 'requested_at' => now(),
        ]);

        $this->actingAs($this->admin)->get('/backend/transactions')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Transaction/Index')
                ->where('summary.pendingCount', 1)
                ->where('summary.pendingTotal', $this->pro->price_idr)
            );

        $this->actingAs($this->admin)->getJson('/backend/transactions/table?filters[source]=google_play')
            ->assertOk()
            ->assertJsonFragment(['status' => 'pending'])
            ->assertJsonMissing(['purchase_token' => 'secret-token']);

        $this->app['auth']->forgetGuards();
        $token = $user->createToken('t')->plainTextToken;
        $this->withToken($token)->getJson('/api/v1/transactions')
            ->assertOk()
            ->assertJsonPath('count', 1)
            ->assertJsonPath('transactions.0.status', 'pending');
    }
}
