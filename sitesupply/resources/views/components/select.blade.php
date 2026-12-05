@props([
    'label' => null,
    'options' => [],      // [valoare => eticheta]
    'placeholder' => null,
    'hint' => null,
])

@php
    $field = $attributes->wire('model')->value();
    $id = $attributes->get('id', 'f-'.str_replace('.', '-', (string) $field));
    $hasError = $field && $errors->has($field);
@endphp

<div {{ $attributes->only('class')->merge(['class' => 'space-y-1.5']) }}>
    @if ($label)
        <label for="{{ $id }}" class="block text-sm font-medium text-ink">{{ $label }}</label>
    @endif

    <select id="{{ $id }}" {{ $attributes->except(['class', 'id'])->class(['form-control pr-8', 'form-control-error' => $hasError]) }}>
        @if ($placeholder !== null)
            <option value="">{{ $placeholder }}</option>
        @endif
        @foreach ($options as $value => $text)
            <option value="{{ $value }}">{{ $text }}</option>
        @endforeach
    </select>

    @if ($hasError)
        <p class="text-sm text-red-600">{{ $errors->first($field) }}</p>
    @elseif ($hint)
        <p class="text-sm text-ink-muted">{{ $hint }}</p>
    @endif
</div>
