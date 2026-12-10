<?php

namespace App\Modules\Quotes\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Mulțumire către furnizorii care au ofertat dar n-au câștigat (opțional). */
class QuoteOutcomeMail extends Mailable
{
    use Queueable;

    public function __construct(public readonly string $subjectLine, public readonly string $body) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine);
    }

    public function content(): Content
    {
        return new Content(view: 'orders::mail.order', with: ['body' => $this->body]);
    }
}
