{{-- Scurtături mari (telefon): plăci cu icon, titlu și o explicație scurtă --}}
@props(['limit' => null, 'onClick' => null])
@php
    $actions = \App\Shared\Support\QuickActions::for(auth()->user());
    if ($limit) { $actions = array_slice($actions, 0, $limit); }
@endphp
<div {{ $attributes->merge(['class' => 'grid grid-cols-2 gap-2']) }}>
    @foreach ($actions as $a)
        <a href="{{ $a['url'] }}" @if ($a['navigate']) wire:navigate @endif @if ($onClick) x-on:click="{{ $onClick }}" @endif
           class="flex min-h-16 items-center gap-3 rounded-xl border border-line bg-white p-3 text-left shadow-xs active:scale-[0.98] active:bg-gray-50 transition">
            <span class="flex size-10 shrink-0 items-center justify-center rounded-lg {{ \App\Shared\Support\QuickActions::COLORS[$a['color']] }}">
                <x-icon :name="$a['icon']" class="size-5" />
            </span>
            <span class="min-w-0">
                <span class="block text-sm font-semibold leading-tight text-ink">{{ $a['label'] }}</span>
                <span class="block truncate text-xs text-ink-muted">{{ $a['hint'] }}</span>
            </span>
        </a>
    @endforeach
</div>
