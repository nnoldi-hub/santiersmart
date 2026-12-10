<!DOCTYPE html>
<html lang="ro" class="h-full scroll-smooth">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ config('app.name') }} – aprovizionarea șantierelor, fără hârtii pierdute</title>
    <meta name="description" content="Comenzi, confirmări, recepții din poza avizului, facturi e-Factura și situația fiecărui șantier, într-un singur loc. Pentru firme de construcții.">
    <link rel="icon" href="/icons/favicon.svg" type="image/svg+xml">
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-full bg-white text-ink">
    <header class="mx-auto flex max-w-6xl items-center justify-between px-4 py-5">
        <a href="/" class="flex items-center gap-2.5"><img src="/icons/favicon.svg" alt="" class="size-9"><span class="text-lg font-semibold">{{ config('app.name') }}</span></a>
        <nav class="flex items-center gap-3 text-sm">
            <a href="#preturi" class="hidden text-ink-muted hover:text-ink sm:inline">{{ $launch ? 'Cât costă' : 'Prețuri' }}</a>
            <a href="{{ route('login') }}" class="font-medium text-ink hover:underline">Intră în cont</a>
            <a href="{{ route('signup') }}" class="rounded-lg bg-brand-600 px-4 py-2 font-semibold text-white hover:bg-brand-700">Încearcă gratuit</a>
        </nav>
    </header>

    <main>
        <section class="mx-auto max-w-6xl px-4 pb-16 pt-10 sm:pt-16">
            <p class="text-sm font-semibold uppercase tracking-wide text-brand-700">Pentru firme de construcții</p>
            <h1 class="mt-3 max-w-3xl text-4xl font-bold tracking-tight sm:text-5xl">Știi oricând ce s-a comandat, ce a venit și ce mai lipsește pe fiecare șantier.</h1>
            <p class="mt-5 max-w-2xl text-lg text-ink-muted">Comenzi trimise furnizorilor, confirmări, recepții din poza avizului, facturi e-Factura și situația fiecărui șantier – într-o singură aplicație, pe telefon și pe calculator.</p>
            <div class="mt-8 flex flex-col gap-3 sm:flex-row">
                <a href="{{ route('signup') }}" class="rounded-lg bg-brand-600 px-6 py-3 text-center font-semibold text-white hover:bg-brand-700">Încearcă gratuit {{ $period }}</a>
                <a href="#cum" class="rounded-lg border border-line px-6 py-3 text-center font-semibold hover:bg-gray-50">Cum funcționează</a>
            </div>
            <p class="mt-3 text-sm text-ink-muted">{{ $launch ? 'Program de lansare: fără card, fără factură, fără obligații. Contul e gata într-un minut.' : 'Fără card. Contul e gata într-un minut.' }}</p>
        </section>

        <section id="cum" class="border-y border-line bg-gray-50 py-16">
            <div class="mx-auto max-w-6xl px-4">
                <h2 class="text-2xl font-bold">De la necesar la factură, fără Excel-uri pierdute</h2>
                <div class="mt-8 grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ([
                        ['Necesar și comenzi', 'Importi lista de la furnizor din Excel sau scrii comanda; o trimiți pe email cu PDF și o fișă de confirmare.'],
                        ['Cereri de ofertă', 'Ceri prețuri la mai mulți furnizori cu un link, compari într-un tabel și transformi oferta câștigătoare în comenzi.'],
                        ['Confirmări citite automat', 'Furnizorul completează fișa Excel sau răspunde liber pe email; aplicația pune răspunsul pe linii, tu doar aprobi.'],
                        ['Recepție din poză', 'Șeful de șantier fotografiază avizul; cantitățile se pun singure pe comandă, cu lipsurile marcate.'],
                        ['Facturi e-Factura', 'Încarci XML-ul (sau vine pe email); aplicația îl potrivește cu comanda și recepția și arată diferențele.'],
                        ['Situația pe șantier', 'Ce s-a comandat, ce a venit, ce mai e de primit și de comandat, cu atenționări zilnice pe telefon.'],
                    ] as [$title, $text])
                        <div class="rounded-xl border border-line bg-white p-5">
                            <h3 class="font-semibold">{{ $title }}</h3>
                            <p class="mt-2 text-sm text-ink-muted">{{ $text }}</p>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>

        @if ($launch)
            <section id="preturi" class="mx-auto max-w-6xl px-4 py-16">
                <h2 class="text-2xl font-bold">Cât costă</h2>
                <div class="mt-8 max-w-2xl rounded-xl border-2 border-brand-600 p-6">
                    <p class="text-sm font-semibold uppercase tracking-wide text-brand-700">Program de lansare</p>
                    <p class="mt-2 text-3xl font-bold">Gratuit {{ $period }}</p>
                    <ul class="mt-4 list-disc space-y-2 pl-5 text-sm text-ink-muted">
                        <li>Toate funcțiile, fără limită de utilizatori sau șantiere.</li>
                        <li>Nu cerem card, nu emitem facturi și nu se plătește nimic automat.</li>
                        <li>Înainte de final te anunțăm pe email ce urmează și decizi atunci dacă rămâi. Contul nu devine singur abonament plătit.</li>
                        <li>Datele firmei rămân ale tale.</li>
                    </ul>
                </div>
                <a href="{{ route('signup') }}" class="mt-8 inline-block rounded-lg bg-brand-600 px-6 py-3 font-semibold text-white hover:bg-brand-700">Creează contul gratuit</a>
            </section>
        @else
            <section id="preturi" class="mx-auto max-w-6xl px-4 py-16">
                <h2 class="text-2xl font-bold">Prețuri simple</h2>
                <p class="mt-2 text-ink-muted">Plătești lunar sau anual (2 luni gratuite), pe factură, prin transfer bancar.</p>
                <div class="mt-8 grid grid-cols-1 gap-5 sm:grid-cols-2">
                    @foreach (config('sitesupply.saas.plans', []) as $plan)
                        <div class="rounded-xl border border-line p-6">
                            <h3 class="text-lg font-semibold">{{ $plan['name'] }}</h3>
                            <p class="mt-2 text-3xl font-bold">{{ $plan['price'] ? $plan['price'].' lei' : 'La cerere' }}@if ($plan['price'])<span class="text-base font-normal text-ink-muted"> / lună + TVA</span>@endif</p>
                            <p class="mt-3 text-sm text-ink-muted">{{ $plan['for'] }}</p>
                        </div>
                    @endforeach
                </div>
                <a href="{{ route('signup') }}" class="mt-8 inline-block rounded-lg bg-brand-600 px-6 py-3 font-semibold text-white hover:bg-brand-700">Începe proba gratuită</a>
            </section>
        @endif
    </main>

    <footer class="border-t border-line py-8 text-center text-sm text-ink-muted">
        © {{ date('Y') }} {{ config('app.name') }}
        · <a href="{{ route('legal.terms') }}" class="hover:underline">Termeni</a>
        · <a href="{{ route('legal.privacy') }}" class="hover:underline">Confidențialitate</a>
        @if (config('sitesupply.saas.contact_email')) · <a href="mailto:{{ config('sitesupply.saas.contact_email') }}" class="hover:underline">{{ config('sitesupply.saas.contact_email') }}</a>@endif
        @if (config('sitesupply.saas.contact_phone')) · {{ config('sitesupply.saas.contact_phone') }}@endif
    </footer>
</body>
</html>
