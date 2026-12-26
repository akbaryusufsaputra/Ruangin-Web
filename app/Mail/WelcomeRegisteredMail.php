<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class WelcomeRegisteredMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public User $user,
        public ?string $temporaryPassword = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Selamat Datang di SketYuk! — Akun Anda Siap Digunakan',
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'emails.welcome-registered',
            with: [
                'user' => $this->user,
                'packageName' => $this->user->effectivePackage()?->name ?? 'Sketyuk Gratis (Free)',
                'temporaryPassword' => $this->temporaryPassword,
            ],
        );
    }
}
