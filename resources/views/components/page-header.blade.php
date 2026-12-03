@props(['title', 'subtitle' => null])

<div class="mb-5 flex flex-col gap-3 sm:mb-6 sm:flex-row sm:items-end sm:justify-between">
    <div class="min-w-0">
        <h1 class="truncate text-xl font-semibold tracking-tight text-ink sm:text-2xl">{{ $title }}</h1>
        @if ($subtitle)
            <p class="mt-1 text-sm text-ink-muted">{{ $subtitle }}</p>
        @endif
    </div>

    @isset($actions)
        {{-- Pe telefon acțiunea principală e și în butonul fix de jos (x-fab) --}}
        <div class="hidden shrink-0 items-center gap-2 sm:flex">{{ $actions }}</div>
    @endisset
</div>
