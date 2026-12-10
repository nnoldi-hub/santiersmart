<?php

namespace App\Modules\Billing\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Către administratorii platformei: o firmă nouă s-a înscris. */
class NewSignupNotice extends Mailable
{
    public function __construct(public readonly string $company, public readonly ?string $cui, public readonly string $name, public readonly string $email, public readonly ?string $phone) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Firmă nouă înscrisă: '.$this->company);
    }

    public function content(): Content
    {
        return new Content(view: 'orders::mail.order', with: ['body' => "Firmă nouă în probă:\n\n{$this->company}".($this->cui ? " (CUI {$this->cui})" : '')
            ."\n{$this->name} · {$this->email}".($this->phone ? " · {$this->phone}" : '')."\n\nDetalii: ".route('platform.index')]);
    }
}
