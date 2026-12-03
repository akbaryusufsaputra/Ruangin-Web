<?php

namespace App\Models;

use App\Mail\PackageUpgradedMail;
use Carbon\CarbonInterface;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'phone',
        'user_type',
        'is_active',
        'package_id',
        'package_started_at',
        'package_expires_at',
        'package_expiry_reminded_at',
        'package_note',
        'last_login_at',
        'password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'package_started_at' => 'datetime',
            'package_expires_at' => 'datetime',
            'package_expiry_reminded_at' => 'datetime',
            'is_active' => 'boolean',
            'password' => 'hashed',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (User $user): void {
            if (! $user->package_id) {
                $freeId = Package::query()->where('code', 'free')->value('id');
                if ($freeId) {
                    $user->package_id = $freeId;
                    $user->package_started_at ??= now();
                }
            }
        });

        static::updated(function (User $user): void {
            // Instant kill-switch: revoke API tokens & web sessions when deactivated
            if ($user->wasChanged('is_active') && ! $user->is_active) {
                $user->tokens()->delete();
                DB::table('sessions')->where('user_id', $user->id)->delete();

                ActivityLog::record(
                    action: 'user.deactivated',
                    description: "Akun {$user->name} ({$user->email}) dinonaktifkan & seluruh sesi/token dicabut.",
                    subject: $user,
                );
            }
        });
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(Package::class);
    }

    public function packageHistories(): HasMany
    {
        return $this->hasMany(PackageHistory::class)->latest();
    }

    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }

    public function quickCalcItems(): HasMany
    {
        return $this->hasMany(QuickCalcItem::class);
    }

    public function hasExpiredPackage(): bool
    {
        return $this->package_expires_at !== null && $this->package_expires_at->isPast();
    }

    public function effectivePackage(): ?Package
    {
        if ($this->package && ! $this->hasExpiredPackage()) {
            return $this->package;
        }

        return Package::query()->where('code', 'free')->first() ?? $this->package;
    }

    public function isProActive(): bool
    {
        $effective = $this->effectivePackage();

        return $effective ? (bool) $effective->is_pro : false;
    }

    /**
     * Returns the list of unlocked feature_code strings from the user's effective package.
     *
     * @return list<string>
     */
    public function unlockedFeatureCodes(): array
    {
        $effective = $this->effectivePackage();
        if (! $effective) {
            return [];
        }

        return $effective->entitledFeatures()
            ->where('features.is_active', true)
            ->pluck('features.feature_code')
            ->values()
            ->all();
    }

    public function assignPackageManually(
        Package $newPackage,
        ?User $admin = null,
        ?int $amountPaidIdr = null,
        string $paymentMethod = 'manual_wa',
        ?string $notes = null,
        ?CarbonInterface $customExpiresAt = null
    ): PackageHistory {
        $oldPackageId = $this->package_id;
        $startedAt = now();
        $expiresAt = $customExpiresAt ?? (
            ($newPackage->is_pro && $newPackage->duration_days !== null)
                ? $startedAt->copy()->addDays($newPackage->duration_days)
                : null
        );

        $paid = $amountPaidIdr ?? $newPackage->price_idr;

        $this->update([
            'package_id' => $newPackage->id,
            'package_started_at' => $startedAt,
            'package_expires_at' => $expiresAt,
            'package_expiry_reminded_at' => null,
            'package_note' => $notes,
        ]);

        $history = PackageHistory::create([
            'user_id' => $this->id,
            'from_package_id' => $oldPackageId,
            'to_package_id' => $newPackage->id,
            'changed_by' => $admin?->id ?? auth()->id(),
            'amount_paid_idr' => $paid,
            'payment_method' => $paymentMethod,
            'started_at' => $startedAt,
            'expires_at' => $expiresAt,
            'notes' => $notes,
        ]);

        ActivityLog::record(
            action: 'package.assigned',
            description: "Paket {$this->name} diubah ke {$newPackage->name} (" . ($expiresAt ? 's/d ' . $expiresAt->format('d M Y') : 'Selamanya') . ').',
            actor: $admin,
            subject: $this,
            properties: [
                'package_code' => $newPackage->code,
                'amount_paid_idr' => $paid,
                'payment_method' => $paymentMethod,
                'expires_at' => $expiresAt?->toIso8601String(),
                'notes' => $notes,
            ]
        );

        // Send upgrade confirmation email to the user (only when not running CLI seeder)
        if ($this->email && $newPackage->is_pro && ! app()->runningInConsole()) {
            try {
                Mail::to($this->email)->send(new PackageUpgradedMail($this, $newPackage, $history));
            } catch (\Throwable $e) {
                Log::warning('Gagal mengirim email konfirmasi upgrade paket: ' . $e->getMessage());
            }
        } elseif ($this->email && $newPackage->is_pro && app()->runningUnitTests()) {
            Mail::to($this->email)->send(new PackageUpgradedMail($this, $newPackage, $history));
        }

        return $history;
    }

    public function canAccessPanel(Panel $panel): bool
    {
        if (! $this->is_active) {
            return false;
        }

        return $this->hasRole('super_admin')
            || $this->can('access_admin_panel');
    }
}
