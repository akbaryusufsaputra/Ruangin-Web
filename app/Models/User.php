<?php

namespace App\Models;

use App\Mail\PackageUpgradedMail;
use App\Models\Concerns\HasDatatable;
use App\Services\Referral\ProRewards;
use App\Services\FounderSlots;
use Carbon\CarbonInterface;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasDatatable, HasFactory, Notifiable, SoftDeletes, TwoFactorAuthenticatable;

    public array $searchable = ['name', 'email', 'phone'];

    public array $filterable = ['package_id', 'is_active'];

    protected $fillable = [
        'name',
        'email',
        'google_id',
        'phone',
        'address',
        'profession',
        'business_name',
        'user_type',
        'last_active_role_id',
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
        'two_factor_secret',
        'two_factor_recovery_codes',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'package_started_at' => 'datetime',
            'package_expires_at' => 'datetime',
            'package_expiry_reminded_at' => 'datetime',
            'two_factor_confirmed_at' => 'datetime',
            'is_active' => 'boolean',
            'password' => 'hashed',
            'deleted_at' => 'datetime',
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

        /*
         * Soft delete keeps the account row so its transactions, package histories and
         * projects stay intact. Sessions and tokens die, and the email is freed so the
         * person can register again.
         */
        static::deleted(function (User $user): void {
            if ($user->isForceDeleting()) {
                return;
            }

            $user->tokens()->delete();
            ContestEntry::where('user_id', $user->id)->first()?->delete(); // with its uploaded files
            DB::table('sessions')->where('user_id', $user->id)->delete();
            $user->forceFill(['email' => "deleted+{$user->id}+{$user->email}", 'is_active' => false])->saveQuietly();
        });

        static::updated(function (User $user): void {
            // Changing or resetting the password signs out every mobile device.
            if ($user->wasChanged('password')) {
                $user->tokens()->delete();
            }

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

    /**
     * Value the app passes to Google Play BillingFlowParams.setObfuscatedAccountId(),
     * so a purchase token can only be redeemed by the account that bought it.
     */
    public function playAccountId(): string
    {
        return hash_hmac('sha256', 'ruangin-user:'.$this->getKey(), (string) config('app.key'));
    }

    /** Back to the Free package; used by the expiry cron and by Google Play refunds/revocations. */
    public function downgradeToFree(string $paymentMethod, string $note): ?PackageHistory
    {
        $target = $this->fallbackPackage();
        if (! $target || $this->package_id === $target->id) {
            return null;
        }

        $previous = $this->package_id;
        $this->update([
            'package_id' => $target->id,
            'package_started_at' => now(),
            'package_expires_at' => null,
            'package_expiry_reminded_at' => null,
            'package_note' => $note,
        ]);

        $history = PackageHistory::create([
            'user_id' => $this->id,
            'from_package_id' => $previous,
            'to_package_id' => $target->id,
            'changed_by' => null,
            'amount_paid_idr' => 0,
            'payment_method' => $paymentMethod,
            'started_at' => now(),
            'expires_at' => null,
            'notes' => $note,
        ]);
        app(ProRewards::class)->activateNext($this); // saved Pro days start now

        return $history;
    }

    /** Lifetime Founder owners (they get Bantuan Prioritas). */
    public function scopeFounders(Builder $query): Builder
    {
        return $query->whereHas('package', fn ($q) => $q->where('code', FounderSlots::PACKAGE_CODE));
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(Package::class);
    }

    public function packageHistories(): HasMany
    {
        return $this->hasMany(PackageHistory::class)->latest();
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class)->latest('requested_at');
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

        return $this->fallbackPackage() ?? $this->package;
    }

    /**
     * What the account keeps once a Pro package ends: a one-time unlock it paid for
     * (Quick Calc Spesialis is sold as permanent), otherwise Free.
     */
    public function fallbackPackage(): ?Package
    {
        $owned = Package::query()
            ->where('product_type', 'one_time_unlock')
            ->whereIn('id', Transaction::query()
                ->where('user_id', $this->id)
                ->where('status', 'approved')
                ->select('package_id'))
            ->orderByDesc('price_idr')
            ->first();

        return $owned ?? Package::query()->where('code', 'free')->first();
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
        ?CarbonInterface $customExpiresAt = null,
        bool $sendMail = true,
    ): PackageHistory {
        $oldPackageId = $this->package_id;
        $startedAt = now();
        $expiresAt = $customExpiresAt ?? (
            ($newPackage->is_pro && $newPackage->duration_days !== null)
                ? $startedAt->copy()->addDays($newPackage->duration_days)
                : null
        );

        $paid = $amountPaidIdr ?? $newPackage->price_idr;
        app(ProRewards::class)->pause($this, $newPackage);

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
            description: "Paket {$this->name} diubah ke {$newPackage->name} (".($expiresAt ? 's/d '.$expiresAt->format('d M Y') : 'Selamanya').').',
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

        // Send upgrade confirmation email to the user (only when not running CLI seeder).
        // $sendMail = false for the sign-up trial: the welcome email already covers it.
        $mailable = $sendMail && $this->email && $newPackage->is_pro;
        if ($mailable && ! app()->runningInConsole()) {
            try {
                Mail::to($this->email)->send(new PackageUpgradedMail($this, $newPackage, $history));
            } catch (\Throwable $e) {
                Log::warning('Gagal mengirim email konfirmasi upgrade paket: '.$e->getMessage());
            }
        } elseif ($mailable && app()->runningUnitTests()) {
            Mail::to($this->email)->send(new PackageUpgradedMail($this, $newPackage, $history));
        }

        return $history;
    }

    /**
     * Whether a role setting lets this account sign in to the mobile app. Accounts with no
     * role at all (legacy rows) are let through rather than locked out.
     */
    public function canUseMobileApp(): bool
    {
        return $this->roles()->where('allow_mobile_login', true)->exists()
            || $this->roles()->doesntExist();
    }

    /**
     * Ends every way in that was set up before the email was proven: the password becomes a
     * random one and all tokens and web sessions go. Data, package and purchases stay.
     */
    public function revokeUnprovenAccess(): void
    {
        $this->forceFill(['password' => Str::random(48), 'remember_token' => null])->saveQuietly();
        $this->tokens()->delete();
        DB::table('sessions')->where('user_id', $this->id)->delete();
    }

    /**
     * Self-service account deletion (app or the public /hapus-akun page). Personal data is
     * wiped, projects and quick calc go with a soft delete, and the soft delete of the user
     * itself (see booted()) revokes every token and frees the email. Transactions and package
     * histories stay as financial records, tied to the anonymised row.
     */
    public function deleteAccount(string $channel): void
    {
        DB::transaction(function () use ($channel) {
            $this->projects()->delete();
            $this->quickCalcItems()->delete();
            UserDevice::where('user_id', $this->id)->delete();

            $this->forceFill([
                'name' => 'Akun dihapus',
                'phone' => null,
                'address' => null,
                'profession' => null,
                'business_name' => null,
                'google_id' => null,
            ])->saveQuietly();

            $this->delete();

            ActivityLog::record(
                action: 'auth.account_deleted',
                description: "User #{$this->id} menghapus akunnya sendiri ({$channel}).",
                actor: null,
                subject: $this,
                properties: ['channel' => $channel],
            );
        });
    }

    private ?Role $activeRoleMemo = null;

    /** Every role this user holds; the source of truth for permissions. */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class)->withTimestamps();
    }

    /**
     * The role the user is acting as (med-expo). Falls back to the first held role,
     * and to an empty unsaved role so callers never deal with null.
     */
    public function activeRole(): Role
    {
        if ($this->activeRoleMemo !== null) {
            return $this->activeRoleMemo;
        }

        $role = $this->last_active_role_id
            ? $this->roles()->whereKey($this->last_active_role_id)->first()
            : null;

        if (! $role) {
            $role = $this->roles()->orderBy('roles.id')->first();

            if ($role && $this->exists) {
                $this->forceFill(['last_active_role_id' => $role->id])->saveQuietly();
            }
        }

        return $this->activeRoleMemo = $role ?? new Role(['name' => '', 'type' => '', 'permissions' => []]);
    }

    /** Same rule as the has_access middleware: any one of the given permissions is enough. */
    public function hasAccess(string ...$permissions): bool
    {
        return (bool) array_intersect($permissions, $this->activeRole()->permissions ?? []);
    }

    public function isSuperAdmin(): bool
    {
        return $this->roles()->where('slug', config('role.super_admin_slug'))->exists();
    }

    /** Jetstream's default avatar URL, which med-expo's layouts read. */
    public function getProfilePhotoUrlAttribute(): string
    {
        return 'https://ui-avatars.com/api/?name='.urlencode((string) $this->name).'&color=7F9CF5&background=EBF4FF';
    }
}
