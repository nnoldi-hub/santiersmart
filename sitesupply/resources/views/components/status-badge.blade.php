@props(['color' => 'gray', 'dot' => false])

@php
    $colors = [
        'gray' => 'bg-gray-100 text-gray-700 ring-gray-500/10',
        'brand' => 'bg-brand-50 text-brand-700 ring-brand-600/20',
        'blue' => 'bg-blue-50 text-blue-700 ring-blue-600/20',
        'green' => 'bg-green-50 text-green-700 ring-green-600/20',
        'amber' => 'bg-amber-50 text-amber-800 ring-amber-600/20',
        'red' => 'bg-red-50 text-red-700 ring-red-600/20',
    ];
    $dots = [
        'gray' => 'bg-gray-400', 'brand' => 'bg-brand-500', 'blue' => 'bg-blue-500',
        'green' => 'bg-green-500', 'amber' => 'bg-amber-500', 'red' => 'bg-red-500',
    ];
@endphp

<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-1.5 whitespace-nowrap rounded-md px-2 py-0.5 text-xs font-medium ring-1 ring-inset '.($colors[$color] ?? $colors['gray'])]) }}>
    @if ($dot)<span class="size-1.5 rounded-full {{ $dots[$color] ?? $dots['gray'] }}"></span>@endif
    {{ $slot }}
</span>
