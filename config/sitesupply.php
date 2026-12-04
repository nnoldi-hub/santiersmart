<?php

return [
    'name' => env('APP_NAME', 'SiteSupply'),

    // Ora României pentru „azi”, termene, atenționări (Laravel 12 pornește implicit cu UTC)
    'timezone' => env('APP_TIMEZONE', 'Europe/Bucharest'),

    // Valabilitatea linkului de invitație / resetare parolă (minute)
    'invitation_expire_minutes' => (int) env('SITESUPPLY_INVITATION_EXPIRE', 4320),

    // Câte rânduri pe pagină în listele de date
    'per_page' => 25,

    /*
    | Citirea automată a avizelor (OCR)
    |   none  – fără OCR: poza se atașează, cantitățile se completează manual
    |   demo  – simulare (pentru testare locală, fără cont Azure)
    |   azure – Azure AI Document Intelligence
    */
    'ocr' => [
        'driver' => env('SITESUPPLY_OCR_DRIVER', 'demo'),

        // sub acest prag de încredere câmpurile sunt evidențiate pentru verificare
        'confidence_threshold' => (float) env('SITESUPPLY_OCR_CONFIDENCE', 0.8),

        // citire cu model AI (recomandat: cel mai ieftin și înțelege corecturile scrise de mână)
        'claude' => [
            'key' => env('ANTHROPIC_API_KEY', ''),
            'model' => env('SITESUPPLY_OCR_CLAUDE_MODEL', 'claude-haiku-5-5'),
        ],
        'gemini' => [
            'key' => env('GEMINI_API_KEY', ''),
            'model' => env('SITESUPPLY_OCR_GEMINI_MODEL', 'gemini-3.6-flash'),
        ],

        'azure' => [
            'endpoint' => env('AZURE_DI_ENDPOINT', ''),          // https://<resursa>.cognitiveservices.azure.com
            'key' => env('AZURE_DI_KEY', ''),
            'model' => env('AZURE_DI_MODEL', 'prebuilt-invoice'),
            'api_version' => env('AZURE_DI_API_VERSION', '2024-11-30'),
        ],
    ],

    /*
    | Planificare și atenționări
    */
    'planning' => [
        // zile de la comandă până la livrare, dacă materialul / furnizorul nu are setat altceva
        'default_lead_time_days' => (int) env('SITESUPPLY_LEAD_TIME', 3),
        // cu câte zile înainte de termen apare atenționarea „comandă până la …”
        'order_warning_days' => (int) env('SITESUPPLY_ORDER_WARNING_DAYS', 2),
        // ora la care rulează verificarea zilnică (atenționări + email)
        'daily_at' => env('SITESUPPLY_ALERTS_AT', '07:00'),
    ],
];
