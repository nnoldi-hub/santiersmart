<?php

namespace App\Modules\Billing\Support;

/** Datele paginii de prezentare (folosite de ruta /prezentare și de vitrina de pe domeniul principal). */
final class Landing
{
    /** @return array<string, mixed> */
    public static function data(): array
    {
        return [
            'period' => Billing::periodLabel(),
            'launch' => Billing::launch(),
            'offer' => Billing::launchOffer(),
            'offerOpen' => Billing::launchOfferOpen(),
            'tiers' => Billing::priceTiers(),
            'vat' => Billing::vatNote(),
            // linkurile spre aplicație sunt absolute: pe vitrină, /login ar duce la instalarea veche
            'app' => rtrim((string) config('app.url'), '/'),
        ];
    }

    /**
     * Captură din aplicație pusă în public/marketing (ex. hero.png, pas-1.webp). Null = nu există încă,
     * pagina folosește ilustrația desenată.
     */
    public static function shot(string $name): ?string
    {
        foreach (['webp', 'png', 'jpg'] as $ext) {
            if (is_file(public_path("marketing/{$name}.{$ext}"))) {
                return "/marketing/{$name}.{$ext}";
            }
        }

        return null;
    }
}
