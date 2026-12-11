<?php

namespace App\Modules\Orders\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Comanda trimisă furnizorului (sau reamintirea de confirmare), cu PDF-ul atașat. */
class OrderToSupplier extends Mailable
{
    use Queueable;

    public function __construct(
        public readonly string $subjectLine,
        public readonly string $body,
        public readonly string $pdf,
        public readonly string $pdfName,
        public readonly ?string $replyToEmail = null,
        public readonly ?string $replyToName = null,
        public readonly ?string $excel = null,
        public readonly ?string $excelName = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->subjectLine,
            replyTo: $this->replyToEmail ? [new Address($this->replyToEmail, $this->replyToName)] : [],
        );
    }

    public function content(): Content
    {
        return new Content(view: 'orders::mail.order', with: ['body' => $this->body, 'poweredBy' => true]);
    }

    /** @return array<int, Attachment> */
    public function attachments(): array
    {
        $files = [Attachment::fromData(fn () => $this->pdf, $this->pdfName)->withMime('application/pdf')];
        if ($this->excel !== null) {
            // fișa Excel de confirmare (cantitate, preț, termen) – se completează și se trimite înapoi
            $files[] = Attachment::fromData(fn () => $this->excel, $this->excelName ?? 'confirmare.xlsx')
                ->withMime('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        }

        return $files;
    }
}
