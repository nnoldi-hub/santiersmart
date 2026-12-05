<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
<head>
    @include('layouts.partials.head')
</head>
<body class="min-h-full">
    <div class="flex min-h-dvh flex-col items-center justify-center px-4 py-10">
        <a href="/" class="mb-8 flex items-center gap-2.5">
            <img src="/icons/favicon.svg" alt="" class="size-10">
            <span class="text-xl font-semibold tracking-tight text-ink">{{ config('app.name', 'SiteSupply') }}</span>
        </a>

        <div class="w-full max-w-sm rounded-2xl border border-line bg-surface p-6 shadow-sm sm:p-8">
            {{ $slot }}
        </div>

        <p class="mt-8 text-xs text-ink-muted">© {{ date('Y') }} {{ config('app.name', 'SiteSupply') }}</p>
    </div>

    <x-toasts />
    @livewireScripts
</body>
</html>
