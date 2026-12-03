@props([
    'variant' => 'primary',   // primary | secondary | danger | ghost
    'size' => 'md',           // sm | md | lg
    'href' => null,
    'icon' => null,
    'type' => 'button',
])

@php
    $base = 'inline-flex items-center justify-center gap-2 rounded-lg font-medium transition focus:outline-none focus-visible:ring-2 focus-visible:ring-offset-2 disabled:opacity-50 disabled:cursor-not-allowed select-none';

    $variants = [
        'primary' => 'bg-brand-600 text-white hover:bg-brand-700 focus-visible:ring-brand-500 shadow-xs',
        'secondary' => 'bg-white text-ink border border-line hover:bg-gray-50 focus-visible:ring-brand-500 shadow-xs',
        'danger' => 'bg-red-600 text-white hover:bg-red-700 focus-visible:ring-red-500 shadow-xs',
        'ghost' => 'text-ink-muted hover:bg-gray-100 hover:text-ink focus-visible:ring-brand-500',
    ];

    // Înălțime minimă 44px pe telefon (ținte tactile), mai compact pe desktop
    $sizes = [
        'sm' => 'min-h-9 px-3 text-sm',
        'md' => 'min-h-11 px-4 text-sm sm:min-h-10',
        'lg' => 'min-h-12 px-5 text-base',
    ];

    $classes = $base.' '.($variants[$variant] ?? $variants['primary']).' '.($sizes[$size] ?? $sizes['md']);
@endphp

@if ($href)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => $classes]) }}>
        @if ($icon)<x-icon :name="$icon" class="size-5 shrink-0" />@endif
        {{ $slot }}
    </a>
@else
    <button type="{{ $type }}" {{ $attributes->merge(['class' => $classes]) }}>
        @if ($icon)<x-icon :name="$icon" class="size-5 shrink-0" />@endif
        {{ $slot }}
    </button>
@endif
