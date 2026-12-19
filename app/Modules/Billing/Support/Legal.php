<?php

namespace App\Modules\Billing\Support;

/**
 * Datele folosite în Termeni de utilizare și Politica de confidențialitate.
 * La orice schimbare de fond a textelor: crește VERSION și UPDATED (versiunea acceptată se salvează la înscriere).
 */
final class Legal
{
    public const VERSION = '2026-12-19';

    public const UPDATED = '19.12.2026';

    /** @return array<string, mixed> */
    public static function data(): array
    {
        $operator = trim((string) config('sitesupply.saas.operator'));

        return [
            'app' => config('app.name'),
            'url' => rtrim((string) config('app.url'), '/'),
            'operator' => $operator !== '' ? $operator : 'operatorul serviciului '.config('app.name'),
            'operator_details' => trim((string) config('sitesupply.saas.operator_details')),
            'email' => config('sitesupply.saas.contact_email'),
            'phone' => config('sitesupply.saas.contact_phone'),
            'updated' => self::UPDATED,
            'launch' => Billing::launch(),
            'period' => Billing::periodLabel(),
            'offer' => Billing::launchOffer(),
            'tiers' => Billing::priceTiers(),
            'vat' => Billing::vatNote(),
            'backup_days' => 30,
            'ai' => filled(config('sitesupply.ocr.claude.key')),
            'ai_gemini' => config('sitesupply.ocr.driver') === 'gemini' && filled(config('sitesupply.ocr.gemini.key')),
        ];
    }
}
