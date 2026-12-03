@props([
    'label' => null,
    'name' => null,       // dacă lipsește, se ia din wire:model
    'type' => 'text',
    'hint' => null,
    'required' => false,
])

@php
    $field = $name ?? $attributes->wire('model')->value();
    $id = $attributes->get('id', 'f-'.str_replace('.', '-', (string) $field));
    $hasError = $field && $errors->has($field);
@endphp

<div {{ $attributes->only('class')->merge(['class' => 'space-y-1.5']) }}>
    @if ($label)
        <label for="{{ $id }}" class="block text-sm font-medium text-ink">
            {{ $label }} @if ($required)<span class="text-red-500">*</span>@endif
        </label>
    @endif

    <input
        id="{{ $id }}"
        type="{{ $type }}"
        @if ($name) name="{{ $name }}" @endif
        {{ $attributes->except(['class', 'id'])->class(['form-control', 'form-control-error' => $hasError]) }}
    />

    @if ($hasError)
        <p class="text-sm text-red-600">{{ $errors->first($field) }}</p>
    @elseif ($hint)
        <p class="text-sm text-ink-muted">{{ $hint }}</p>
    @endif
</div>
