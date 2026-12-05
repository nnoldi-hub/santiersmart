<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
<head>
    @include('layouts.partials.head')
</head>
@php
    $user = auth()->user();
    $tenant = app(\App\Shared\Tenancy\CurrentTenant::class)->get();

    // Meniul principal. Fiecare modul nou își adaugă aici intrarea (cu permisiunea necesară).
    $nav = array_values(array_filter([
        ['label' => 'Dashboard', 'icon' => 'home', 'route' => 'dashboard', 'active' => 'dashboard', 'mobile' => true],
        ['label' => 'Planificare', 'icon' => 'calendar', 'route' => 'planning.index', 'active' => 'planning.*', 'mobile' => false],
        ['label' => 'Șantiere', 'icon' => 'building', 'route' => 'sites.index', 'active' => 'sites.*', 'mobile' => true],
        ['label' => 'Comenzi', 'icon' => 'document', 'route' => 'orders.index', 'active' => 'orders.*', 'mobile' => true],
        ['label' => 'Recepții', 'icon' => 'truck', 'route' => 'deliveries.index', 'active' => 'deliveries.*', 'mobile' => true],
        $user->can('manage-orders') ? ['label' => 'Inbox', 'icon' => 'inbox', 'route' => 'inbox.index', 'active' => 'inbox.*', 'mobile' => false] : null,
        $user->can('view-reports') ? ['label' => 'Rapoarte', 'icon' => 'chart', 'route' => 'reports.index', 'active' => 'reports.*', 'mobile' => false] : null,
        $user->can('manage-invoices') ? ['label' => 'Facturi', 'icon' => 'document', 'route' => 'invoices.index', 'active' => 'invoices.*', 'mobile' => false] : null,
        $user->can('manage-suppliers') ? ['label' => 'Furnizori', 'icon' => 'users', 'route' => 'suppliers.index', 'active' => 'suppliers.*', 'mobile' => false] : null,
        $user->can('manage-orders') ? ['label' => 'Materiale', 'icon' => 'cube', 'route' => 'products.index', 'active' => 'products.*', 'mobile' => false] : null,
        \App\Shared\Support\Features::enabled('stoc') ? ['label' => 'Stoc și consum', 'icon' => 'inbox', 'route' => 'stock.index', 'active' => 'stock.*', 'mobile' => false] : null,
        \App\Shared\Support\Features::enabled('scule') ? ['label' => 'Scule', 'icon' => 'settings', 'route' => 'tools.index', 'active' => 'tools.*', 'mobile' => false] : null,
    ]));

    $secondary = array_values(array_filter([
        $user->can('manage-users') ? ['label' => 'Utilizatori', 'icon' => 'user-circle', 'route' => 'users.index', 'active' => 'users.*'] : null,
        $user->can('manage-company') ? ['label' => 'Setări firmă', 'icon' => 'settings', 'route' => 'company.settings', 'active' => 'company.*'] : null,
        $user->can('view-audit') ? ['label' => 'Jurnal', 'icon' => 'clipboard', 'route' => 'audit.index', 'active' => 'audit.*'] : null,
        $user->can('manage-company') ? ['label' => 'Design system', 'icon' => 'swatch', 'route' => 'ui', 'active' => 'ui'] : null,
        ['label' => 'Ajutor', 'icon' => 'help', 'route' => 'help', 'active' => 'help'],
        ['label' => 'Profilul meu', 'icon' => 'user-circle', 'route' => 'profile', 'active' => 'profile'],
    ]));

    $mobileNav = array_slice(array_values(array_filter($nav, fn ($i) => $i['mobile'])), 0, 4);
