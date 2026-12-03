<!DOCTYPE html>
<html lang="ro" class="h-full">
<head>
    @include('layouts.partials.head', ['title' => $title ?? 'Eroare'])
</head>
<body class="flex min-h-full items-center justify-center bg-canvas p-6">
    <div class="w-full max-w-md rounded-2xl border border-line bg-surface p-6 text-center shadow-xs sm:p-8">
        <img src="/icons/favicon.svg" alt="" class="mx-auto mb-4 size-12">
        <p class="text-sm font-semibold uppercase tracking-wide text-brand-600">{{ $code }}</p>
        <h1 class="mt-1 text-xl font-semibold text-ink">{{ $heading }}</h1>
        <p class="mt-2 text-sm text-ink-muted">{{ $text }}</p>
        <div class="mt-6 flex flex-col gap-2 sm:flex-row sm:justify-center">
            <button type="button" onclick="history.length > 1 ? history.back() : (location.href = '/')"
                    class="inline-flex min-h-11 items-center justify-center rounded-lg border border-line bg-white px-4 text-sm font-medium text-ink hover:bg-gray-50">← Înapoi</button>
            @if (($code ?? '') === '419')
                <button type="button" onclick="location.reload()" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-brand-600 px-4 text-sm font-medium text-white hover:bg-brand-700">Reîncarcă pagina</button>
            @else
                <a href="/" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-brand-600 px-4 text-sm font-medium text-white hover:bg-brand-700">Mergi la dashboard</a>
            @endif
        </div>
    </div>
</body>
</html>
