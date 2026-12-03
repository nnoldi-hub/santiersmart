@props(['icon' => 'plus', 'label'])

{{-- Butonul de acțiune principală, fix deasupra barei de jos. Vizibil doar pe telefon. --}}
<button type="button"
    {{ $attributes->merge(['class' => 'fixed bottom-[calc(4.5rem+env(safe-area-inset-bottom))] right-4 z-30 inline-flex min-h-12 items-center gap-2 rounded-full bg-brand-600 px-5 text-sm font-semibold text-white shadow-lg shadow-brand-600/30 active:scale-95 transition sm:hidden']) }}>
    <x-icon :name="$icon" class="size-5" />
    {{ $label }}
</button>
