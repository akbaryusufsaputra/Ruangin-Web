<?php

namespace App\Mail;

use App\Models\AppSetting;
use App\Models\UpgradeRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class UpgradeRequestedMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public UpgradeRequest $upgradeRequest,
        public bool $forAdmin = false,
    ) {}

    public function envelope(): Envelope
    {
        $pkgName = $this->upgradeRequest->requestedPackage?->name ?? 'Paket Pro';
        $userName = $this->upgradeRequest->user?->name ?? 'Pengguna';

        return new Envelope(
            subject: $this->forAdmin
                ? "[Ruangin] Request Upgrade Baru: {$userName} → {$pkgName}"
                : "Permintaan Upgrade ke {$pkgName} Diterima — Ruangin",
        );
    }

    public function content(): Content
    {
        $package = $this->upgradeRequest->requestedPackage;
        $user = $this->upgradeRequest->user;

        return new Content(
            markdown: 'emails.upgrade-requested',
            with: [
                'upgradeRequest' => $this->upgradeRequest,
                'forAdmin' => $this->forAdmin,
                'user' => $user,
                'package' => $package,
                'paymentInfo' => AppSetting::getValue('manual_payment_info', ''),
                'whatsappUrl' => $package ? AppSetting::buildUpgradeWhatsappUrl($package, $user) : null,
                'adminUrl' => url('/admin/upgrade-requests'),
            ],
        );
    }
}
