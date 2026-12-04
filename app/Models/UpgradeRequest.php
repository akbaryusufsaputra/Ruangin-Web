<?php

namespace App\Models;

use App\Models\Concerns\HasDatatable;
use App\Mail\UpgradeRequestedMail;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class UpgradeRequest extends Model
{
    use HasDatatable;

    public array $searchable = ['user.name', 'user.email', 'user_note'];

    public array $filterable = ['status'];
    protected $fillable = [
        'user_id',
        'current_package_id',
        'requested_package_id',
        'status',
        'user_note',
        'admin_note',
        'processed_by',
        'processed_at',
    ];

    protected function casts(): array
    {
        return [
            'processed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function currentPackage(): BelongsTo
    {
        return $this->belongsTo(Package::class, 'current_package_id');
    }

    public function requestedPackage(): BelongsTo
    {
        return $this->belongsTo(Package::class, 'requested_package_id');
    }

    public function processor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'processed_by');
    }

    public static function submitForUser(User $user, Package $requestedPackage, ?string $userNote = null): self
    {
        $req = static::create([
            'user_id' => $user->id,
            'current_package_id' => $user->package_id,
            'requested_package_id' => $requestedPackage->id,
            'status' => 'pending',
            'user_note' => $userNote,
        ]);

        ActivityLog::record(
            action: 'package.upgrade_requested',
            description: "{$user->name} mengajukan request upgrade ke {$requestedPackage->name}.",
            actor: $user,
            subject: $req,
            properties: [
                'requested_package' => $requestedPackage->code,
                'user_note' => $userNote,
            ]
        );

        $req->sendRequestNotifications();

        return $req;
    }

    public function sendRequestNotifications(): void
    {
        $this->loadMissing(['user', 'requestedPackage']);

        // 1. Send confirmation + manual payment/WA instructions to the User
        if ($this->user && $this->user->email) {
            try {
                Mail::to($this->user->email)->send(new UpgradeRequestedMail($this, forAdmin: false));
            } catch (\Throwable $e) {
                Log::warning('Gagal mengirim email konfirmasi request upgrade ke user: ' . $e->getMessage());
            }
        }

        // 2. Send notification email to Admin
        $adminEmail = AppSetting::getValue('admin_notification_email', 'admin@ruangin.local');
        if ($adminEmail) {
            try {
                Mail::to($adminEmail)->send(new UpgradeRequestedMail($this, forAdmin: true));
            } catch (\Throwable $e) {
                Log::warning('Gagal mengirim email notifikasi request upgrade ke admin: ' . $e->getMessage());
            }
        }
    }

    public function approve(
        User $admin,
        ?int $amountPaidIdr = null,
        string $paymentMethod = 'manual_wa',
        ?string $adminNote = null,
        ?CarbonInterface $customExpiresAt = null
    ): PackageHistory {
        $this->loadMissing(['user', 'requestedPackage']);

        $history = $this->user->assignPackageManually(
            newPackage: $this->requestedPackage,
            admin: $admin,
            amountPaidIdr: $amountPaidIdr,
            paymentMethod: $paymentMethod,
            notes: $adminNote ?: $this->user_note,
            customExpiresAt: $customExpiresAt,
        );

        $this->update([
            'status' => 'approved',
            'admin_note' => $adminNote,
            'processed_by' => $admin->id,
            'processed_at' => now(),
        ]);

        return $history;
    }

    public function reject(User $admin, ?string $adminNote = null): void
    {
        $this->update([
            'status' => 'rejected',
            'admin_note' => $adminNote,
            'processed_by' => $admin->id,
            'processed_at' => now(),
        ]);

        ActivityLog::record(
            action: 'package.upgrade_rejected',
            description: "Request upgrade {$this->user?->name} ke {$this->requestedPackage?->name} ditolak.",
            actor: $admin,
            subject: $this,
            properties: ['admin_note' => $adminNote],
        );
    }
}
