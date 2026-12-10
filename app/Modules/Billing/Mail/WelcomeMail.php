<?php

namespace App\Modules\Billing\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class WelcomeMail extends Mailable
{
    public function __construct(public readonly string $name, public readonly string $company, public readonly int $days) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Bine ai venit în '.config('app.name').' – '.$this->company);
    }

    public function content(): Content
    {
        return new Content(view: 'orders::mail.order', with: ['body' => "Bună, {$this->name}!\n\n"
            ."Contul firmei {$this->company} e gata și ai {$this->days} de zile de probă gratuită, cu toate funcțiile.\n\n"
            ."Primii pași:\n1. Adaugă un șantier și furnizorii cu care lucrezi.\n2. Importă o comandă din Excel sau scrie una nouă și trimite-o furnizorului.\n"
            ."3. Când vine marfa: Recepție din poză (fotografiezi avizul).\n4. Invită colegii din Utilizatori.\n\n"
            ."Intră oricând la ".route('login')."\n\nSpor la treabă,\nEchipa ".config('app.name')]);
    }
}
