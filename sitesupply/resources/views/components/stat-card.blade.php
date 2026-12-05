@props([
    'label',
    'value',
    'icon' => null,
    'hint' => null,
    'tone' => 'neutral',   // neutral | brand | green | amber | red
    'href' => null,
])

@php
    $tones = [
        'neutral' => 'bg-gray-100 text-gray-600',
        'brand' => 'bg-brand-50 text-brand-600',
        'green' => 'bg-green-50 text-green-600',
        'amber' => 'bg-amber-50 text-amber-600',
        'red' => 'bg-red-50 text-red-600',
    ];
    $tag = $href ? 'a' : 'div';
@endphp

<{{ $tag }} @if ($href) href="{{ $href }}" @endif
    {{ $attributes->merge(['class' => 'flex min-w-0 items-center gap-3 overflow-hidden rounded-xl border border-line bg-surface p-3 shadow-xs sm:gap-4 sm:p-4'.($href ? ' transition hover:border-brand-300 hover:shadow-sm' : '')]) }}>
    @if ($icon)
        <span class="hidden size-11 shrink-0 items-center justify-center rounded-lg min-[400px]:flex {{ $tones[$tone] ?? $tones['neutral'] }}">
            <x-icon :name="$icon" class="size-6" />
        </span>
    @endif
    <div class="min-w-0">
        <p class="truncate text-sm text-ink-muted">{{ $label }}</p>
        <p class="truncate text-xl font-semibold tabular-nums text-ink sm:text-2xl" title="{{ $value }}">{{ $value }}</p>
        @if ($hint)
            <p class="truncate text-xs text-ink-muted">{{ $hint }}</p>
        @endif
    </div>
</{{ $tag }}>
