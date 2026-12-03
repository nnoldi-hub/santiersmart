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
    {{ $attributes->merge(['class' => 'flex items-center gap-4 rounded-xl border border-line bg-surface p-4 shadow-xs'.($href ? ' transition hover:border-brand-300 hover:shadow-sm' : '')]) }}>
    @if ($icon)
        <span class="flex size-11 shrink-0 items-center justify-center rounded-lg {{ $tones[$tone] ?? $tones['neutral'] }}">
            <x-icon :name="$icon" class="size-6" />
        </span>
    @endif
    <div class="min-w-0">
        <p class="truncate text-sm text-ink-muted">{{ $label }}</p>
        <p class="text-2xl font-semibold tabular-nums text-ink">{{ $value }}</p>
        @if ($hint)
            <p class="truncate text-xs text-ink-muted">{{ $hint }}</p>
        @endif
    </div>
</{{ $tag }}>
