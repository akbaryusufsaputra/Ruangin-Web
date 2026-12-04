<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * One row per paid upgrade:
 *   upgrade request from the app  → pending
 *   admin approves it             → approved (approved_at = revenue date)
 *   admin rejects it              → rejected
 *   admin assigns a Pro package directly (no request) → approved, source admin_manual
 *
 * Existing upgrade requests and paid package histories are backfilled, and the new
 * module.transactions.index permission goes to every role that could approve requests.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->nullable()->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('package_id')->constrained('packages')->restrictOnDelete();
            $table->foreignId('upgrade_request_id')->nullable()->unique()->constrained('upgrade_requests')->nullOnDelete();
            $table->foreignId('package_history_id')->nullable()->constrained('package_histories')->nullOnDelete();
            $table->string('source', 30)->default('upgrade_request'); // upgrade_request | admin_manual
            $table->string('status', 20)->default('pending')->index(); // pending | approved | rejected
            $table->unsignedBigInteger('amount_idr')->default(0);      // package price when billed
            $table->unsignedBigInteger('amount_paid_idr')->nullable(); // what the admin confirmed
            $table->string('payment_method', 50)->nullable();
            $table->timestamp('requested_at');
            $table->timestamp('approved_at')->nullable()->index();
            $table->timestamp('rejected_at')->nullable();
            $table->foreignId('processed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        $this->backfill();
        $this->grantPermission();
    }

    public function down(): void
    {
        Schema::dropIfExists('transactions');

        foreach (DB::table('roles')->get(['id', 'permissions']) as $role) {
            $permissions = array_values(array_diff(json_decode($role->permissions ?? '[]', true) ?: [], ['module.transactions.index']));
            DB::table('roles')->where('id', $role->id)->update(['permissions' => json_encode($permissions)]);
        }
    }

    private function backfill(): void
    {
        $packages = DB::table('packages')->pluck('price_idr', 'id');
        $claimed = [];

        foreach (DB::table('upgrade_requests')->orderBy('id')->get() as $req) {
            $history = null;
            if ($req->status === 'approved') {
                // The history approve() wrote: same user + package, closest to processed_at.
                $target = strtotime($req->processed_at ?? $req->updated_at);
                $history = DB::table('package_histories')
                    ->where('user_id', $req->user_id)
                    ->where('to_package_id', $req->requested_package_id)
                    ->whereNotIn('id', $claimed ?: [0])
                    ->get()
                    ->sortBy(fn ($h) => abs(strtotime($h->started_at) - $target))
                    ->first();
                if ($history) {
                    $claimed[] = $history->id;
                }
            }

            DB::table('transactions')->insert([
                'user_id' => $req->user_id,
                'package_id' => $req->requested_package_id,
                'upgrade_request_id' => $req->id,
                'package_history_id' => $history?->id,
                'source' => 'upgrade_request',
                'status' => $req->status,
                'amount_idr' => (int) ($packages[$req->requested_package_id] ?? 0),
                'amount_paid_idr' => $history?->amount_paid_idr,
                'payment_method' => $history?->payment_method,
                'requested_at' => $req->created_at,
                'approved_at' => $req->status === 'approved' ? ($history?->started_at ?? $req->processed_at) : null,
                'rejected_at' => $req->status === 'rejected' ? $req->processed_at : null,
                'processed_by' => $req->processed_by,
                'notes' => $req->admin_note ?? $req->user_note,
                'created_at' => $req->created_at,
                'updated_at' => now(),
            ]);
        }

        // Paid assignments an admin made without a request.
        $manual = DB::table('package_histories')
            ->where('amount_paid_idr', '>', 0)
            ->whereNotIn('id', $claimed ?: [0])
            ->orderBy('id')
            ->get();

        foreach ($manual as $history) {
            DB::table('transactions')->insert([
                'user_id' => $history->user_id,
                'package_id' => $history->to_package_id,
                'package_history_id' => $history->id,
                'source' => 'admin_manual',
                'status' => 'approved',
                'amount_idr' => (int) ($packages[$history->to_package_id] ?? 0),
                'amount_paid_idr' => $history->amount_paid_idr,
                'payment_method' => $history->payment_method,
                'requested_at' => $history->started_at,
                'approved_at' => $history->started_at,
                'processed_by' => $history->changed_by,
                'notes' => $history->notes,
                'created_at' => $history->created_at ?? $history->started_at,
                'updated_at' => now(),
            ]);
        }

        foreach (DB::table('transactions')->whereNull('code')->get(['id', 'requested_at']) as $trx) {
            DB::table('transactions')->where('id', $trx->id)->update([
                'code' => sprintf('TRX-%s-%05d', date('Ymd', strtotime($trx->requested_at)), $trx->id),
            ]);
        }
    }

    private function grantPermission(): void
    {
        foreach (DB::table('roles')->get(['id', 'slug', 'permissions']) as $role) {
            $permissions = json_decode($role->permissions ?? '[]', true) ?: [];
            if ($role->slug === 'super-admin' || in_array('module.upgrade-requests.approve', $permissions, true)) {
                $permissions[] = 'module.transactions.index';
                DB::table('roles')->where('id', $role->id)->update(['permissions' => json_encode(array_values(array_unique($permissions)))]);
            }
        }
    }
};
