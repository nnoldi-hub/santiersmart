<?php

namespace App\Shared\Support;

use App\Shared\Tenancy\CurrentTenant;

/**
 * Module opționale, pornite/oprite per firmă din „Setări firmă” (implicit oprite).
 */
final class Features
{
    public const MODULES = [
        'stoc' => ['label' => 'Stoc și consum pe șantier', 'description' => 'Stocul fiecărui șantier (recepționat − consumat) și bonuri de consum pe lucrări (acoperiș, electrică, canalizare …).'],
        'transferuri' => ['label' => 'Mutare între șantiere', 'description' => 'Surplusul de pe un șantier trece pe altul, cu document. Necesită „Stoc și consum”.', 'requires' => 'stoc'],
        'retur_inventar' => ['label' => 'Retur și inventar', 'description' => 'Retur la furnizor și corectarea stocului după numărătoarea de pe teren. Necesită „Stoc și consum”.', 'requires' => 'stoc'],
        'oferte' => ['label' => 'Cereri de ofertă', 'description' => 'Din necesar ceri prețuri la mai mulți furnizori (link pe email, fără cont), compari ofertele și transformi câștigătoarele în comenzi.'],
        'scule' => ['label' => 'Scule și echipamente', 'description' => 'Cine are ce sculă sau echipament, pe ce șantier, de când, și returnarea.'],
    ];

    public static function enabled(string $module): bool
    {
        $tenant = app(CurrentTenant::class)->get();

        if (! $tenant || ! array_key_exists($module, self::MODULES)) {
            return false;
        }

        $requires = self::MODULES[$module]['requires'] ?? null;

        return (bool) $tenant->setting('modules.'.$module, false) && ($requires === null || self::enabled($requires));
    }
}
