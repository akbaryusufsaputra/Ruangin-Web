<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Payments move to Google Play Billing: the app buys in-app, sends the purchase token,
 * the server verifies it with the Play Developer API and activates the package itself.
 * The manual "upgrade request → admin approves" flow is retired (its rows stay as history).
 *
 * transactions gains the Play identifiers:
 *   purchase_token     Play purchase token (same token across subscription renewals)
 *   external_order_id  Play order id (GPA.xxxx, renewals get ..0, ..1, …) — one row per order
 *   store_product_id   Play product / subscription id
 *   expires_at         end of the paid period (subscriptions, passes)
 *   acknowledged_at    when the purchase was acknowledged to Play (unacknowledged = auto-refund after 3 days)
 *   refunded_at        refund / chargeback / revoke from Play (status = refunded)
 */
return new class extends Migration
{
    private const RETIRED = ['module.upgrade-requests.index', 'module.upgrade-requests.approve'];

    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->string('purchase_token', 512)->nullable()->after('package_history_id')->index();
            $table->string('external_order_id', 100)->nullable()->unique()->after('purchase_token');
            $table->string('store_product_id', 100)->nullable()->after('external_order_id');
            $table->timestamp('expires_at')->nullable()->after('rejected_at');
            $table->timestamp('acknowledged_at')->nullable()->after('expires_at');
            $table->timestamp('refunded_at')->nullable()->after('acknowledged_at');
            $table->index(['status', 'approved_at']);
        });

        foreach (DB::table('roles')->get(['id', 'permissions']) as $role) {
            $permissions = json_decode($role->permissions ?? '[]', true) ?: [];
            $kept = array_values(array_diff($permissions, self::RETIRED));
            if ($kept !== $permissions) {
                DB::table('roles')->where('id', $role->id)->update(['permissions' => json_encode($kept)]);
            }
        }

        DB::table('app_settings')->whereIn('key', ['manual_payment_info', 'upgrade_wa_template'])->delete();
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropIndex(['status', 'approved_at']);
            $table->dropIndex(['purchase_token']);
            $table->dropUnique(['external_order_id']);
            $table->dropColumn(['purchase_token', 'external_order_id', 'store_product_id', 'expires_at', 'acknowledged_at', 'refunded_at']);
        });
    }
};
