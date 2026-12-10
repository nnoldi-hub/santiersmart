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
        return self::status($tenant) === 'expirat';
    }
}
