<?php

namespace App\Modules\Quotes\Mail;

use App\Modules\Quotes\Models\QuoteInvitation;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Attachment;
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

    /** Fișa Excel a ofertei: pentru multe linii, furnizorul o completează și o trimite înapoi sau o încarcă pe pagină. */
    public function attachments(): array
    {
        return [
            Attachment::fromData(fn () => app(\App\Shared\SupplierSheet\SupplierSheet::class)->forQuote($this->invitation),
                'oferta-'.$this->invitation->request->number.'.xlsx')
                ->withMime('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'),
        ];
    }
}
