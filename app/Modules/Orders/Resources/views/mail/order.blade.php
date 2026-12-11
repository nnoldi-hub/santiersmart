<!DOCTYPE html>
<html lang="ro">
<body style="font-family: Arial, sans-serif; font-size: 14px; color: #1f2937; line-height: 1.5;">
    {!! nl2br(e($body)) !!}
    @if (! empty($poweredBy) && config('sitesupply.saas.signup') && \Illuminate\Support\Facades\Route::has('landing'))
        <p style="margin-top: 28px; padding-top: 10px; border-top: 1px solid #e5e7eb; font-size: 12px; color: #9ca3af;">
            Trimis prin <a href="{{ route('landing') }}" style="color: #c2410c;">{{ config('app.name') }}</a> – comenzi, confirmări și recepții pentru șantiere, într-un singur loc.
        </p>
    @endif
</body>
</html>
