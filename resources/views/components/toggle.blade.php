@props(['label' => null, 'description' => null])

<label class="flex cursor-pointer items-start justify-between gap-4 py-1">
    <span>
        @if ($label)<span class="block text-sm font-medium text-ink">{{ $label }}</span>@endif
        @if ($description)<span class="block text-sm text-ink-muted">{{ $description }}</span>@endif
    </span>
    <span class="relative mt-0.5 inline-flex shrink-0">
        <input type="checkbox" {{ $attributes->merge(['class' => 'peer sr-only']) }} />
        <span class="h-6 w-11 rounded-full bg-gray-300 transition peer-checked:bg-brand-600 peer-focus-visible:ring-2 peer-focus-visible:ring-brand-500 peer-focus-visible:ring-offset-2"></span>
        <span class="absolute left-0.5 top-0.5 size-5 rounded-full bg-white shadow transition peer-checked:translate-x-5"></span>
    </span>
</label>
