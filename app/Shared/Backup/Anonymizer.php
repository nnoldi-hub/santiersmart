<?php

namespace App\Shared\Backup;

use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Înlocuiește datele personale dintr-un rând (nume, emailuri, telefoane, adrese, CUI, note),
 * păstrând cantitățile, prețurile, datele și legăturile – ca o versiune nouă să fie testată pe date reale.
 * Parola tuturor utilizatorilor devine PASSWORD (doar în copie).
 */
class Anonymizer
{
    public const PASSWORD = 'copie1234';

    /** Tabele copiate doar ca structură (fără rânduri): sesiuni, cozi, cache, abonamente push, atenționări. */
    public const SKIP_DATA = [
        'sessions', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs',
        'password_reset_tokens', 'push_subscriptions', 'notifications',
        'spv_connections',   // tokenuri ANAF: nu pleacă niciodată într-o copie
    ];

    /** Câmpul „name” devine „<prefix> <id>” în aceste tabele (în rest – materiale, etape, scule – rămâne). */
    private const NAMES = [
        'users' => 'Utilizator',
        'tenants' => 'Firma',
        'suppliers' => 'Furnizor',
        'sites' => 'Șantier',
    ];

    private ?string $passwordHash = null;

    public function skipData(string $table): bool
    {
        return in_array($table, self::SKIP_DATA, true);
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>|null
     */
    public function row(string $table, array $row): ?array
    {
        if ($this->skipData($table)) {
            return null;
        }

        $id = $row['id'] ?? Str::lower(Str::random(6));
        $who = Str::singular(Str::before($table, '_')) ?: 'rand';

        foreach ($row as $column => $value) {
            if ($value === null || $value === '') {
                continue;
            }
            $c = strtolower($column);

            $row[$column] = match (true) {
                $c === 'name' && isset(self::NAMES[$table]) => self::NAMES[$table].' '.$id,
                $c === 'client' => 'Beneficiar '.$id,
                $c === 'password' => $this->passwordHash ??= Hash::make(self::PASSWORD),
                in_array($c, ['remember_token', 'ip_address', 'user_agent', 'two_factor_secret', 'two_factor_recovery_codes'], true) => null,
                // doar valori care chiar sunt adrese (notify_email e o bifă 0/1 și rămâne)
                ($c === 'email' || str_ends_with($c, '_email') || $c === 'emailed_to') && str_contains((string) $value, '@') => $who.$id.'@exemplu.test',
                $c === 'phone' || str_ends_with($c, '_phone') || $c === 'telefon' => '0700'.str_pad((string) ((int) $id % 1000000), 6, '0', STR_PAD_LEFT),
                $c === 'address' || str_ends_with($c, '_address') || $c === 'adresa' => 'Strada Exemplu nr. '.$id,
                $c === 'cui' || str_ends_with($c, '_cui') => 'RO'.(10000000 + (int) $id),
                in_array($c, ['contact_person', 'from_name', 'supplier_name', 'driver_name', 'received_by_name'], true) => 'Persoană '.$id,
                in_array($c, ['note', 'notes', 'subject', 'observations', 'message', 'body', 'error'], true) => '(anonimizat)',
                default => $value,
            };
        }

        return $row;
    }
}
