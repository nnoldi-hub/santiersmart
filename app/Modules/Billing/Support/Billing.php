<?php

namespace App\Modules\Billing\Support;

use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Carbon;

/**
 * Starea abonamentului unei firme înscrise singure (billing.managed = true).
 * Firmele create altfel (ex. firma prietenului, firmele create de admin) NU sunt gestionate: nu expiră niciodată.
 */
final class Billing
{
    public static function managed(?Tenant $tenant): bool
    {
        return $tenant !== null && (bool) $tenant->setting('billing.managed', false);
    }

    public static function paidUntil(Tenant $tenant): ?Carbon
    {
        $date = $tenant->setting('billing.paid_until');

        return $date ? Carbon::parse($date)->endOfDay() : null;
    }

    /** probă | activ | expirat | negestionat */
    public static function status(?Tenant $tenant): string
    {
        if (! self::managed($tenant)) {
            return 'negestionat';
        }
        if (($paid = self::paidUntil($tenant)) && $paid->isFuture()) {
            return 'activ';
        }
        if ($tenant->trial_ends_at && $tenant->trial_ends_at->isFuture() && ! $paid) {
            return 'proba';
        }

        return 'expirat';
    }

    public static function daysLeft(Tenant $tenant): int
    {
        $end = self::status($tenant) === 'activ' ? self::paidUntil($tenant) : $tenant->trial_ends_at;

        // zile calendaristice rămase (ultima zi inclusă în probă / abonament)
        return $end ? max(0, (int) round(today()->diffInDays($end->copy()->startOfDay(), false))) : 0;
    }

    public static function blocked(?Tenant $tenant): bool
    {
        // în programul de lansare nimeni nu e blocat: n-avem încă ce să încasăm
        return ! self::launch() && self::status($tenant) === 'expirat';
    }

    /** Programul de lansare: gratuit, fără prețuri și fără cerere de abonament. */
    public static function launch(): bool
    {
        return (bool) config('sitesupply.saas.launch', false);
    }

    /** Durata perioadei gratuite în cuvinte: 180 → „6 luni”, 30 → „30 de zile”, 1 → „o zi”. */
    public static function periodLabel(?int $days = null): string
    {
        $days ??= (int) config('sitesupply.saas.trial_days', 30);
        if ($days >= 60 && $days % 30 === 0) {
            $months = intdiv($days, 30);

            return $months === 12 ? 'un an' : $months.' luni';
        }

        return match (true) {
            $days === 1 => 'o zi',
            $days < 20 => $days.' zile',
            default => $days.' de zile',
        };
    }

    /**
     * Promisiunea de preț pentru firmele din programul de lansare (null = nu s-a stabilit încă).
     * Se configurează în .env: SITESUPPLY_LAUNCH_MAX_PRICE, SITESUPPLY_LAUNCH_FIRMS, SITESUPPLY_LAUNCH_PRICE_MONTHS.
     */
    public static function launchOffer(): ?string
    {
        $max = (int) config('sitesupply.saas.launch_offer.max_price');
        if (! self::launch() || $max <= 0) {
            return null;
        }
        $firms = (int) config('sitesupply.saas.launch_offer.firms');
        $months = max(1, (int) config('sitesupply.saas.launch_offer.months', 12));

        // „2 firme”, dar „20 de firme” (de la 20 în sus, în română apare „de”)
        $count = $firms % 100 >= 20 || ($firms >= 100 && $firms % 100 === 0) ? $firms.' de firme' : $firms.' firme';

        return ($firms > 0 ? 'Primele '.$count.' înscrise păstrează' : 'Firmele înscrise în programul de lansare păstrează')
            .' după perioada gratuită un preț de lansare de cel mult '.number_format($max, 0, ',', '.').' lei pe lună + TVA, pentru toată firma, fără limită de utilizatori, timp de cel puțin '
            .($months === 12 ? '12 luni' : $months.' luni').'.';
    }

    /** Mai sunt locuri în oferta de lansare? (fără limită de firme = da) */
    public static function launchOfferOpen(): bool
    {
        if (self::launchOffer() === null) {
            return false;
        }
        $firms = (int) config('sitesupply.saas.launch_offer.firms');

        return $firms <= 0 || Tenant::query()->get(['id', 'settings'])->filter(fn (Tenant $t) => filled($t->setting('billing.launch_offer')))->count() < $firms;
    }
}
