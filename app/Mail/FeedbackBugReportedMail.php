<?php

namespace App\Mail;

use App\Models\Feedback;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Sent to the admin notification email whenever a user files a bug report from the app. */
class FeedbackBugReportedMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Feedback $feedback) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Laporan bug baru: {$this->feedback->title}",
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'emails.feedback-bug-reported',
            with: [
                'feedback' => $this->feedback,
                'reporter' => $this->feedback->user,
                'adminUrl' => route('admin.feedback.show', $this->feedback),
            ],
        );
    }
}
