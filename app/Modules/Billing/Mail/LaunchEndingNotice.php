<?php

namespace App\Modules\Billing\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Către administratorii unei firme: perioada gratuită din programul de lansare se apropie de final. */
class LaunchEndingNotice extends Mailable
{
    public function __construct(public readonly string $company, public readonly string $until) {}

    public function envelope(): Envelope
    {
        $contact = config('sitesupply.saas.contact_email');

        return new Envelope(
            subject: 'Perioada gratuită '.config('app.name').' se încheie pe '.$this->until,
            replyTo: $contact ? [new Address($contact)] : [],
        );
    }

    public function content(): Content
    {
        return new Content(view: 'orders::mail.order', with: ['body' => "Bună ziua,\n\n"
            ."Perioada gratuită din programul de lansare pentru contul firmei {$this->company} se încheie pe {$this->until}.\n\n"
            ."Ce înseamnă asta:\n"
            ."- Nu ai nimic de plătit și nu se plătește nimic automat.\n"
            ."- Contul nu se blochează la această dată; datele rămân neatinse.\n"
            ."- Te contactăm în curând cu ce urmează, iar tu decizi atunci dacă rămâi.\n\n"
            ."Dacă ai întrebări sau nu mai vrei contul, răspunde la acest email.\n\n"
            ."Mulțumim că ai folosit ".config('app.name')."!"]);
    }
}
