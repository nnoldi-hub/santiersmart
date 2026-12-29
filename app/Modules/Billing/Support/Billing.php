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
        $tiers = self::priceTiers();
        if (! self::launch() || ($max <= 0 && ! $tiers)) {
            return null;
        }
        $firms = (int) config('sitesupply.saas.launch_offer.firms');
        $months = max(1, (int) config('sitesupply.saas.launch_offer.months', 12));
        $who = $firms > 0 ? 'Primele '.self::firmsLabel($firms).' înscrise păstrează' : 'Firmele înscrise în programul de lansare păstrează';
        $period = $months === 12 ? '12 luni' : $months.' luni';

        if ($tiers) {
            return $who.' după perioada gratuită prețul din grila de lansare (după numărul de șantiere active, fără limită de utilizatori), blocat cel puțin '.$period.'.';
        }

        return $who.' după perioada gratuită un preț de lansare de cel mult '.number_format($max, 0, ',', '.').' lei pe lună '.self::vatNote().', pentru toată firma, fără limită de utilizatori, timp de cel puțin '.$period.'.';
    }

    /** „2 firme”, dar „20 de firme” (de la 20 în sus, în română apare „de”). */
    public static function firmsLabel(int $firms): string
    {
        return $firms % 100 >= 20 || ($firms >= 100 && $firms % 100 === 0) ? $firms.' de firme' : $firms.' firme';
    }

    public static function vatNote(): string
    {
        return trim((string) config('sitesupply.saas.launch_offer.vat_note', '+ TVA')) ?: '+ TVA';
    }

    /**
     * Grila de prețuri după șantiere active (SITESUPPLY_PRICE_TIERS="2:149,5:299,*:499").
     *
     * @return list<array{sites: int|null, label: string, monthly: int, annual: int|null, from: bool}>
     */
    public static function priceTiers(): array
    {
        $raw = trim((string) config('sitesupply.saas.launch_offer.tiers'));
        if ($raw === '') {
            return [];
        }
        $annualMonths = (int) config('sitesupply.saas.launch_offer.annual_months', 10);
        $tiers = [];
        $previous = 0;
        foreach (array_filter(array_map('trim', explode(',', $raw))) as $part) {
            [$sites, $price] = array_pad(array_map('trim', explode(':', $part, 2)), 2, '');
            $monthly = (int) preg_replace('~\D~', '', $price);
            if ($monthly <= 0) {
                continue;
            }
            if ($sites === '*' || $sites === '+') {
                $tiers[] = ['sites' => null, 'label' => 'peste '.$previous.' șantiere active', 'monthly' => $monthly, 'annual' => null, 'from' => true];
                break;
            }
            $n = (int) $sites;
            if ($n <= $previous) {
                continue;
            }
            $tiers[] = ['sites' => $n, 'label' => 'până la '.$n.($n === 1 ? ' șantier activ' : ' șantiere active'), 'monthly' => $monthly,
                'annual' => $annualMonths > 0 ? $monthly * $annualMonths : null, 'from' => false];
            $previous = $n;
        }

        return $tiers;
    }

    /** Treapta din grilă potrivită unui număr de șantiere active (null fără grilă). */
    public static function tierFor(int $activeSites): ?array
    {
        foreach (self::priceTiers() as $tier) {
            if ($tier['sites'] === null || $activeSites <= $tier['sites']) {
                return $tier;
            }
        }

        return null;
    }

    /** Câte locuri mai sunt în oferta de lansare (null = fără limită de firme sau fără ofertă). */
    public static function launchOfferRemaining(): ?int
    {
        $firms = (int) config('sitesupply.saas.launch_offer.firms');
        if ($firms <= 0 || self::launchOffer() === null) {
            return null;
        }
        $taken = Tenant::query()->get(['id', 'settings'])->filter(fn (Tenant $t) => filled($t->setting('billing.launch_offer')))->count();

        return max(0, $firms - $taken);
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
