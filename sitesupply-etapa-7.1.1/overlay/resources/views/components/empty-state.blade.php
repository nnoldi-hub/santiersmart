@props(['title' => 'Nimic de afișat', 'text' => null, 'icon' => 'inbox'])

<div {{ $attributes->merge(['class' => 'flex flex-col items-center justify-center px-6 py-12 text-center']) }}>
    <span class="mb-3 flex size-12 items-center justify-center rounded-full bg-gray-100 text-gray-400">
        <x-icon :name="$icon" class="size-6" />
    </span>
    <p class="text-sm font-semibold text-ink">{{ $title }}</p>
    @if ($text)
        <p class="mt-1 max-w-sm text-sm text-ink-muted">{{ $text }}</p>
    @endif
    @if (! $slot->isEmpty())
        <div class="mt-4">{{ $slot }}</div>
    @endif
</div>
