<?php

namespace App\Models;

use App\Models\Concerns\HasDatatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Payment ledger for packages. Revenue = approved rows with a paid amount, dated by approved_at.
 *
 *   google_play     PlayPurchaseService: pending → approved (one row per Play order, renewals
 *                   included) → refunded when Play voids it
 *   admin_manual    self::recordManual(): admin assigned a Pro package directly (promo, B2B)
 *   upgrade_request legacy manual WhatsApp payments, read-only
 */
class Transaction extends Model
{
    use HasDatatable;

    public const STATUSES = ['pending' => 'Menunggu Pembayaran', 'approved' => 'Lunas', 'rejected' => 'Batal / Ditolak', 'refunded' => 'Refund'];

    public const SOURCES = ['google_play' => 'Google Play', 'admin_manual' => 'Assign Manual Admin', 'upgrade_request' => 'Request WA (lama)'];

    public array $searchable = ['code', 'external_order_id', 'user.name', 'user.email', 'package.name'];

    public array $filterable = ['status', 'source', 'payment_method'];

    protected $hidden = ['purchase_token'];

    protected $fillable = [
        'code',
        'user_id',
        'package_id',
        'upgrade_request_id',
        'package_history_id',
        'purchase_token',
        'external_order_id',
        'store_product_id',
        'source',
        'status',
        'amount_idr',
        'amount_paid_idr',
        'payment_method',
        'requested_at',
        'approved_at',
        'rejected_at',
        'expires_at',
        'acknowledged_at',
        'refunded_at',
        'processed_by',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'amount_idr' => 'integer',
            'amount_paid_idr' => 'integer',
            'requested_at' => 'datetime',
            'approved_at' => 'datetime',
            'rejected_at' => 'datetime',
            'expires_at' => 'datetime',
            'acknowledged_at' => 'datetime',
            'refunded_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::created(function (Transaction $trx): void {
            if (! $trx->code) {
                $trx->forceFill(['code' => sprintf('TRX-%s-%05d', $trx->requested_at->format('Ymd'), $trx->id)])->saveQuietly();
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(Package::class);
    }

    public function upgradeRequest(): BelongsTo
    {
        return $this->belongsTo(UpgradeRequest::class);
    }

    public function packageHistory(): BelongsTo
    {
        return $this->belongsTo(PackageHistory::class);
    }

    public function processor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'processed_by');
    }

    /** Counted as revenue: approved and actually paid. */
    public function scopeRevenue(Builder $query): Builder
    {
        // Packages an admin assigns by hand count as free, whatever amount was typed in.
        return $query->where('status', 'approved')
            ->where('amount_paid_idr', '>', 0)
            ->where('source', '!=', 'admin_manual');
    }

    /** An admin assigned a Pro package without a request (User Mobile / User Admin pages). */
    public static function recordManual(PackageHistory $history, Package $package, ?User $admin): ?self
    {
        if (! $package->is_pro) {
            return null;
        }

        return static::create([
            'user_id' => $history->user_id,
            'package_id' => $package->id,
            'package_history_id' => $history->id,
            'source' => 'admin_manual',
            'status' => 'approved',
            'amount_idr' => (int) $package->price_idr,
            'amount_paid_idr' => $history->amount_paid_idr,
            'payment_method' => $history->payment_method,
            'requested_at' => $history->started_at,
            'approved_at' => $history->started_at,
            'processed_by' => $admin?->id ?? $history->changed_by,
            'notes' => $history->notes,
        ]);
    }

    public function toApiArray(): array
    {
        return [
            'code' => $this->code,
            'status' => $this->status,
            'source' => $this->source,
            'package_code' => $this->package?->code,
            'package_name' => $this->package?->name,
            'amount_idr' => $this->amount_idr,
            'amount_paid_idr' => $this->amount_paid_idr,
            'payment_method' => $this->payment_method,
            'requested_at' => $this->requested_at?->toIso8601String(),
            'approved_at' => $this->approved_at?->toIso8601String(),
            'rejected_at' => $this->rejected_at?->toIso8601String(),
            'refunded_at' => $this->refunded_at?->toIso8601String(),
            'expires_at' => $this->expires_at?->toIso8601String(),
            'order_id' => $this->external_order_id,
            'store_product_id' => $this->store_product_id,
        ];
    }
}
