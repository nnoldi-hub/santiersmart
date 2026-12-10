@use('App\Shared\Support\Format')
<!DOCTYPE html>
<html lang="ro" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Cerere de ofertă {{ $request->number }} · {{ $company }}</title>
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-full bg-gray-50 text-ink">
<main class="mx-auto max-w-4xl px-4 py-8">
    <header class="mb-6">
        <p class="text-sm text-ink-muted">{{ $company }} · cerere de ofertă</p>
        <h1 class="text-2xl font-semibold">{{ $request->number }}</h1>
        <p class="mt-1 text-sm text-ink-muted">
            Pentru <strong class="text-ink">{{ $invitation->supplier?->name }}</strong>
            · șantier {{ $request->site?->name }}
            @if ($request->respond_by) · răspuns până pe <strong class="text-ink">{{ $request->respond_by->format('d.m.Y') }}</strong> @endif
        </p>
        @if ($request->message)
            <p class="mt-3 rounded-lg border border-line bg-white p-3 text-sm">{!! nl2br(e($request->message)) !!}</p>
        @endif
    </header>

    @if (session('saved') === 'excel')
        <div class="mb-5 rounded-xl border border-green-200 bg-green-50 p-4 text-sm text-green-900">Mulțumim! Am preluat fișa Excel: {{ session('excel_lines') }} linii cu preț. Valorile sunt mai jos – le puteți corecta și apăsa „Actualizează oferta”.</div>
    @elseif (session('saved') === 'saved')
        <div class="mb-5 rounded-xl border border-green-200 bg-green-50 p-4 text-sm text-green-900">Mulțumim! Oferta a fost trimisă. Puteți reveni pe acest link ca s-o modificați cât timp cererea e deschisă.</div>
    @elseif (session('saved') === 'declined')
        <div class="mb-5 rounded-xl border border-line bg-white p-4 text-sm">Am notat că nu trimiteți ofertă de data aceasta. Mulțumim pentru răspuns.</div>
    @endif

    @if (! $editable)
        <div class="mb-5 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">Cererea s-a închis – nu se mai primesc oferte. Mulțumim!</div>
    @endif

    @if ($errors->any())
        <div class="mb-5 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800">
            @foreach ($errors->all() as $e)<p>{{ $e }}</p>@endforeach
        </div>
    @endif

    @if ($editable)
        <div class="mb-5 rounded-xl border border-line bg-white p-4 text-sm">
            <p class="font-medium">Multe linii? Completați în Excel</p>
            <p class="mt-1 text-ink-muted">Descărcați fișa, completați coloanele galbene (Am, Preț, Livrare în zile) și încărcați-o aici – sau trimiteți-o ca răspuns la email.</p>
            <div class="mt-3 flex flex-col gap-2 sm:flex-row sm:items-center">
                <a href="{{ route('quotes.public.sheet', $invitation->token) }}" class="inline-flex items-center justify-center rounded-lg border border-line px-4 py-2 font-medium hover:bg-gray-50">Descarcă fișa Excel</a>
                <form method="POST" action="{{ route('quotes.public.upload', $invitation->token) }}" enctype="multipart/form-data" class="flex flex-1 flex-col gap-2 sm:flex-row sm:items-center">
                    @csrf
                    <input type="file" name="sheet" accept=".xlsx" required class="block w-full text-sm file:mr-3 file:rounded-lg file:border-0 file:bg-gray-100 file:px-3 file:py-2">
                    <button type="submit" class="shrink-0 rounded-lg bg-gray-800 px-4 py-2 font-medium text-white hover:bg-gray-900">Încarcă fișa completată</button>
                </form>
            </div>
        </div>
    @endif

    <form method="POST" action="{{ route('quotes.public.submit', $invitation->token) }}" class="space-y-4">
        @csrf
        <p class="text-sm text-ink-muted">Pe fiecare linie: prețul unitar fără TVA și în câte zile puteți livra. Debifați „Am” dacă nu aveți materialul.</p>

        @foreach ($request->lines as $i => $line)
            @php $r = $responses->get($line->id); $has = old("rows.{$line->id}.available", $r ? ($r->available ? '1' : '') : '1'); @endphp
            <fieldset @disabled(! $editable) class="rounded-xl border border-line bg-white p-4">
                <div class="flex flex-wrap items-baseline justify-between gap-2">
                    <legend class="font-medium">{{ $i + 1 }}. {{ $line->product?->name }}@if ($line->product?->code) <span class="text-sm font-normal text-ink-muted">({{ $line->product->code }})</span>@endif</legend>
                    <span class="text-sm tabular-nums"><strong>{{ Format::qty($line->quantity) }}</strong> {{ $line->unit->label() }}@if ($line->needed_by) · până pe {{ $line->needed_by->format('d.m.Y') }}@endif</span>
                </div>
                @if ($line->notes)<p class="mt-1 text-sm text-ink-muted">{{ $line->notes }}</p>@endif
                <div class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-[auto_1fr_1fr_2fr] sm:items-end">
                    <label class="col-span-2 flex items-center gap-2 text-sm sm:col-span-1 sm:pb-2">
                        <input type="checkbox" name="rows[{{ $line->id }}][available]" value="1" @checked($has) class="size-4 rounded border-gray-300 text-brand-600"> Am
                    </label>
                    <label class="text-sm">Preț unitar (lei, fără TVA)
                        <input type="text" inputmode="decimal" name="rows[{{ $line->id }}][unit_price]" value="{{ old("rows.{$line->id}.unit_price", $r?->unit_price !== null ? rtrim(rtrim((string) $r->unit_price, '0'), '.') : '') }}" class="form-control mt-1" placeholder="ex. 28,50">
                    </label>
                    <label class="text-sm">Livrare în (zile)
                        <input type="number" min="0" max="365" name="rows[{{ $line->id }}][delivery_days]" value="{{ old("rows.{$line->id}.delivery_days", $r?->delivery_days) }}" class="form-control mt-1" placeholder="ex. 3">
                    </label>
                    <label class="col-span-2 text-sm sm:col-span-1">Observații
                        <input type="text" maxlength="190" name="rows[{{ $line->id }}][notes]" value="{{ old("rows.{$line->id}.notes", $r?->notes) }}" class="form-control mt-1" placeholder="ex. alt producător, ambalaj">
                    </label>
                </div>
            </fieldset>
        @endforeach

        <fieldset @disabled(! $editable) class="rounded-xl border border-line bg-white p-4">
            <legend class="font-medium">Condiții generale</legend>
            <div class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-3">
                <label class="text-sm">Transport (lei, total)
                    <input type="text" inputmode="decimal" name="transport_cost" value="{{ old('transport_cost', $invitation->transport_cost !== null ? rtrim(rtrim((string) $invitation->transport_cost, '0'), '.') : '') }}" class="form-control mt-1" placeholder="0 = inclus">
                </label>
                <label class="text-sm">Termen general (zile)
                    <input type="number" min="0" max="365" name="delivery_days" value="{{ old('delivery_days', $invitation->delivery_days) }}" class="form-control mt-1">
                </label>
                <label class="text-sm">Oferta e valabilă până la
                    <input type="date" name="valid_until" value="{{ old('valid_until', $invitation->valid_until?->toDateString()) }}" class="form-control mt-1">
                </label>
                <label class="text-sm sm:col-span-3">Observații
                    <textarea name="notes" rows="2" maxlength="2000" class="form-control mt-1">{{ old('notes', $invitation->notes) }}</textarea>
                </label>
            </div>
        </fieldset>

        @if ($editable)
            <div class="flex flex-col-reverse gap-3 sm:flex-row sm:justify-between">
                <button type="submit" name="decline" value="1" class="rounded-lg border border-line bg-white px-4 py-2.5 text-sm font-medium text-ink-muted hover:bg-gray-50"
                        onclick="return confirm('Confirmați că nu trimiteți ofertă?')">Nu ofertăm de data aceasta</button>
                <button type="submit" class="rounded-lg bg-brand-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-brand-700">{{ $invitation->responded_at && $invitation->status === 'raspuns' ? 'Actualizează oferta' : 'Trimite oferta' }}</button>
            </div>
        @endif
    </form>

    <p class="mt-8 text-center text-xs text-ink-muted">Trimis prin {{ config('app.name') }} · linkul e doar pentru {{ $invitation->supplier?->name }}</p>
</main>
</body>
</html>
