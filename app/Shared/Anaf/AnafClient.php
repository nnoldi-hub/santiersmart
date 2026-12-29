<?php

namespace App\Shared\Anaf;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Serviciul public ANAF (fără cont): datele unei firme după CUI și starea fiscală
 * (plătitor de TVA, inactiv, radiat). Max 100 CUI-uri pe cerere, max 1 cerere pe secundă.
 * https://webservicesp.anaf.ro/api/PlatitorTvaRest/v9/tva
 */
class AnafClient
{
    private static float $lastCall = 0;

    public static function enabled(): bool
    {
        return (bool) config('sitesupply.anaf.enabled', true);
    }

    /** „RO 123 456” → „123456”; null dacă nu arată a CUI românesc. */
    public static function normalizeCui(?string $cui): ?string
    {
        $digits = preg_replace('/\D/', '', (string) preg_replace('/^\s*RO/i', '', (string) $cui));

        return $digits !== '' && strlen($digits) >= 2 && strlen($digits) <= 10 ? ltrim($digits, '0') ?: null : null;
    }

    /**
     * Datele unei firme. null = CUI negăsit la ANAF.
     *
     * @throws AnafUnavailable când serviciul nu răspunde
     */
    public function lookup(string $cui, ?int $timeout = null): ?array
    {
        $cui = self::normalizeCui($cui);
        if ($cui === null) {
            return null;
        }

        return Cache::remember('anaf:'.$cui.':'.today()->toDateString(), 86400, fn () => $this->lookupMany([$cui], $timeout)[$cui] ?? null)
            ?: null;
    }

    /**
     * @param  list<string>  $cuis
     * @return array<string, array> CUI normalizat => date (doar cele găsite)
     *
     * @throws AnafUnavailable
     */
    public function lookupMany(array $cuis, ?int $timeout = null): array
    {
        $cuis = array_values(array_unique(array_filter(array_map(self::normalizeCui(...), $cuis))));
        $result = [];

        foreach (array_chunk($cuis, 100) as $chunk) {
            $this->throttle();
            try {
                $response = Http::timeout($timeout ?? (int) config('sitesupply.anaf.timeout', 12))->acceptJson()->asJson()
                    ->post(config('sitesupply.anaf.url'), array_map(fn ($c) => ['cui' => (int) $c, 'data' => today()->toDateString()], $chunk));
            } catch (\Throwable $e) {
                throw new AnafUnavailable('ANAF nu răspunde acum: '.$e->getMessage(), 0, $e);
            }
            if (! $response->successful() || ! is_array($response->json('found'))) {
                throw new AnafUnavailable('ANAF nu răspunde acum (cod '.$response->status().').');
            }
            foreach ($response->json('found') as $row) {
                $company = self::parse($row);
                if ($company['cui'] !== null) {
                    $result[$company['cui']] = $company;
                }
            }
        }

        return $result;
    }

    /** Răspunsul ANAF → câmpurile noastre. */
    public static function parse(array $row): array
    {
        $g = $row['date_generale'] ?? [];
        $s = $row['adresa_sediu_social'] ?? [];
        $inactive = $row['stare_inactiv'] ?? [];

        $street = trim(implode(' ', array_filter([
            self::clean($s['sdenumire_Strada'] ?? ''),
            filled($s['snumar_Strada'] ?? null) ? 'nr. '.self::clean($s['snumar_Strada']) : null,
            self::clean($s['sdetalii_Adresa'] ?? ''),
        ])));
        $registration = (string) ($g['stare_inregistrare'] ?? '');

        return [
            'cui' => self::normalizeCui((string) ($g['cui'] ?? '')),
            'name' => self::clean($g['denumire'] ?? ''),
            'reg_com' => self::clean($g['nrRegCom'] ?? ''),
            'address' => $street !== '' ? $street : self::clean($g['adresa'] ?? ''),
            'city' => self::title($s['sdenumire_Localitate'] ?? ''),
            'county' => self::title($s['sdenumire_Judet'] ?? ''),
            'postal_code' => self::clean($s['scod_Postal'] ?? ($g['codPostal'] ?? '')),
            'phone' => self::clean($g['telefon'] ?? ''),
            'vat' => (bool) data_get($row, 'inregistrare_scop_Tva.scpTVA', false),
            'inactive' => (bool) ($inactive['statusInactivi'] ?? false),
            'deregistered' => filled($inactive['dataRadiere'] ?? null) || Str::contains(Str::upper($registration), 'RADIERE'),
            'registration' => self::clean($registration),
        ];
    }

    /** ANAF scrie cu ş/ţ cu sedilă și uneori cu spații duble. */
    private static function clean(mixed $value): string
    {
        return Str::squish(strtr((string) $value, ['ş' => 'ș', 'Ş' => 'Ș', 'ţ' => 'ț', 'Ţ' => 'Ț']));
    }

    /** „MUNICIPIUL BUCUREŞTI” → „Municipiul București”. */
    private static function title(mixed $value): string
    {
        return mb_convert_case(mb_strtolower(self::clean($value)), MB_CASE_TITLE, 'UTF-8');
    }

    private function throttle(): void
    {
        $wait = 1.05 - (microtime(true) - self::$lastCall);
        if (self::$lastCall > 0 && $wait > 0 && ! app()->runningUnitTests()) {
            usleep((int) ($wait * 1_000_000));
        }
        self::$lastCall = microtime(true);
    }
}
