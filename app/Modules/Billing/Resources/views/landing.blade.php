@php
    use App\Modules\Billing\Support\Landing;
    use App\Shared\Support\Features;

    $case = config('sitesupply.saas.case', []);
    $video = trim((string) config('sitesupply.saas.video_url'));
    // YouTube → embed fără cookie-uri, încărcat doar la clic; altfel fișier video direct
    $youtube = preg_match('~(?:youtu\.be/|v=|embed/)([\w-]{11})~', $video, $m) ? $m[1] : null;
    $contact = config('sitesupply.saas.contact_email');
    $phone = config('sitesupply.saas.contact_phone');
    $operator = trim((string) config('sitesupply.saas.operator'));
    $operatorDetails = trim((string) config('sitesupply.saas.operator_details'));
    $hosting = trim((string) config('sitesupply.saas.hosting_note'));
    $signupUrl = $app.route('signup', absolute: false);
    $loginUrl = $app.route('login', absolute: false);
    $setupMail = $contact ? 'mailto:'.$contact.'?subject='.rawurlencode('Configurare primul șantier – '.config('app.name')).'&body='.rawurlencode("Bună ziua,\n\nAș vrea să mă ajutați să configurez primul șantier (15 minute).\nFirma:\nTelefon:\nCâte șantiere active avem:\nCând v-ar conveni:\n") : null;
    $priceRange = collect($tiers ?? [])->reject(fn ($t) => $t['from'])->pluck('monthly');
    $hero = Landing::shot('hero');
    $canonical = (\App\Modules\Billing\Http\MarketingHost::url() ?? rtrim((string) config('app.url'), '/').route('landing', absolute: false)).(\App\Modules\Billing\Http\MarketingHost::url() ? '/' : '');
    // ~155 de caractere: numele, ce face, pentru cine, oferta (Google taie de obicei după ~160)
    $metaDescription = config('app.name').': program de aprovizionare pentru firme de construcții. Necesar, comenzi la furnizori, întârzieri și recepții pe fiecare șantier.'
        .($launch ? ' Gratuit '.$period.'.' : '');
    // alte forme sub care e căutat numele (SITESUPPLY_BRAND_ALIASES="Șantier Smart, Santier Smart")
    $aliases = array_values(array_filter(array_map('trim', explode(',', (string) config('sitesupply.saas.brand_aliases')))));
    $check = '<svg class="mt-0.5 size-5 shrink-0 text-[#16a34a]" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M16.7 5.3a1 1 0 0 1 0 1.4l-8 8a1 1 0 0 1-1.4 0l-4-4a1 1 0 1 1 1.4-1.4L8 12.6l7.3-7.3a1 1 0 0 1 1.4 0Z" clip-rule="evenodd"/></svg>';
