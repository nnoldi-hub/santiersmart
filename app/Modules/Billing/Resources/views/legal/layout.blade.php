<!DOCTYPE html>
<html lang="ro" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') – {{ config('app.name') }}</title>
    @php $home = \App\Modules\Billing\Http\MarketingHost::url(); @endphp
    @if ($home)
        <link rel="canonical" href="{{ $home }}/{{ request()->path() }}">
    @endif
    <link rel="icon" href="/icons/favicon.svg" type="image/svg+xml">
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-full bg-white text-ink">
    <header class="mx-auto flex max-w-3xl items-center justify-between px-4 py-5">
        <a href="{{ $home ? $home.'/' : route('landing') }}" class="flex items-center gap-2.5"><img src="/icons/favicon.svg" alt="" class="size-8"><span class="font-semibold">{{ config('app.name') }}</span></a>
        <nav class="flex gap-4 text-sm">
            <a href="{{ route('legal.terms') }}" class="{{ request()->routeIs('legal.terms') ? 'font-semibold text-ink' : 'text-ink-muted hover:text-ink' }}">Termeni</a>
            <a href="{{ route('legal.privacy') }}" class="{{ request()->routeIs('legal.privacy') ? 'font-semibold text-ink' : 'text-ink-muted hover:text-ink' }}">Confidențialitate</a>
        </nav>
    </header>
    <main class="mx-auto max-w-3xl px-4 pb-16">
        <h1 class="text-3xl font-bold tracking-tight">@yield('title')</h1>
        <p class="mt-2 text-sm text-ink-muted">Ultima actualizare: {{ $legal['updated'] }}</p>
        <div class="legal mt-8 space-y-6 text-[15px] leading-relaxed text-ink [&_h2]:mt-8 [&_h2]:text-lg [&_h2]:font-semibold [&_li]:ml-5 [&_li]:list-disc [&_ul]:space-y-1.5 [&_a]:text-brand-700 [&_a]:underline">
            @yield('content')
        </div>
    </main>
    <footer class="border-t border-line py-8 text-center text-sm text-ink-muted">
        © {{ date('Y') }} {{ config('app.name') }}
        @if ($legal['email']) · <a href="mailto:{{ $legal['email'] }}" class="hover:underline">{{ $legal['email'] }}</a>@endif
    </footer>
</body>
</html>
