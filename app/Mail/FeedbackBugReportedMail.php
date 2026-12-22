<?php

namespace App\Mail;

use App\Models\Feedback;
use App\Models\FeedbackComment;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Sent to the admin notification email when a user submits feedback from the app (any
 * category), or when the author adds a comment ($comment) to their own item.
 */
class FeedbackBugReportedMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Feedback $feedback, public ?FeedbackComment $comment = null) {}

    public function envelope(): Envelope
    {
        $category = Feedback::CATEGORIES[$this->feedback->category] ?? $this->feedback->category;

        return new Envelope(
            subject: $this->comment
                ? "Balasan pengirim ({$category}): {$this->feedback->title}"
                : "Masukan baru ({$category}): {$this->feedback->title}",
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'emails.feedback-bug-reported',
            with: [
                'feedback' => $this->feedback,
                'comment' => $this->comment,
                'category' => Feedback::CATEGORIES[$this->feedback->category] ?? $this->feedback->category,
                'reporter' => $this->feedback->user,
                'adminUrl' => route('admin.feedback.show', $this->feedback),
            ],
        );
    }
}
