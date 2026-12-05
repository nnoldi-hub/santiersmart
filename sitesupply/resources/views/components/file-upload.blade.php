@props([
    'label' => 'Încarcă fișier',
    'accept' => 'image/*,application/pdf',
    'camera' => false,        // true = pe telefon deschide direct camera
    'hint' => 'PDF sau imagine, maxim 10 MB',
    'multiple' => false,
    'kind' => null,           // excel | invoice | document (implicit: după accept)
])

@php
    $field = $attributes->wire('model')->value();
    $kind ??= str_contains($accept, 'xml') ? 'invoice' : ((str_contains($accept, 'xls') || str_contains($accept, 'csv')) ? 'excel' : 'document');
@endphp

{{--
    Încărcare prin /fisiere/incarca (nu prin upload-ul temporar Livewire).
    Proprietatea legată primește jetonul „ssup:…”; componenta îl transformă în fișier cu resolveUploads().
--}}
<div x-data="ssUpload({ field: @js($field), kind: @js($kind), multiple: @js((bool) $multiple), url: @js(route('uploads.store')) })"
     class="space-y-1.5">
    <label class="flex cursor-pointer flex-col items-center justify-center gap-2 rounded-xl border-2 border-dashed border-line bg-gray-50/60 px-4 py-6 text-center transition hover:border-brand-400 hover:bg-brand-50/40"
           :class="{ 'border-green-400 bg-green-50/50': done && !uploading, 'border-red-300 bg-red-50/40': error }">
        <x-icon :name="$camera ? 'camera' : 'download'" class="size-8 text-ink-muted" />
        <span class="text-sm font-medium text-ink" x-text="names.length ? names.join(', ') : @js($label)"></span>
        <span class="text-xs text-ink-muted" x-show="!uploading && !done">{{ $hint }}</span>
        <span class="text-xs font-medium text-green-700" x-show="done && !uploading" x-cloak>✓ încărcat</span>
        <span class="text-xs text-ink-muted" x-show="uploading" x-cloak x-text="'Se încarcă… ' + progress + '%'"></span>
        <input type="file" class="sr-only" accept="{{ $accept }}" x-ref="input"
               @if ($camera) capture="environment" @endif
               @if ($multiple) multiple @endif
               x-on:change="send($event.target.files)"
               {{ $attributes->whereDoesntStartWith('wire:model') }} />
    </label>

    <div x-show="uploading" x-cloak class="h-1.5 w-full overflow-hidden rounded-full bg-gray-100">
        <div class="h-full bg-brand-500 transition-all" :style="`width: ${progress}%`"></div>
    </div>

    <p x-show="error" x-cloak x-text="error" class="text-sm text-red-600"></p>

    @if ($field && $errors->has($field))
        <p class="text-sm text-red-600">{{ $errors->first($field) }}</p>
    @endif
    @if ($field && $multiple && $errors->has($field.'.*'))
        <p class="text-sm text-red-600">{{ $errors->first($field.'.*') }}</p>
    @endif
</div>
