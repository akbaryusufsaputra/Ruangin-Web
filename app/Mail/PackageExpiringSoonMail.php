<?php

namespace App\Mail;

use App\Models\AppSetting;
use App\Models\Package;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class PackageExpiringSoonMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public User $user,
        public Package $package,
        public int $daysRemaining,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Pengingat: Paket {$this->package->name} Berakhir dalam {$this->daysRemaining} Hari — Ruangin",
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'emails.package-expiring-soon',
            with: [
                'user' => $this->user,
                'package' => $this->package,
                'daysRemaining' => $this->daysRemaining,
                'expiresAt' => $this->user->package_expires_at,
                'whatsappUrl' => AppSetting::buildUpgradeWhatsappUrl($this->package, $this->user),
            ],
        );
    }
}
