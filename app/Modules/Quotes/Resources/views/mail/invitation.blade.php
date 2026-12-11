@use('App\Shared\Support\Format')
<!DOCTYPE html>
<html lang="ro">
<body style="font-family: Arial, sans-serif; font-size: 14px; color: #1f2937; line-height: 1.5;">
    <p>Bună ziua,</p>
    @if ($reminder)
        <p>Vă reamintim de cererea noastră de ofertă <strong>{{ $request->number }}</strong>@if ($request->respond_by), cu răspuns până pe <strong>{{ $request->respond_by->format('d.m.Y') }}</strong>@endif.</p>
    @else
        <p><strong>{{ $company }}</strong> vă roagă să ne trimiteți o ofertă pentru materialele de mai jos (șantier {{ $request->site?->name }}).@if ($request->respond_by) Vă rugăm să răspundeți până pe <strong>{{ $request->respond_by->format('d.m.Y') }}</strong>.@endif</p>
    @endif
    @if ($personal)
        <p>{!! nl2br(e($personal)) !!}</p>
    @endif

    <table cellpadding="6" cellspacing="0" style="border-collapse: collapse; margin: 12px 0; font-size: 13px;">
        <tr style="background: #f3f4f6; text-align: left;"><th>#</th><th>Material</th><th style="text-align: right;">Cantitate</th><th>UM</th><th>Necesar până la</th></tr>
        @foreach ($lines as $i => $line)
            <tr style="border-top: 1px solid #e5e7eb;">
                <td>{{ $i + 1 }}</td>
                <td>{{ $line->product?->name }}@if ($line->product?->code) <span style="color: #6b7280;">({{ $line->product->code }})</span>@endif</td>
                <td style="text-align: right;">{{ Format::qty($line->quantity) }}</td>
                <td>{{ $line->unit->label() }}</td>
                <td>{{ $line->needed_by?->format('d.m.Y') ?? '—' }}</td>
            </tr>
        @endforeach
    </table>

    <p style="margin: 20px 0;">
        <a href="{{ $invitation->url() }}" style="background: #ea580c; color: #ffffff; padding: 12px 20px; border-radius: 8px; text-decoration: none; font-weight: bold;">Completează oferta</a>
    </p>
    <p style="color: #6b7280; font-size: 12px;">Linkul e doar pentru firma dumneavoastră și nu cere cont. Completați prețul și termenul pe fiecare linie; puteți reveni să modificați până la termen. Dacă butonul nu merge: {{ $invitation->url() }}</p>
    <p>Mulțumim,<br>{{ $company }}</p>
    @if (config('sitesupply.saas.signup') && \Illuminate\Support\Facades\Route::has('landing'))
        <p style="margin-top: 28px; padding-top: 10px; border-top: 1px solid #e5e7eb; font-size: 12px; color: #9ca3af;">
            Trimis prin <a href="{{ route('landing') }}" style="color: #c2410c;">{{ config('app.name') }}</a> – comenzi, confirmări și recepții pentru șantiere, într-un singur loc.
        </p>
    @endif
</body>
</html>
