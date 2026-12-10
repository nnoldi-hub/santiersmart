<?php

namespace App\Modules\Quotes\Mail;

use App\Modules\Quotes\Models\QuoteInvitation;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Invitația de ofertare: lista de materiale + linkul unic unde furnizorul completează prețurile. */
class QuoteInvitationMail extends Mailable
{
    use Queueable;

    public function __construct(
        public readonly QuoteInvitation $invitation,
        public readonly string $companyName,
        public readonly ?string $personalMessage = null,
        public readonly bool $reminder = false,
        public readonly ?string $replyToEmail = null,
    ) {}

    public function envelope(): Envelope
    {
        $request = $this->invitation->request;

        return new Envelope(
            subject: ($this->reminder ? 'Reamintire: ' : '').'Cerere de ofertă '.$request->number.' – '.$this->companyName,
            replyTo: $this->replyToEmail ? [new Address($this->replyToEmail)] : [],
        );
    }

    public function content(): Content
    {
        return new Content(view: 'quotes::mail.invitation', with: [
            'invitation' => $this->invitation,
            'request' => $this->invitation->request,
            'lines' => $this->invitation->request->lines,
            'company' => $this->companyName,
            'personal' => $this->personalMessage,
            'reminder' => $this->reminder,
        ]);
    }
}
