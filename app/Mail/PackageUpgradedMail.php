<?php

namespace App\Mail;

use App\Models\Package;
use App\Models\PackageHistory;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class PackageUpgradedMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public User $user,
        public Package $package,
        public PackageHistory $history,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Selamat! Paket {$this->package->name} Anda Sudah Aktif — SketYuk!",
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'emails.package-upgraded',
            with: [
                'user' => $this->user,
                'package' => $this->package,
                'history' => $this->history,
            ],
        );
    }
}