@endphp
<!DOCTYPE html>
<html lang="ro" class="h-full scroll-smooth">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ config('app.name') }} – aprovizionare și materiale pentru șantiere</title>
    <meta name="description" content="{{ $metaDescription }}">
    <link rel="canonical" href="{{ $canonical }}">
    <meta property="og:type" content="website">
    <meta property="og:locale" content="ro_RO">
    <meta property="og:site_name" content="{{ config('app.name') }}">
    <meta property="og:title" content="{{ config('app.name') }} – știi oricând ce s-a comandat, ce a venit și ce lipsește pe fiecare șantier">
    <meta property="og:description" content="{{ $metaDescription }}">
    <meta property="og:url" content="{{ $canonical }}">
    <meta property="og:image" content="{{ $app }}/icons/icon-512.png">
    <meta name="twitter:card" content="summary">
    @if ($gsc = trim((string) config('sitesupply.saas.google_verification')))
        <meta name="google-site-verification" content="{{ $gsc }}">
    @endif
    <script type="application/ld+json">{!! json_encode(array_filter([
        '@context' => 'https://schema.org',
        '@type' => 'SoftwareApplication',
        'name' => config('app.name'),
        'alternateName' => $aliases ?: null,
        'applicationCategory' => 'BusinessApplication',
        'operatingSystem' => 'Web, Android, iOS',
        'inLanguage' => 'ro',
        'url' => $canonical,
        'description' => $metaDescription,
        'offers' => $launch ? ['@type' => 'Offer', 'price' => '0', 'priceCurrency' => 'RON', 'description' => 'Gratuit '.$period.', fără card'] : null,
    ]), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>
    {{-- numele site-ului afișat de Google deasupra rezultatului --}}
    <script type="application/ld+json">{!! json_encode(array_filter([
        '@context' => 'https://schema.org',
        '@type' => 'WebSite',
        'name' => config('app.name'),
        'alternateName' => $aliases ?: null,
        'url' => $canonical,
        'inLanguage' => 'ro',
    ]), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>
    <link rel="icon" href="/icons/favicon.svg" type="image/svg+xml">
    @vite(['resources/css/app.css'])
    <style>
        .ledger-row { display: grid; grid-template-columns: minmax(0, 1fr) 5.5rem 7.5rem; gap: .75rem; align-items: center; }
        @media (min-width: 640px) { .ledger-row { grid-template-columns: minmax(0, 1fr) 5rem 5rem 5rem 9rem; } }
        .steel { background: #1b2530; }
        .concrete { background: #eef0ed; }
        @media (prefers-reduced-motion: no-preference) {
            .fill { animation: fill 1.1s cubic-bezier(.2, .7, .2, 1) both; animation-delay: var(--d, 0s); transform-origin: left; }
            @keyframes fill { from { transform: scaleX(0); } }
        }
        input[type=range] { accent-color: #ea580c; }
        details > summary { list-style: none; cursor: pointer; }
        details > summary::-webkit-details-marker { display: none; }
        details[open] .faq-sign { transform: rotate(45deg); }
    </style>
</head>
<body class="min-h-full bg-white text-[#1b2530] antialiased">
    <header class="mx-auto flex max-w-6xl items-center justify-between gap-4 px-4 py-5">
        <a href="/" class="flex items-center gap-2.5"><img src="/icons/favicon.svg" alt="" class="size-9"><span class="hidden text-lg font-semibold min-[400px]:inline">{{ config('app.name') }}</span></a>
        <nav class="flex items-center gap-3 text-sm sm:gap-4">
            <a href="#cum" class="hidden text-[#4b5866] hover:text-[#1b2530] md:inline">Cum funcționează</a>
            <a href="#module" class="hidden text-[#4b5866] hover:text-[#1b2530] lg:inline">Module</a>
            <a href="#preturi" class="hidden text-[#4b5866] hover:text-[#1b2530] md:inline">{{ $launch ? 'Cât costă' : 'Prețuri' }}</a>
            <a href="#intrebari" class="hidden text-[#4b5866] hover:text-[#1b2530] lg:inline">Întrebări</a>
            <a href="{{ $loginUrl }}" class="font-medium hover:underline"><span class="sm:hidden">Intră</span><span class="hidden sm:inline">Intră în cont</span></a>
            <a href="{{ $signupUrl }}" class="rounded-md bg-[#ea580c] px-4 py-2 font-semibold text-white hover:bg-[#c2410c] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#ea580c]">Începe gratuit</a>
        </nav>
    </header>

    <main>
        {{-- Hero: promisiunea concretă + o captură reală (public/marketing/hero.*) sau situația desenată a unui șantier --}}
        <section class="mx-auto grid max-w-6xl grid-cols-1 items-center gap-12 px-4 pb-20 pt-8 lg:grid-cols-[1fr_1.1fr] lg:pt-16">
            <div>
                <h1 class="text-[2.6rem] font-bold leading-[1.05] tracking-[-0.02em] sm:text-6xl">Știi oricând ce s-a comandat, ce a venit și ce lipsește pe fiecare șantier.</h1>
                <p class="mt-6 max-w-xl text-lg leading-relaxed text-[#4b5866]">Necesar, comenzi la furnizori, întârzieri și recepții din poza avizului, fără Excel-uri împrăștiate și telefoane pierdute. Furnizorii nu au nevoie de cont.</p>
                <div class="mt-8 flex flex-col gap-3 sm:flex-row">
                    <a href="{{ $signupUrl }}" class="rounded-md bg-[#ea580c] px-6 py-3.5 text-center font-semibold text-white hover:bg-[#c2410c] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#ea580c]">Începe gratuit {{ $period }}</a>
                    @if ($video)
                        <a href="#demo" class="rounded-md border border-[#cfd5d9] px-6 py-3.5 text-center font-semibold hover:bg-[#eef0ed]">Vezi demo-ul de 2 minute</a>
                    @elseif ($setupMail)
                        <a href="{{ $setupMail }}" class="rounded-md border border-[#cfd5d9] px-6 py-3.5 text-center font-semibold hover:bg-[#eef0ed]">Îți configurăm noi primul șantier</a>
                    @else
                        <a href="#cum" class="rounded-md border border-[#cfd5d9] px-6 py-3.5 text-center font-semibold hover:bg-[#eef0ed]">Cum funcționează</a>
                    @endif
                </div>
                @if ($launch && $offer && $remaining !== null)
                    <p class="mt-4 max-w-xl text-sm text-[#4b5866]">
                        @if ($remaining > 0)
                            <span class="font-semibold text-[#1b2530]">Program de lansare:</span> {{ $period }} gratuit și preț blocat {{ $lockMonths }} luni pentru primele {{ \App\Modules\Billing\Support\Billing::firmsLabel($firms) }}. Mai {{ $remaining === 1 ? 'este un loc' : 'sunt '.$remaining.(($remaining % 100 >= 20 || ($remaining >= 100 && $remaining % 100 === 0)) ? ' de' : '').' locuri' }}.
                        @else
                            <span class="font-semibold text-[#1b2530]">Program de lansare:</span> {{ $period }} gratuit. Locurile cu preț blocat s-au ocupat.
                        @endif
                    </p>
                @endif
                <ul class="mt-6 space-y-2 text-[15px]">
                    @foreach (['Pentru firme de construcții cu 1–20 de șantiere active', 'Primul șantier și prima comandă în circa 15 minute, cu 213 materiale deja în catalog', $launch ? 'Gratuit '.$period.', fără card, cu ajutor la primul șantier' : 'Fără card, contul e gata într-un minut'] as $point)
                        <li class="flex items-start gap-2.5">{!! $check !!}<span>{{ $point }}</span></li>
                    @endforeach
                </ul>
            </div>

            @if ($hero)
                <figure class="overflow-hidden rounded-lg border border-[#cfd5d9] bg-white shadow-[0_1px_0_#cfd5d9,0_18px_40px_-24px_rgba(27,37,48,.45)]">
                    <img src="{{ $hero }}" alt="Tabloul de bord al unei firme demonstrative: valoarea nelivrată, întârzierile și starea șantierelor" class="block w-full" loading="eager">
                    <figcaption class="border-t border-[#cfd5d9] px-4 py-2.5 text-xs text-[#4b5866]">Captură din aplicație, pe firma demonstrativă. Datele sunt fictive.</figcaption>
                </figure>
            @else
            <figure class="rounded-lg border border-[#cfd5d9] bg-white shadow-[0_1px_0_#cfd5d9,0_18px_40px_-24px_rgba(27,37,48,.45)]" aria-label="Exemplu: situația materialelor pe un șantier">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-[#cfd5d9] px-4 py-3">
                    <div>
                        <p class="font-semibold">Bloc P+4 Militari</p>
                        <p class="text-xs text-[#4b5866]">Situația materialelor</p>
                    </div>
                    <span class="rounded bg-[#fef3c7] px-2 py-1 text-xs font-semibold text-[#92400e]">Scor 74% · atenție</span>
                </div>
                <div class="ledger-row border-b border-[#e3e7e9] px-4 py-2 text-xs text-[#4b5866]">
                    <span>Material</span><span class="hidden text-right sm:block">Necesar</span><span class="hidden text-right sm:block">Comandat</span><span class="text-right">Livrat</span><span>Ce urmează</span>
                </div>
                @foreach ([
                    ['Ciment 42,5R, sac 40 kg', '320 sac', '320', 320, 320, 'green', 'complet'],
                    ['BCA 600×250×250', '40 mc', '40', 25, 40, 'green', 'vine joi'],
                    ['Oțel-beton PC52 Ø12', '2.600 kg', '1.800', 1800, 2600, 'amber', 'comandă 800 kg azi'],
                    ['Oțel-beton PC52 Ø16', '1.200 kg', '1.200', 0, 1200, 'red', 'confirmat după termen'],
                    ['Polistiren grafitat 10 cm', '900 mp', '580', 0, 900, 'blue', 'ofertă acceptată'],
                ] as $i => [$name, $need, $ordered, $done, $total, $tone, $next])
                    @php
                        $toneCls = ['green' => 'bg-[#dcfce7] text-[#166534]', 'amber' => 'bg-[#fef3c7] text-[#92400e]', 'red' => 'bg-[#fee2e2] text-[#991b1b]', 'blue' => 'bg-[#e0e7ff] text-[#3730a3]'][$tone];
                        $bar = ['green' => '#16a34a', 'amber' => '#d97706', 'red' => '#dc2626', 'blue' => '#4f46e5'][$tone];
                    @endphp
                    <div class="ledger-row border-b border-[#eef0ed] px-4 py-3 text-sm last:border-b-0">
                        <div class="min-w-0">
                            <p class="font-medium leading-snug">{{ $name }}</p>
                            <div class="mt-1.5 h-1.5 overflow-hidden rounded-full bg-[#eef0ed]">
                                <div class="fill h-full rounded-full" style="width: {{ max(2, round($done / $total * 100)) }}%; background: {{ $bar }}; --d: {{ 0.15 * $i }}s"></div>
                            </div>
                        </div>
                        <span class="hidden text-right tabular-nums text-[#4b5866] sm:block">{{ $need }}</span>
                        <span class="hidden text-right tabular-nums sm:block">{{ $ordered }}</span>
                        <span class="text-right tabular-nums">{{ number_format($done, 0, ',', '.') }}</span>
                        <span class="justify-self-start rounded px-2 py-0.5 text-xs font-medium {{ $toneCls }}">{{ $next }}</span>
                    </div>
                @endforeach
                <figcaption class="border-t border-[#cfd5d9] px-4 py-2.5 text-xs text-[#4b5866]">Exemplu ilustrativ. În aplicație, cifrele se actualizează singure la fiecare comandă, confirmare și recepție.</figcaption>
            </figure>
            @endif
        </section>

        {{-- Durerea, în cuvintele lor --}}
        <section class="mx-auto max-w-6xl px-4 pb-20">
            <div class="grid grid-cols-1 gap-8 border-t border-[#cfd5d9] pt-14 lg:grid-cols-[1fr_2fr]">
                <div>
                    <h2 class="text-3xl font-bold tracking-tight">Sună cunoscut?</h2>
                    <p class="mt-3 text-[#4b5866]">Nimic din astea nu e o greșeală a cuiva. E ce se întâmplă când aprovizionarea stă în telefoane și fișiere separate.</p>
                </div>
                <ul class="grid grid-cols-1 gap-x-10 gap-y-5 text-[15px] leading-relaxed sm:grid-cols-2">
                    @foreach ([
                        'Cererile de materiale vin pe WhatsApp, de la trei oameni, în trei feluri.',
                        'Comanda e într-un Excel, pe calculatorul cuiva care azi e în concediu.',
                        'Avizul e o poză în telefonul șefului de șantier, dacă a apucat s-o facă.',
                        'Suni furnizorul a treia oară ca să afli când vine fierul.',
                        'Afli că lipsește un material când echipa stă și așteaptă.',
                        'Factura vine cu alt preț decât cel negociat și nu observă nimeni.',
                    ] as $pain)
                        <li class="border-l-2 border-[#cfd5d9] pl-4">{{ $pain }}</li>
                    @endforeach
                    <li class="font-semibold sm:col-span-2">Fiecare dintre astea înseamnă ore plătite degeaba pe șantier, comenzi dublate sau diferențe pe factură pe care nu le mai recuperezi.</li>
                </ul>
            </div>
        </section>

        {{-- Drumul unei comenzi: o secvență reală, de aceea e numerotată; capturi opționale public/marketing/pas-1..4.* --}}
        <section id="cum" class="concrete border-y border-[#cfd5d9] py-20">
            <div class="mx-auto max-w-6xl px-4">
                <h2 class="max-w-2xl text-3xl font-bold tracking-tight">De la necesar la recepție, în patru pași</h2>
                <p class="mt-3 max-w-2xl text-[#4b5866]">Furnizorul nu trebuie să-și facă cont și nu schimbă nimic din felul în care lucrează. Merge la fel cu marii distribuitori, cu depozitul din cartier și cu oricine are o adresă de email.</p>
                <ol class="mt-12 grid grid-cols-1 gap-x-8 gap-y-10 md:grid-cols-2 lg:grid-cols-4">
                    @foreach ([
                        ['Importi necesarul', 'Din Excel-ul pe care îl folosești deja sau îl scrii direct, pe fiecare șantier.'],
                        ['Trimiți comanda', 'Furnizorul o primește pe email, cu PDF și o fișă Excel de confirmare.'],
                        ['Vezi confirmările și întârzierile', 'Cantitățile, prețurile și termenele confirmate se pun pe fiecare linie. Ce întârzie îți apare dimineața.'],
                        ['Recepția din poza avizului', $ocrReal
                            ? 'Șeful de șantier fotografiază avizul, tipărit sau completat de mână. Verifică cantitățile citite și apasă Confirmă; lipsurile se marchează singure.'
                            : 'Șeful de șantier fotografiază avizul și trece cantitățile primite. Se leagă de comandă, cu lipsurile marcate.'],
                    ] as $i => [$title, $text])
                        @php $shot = Landing::shot('pas-'.($i + 1)); @endphp
                        <li class="relative border-t-2 {{ $i === 0 ? 'border-[#ea580c]' : 'border-[#1b2530]' }} pt-5">
                            <span class="text-sm font-semibold tabular-nums text-[#ea580c]">{{ $i + 1 }}</span>
                            <h3 class="mt-1 text-lg font-semibold">{{ $title }}</h3>
                            <p class="mt-2 text-[15px] leading-relaxed text-[#4b5866]">{{ $text }}</p>
                            @if ($shot)
                                <img src="{{ $shot }}" alt="{{ $title }}: captură din aplicație" class="mt-4 w-full rounded-md border border-[#cfd5d9] bg-white" loading="lazy">
                            @endif
                        </li>
                    @endforeach
                </ol>
                <p class="mt-8 text-[15px] text-[#4b5866]">Fără semnal în subsol sau pe câmp? Poza rămâne în telefon și pleacă singură când revine rețeaua.</p>
            </div>
        </section>

        {{-- Fiecare rol vede ce are de făcut --}}
        <section class="mx-auto max-w-6xl px-4 pt-20">
            <h2 class="max-w-2xl text-3xl font-bold tracking-tight">Fiecare om vede ce are de făcut</h2>
            <p class="mt-3 max-w-2xl text-[#4b5866]">Nu toată lumea are nevoie de tot. Fiecare intră cu contul lui și vede doar partea lui.</p>
            <dl class="mt-10 grid grid-cols-1 gap-x-8 gap-y-8 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ([
                    ['Șeful de șantier', 'Vede doar șantierele lui. Face recepțiile de pe telefon, din poza avizului, chiar și fără semnal. Nu are acces la facturi sau rapoarte.'],
                    ['Aprovizionarea', 'Trimite comenzile, primește confirmările și vede în fiecare dimineață ce întârzie și la cine.'],
                    ['Administratorul', 'Vede toate șantierele, costurile și scorul fiecăruia. Adaugă oameni și stabilește cine ce vede.'],
                    ['Contabilitatea', 'Primește facturile XML din e-Factura comparate cu comanda și recepția, cu diferențele marcate.'],
                    ['Vizualizare', 'Pentru asociați sau beneficiari: rapoartele, fără să poată modifica nimic.'],
                    ['Furnizorul', 'Nu are cont. Primește comanda pe email și confirmă din fișa Excel sau cu un răspuns obișnuit.'],
                ] as [$role, $text])
                    <div class="border-l-2 {{ $role === 'Furnizorul' ? 'border-[#ea580c]' : 'border-[#cfd5d9]' }} pl-4">
                        <dt class="font-semibold">{{ $role }}</dt>
                        <dd class="mt-1 text-[15px] leading-relaxed text-[#4b5866]">{{ $text }}</dd>
                    </div>
                @endforeach
            </dl>
        </section>

        {{-- Ce vede managerul --}}
        <section class="mx-auto max-w-6xl px-4 py-20">
            <div class="grid grid-cols-1 gap-12 lg:grid-cols-2">
                <div>
                    <h2 class="text-3xl font-bold tracking-tight">Dimineața, dintr-o privire</h2>
                    <p class="mt-3 max-w-xl text-[#4b5866]">Managerul nu citește liste. Vede ce șantier are probleme, de la ce furnizor și cât costă. În loc să suni patru șefi de șantier la 8 dimineața, deschizi aplicația o jumătate de minut și vezi doar unde arde.</p>
                    <dl class="mt-8 space-y-6">
                        @foreach ([
                            ['Scorul fiecărui șantier', 'Verde, galben sau roșu, calculat din întârzieri, materiale necomandate la timp, confirmări lipsă și recepții fără factură. La un clic vezi de ce.'],
                            ['Costuri pe luni', 'Cât s-a comandat și cât a intrat efectiv pe șantier, luna aceasta și în ultimele 6 luni.'],
                            ['Economii negociate', 'Ceri oferte de la 2–3 furnizori și vezi cât ai plătit sub media ofertelor primite.'],
                            ['Furnizori care întârzie', 'Cine are cele mai multe livrări întârziate și ce valoare e blocată la el.'],
                        ] as [$title, $text])
                            <div class="border-l-2 border-[#cfd5d9] pl-4">
                                <dt class="font-semibold">{{ $title }}</dt>
                                <dd class="mt-1 text-[15px] leading-relaxed text-[#4b5866]">{{ $text }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </div>
                <div class="space-y-3 self-center" aria-label="Exemplu: starea șantierelor">
                    @foreach ([['Casă P+1 Corbeanca', 62, '#dc2626', 'risc', '3 materiale întârziate la Instal Pro'], ['Bloc P+4 Militari', 74, '#d97706', 'atenție', 'oțel Ø16 confirmat după data necesară'], ['Hală depozitare Chitila', 96, '#16a34a', 'sănătos', 'totul comandat la timp']] as [$site, $score, $color, $label, $why])
                        <div class="rounded-lg border border-[#cfd5d9] bg-white px-5 py-4">
                            <div class="flex items-baseline justify-between gap-4">
                                <p class="font-semibold">{{ $site }}</p>
                                <p class="text-2xl font-bold tabular-nums" style="color: {{ $color }}">{{ $score }}%</p>
                            </div>
                            <div class="mt-2 h-2 overflow-hidden rounded-full bg-[#eef0ed]"><div class="fill h-full rounded-full" style="width: {{ $score }}%; background: {{ $color }}"></div></div>
                            <p class="mt-2 text-sm text-[#4b5866]">{{ ucfirst($label) }}: {{ $why }}</p>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>

        {{-- Comparația cu felul în care se lucrează azi --}}
        <section class="mx-auto max-w-6xl px-4 pt-0">
            <h2 class="max-w-2xl text-3xl font-bold tracking-tight">Ce se schimbă față de Excel și WhatsApp</h2>
            @php $compare = [
                            ['Necesarul de materiale', 'Liste în fișiere diferite, pe calculatoare diferite', 'Pe fiecare șantier, cu ce mai e de comandat și până când'],
                            ['Confirmările furnizorilor', 'Telefoane și emailuri, notate de mână', 'Intră singure din fișa Excel sau din răspunsul pe email'],
                            ['Recepțiile', 'Avize pe hârtie, poze uitate în telefon', 'Poza avizului, cantitățile se trec singure pe comandă'],
                            ['Facturile', 'Verificate rând cu rând, când e timp', 'Comparate cu comanda și recepția, cu diferențele marcate'],
                            ['Întârzierile', 'Afli când sună șeful de șantier', 'Atenționare în fiecare dimineață, pe email și pe telefon'],
                        ]; @endphp
            {{-- pe telefon: câte un bloc pe rând, fără derulare laterală --}}
            <div class="mt-8 space-y-3 sm:hidden">
                @foreach ($compare as [$what, $before, $after])
                    <div class="rounded-lg border border-[#cfd5d9]">
                        <p class="border-b border-[#eef0ed] px-4 py-2.5 font-semibold">{{ $what }}</p>
                        <p class="px-4 py-2.5 text-sm text-[#4b5866]"><span class="font-medium text-[#1b2530]">Azi:</span> {{ $before }}</p>
                        <p class="rounded-b-lg bg-[#fff7ed] px-4 py-2.5 text-sm"><span class="font-medium">Cu {{ config('app.name') }}:</span> {{ $after }}</p>
                    </div>
                @endforeach
            </div>
            <div class="mt-8 hidden overflow-x-auto rounded-lg border border-[#cfd5d9] sm:block">
                <table class="w-full min-w-[40rem] text-left text-[15px]">
                    <thead>
                        <tr class="border-b border-[#cfd5d9] text-sm">
                            <th scope="col" class="w-1/4 px-4 py-3 font-semibold">Ce faci</th>
                            <th scope="col" class="w-[37.5%] px-4 py-3 font-semibold text-[#4b5866]">Excel, email și WhatsApp</th>
                            <th scope="col" class="w-[37.5%] bg-[#fff7ed] px-4 py-3 font-semibold">{{ config('app.name') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($compare as [$what, $before, $after])
                            <tr class="border-b border-[#eef0ed] last:border-b-0">
                                <th scope="row" class="px-4 py-3.5 font-medium">{{ $what }}</th>
                                <td class="px-4 py-3.5 text-[#4b5866]">{{ $before }}</td>
                                <td class="bg-[#fff7ed] px-4 py-3.5">{{ $after }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        {{-- Modulele opționale: lista vine din aplicație (Features::MODULES), deci arată doar ce există --}}
        <section id="module" class="mx-auto max-w-6xl px-4 py-20">
            <div class="grid grid-cols-1 gap-10 lg:grid-cols-[1fr_1.4fr]">
                <div>
                    <h2 class="text-3xl font-bold tracking-tight">Începi simplu, crești când ai nevoie</h2>
                    <p class="mt-3 text-[#4b5866]">Nu înveți tot din prima zi. Pornești cu comenzi și recepții. Când datele tale arată că ți-ar folosi ceva în plus, de exemplu surplus pe un șantier și lipsă pe altul, aplicația îți propune modulul potrivit. Îl pornești cu un clic, din setări.</p>
                </div>
                <dl class="grid grid-cols-1 gap-x-8 gap-y-6 sm:grid-cols-2">
                    @foreach (Features::MODULES as $module)
                        <div class="rounded-lg border border-[#cfd5d9] px-5 py-4">
                            <dt class="font-semibold">{{ $module['label'] }}</dt>
                            <dd class="mt-1 text-sm leading-relaxed text-[#4b5866]">{{ \Illuminate\Support\Str::before($module['description'], ' Necesită') }}</dd>
                        </div>
                    @endforeach
                </dl>
            </div>
        </section>

        @if ($video)
            <section id="demo" class="concrete border-y border-[#cfd5d9] py-20">
                <div class="mx-auto max-w-4xl px-4">
                    <h2 class="text-3xl font-bold tracking-tight">Demo în 2 minute</h2>
                    <p class="mt-3 text-[#4b5866]">De la comanda trimisă la recepția din poza avizului, pe o firmă de exemplu.</p>
                    <div class="mt-8 aspect-video overflow-hidden rounded-lg border border-[#cfd5d9] bg-[#1b2530]">
                        @if ($youtube)
                            <button type="button" class="group flex size-full items-center justify-center text-white" onclick="this.outerHTML='<iframe class=&quot;size-full&quot; src=&quot;https://www.youtube-nocookie.com/embed/{{ $youtube }}?autoplay=1&amp;rel=0&quot; title=&quot;Demo {{ e(config('app.name')) }}&quot; allow=&quot;autoplay; encrypted-media; picture-in-picture&quot; allowfullscreen></iframe>'">
                                <span class="flex items-center gap-3 rounded-full bg-[#ea580c] px-6 py-3 font-semibold group-hover:bg-[#c2410c]">▶ Pornește demo-ul</span>
                            </button>
                        @else
                            <video class="size-full" src="{{ $video }}" controls preload="metadata"></video>
                        @endif
                    </div>
                    @if ($youtube)<p class="mt-2 text-xs text-[#4b5866]">Video-ul se încarcă de pe YouTube doar după ce apeși pe el.</p>@endif
                </div>
            </section>
        @endif

        {{-- Calculator: estimare cu cifrele vizitatorului, presupunerile se văd și se pot schimba --}}
        <section id="calculator" class="steel py-20 text-white">
            <div class="mx-auto grid max-w-6xl grid-cols-1 gap-12 px-4 lg:grid-cols-2">
                <div>
                    <h2 class="text-3xl font-bold tracking-tight">Cât te costă aprovizionarea ținută în Excel?</h2>
                    <p class="mt-3 max-w-xl text-[#c3ccd3]">Pune cifrele firmei tale. Calculul folosește doar ce scrii aici; presupunerile sunt ale tale și le poți schimba.</p>
                    <form class="mt-8 space-y-6" oninput="calc()" onsubmit="return false">
                        <label class="block">
                            <span class="flex justify-between text-sm"><span>Materiale cumpărate pe lună</span><output id="o-value" class="font-semibold tabular-nums"></output></span>
                            <input id="i-value" type="range" min="20000" max="2000000" step="10000" value="250000" class="mt-2 w-full">
                        </label>
                        <label class="block">
                            <span class="flex justify-between text-sm"><span>Ore pe săptămână pentru comenzi, confirmări și recepții</span><output id="o-hours" class="font-semibold tabular-nums"></output></span>
                            <input id="i-hours" type="range" min="2" max="60" step="1" value="15" class="mt-2 w-full">
                        </label>
                        <label class="block">
                            <span class="flex justify-between text-sm"><span>Cost pe oră al omului de la aprovizionare</span><output id="o-rate" class="font-semibold tabular-nums"></output></span>
                            <input id="i-rate" type="range" min="20" max="200" step="5" value="50" class="mt-2 w-full">
                        </label>
                        <label class="block">
                            <span class="flex justify-between text-sm"><span>Din timp, cât crezi că se poate economisi</span><output id="o-time" class="font-semibold tabular-nums"></output></span>
                            <input id="i-time" type="range" min="0" max="60" step="5" value="30" class="mt-2 w-full">
                        </label>
                        <label class="block">
                            <span class="flex justify-between text-sm"><span>Din valoarea materialelor, cât se pierde azi prin lipsuri, dubluri și diferențe de preț nevăzute</span><output id="o-loss" class="font-semibold tabular-nums"></output></span>
                            <input id="i-loss" type="range" min="0" max="5" step="0.5" value="1" class="mt-2 w-full">
                        </label>
                    </form>
                </div>
                <div class="self-center rounded-lg border border-[#3a4856] p-6 sm:p-8" aria-live="polite">
                    <p class="text-lg text-[#c3ccd3]">Poți recupera aproximativ</p>
                    <p class="mt-1"><span id="r-total" class="text-5xl font-bold tabular-nums tracking-tight text-[#fb923c]"></span> <span class="text-lg text-[#c3ccd3]">pe an</span></p>
                    <dl class="mt-6 space-y-3 text-sm">
                        <div class="flex justify-between gap-4 border-b border-[#3a4856] pb-3"><dt class="text-[#c3ccd3]">Ore economisite</dt><dd id="r-hours" class="font-semibold tabular-nums"></dd></div>
                        <div class="flex justify-between gap-4 border-b border-[#3a4856] pb-3"><dt class="text-[#c3ccd3]">Pierderi identificate la timp</dt><dd id="r-loss" class="font-semibold tabular-nums"></dd></div>
                        <div class="flex justify-between gap-4"><dt class="text-[#c3ccd3]">Valoarea timpului recuperat</dt><dd id="r-time" class="font-semibold tabular-nums"></dd></div>
                    </dl>
                    <p class="mt-6 text-xs leading-relaxed text-[#8f9ba5]">Estimare, nu promisiune. Rezultatul real depinde de cum lucrează firma. În aplicație vezi efectiv întârzierile, lipsurile de la recepție și diferențele de pe facturi.</p>
                    @if ($priceRange->isNotEmpty())
                        @php $firstTier = collect($tiers)->first(); @endphp
                        {{-- abonamentul se compară cu suma recuperată doar când o acoperă ușor (sub jumătate); altfel vorbim despre perioada gratuită --}}
                        <p id="r-anchor-ok" class="mt-4 text-sm text-[#c3ccd3]">Abonamentul după perioada gratuită: {{ $priceRange->count() > 1 ? number_format($priceRange->min(), 0, ',', '.').'–'.number_format($priceRange->max(), 0, ',', '.') : number_format($priceRange->first(), 0, ',', '.') }} lei pe lună pentru toată firma. Prima treaptă înseamnă <span id="r-share" class="font-semibold text-white"></span> din ce poți recupera.</p>
                        <p id="r-anchor-low" class="mt-4 hidden text-sm text-[#c3ccd3]">Abonamentul după perioada gratuită începe de la {{ number_format($priceRange->min(), 0, ',', '.') }} lei pe lună ({{ $firstTier['label'] }}).@if ($launch) Primele {{ $period }} sunt gratuite, suficient ca să vezi cât recuperezi pe datele tale reale înainte să plătești ceva.@endif</p>
                    @endif
                    <a href="{{ $signupUrl }}" class="mt-6 block rounded-md bg-[#ea580c] px-6 py-3 text-center font-semibold text-white hover:bg-[#c2410c]"><span id="r-cta">Verifică pe datele tale</span>, gratuit {{ $period }}</a>
                </div>
            </div>
        </section>

        @if (filled($case['quote'] ?? null))
            <section class="mx-auto max-w-4xl px-4 py-20">
                <figure>
                    <blockquote class="text-2xl font-medium leading-snug tracking-tight sm:text-3xl">„{{ $case['quote'] }}”</blockquote>
                    <figcaption class="mt-6 text-[#4b5866]">
                        <span class="font-semibold text-[#1b2530]">{{ $case['author'] ?? '' }}</span>@if (filled($case['role'] ?? null)), {{ $case['role'] }}@endif
                        @if (filled($case['company'] ?? null))<br>{{ $case['company'] }}@endif
                    </figcaption>
                    @if (filled($case['result'] ?? null))
                        <p class="mt-6 border-l-2 border-[#ea580c] pl-4 text-[15px] leading-relaxed">{{ $case['result'] }}</p>
                    @endif
                </figure>
            </section>
        @endif

        <section class="mx-auto max-w-6xl px-4 py-20">
            <div class="grid grid-cols-1 gap-8 lg:grid-cols-[1fr_2fr]">
                <h2 class="text-3xl font-bold tracking-tight">Pentru cine e</h2>
                <div>
                    <ul class="grid grid-cols-1 gap-x-8 gap-y-3 text-[15px] sm:grid-cols-2">
                        @foreach (['Constructori generali', 'Firme de instalații electrice', 'Firme de instalații sanitare și termice', 'Dezvoltatori imobiliari', 'Firme de finisaje și amenajări', 'Echipe care comandă de la mai mulți furnizori'] as $who)
                            <li class="flex items-center gap-2.5"><span class="size-2 shrink-0 rounded-full bg-[#ea580c]"></span>{{ $who }}</li>
                        @endforeach
                    </ul>
                    <p class="mt-6 text-[#4b5866]">Merge cel mai bine pentru firmele cu 1–20 de șantiere active, unde una sau două persoane se ocupă de aprovizionare și șefii de șantier fac recepțiile de pe telefon.</p>
                </div>
            </div>
        </section>

        @if ($launch)
            <section id="preturi" class="concrete border-y border-[#cfd5d9] py-20">
                <div class="mx-auto grid max-w-6xl grid-cols-1 gap-10 px-4 lg:grid-cols-2">
                    <div>
                        <h2 class="text-3xl font-bold tracking-tight">Cât costă</h2>
                        <p class="mt-3 text-5xl font-bold tracking-tight">Gratuit {{ $period }}</p>
                        <p class="mt-3 text-[#4b5866]">Programul de lansare, pentru primele firme care folosesc aplicația și ne spun ce lipsește.</p>
                    </div>
                    <ul class="space-y-4 self-center text-[15px] leading-relaxed">
                        <li class="border-l-2 border-[#ea580c] pl-4">Toate funcțiile, fără limită de utilizatori sau șantiere.</li>
                        <li class="border-l-2 border-[#cfd5d9] pl-4">Te ajutăm să configurezi primul șantier și prima comandă.</li>
                        <li class="border-l-2 border-[#cfd5d9] pl-4">Nu cerem card, nu emitem facturi și nu se plătește nimic automat.</li>
                        @if ($offer && $offerOpen && ! $tiers)
                            <li class="border-l-2 border-[#ea580c] pl-4"><strong>După {{ $period }}:</strong> {{ $offer }} Promisiunea e scrisă în Termeni și se salvează în contul firmei la înscriere.</li>
                        @elseif ($tiers)
                            <li class="border-l-2 border-[#cfd5d9] pl-4">Înainte de final te anunțăm pe email și decizi atunci dacă rămâi. Contul nu devine singur abonament plătit.</li>
                        @else
                            <li class="border-l-2 border-[#cfd5d9] pl-4">Înainte de final te anunțăm pe email ce urmează și decizi atunci dacă rămâi. Contul nu devine singur abonament plătit.</li>
                        @endif
                        <li class="border-l-2 border-[#cfd5d9] pl-4">Datele firmei rămân ale tale: le descarci oricând în Excel.</li>
                    </ul>
                </div>
                @if ($tiers)
                    {{-- Grila de după perioada gratuită: pe firmă, după șantierele active, utilizatori nelimitați --}}
                    <div class="mx-auto mt-14 max-w-6xl px-4">
                        <h3 class="text-xl font-bold tracking-tight">După {{ $period }}: un preț pe firmă, după câte șantiere ai active</h3>
                        <p class="mt-2 max-w-2xl text-[15px] text-[#4b5866]">Utilizatori nelimitați în toate variantele, ca șefii de șantier să intre fără să te gândești la licențe. Șantierele suspendate sau finalizate nu se numără.</p>
                        <div class="mt-6 grid grid-cols-1 gap-4 {{ [1 => 'sm:grid-cols-1', 2 => 'sm:grid-cols-2', 3 => 'sm:grid-cols-3'][min(count($tiers), 3)] }}">
                            @foreach ($tiers as $tier)
                                <div class="rounded-lg border border-[#cfd5d9] bg-white px-5 py-5">
                                    <p class="text-sm font-medium text-[#4b5866]">{{ \Illuminate\Support\Str::ucfirst($tier['label']) }}</p>
                                    <p class="mt-2 text-3xl font-bold tracking-tight tabular-nums">@if ($tier['from'])<span class="text-base font-semibold text-[#4b5866]">de la </span>@endif{{ number_format($tier['monthly'], 0, ',', '.') }} lei<span class="text-base font-semibold text-[#4b5866]"> / lună</span></p>
                                    <p class="mt-1 text-sm text-[#4b5866]">{{ $vat }}</p>
                                    @if ($tier['annual'])
                                        <p class="mt-3 text-sm">sau {{ number_format($tier['annual'], 0, ',', '.') }} lei pe an</p>
                                    @elseif ($tier['from'])
                                        <p class="mt-3 text-sm">stabilim împreună, după numărul de șantiere</p>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                        @if ($offer && $offerOpen)
                            <p class="mt-5 max-w-3xl border-l-2 border-[#ea580c] pl-4 text-[15px]"><strong>Preț blocat:</strong> {{ $offer }} Promisiunea e scrisă în Termeni și se salvează în contul firmei la înscriere.</p>
                        @endif
                    </div>
                @endif
            </section>
        @else
            <section id="preturi" class="mx-auto max-w-6xl px-4 py-20">
                <h2 class="text-3xl font-bold tracking-tight">Prețuri</h2>
                <p class="mt-3 text-[#4b5866]">Plătești lunar sau anual (2 luni gratuite), pe factură, prin transfer bancar.</p>
                <div class="mt-8 grid grid-cols-1 gap-5 sm:grid-cols-2">
                    @foreach (config('sitesupply.saas.plans', []) as $plan)
                        <div class="rounded-lg border border-[#cfd5d9] p-6">
                            <h3 class="text-lg font-semibold">{{ $plan['name'] }}</h3>
                            <p class="mt-2 text-3xl font-bold">{{ $plan['price'] ? $plan['price'].' lei' : 'La cerere' }}@if ($plan['price'])<span class="text-base font-normal text-[#4b5866]"> / lună + TVA</span>@endif</p>
                            <p class="mt-3 text-sm text-[#4b5866]">{{ $plan['for'] }}</p>
                        </div>
                    @endforeach
                </div>
            </section>
        @endif

        {{-- Încredere: doar lucruri care există în aplicație; găzduirea apare doar dacă e completată în .env --}}
        <section class="mx-auto max-w-6xl px-4 py-20">
            <div class="grid grid-cols-1 gap-10 lg:grid-cols-[1fr_1.4fr]">
                <div>
                    <h2 class="text-3xl font-bold tracking-tight">Cine e în spatele aplicației</h2>
                    <p class="mt-3 text-[#4b5866]">{{ config('app.name') }} a fost construit împreună cu o firmă de construcții care urmărea aprovizionarea prin telefoane și Excel. Fiecare funcție a pornit de la o problemă reală de pe șantier.</p>
                    @if ($operator)
                        <p class="mt-4 text-[15px]"><span class="font-semibold">{{ $operator }}</span>@if ($operatorDetails), {{ $operatorDetails }}@endif</p>
                    @endif
                    @if ($contact || $phone)
                        <p class="mt-1 text-[15px] text-[#4b5866]">
                            @if ($contact)<a href="mailto:{{ $contact }}" class="hover:underline">{{ $contact }}</a>@endif
                            @if ($contact && $phone) · @endif
                            @if ($phone)<a href="tel:{{ preg_replace('~[^\d+]~', '', $phone) }}" class="hover:underline">{{ $phone }}</a>@endif
                        </p>
                    @endif
                </div>
                <ul class="grid grid-cols-1 gap-x-8 gap-y-4 text-[15px] leading-relaxed sm:grid-cols-2">
                    @foreach (array_filter([
                        $hosting ?: null,
                        filled(config('sitesupply.backup.email')) ? 'Copie de siguranță în fiecare noapte, criptată și păstrată și în afara serverului.' : 'Copie de siguranță a datelor în fiecare noapte.',
                        'Exportul tuturor datelor firmei în Excel, oricând, din setări.',
                        'Jurnal de activitate: cine a modificat o comandă, o recepție sau o factură, și când.',
                        'Roluri: fiecare om vede doar ce îi trebuie. Fiecare furnizor vede doar comanda trimisă lui.',
                        'Furnizorii se verifică la ANAF: firme inactive sau radiate ies în evidență.',
                        'Facturile XML din e-Factura se încarcă și se compară singure cu comanda și recepția.',
                    ]) as $item)
                        <li class="flex items-start gap-2.5">{!! $check !!}<span>{{ $item }}</span></li>
                    @endforeach
                </ul>
            </div>
        </section>

        {{-- Întrebări frecvente --}}
        <section id="intrebari" class="border-t border-[#cfd5d9] py-20">
            <div class="mx-auto max-w-3xl px-4">
                <h2 class="text-3xl font-bold tracking-tight">Întrebări frecvente</h2>
                <div class="mt-8 divide-y divide-[#cfd5d9] border-y border-[#cfd5d9]">
                    @foreach (array_filter([
                        ['Trebuie furnizorul să își facă cont?', 'Nu. Primește comanda pe email, cu PDF și o fișă Excel. Confirmă completând fișa sau răspunzând liber pe email, iar aplicația citește răspunsul.'],
                        ['Pot importa Excel-ul meu?', 'Da. Necesarul și comenzile se importă din Excel. Dacă fișierul tău are o formă neobișnuită, ni-l trimiți și te ajutăm să-l aduci la formă.'],
                        ['Cât durează pornirea?', 'Contul e gata într-un minut, cu 213 materiale uzuale deja în catalog. Primul șantier și prima comandă iau cam 15 minute, iar ghidul din aplicație te duce pas cu pas.'],
                        $launch ? ['Ce se întâmplă după '.$period.'?', ($tiers ? 'Prețul e pe firmă, după șantierele active: '.collect($tiers)->map(fn ($t) => $t['label'].' – '.($t['from'] ? 'de la ' : '').number_format($t['monthly'], 0, ',', '.').' lei/lună')->implode('; ').' ('.$vat.'). ' : '').($offer && $offerOpen ? $offer.' ' : '').'Înainte de final te anunțăm pe email. Contul nu devine singur abonament plătit, iar datele rămân ale tale.'] : null,
                        ['Îmi pot exporta datele?', 'Da, oricând: din Setări firmă descarci toate datele într-un fișier Excel. Nu rămâi legat de aplicație.'],
                        ['Cine vede prețurile și comenzile?', 'Doar oamenii din firma ta, după rolul fiecăruia. Șeful de șantier vede doar șantierele lui. Fiecare furnizor vede doar comanda sau cererea de ofertă trimisă lui.'],
                        ['Șeful meu de șantier nu se descurcă cu aplicațiile. Tot merge?', 'Da. Pe telefon îi trebuie un singur ecran: alege comanda, fotografiază avizul, verifică și confirmă. Vede doar șantierele lui și nu are acces la facturi sau rapoarte. Primul șantier îl configurăm împreună.'],
                        ['Ce fac dacă nu am semnal pe șantier?', 'Faci poza oricum. Rămâne în telefon și se trimite singură când revine rețeaua.'],
                        ['Merge pe telefon?', 'Da. Se deschide din browser și se poate pune pe ecranul telefonului ca o aplicație, cu notificări pentru întârzieri și livrări.'],
                    ]) as [$q, $a])
                        <details class="group py-5">
                            <summary class="flex items-start justify-between gap-6 font-semibold focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-[#ea580c]">
                                <span>{{ $q }}</span>
                                <span class="faq-sign text-xl leading-none text-[#ea580c] transition-transform" aria-hidden="true">+</span>
                            </summary>
                            <p class="mt-3 text-[15px] leading-relaxed text-[#4b5866]">{{ $a }}</p>
                        </details>
                    @endforeach
                </div>
            </div>
        </section>

        <section class="steel text-white">
            <div class="mx-auto flex max-w-6xl flex-col items-start justify-between gap-6 px-4 py-14 sm:flex-row sm:items-center">
                <div>
                    <p class="text-2xl font-bold tracking-tight">Pornește cu un șantier și o comandă.</p>
                    <p class="mt-1 text-[#c3ccd3]">Contul e gata într-un minut, cu 213 materiale uzuale deja în catalog.</p>
                </div>
                <div class="flex shrink-0 flex-col gap-3 sm:flex-row">
                    <a href="{{ $signupUrl }}" class="rounded-md bg-[#ea580c] px-6 py-3.5 text-center font-semibold text-white hover:bg-[#c2410c]">Începe gratuit {{ $period }}</a>
                    @if ($setupMail)
                        <a href="{{ $setupMail }}" class="rounded-md border border-[#3a4856] px-6 py-3.5 text-center font-semibold hover:bg-[#26323e]">Îți configurăm noi primul șantier</a>
                    @endif
                </div>
            </div>
        </section>
    </main>

    <footer class="border-t border-[#cfd5d9] py-8 text-center text-sm text-[#4b5866]">
        © {{ date('Y') }} {{ config('app.name') }}@if ($operator) · {{ $operator }}@endif
        · <a href="{{ route('legal.terms') }}" class="hover:underline">Termeni</a>
        · <a href="{{ route('legal.privacy') }}" class="hover:underline">Confidențialitate</a>
        @if ($contact) · <a href="mailto:{{ $contact }}" class="hover:underline">{{ $contact }}</a>@endif
        @if ($phone) · {{ $phone }}@endif
    </footer>

    <script>
        function calc() {
            const v = id => parseFloat(document.getElementById(id).value);
            const lei = n => new Intl.NumberFormat('ro-RO', { maximumFractionDigits: 0 }).format(Math.round(n)) + ' lei';
            const value = v('i-value'), hours = v('i-hours'), rate = v('i-rate'), time = v('i-time'), loss = v('i-loss');
            const savedHours = hours * 48 * time / 100;          // 48 de săptămâni lucrătoare
            const timeValue = savedHours * rate;
            const lossValue = value * 12 * loss / 100;
            document.getElementById('o-value').textContent = lei(value);
            document.getElementById('o-hours').textContent = hours + ' h';
            document.getElementById('o-rate').textContent = lei(rate);
            document.getElementById('o-time').textContent = time + '%';
            document.getElementById('o-loss').textContent = String(loss).replace('.', ',') + '%';
            document.getElementById('r-hours').textContent = new Intl.NumberFormat('ro-RO').format(Math.round(savedHours)) + ' ore';
            document.getElementById('r-time').textContent = lei(timeValue);
            document.getElementById('r-loss').textContent = lei(lossValue);
            const total = timeValue + lossValue;
            document.getElementById('r-total').textContent = lei(total);
            // butonul arată suma calculată; procentul compară abonamentul (cea mai mare treaptă fixă) cu ce se recuperează
            // sub 2.500 lei/an nu „oprim pierderi”: invităm la test pe un șantier real
            document.getElementById('r-cta').textContent = total >= 2500 ? 'Oprește pierderile de ' + lei(total) + ' pe an' : @json($launch ? 'Testează pe un șantier real' : 'Verifică pe datele tale');
            const share = document.getElementById('r-share');
            if (share) {
                // prima treaptă din grilă (firma mică), pe an
                const yearly = {{ (int) ($priceRange->min() ?? 0) }} * 12;
                const pct = total > 0 ? yearly / total * 100 : Infinity;
                document.getElementById('r-anchor-ok').classList.toggle('hidden', pct > 50);
                document.getElementById('r-anchor-low').classList.toggle('hidden', pct <= 50);
                share.textContent = pct < 1 ? 'sub 1%' : new Intl.NumberFormat('ro-RO', { maximumFractionDigits: 0 }).format(pct) + '%';
            }
        }
        calc();
    </script>
</body>
</html>
