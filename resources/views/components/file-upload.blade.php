@props([
    'label' => 'Încarcă fișier',
    'accept' => 'image/*,application/pdf',
    'camera' => false,        // true = pe telefon deschide direct camera
    'hint' => 'PDF sau imagine, maxim 10 MB',
])

@php $field = $attributes->wire('model')->value(); @endphp

<div x-data="{ name: null, uploading: false, progress: 0 }"
     x-on:livewire-upload-start="uploading = true"
     x-on:livewire-upload-finish="uploading = false"
     x-on:livewire-upload-error="uploading = false"
     x-on:livewire-upload-progress="progress = $event.detail.progress"
     class="space-y-1.5">
    <label class="flex cursor-pointer flex-col items-center justify-center gap-2 rounded-xl border-2 border-dashed border-line bg-gray-50/60 px-4 py-6 text-center transition hover:border-brand-400 hover:bg-brand-50/40">
        <x-icon :name="$camera ? 'camera' : 'download'" class="size-8 text-ink-muted" />
        <span class="text-sm font-medium text-ink" x-text="name ?? @js($label)"></span>
        <span class="text-xs text-ink-muted">{{ $hint }}</span>
        <input type="file" class="sr-only" accept="{{ $accept }}"
               @if ($camera) capture="environment" @endif
               x-on:change="name = $event.target.files[0]?.name"
               {{ $attributes }} />
    </label>

    <div x-show="uploading" x-cloak class="h-1.5 w-full overflow-hidden rounded-full bg-gray-100">
        <div class="h-full bg-brand-500 transition-all" :style="`width: ${progress}%`"></div>
    </div>

    @if ($field && $errors->has($field))
        <p class="text-sm text-red-600">{{ $errors->first($field) }}</p>
    @endif
</div>
