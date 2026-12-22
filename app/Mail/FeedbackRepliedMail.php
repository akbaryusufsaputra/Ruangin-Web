<?php

namespace App\Mail;

use App\Models\Feedback;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Tells the author of a feedback item that the team replied ($reply) or marked it done ($reply = null). */
class FeedbackRepliedMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Feedback $feedback, public ?string $reply = null) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->reply === null
                ? "Masukan kamu sudah selesai: {$this->feedback->title}"
                : "Tim SketYuk! membalas masukan kamu: {$this->feedback->title}",
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'emails.feedback-replied',
            with: ['feedback' => $this->feedback, 'reply' => $this->reply, 'user' => $this->feedback->user],
        );
    }
}
