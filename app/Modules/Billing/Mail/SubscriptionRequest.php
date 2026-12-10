<?php

namespace App\Modules\Billing\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Către administratorii platformei: o firmă cere abonament (factură + transfer bancar). */
class SubscriptionRequest extends Mailable
{
    public function __construct(
        public readonly string $company, public readonly int $tenantId, public readonly string $plan, public readonly string $period,
        public readonly string $billingDetails, public readonly string $name, public readonly string $email,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Cerere abonament: '.$this->company.' – '.$this->plan.' '.$this->period, replyTo: [new Address($this->email, $this->name)]);
    }

    public function content(): Content
    {
        return new Content(view: 'orders::mail.order', with: ['body' => "{$this->company} (firma #{$this->tenantId}) cere abonament {$this->plan}, plată {$this->period}.\n\n"
            ."Date de facturare:\n{$this->billingDetails}\n\nCerut de {$this->name} · {$this->email}\n\n"
            ."Emite factura, iar după plată activează abonamentul din ".route('platform.index')]);
    }
}
