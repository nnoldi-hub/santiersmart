<?php

namespace App\Modules\Billing\Mail;

use App\Modules\Billing\Support\Billing;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class WelcomeMail extends Mailable
{
    public function __construct(
        public readonly string $name,
        public readonly string $company,
        public readonly int $days,
        public readonly ?string $until = null,
        public readonly bool $launch = false,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Bine ai venit în '.config('app.name').' – '.$this->company);
    }

    public function content(): Content
    {
        $free = $this->launch
            ? "Contul firmei {$this->company} e gata. Faci parte din programul de lansare: folosești gratuit toate funcțiile "
              .Billing::periodLabel($this->days).($this->until ? " (până pe {$this->until})" : '').".\n"
              ."Nu ai nimic de plătit: nu cerem card și nu emitem facturi. Înainte de final te anunțăm pe email ce urmează și decizi atunci dacă rămâi.\n\n"
            : "Contul firmei {$this->company} e gata și ai ".Billing::periodLabel($this->days)." de probă gratuită, cu toate funcțiile.\n\n";

        return new Content(view: 'orders::mail.order', with: ['body' => "Bună, {$this->name}!\n\n".$free
            ."Primii pași:\n1. Adaugă un șantier și furnizorii cu care lucrezi.\n2. Importă o comandă din Excel sau scrie una nouă și trimite-o furnizorului.\n"
            ."3. Când vine marfa: Recepție din poză (fotografiezi avizul).\n4. Invită colegii din Utilizatori.\n\n"
            .($this->launch ? "Orice părere ne ajută: ce lipsește, ce nu e clar – răspunde direct la acest email.\n\n" : '')
            ."Intră oricând la ".route('login')."\n\nSpor la treabă,\nEchipa ".config('app.name')]);
    }
}
