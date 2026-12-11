<?php

namespace App\Shared\Anaf;

use App\Modules\Suppliers\Models\Supplier;

/** Starea fiscală a unui furnizor, salvată în setările lui (cheia „anaf”). */
final class SupplierStatus
{
    public static function store(Supplier $supplier, ?array $company): void
    {
        $supplier->putSetting('anaf', $company === null
            ? ['checked_at' => now()->toDateTimeString(), 'found' => false]
            : ['checked_at' => now()->toDateTimeString(), 'found' => true, 'vat' => $company['vat'],
                'inactive' => $company['inactive'], 'deregistered' => $company['deregistered'], 'name' => $company['name']]);
    }

    /**
     * Avertismentul de afișat, sau null dacă totul e în regulă / nu s-a verificat.
     *
     * @return array{level: string, short: string, text: string}|null
     */
    public static function warning(Supplier $supplier): ?array
    {
        $a = $supplier->setting('anaf');
        if (! is_array($a) || ! $supplier->cui) {
            return null;
        }
        $when = isset($a['checked_at']) ? ' (verificat la ANAF pe '.\Illuminate\Support\Carbon::parse($a['checked_at'])->format('d.m.Y').')' : '';

        return match (true) {
            ! ($a['found'] ?? true) => ['level' => 'amber', 'short' => 'CUI negăsit la ANAF', 'text' => 'CUI-ul furnizorului nu a fost găsit la ANAF'.$when.'. Verifică dacă e scris corect.'],
            (bool) ($a['deregistered'] ?? false) => ['level' => 'red', 'short' => 'Radiat la ANAF', 'text' => 'Furnizorul figurează radiat la ANAF'.$when.'.'],
            (bool) ($a['inactive'] ?? false) => ['level' => 'red', 'short' => 'Inactiv la ANAF', 'text' => 'Furnizorul e declarat inactiv fiscal la ANAF'.$when.'. TVA-ul de pe facturile lui poate să nu fie deductibil – verifică cu contabilul înainte de a comanda.'],
            ! ($a['vat'] ?? true) => ['level' => 'amber', 'short' => 'Neplătitor TVA', 'text' => 'Furnizorul nu e înregistrat în scopuri de TVA'.$when.'. Facturile lui nu ar trebui să conțină TVA.'],
            default => null,
        };
    }
}
