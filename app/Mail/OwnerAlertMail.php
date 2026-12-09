<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Alerte envoyée au propriétaire par un agent (surveillance, veille de la boîte de réception),
 * en tâche de fond.
 */
class OwnerAlertMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $alertTitle,
        public string $alertBody,
        public string $level,
        public ?string $url = null,
    ) {}

    public function envelope(): Envelope
    {
        $prefix = $this->level === 'urgent' ? '[Urgent] ' : '';

        return new Envelope(subject: "{$prefix}Agent : {$this->alertTitle}");
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.owner-alert');
    }
}