@endphp
<body class="min-h-full" x-data="{ sidebar: false, more: false, quick: false }">

    {{-- ============ Meniu lateral: tabletă (restrâns) și desktop (complet) ============ --}}
    <aside class="fixed inset-y-0 left-0 z-40 hidden w-20 flex-col border-r border-line bg-surface sm:flex lg:w-64">
        <div class="flex h-16 items-center gap-2.5 border-b border-line px-5">
            <img src="/icons/favicon.svg" alt="" class="size-8 shrink-0">
            <span class="hidden truncate text-lg font-semibold tracking-tight lg:block">{{ config('app.name') }}</span>
            <div class="ml-auto hidden lg:block"><livewire:planning.bell key="bell-desktop" /></div>
        </div>

        <nav class="flex-1 space-y-1 overflow-y-auto p-3">
            <div class="flex justify-center lg:hidden"><livewire:planning.bell key="bell-tablet" /></div>
            @foreach ($nav as $item)
                @php $active = request()->routeIs($item['active']); @endphp
                <a href="{{ route($item['route']) }}" wire:navigate title="{{ $item['label'] }}"
                   @class([
                       'group flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition justify-center lg:justify-start',
                       'bg-brand-50 text-brand-700' => $active,
                       'text-ink-muted hover:bg-gray-100 hover:text-ink' => ! $active,
                   ])>
                    <x-icon :name="$item['icon']" class="size-5 shrink-0" />
                    <span class="hidden lg:inline">{{ $item['label'] }}</span>
                </a>
            @endforeach

            <div class="my-3 border-t border-line"></div>

            @foreach ($secondary as $item)
                @php $active = request()->routeIs($item['active']); @endphp
                <a href="{{ route($item['route']) }}" wire:navigate title="{{ $item['label'] }}"
                   @class([
                       'flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition justify-center lg:justify-start',
                       'bg-brand-50 text-brand-700' => $active,
                       'text-ink-muted hover:bg-gray-100 hover:text-ink' => ! $active,
                   ])>
                    <x-icon :name="$item['icon']" class="size-5 shrink-0" />
                    <span class="hidden lg:inline">{{ $item['label'] }}</span>
                </a>
            @endforeach
        </nav>

        <div class="border-t border-line p-3">
            <div class="flex items-center gap-3 rounded-lg px-2 py-2 justify-center lg:justify-start">
                <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-brand-100 text-sm font-semibold text-brand-700">{{ $user->initials() }}</span>
                <div class="hidden min-w-0 flex-1 lg:block">
                    <p class="truncate text-sm font-medium text-ink">{{ $user->name }}</p>
                    <p class="truncate text-xs text-ink-muted">{{ $tenant?->name }}</p>
                </div>
                <form method="POST" action="{{ route('logout') }}" class="hidden lg:block">
                    @csrf
                    <button type="submit" class="rounded-lg p-2 text-ink-muted hover:bg-gray-100 hover:text-ink" title="Deconectare">
                        <x-icon name="logout" />
                    </button>
                </form>
            </div>
        </div>
    </aside>

    {{-- ============ Bara de sus pe telefon ============ --}}
    <header class="sticky top-0 z-30 flex h-14 items-center justify-between border-b border-line bg-surface/95 px-4 backdrop-blur sm:hidden">
        <a href="{{ route('dashboard') }}" wire:navigate class="flex min-w-0 items-center gap-2">
            <img src="/icons/favicon.svg" alt="" class="size-7">
            <span class="truncate font-semibold">{{ $tenant?->name ?? config('app.name') }}</span>
        </a>
        <div class="flex items-center gap-1">
            <livewire:planning.bell align="right" key="bell-mobile" />
            <a href="{{ route('profile') }}" wire:navigate class="flex size-9 items-center justify-center rounded-full bg-brand-100 text-sm font-semibold text-brand-700">
                {{ $user->initials() }}
            </a>
        </div>
    </header>

    {{-- ============ Conținut ============ --}}
    <main class="min-w-0 overflow-x-clip pb-28 sm:pb-10 sm:pl-20 lg:pl-64">
        <div class="mx-auto max-w-7xl px-4 py-5 sm:px-6 sm:py-8 lg:px-8">
            {{ $slot }}
        </div>
    </main>

    {{-- ============ Bara de jos pe telefon ============ --}}
    @php
        $hasQuick = \App\Shared\Support\QuickActions::for($user) !== [];
        $half = intdiv(count($mobileNav), 2);
    @endphp
    <nav class="pb-safe fixed inset-x-0 bottom-0 z-40 border-t border-line bg-surface/95 backdrop-blur sm:hidden">
        <div class="grid h-16" style="grid-template-columns: repeat({{ count($mobileNav) + 1 + ($hasQuick ? 1 : 0) }}, minmax(0, 1fr));">
            @foreach ($mobileNav as $i => $item)
                @if ($hasQuick && $i === $half)
                    {{-- butonul „+”: scurtături (recepție din poză, import Excel, comandă nouă …) --}}
                    <div class="flex items-center justify-center">
                        <button type="button" x-on:click="quick = true" aria-label="Acțiuni rapide"
                                class="-mt-6 flex size-14 items-center justify-center rounded-full bg-brand-600 text-white shadow-lg shadow-brand-600/40 ring-4 ring-surface active:scale-95 transition">
                            <x-icon name="plus" class="size-7" />
                        </button>
                    </div>
                @endif
                @php $active = request()->routeIs($item['active']); @endphp
                <a href="{{ route($item['route']) }}" wire:navigate
                   @class(['flex min-w-0 flex-col items-center justify-center gap-0.5 text-[11px] font-medium', 'text-brand-600' => $active, 'text-ink-muted' => ! $active])>
                    <x-icon :name="$item['icon']" class="size-6" />
                    <span class="max-w-full truncate px-0.5">{{ $item['label'] }}</span>
                </a>
            @endforeach
            <button type="button" x-on:click="more = true" class="flex min-w-0 flex-col items-center justify-center gap-0.5 text-[11px] font-medium text-ink-muted">
                <x-icon name="menu" class="size-6" />
                <span class="truncate">Mai mult</span>
            </button>
        </div>
    </nav>

    {{-- Panoul „Acțiuni rapide” pe telefon --}}
    @if ($hasQuick)
        <div x-show="quick" x-cloak class="fixed inset-0 z-50 sm:hidden" role="dialog" aria-modal="true" x-on:keydown.escape.window="quick = false">
            <div x-show="quick" x-transition.opacity class="absolute inset-0 bg-gray-900/50" x-on:click="quick = false"></div>
            <div x-show="quick"
                 x-transition:enter="transition ease-out duration-200" x-transition:enter-start="translate-y-full" x-transition:enter-end="translate-y-0"
                 x-transition:leave="transition ease-in duration-150" x-transition:leave-start="translate-y-0" x-transition:leave-end="translate-y-full"
                 class="pb-safe absolute inset-x-0 bottom-0 max-h-[85dvh] overflow-y-auto overscroll-contain rounded-t-2xl bg-surface p-4 shadow-xl">
                <div class="mx-auto mb-3 h-1.5 w-10 rounded-full bg-gray-300"></div>
                <p class="mb-3 px-1 font-semibold">Ce vrei să faci?</p>
                <x-quick-actions on-click="quick = false" />
            </div>
        </div>
    @endif

    {{-- Panoul „Mai mult” pe telefon --}}
    <div x-show="more" x-cloak class="fixed inset-0 z-50 sm:hidden" role="dialog" aria-modal="true">
        <div x-show="more" x-transition.opacity class="absolute inset-0 bg-gray-900/50" x-on:click="more = false"></div>
        <div x-show="more"
             x-transition:enter="transition ease-out duration-200" x-transition:enter-start="translate-y-full" x-transition:enter-end="translate-y-0"
             x-transition:leave="transition ease-in duration-150" x-transition:leave-start="translate-y-0" x-transition:leave-end="translate-y-full"
             class="pb-safe absolute inset-x-0 bottom-0 max-h-[85dvh] overflow-y-auto overscroll-contain rounded-t-2xl bg-surface p-4 shadow-xl">
            <div class="mx-auto mb-3 h-1.5 w-10 rounded-full bg-gray-300"></div>
            <div class="mb-3 px-2">
                <p class="font-medium">{{ $user->name }}</p>
                <p class="text-sm text-ink-muted">{{ $user->role->label() }} · {{ $tenant?->name }}</p>
            </div>
            <div class="space-y-1">
                @foreach (array_merge(array_filter($nav, fn ($i) => ! in_array($i, $mobileNav, true)), $secondary) as $item)
                    <a href="{{ route($item['route']) }}" wire:navigate x-on:click="more = false"
                       class="flex min-h-12 items-center gap-3 rounded-lg px-3 text-sm font-medium text-ink hover:bg-gray-100">
                        <x-icon :name="$item['icon']" class="size-5 text-ink-muted" />
                        {{ $item['label'] }}
                    </a>
                @endforeach

                <div x-data="{ can: !!window.__installPrompt }" x-on:pwa-installable.window="can = true" x-on:pwa-installed.window="can = false">
                    <button type="button" x-show="can" x-on:click="installPwa()"
                            class="flex min-h-12 w-full items-center gap-3 rounded-lg px-3 text-sm font-medium text-brand-700 hover:bg-brand-50">
                        <x-icon name="download" class="size-5" /> Instalează aplicația
                    </button>
                </div>

                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="flex min-h-12 w-full items-center gap-3 rounded-lg px-3 text-sm font-medium text-red-600 hover:bg-red-50">
                        <x-icon name="logout" class="size-5" /> Deconectare
                    </button>
                </form>
            </div>
        </div>
    </div>

    <x-toasts />
    @livewireScripts
</body>
</html>
