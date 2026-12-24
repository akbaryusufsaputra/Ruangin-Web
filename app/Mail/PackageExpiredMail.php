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

class PackageExpiredMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public User $user,
        public Package $previousPackage,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Masa Aktif {$this->previousPackage->name} Telah Berakhir",
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'emails.package-expired',
            with: [
                'user' => $this->user,
                'previousPackage' => $this->previousPackage,
                'currentPackageName' => $this->user->fallbackPackage()?->name ?? 'Sketyuk Gratis (Free)',
                'renewUrl' => AppSetting::playStoreUrl(),
            ],
        );
    }
}
