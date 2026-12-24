<?php

namespace App\Models;

use App\Models\Concerns\HasDatatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Package extends Model
{
    use HasDatatable;

    public array $searchable = ['name', 'code'];

    public array $filterable = ['is_pro', 'is_active'];
    protected $fillable = [
        'code',
        'product_type',
        'store_product_id',
        'name',
        'price_idr',
        'price_label',
        'duration_days',
        'is_pro',
        'max_projects',
        'max_rooms_per_project',
        'max_floors_per_project',
        'max_wa_shares_per_day',
        'description',
        'features',
        'is_active',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'price_idr' => 'integer',
            'duration_days' => 'integer',
            'is_pro' => 'boolean',
            'max_projects' => 'integer',
            'max_rooms_per_project' => 'integer',
            'max_floors_per_project' => 'integer',
            'max_wa_shares_per_day' => 'integer',
            'features' => 'array',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /** Referenced by ledger / history rows (their foreign keys restrict deletes). */
    public function hasHistory(): bool
    {
        return Transaction::where('package_id', $this->id)->exists()
            || PackageHistory::where('to_package_id', $this->id)->orWhere('from_package_id', $this->id)->exists()
            || UpgradeRequest::where('requested_package_id', $this->id)->orWhere('current_package_id', $this->id)->exists();
    }

    public function entitledFeatures(): BelongsToMany
    {
        return $this->belongsToMany(Feature::class, 'package_feature')
            ->withPivot(['limit_value', 'limit_unit'])
            ->withTimestamps();
    }

    public static function productTypeOptions(): array
    {
        return [
            'free' => 'Gratis (Free Tier)',
            'pass' => 'Pass Harian / Jangka Pendek',
            'one_time_unlock' => 'One-Time Unlock (Fitur Khusus)',
            'subscription' => 'Langganan (Bulanan / Tahunan)',
            'lifetime' => 'Lifetime (Sekali Bayar)',
            self::ADMIN_GIFT_TYPE => 'Hadiah Admin (Tidak Dijual)',
        ];
    }

    /** Given only by an admin (Users → Ubah Paket), never sold or listed publicly. */
    public const ADMIN_GIFT_TYPE = 'admin_gift';

    /** "Sahabat Sket": lifetime Pro + Bantuan Prioritas for the closed-beta testers. */
    public const SAHABAT_SKET_CODE = 'sahabat_sket';

    /** Packages shown in the app catalog and on the landing page. */
    public function scopeListedForSale(Builder $query): Builder
    {
        return $query->where('product_type', '!=', self::ADMIN_GIFT_TYPE);
    }

    public function isLifetime(): bool
    {
        return $this->is_pro && $this->duration_days === null;
    }

    public function formattedPrice(): string
    {
        if ($this->price_label) {
            return $this->price_label;
        }

        if ($this->price_idr <= 0) {
            return 'Gratis (Rp0)';
        }

        return 'Rp' . number_format($this->price_idr, 0, ',', '.');
    }

    public function durationSummary(): string
    {
        if ($this->product_type === 'one_time_unlock') {
            return 'Selamanya';
        }

        if (! $this->is_pro) {
            return 'Selamanya (Tier Gratis)';
        }

        if ($this->duration_days === null) {
            return 'Lifetime (Selamanya)';
        }

        return "{$this->duration_days} Hari";
    }
}
