<?php

namespace App\Shared\Anaf;

use Illuminate\Support\Facades\RateLimiter;
use Livewire\Component;

/** Căutarea la ANAF dintr-un formular Livewire: validare CUI, limită de cereri, mesaje de eroare pe câmp. */
final class AnafLookup
{
    public static function run(Component $component, string $field, ?string $cui, int $perHour = 60): ?array
    {
        $component->resetErrorBag($field);
        if (! AnafClient::enabled()) {
            return null;
        }
        if (AnafClient::normalizeCui($cui) === null) {
            $component->addError($field, 'Scrie întâi un CUI valid (doar cifre, opțional cu RO în față).');

            return null;
        }
        $key = 'anaf:'.(auth()->id() ?? request()->ip());
        if (RateLimiter::tooManyAttempts($key, $perHour)) {
            $component->addError($field, 'Prea multe căutări la ANAF. Încearcă din nou mai târziu.');

            return null;
        }
        RateLimiter::hit($key, 3600);

        try {
            $company = app(AnafClient::class)->lookup((string) $cui);
        } catch (AnafUnavailable) {
            $component->addError($field, 'ANAF nu răspunde acum. Completează datele manual sau încearcă peste câteva minute.');

            return null;
        }
        if ($company === null) {
            $component->addError($field, 'CUI-ul nu a fost găsit la ANAF. Verifică dacă e scris corect.');
        }

        return $company;
    }
}
