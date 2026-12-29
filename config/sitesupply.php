<?php

return [
    'name' => env('APP_NAME', 'SiteSupply'),

    // Produsul cu abonament (Etapa 4): înscriere firmă nouă + probă. Oprit implicit – la instalarea prietenului rămâne oprit.
    'saas' => [
        'signup' => (bool) env('SITESUPPLY_SIGNUP', false),
        'trial_days' => (int) env('SITESUPPLY_TRIAL_DAYS', 30),
        // Program de lansare: totul gratuit, fără prețuri, fără cerere de abonament și fără blocare la final.
        // Se oprește (false) abia când se pot emite facturi; atunci revin prețurile și pagina de abonament.
        'launch' => (bool) env('SITESUPPLY_LAUNCH', false),
        // planurile afișate pe pagina de prezentare; prețul gol = „la cerere”
        'plans' => [
            ['name' => 'Start', 'price' => env('SITESUPPLY_PRICE_START'), 'for' => 'o echipă mică: până la 3 utilizatori, șantiere nelimitate'],
            ['name' => 'Firmă', 'price' => env('SITESUPPLY_PRICE_FIRMA'), 'for' => 'utilizatori nelimitați, inbox automat, citire avize și răspunsuri cu AI'],
        ],
        'contact_email' => env('SITESUPPLY_CONTACT_EMAIL', env('MAIL_FROM_ADDRESS')),
        'contact_phone' => env('SITESUPPLY_CONTACT_PHONE'),
        // pagina de prezentare: video demo (link YouTube sau fișier .mp4) și studiul de caz (gol = secțiunea nu apare)
        'video_url' => env('SITESUPPLY_VIDEO_URL'),
        'case' => [
            'quote' => env('SITESUPPLY_CASE_QUOTE'),
            'author' => env('SITESUPPLY_CASE_AUTHOR'),
            'role' => env('SITESUPPLY_CASE_ROLE'),
            'company' => env('SITESUPPLY_CASE_COMPANY'),
            'result' => env('SITESUPPLY_CASE_RESULT'),
        ],
        // Promisiunea de preț pentru programul de lansare (gol = nu apare). Ex.: 199 lei, primele 20 de firme, 12 luni.
        // Se afișează pe pagina de prezentare și în Termeni; firmele care o primesc au billing.launch_offer salvat la înscriere.
        'launch_offer' => [
            'max_price' => env('SITESUPPLY_LAUNCH_MAX_PRICE'),
            'firms' => env('SITESUPPLY_LAUNCH_FIRMS'),
            'months' => env('SITESUPPLY_LAUNCH_PRICE_MONTHS', 12),
            // Grila după șantiere active, ex. "2:149,5:299,*:499" (ultima treaptă „*” = „peste …, de la …”).
            // Cu grila setată, promisiunea devine: prețul din grilă rămâne blocat pentru primele firme.
            'tiers' => env('SITESUPPLY_PRICE_TIERS'),
            // Câte luni se plătesc la plata anuală (10 = două luni gratuite; 0 = fără ofertă anuală)
            'annual_months' => env('SITESUPPLY_PRICE_ANNUAL_MONTHS', 10),
            // Ce scrie lângă preț: „+ TVA” sau, dacă nu ești plătitor, „preț final, fără TVA”
            'vat_note' => env('SITESUPPLY_PRICE_VAT_NOTE', '+ TVA'),
        ],
        // Domeniul vitrinei (ex. santiersmart.ro): rădăcina arată prezentarea, restul adreselor merg la legacy_url
        // (instalarea care stătea înainte pe acest domeniu) sau, dacă e gol, la APP_URL. Doar cu înscrierea pornită.
        'marketing_host' => env('SITESUPPLY_MARKETING_HOST'),
        'legacy_url' => env('SITESUPPLY_LEGACY_URL'),
        // Unde sunt găzduite datele (apare pe prezentare doar dacă e completat; scrie doar ce ai verificat)
        'hosting_note' => env('SITESUPPLY_HOSTING_NOTE'),
        // Google Search Console, metoda „etichetă HTML” (codul din content="…"); cu verificarea prin DNS nu e nevoie
        'google_verification' => env('SITESUPPLY_GOOGLE_VERIFICATION'),
        // Alte forme ale numelui, pentru Google (date structurate), ex. "Șantier Smart, Santier Smart"
        'brand_aliases' => env('SITESUPPLY_BRAND_ALIASES'),
        // Cine furnizează serviciul (apare în Termeni și Confidențialitate): nume persoană sau firmă + date de identificare
        'operator' => env('SITESUPPLY_OPERATOR'),
        'operator_details' => env('SITESUPPLY_OPERATOR_DETAILS'),
    ],

    // Administratorii aplicației (pagina „Platformă”, peste toate firmele): emailuri separate prin virgulă.
    // Gol = pagina nu există. Pe instalările clienților rămâne gol.
    'platform' => [
        'admins' => env('SITESUPPLY_PLATFORM_ADMINS', ''),
    ],

    // Versiunea aplicației (fișierul VERSION din rădăcină; tag Git v<versiune>)
    'version' => trim((string) @file_get_contents(base_path('VERSION'))) ?: 'dev',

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
    // SPV / e-Factura prin OAuth ANAF: aplicația înregistrată o dată (Editare profil Oauth), fiecare firmă se conectează cu certificatul ei
    'spv' => [
        'client_id' => env('ANAF_CLIENT_ID'),
        'client_secret' => env('ANAF_CLIENT_SECRET'),
        'authorize_url' => env('ANAF_AUTHORIZE_URL', 'https://logincert.anaf.ro/anaf-oauth2/v1/authorize'),
        'token_url' => env('ANAF_TOKEN_URL', 'https://logincert.anaf.ro/anaf-oauth2/v1/token'),
        'api_url' => env('ANAF_EFACTURA_URL', 'https://api.anaf.ro/prod/FCTEL/rest'),   // test: https://api.anaf.ro/test/FCTEL/rest
        'days' => (int) env('ANAF_SPV_DAYS', 60),
        'send_state' => (bool) env('ANAF_SEND_STATE', false),   // ANAF cere State necompletat
    ],

    // Datele firmelor după CUI, din serviciul public ANAF (fără cont); verificarea săptămânală a furnizorilor
    'anaf' => [
        'enabled' => (bool) env('SITESUPPLY_ANAF', true),
        'url' => env('SITESUPPLY_ANAF_URL', 'https://webservicesp.anaf.ro/api/PlatitorTvaRest/v9/tva'),
        'timeout' => (int) env('SITESUPPLY_ANAF_TIMEOUT', 12),
        // în formulare (înscriere, setări, furnizor) omul așteaptă pe ecran: renunțăm repede și îl lăsăm să scrie singur
        'interactive_timeout' => (int) env('SITESUPPLY_ANAF_INTERACTIVE_TIMEOUT', 4),
    ],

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
    // Inbox automat: documentele primite pe email intră singure în aplicație (sitesupply:inbox, la 10 minute)
    'inbox' => [
        'enabled' => (bool) env('SITESUPPLY_INBOX', false),
        'address' => env('SITESUPPLY_INBOX_ADDRESS', ''),     // ex. aprovizionare@santiersmart.ro (Reply-To la comenzi)
        'host' => env('SITESUPPLY_INBOX_HOST', env('MAIL_HOST', '')),
        'port' => (int) env('SITESUPPLY_INBOX_PORT', 993),
        'encryption' => env('SITESUPPLY_INBOX_ENCRYPTION', 'ssl'),
        'username' => env('SITESUPPLY_INBOX_USERNAME', env('MAIL_USERNAME', '')),
        'password' => env('SITESUPPLY_INBOX_PASSWORD', env('MAIL_PASSWORD', '')),
        'folder' => env('SITESUPPLY_INBOX_FOLDER', 'INBOX'),
        'tenant_id' => env('SITESUPPLY_INBOX_TENANT'),          // firma care primește (implicit prima)
    ],

    // Notificări push pe telefon / browser (chei generate cu: php artisan sitesupply:push-chei)
    'push' => [
        'public_key' => env('VAPID_PUBLIC_KEY', ''),
        'private_key' => env('VAPID_PRIVATE_KEY', ''),
        'subject' => env('VAPID_SUBJECT', 'mailto:'.env('MAIL_FROM_ADDRESS', 'admin@example.com')),
    ],

    // Backup zilnic al bazei de date (sitesupply:backup)
    'backup' => [
        'keep_days' => (int) env('SITESUPPLY_BACKUP_DAYS', 30),
        // copie în afara serverului: arhivă ZIP criptată (AES-256) trimisă zilnic pe email
        'email' => env('SITESUPPLY_BACKUP_EMAIL'),
        'password' => env('SITESUPPLY_BACKUP_PASSWORD'),
        'max_mb' => (int) env('SITESUPPLY_BACKUP_MAX_MB', 15),
    ],

    // Supraveghere: email la eroare (max 1 pe oră pentru aceeași eroare) și verificarea zilnică
    'monitoring' => [
        'enabled' => (bool) env('SITESUPPLY_ERROR_ALERTS', true),
        'email' => env('SITESUPPLY_ERROR_EMAIL'),          // gol = administratorii aplicației (SITESUPPLY_PLATFORM_ADMINS)
        'max_per_hour' => (int) env('SITESUPPLY_ERROR_ALERTS_PER_HOUR', 10),
    ],

    // Sugestii de module pe dashboard, legate de momente din folosire (vezi ModuleSuggestions).
    // false = nicio sugestie pe toată instalarea (ex. o instalare care trebuie să rămână exact cum e).
    'module_suggestions' => [
        'enabled' => (bool) env('SITESUPPLY_MODULE_SUGGESTIONS', true),
        'stock_min_deliveries' => 10,     // stoc: după atâtea recepții (dacă nu s-a recepționat deja peste necesar)
        'quotes_days' => 60,              // oferte: același material, comandat în ultimele N zile …
        'quotes_min_orders' => 3,         // … de cel puțin atâtea ori, doar de la un furnizor …
        'quotes_min_value' => 3000,       // … cu valoare totală de cel puțin (lei, fără TVA)
        'transfer_min_value' => 300,      // mutări: doar dacă marfa de mutat valorează cel puțin atât (când știm prețul)
        'max_sites' => 30,                // câte șantiere active se verifică (cele mai recent modificate)
    ],

    'planning' => [
        // zile de la comandă până la livrare, dacă materialul / furnizorul nu are setat altceva
        'default_lead_time_days' => (int) env('SITESUPPLY_LEAD_TIME', 3),
        // cu câte zile înainte de termen apare atenționarea „comandă până la …”
        'order_warning_days' => (int) env('SITESUPPLY_ORDER_WARNING_DAYS', 2),
        // ora la care rulează verificarea zilnică (atenționări + email)
        'daily_at' => env('SITESUPPLY_ALERTS_AT', '07:00'),
    ],
];
