@props(['title' => null, 'maxWidth' => 'lg'])

@php
    $widths = ['sm' => 'sm:max-w-sm', 'md' => 'sm:max-w-md', 'lg' => 'sm:max-w-lg', 'xl' => 'sm:max-w-xl', '2xl' => 'sm:max-w-2xl'];
@endphp

{{--
    Fereastră modală legată de o proprietate Livewire:  <x-modal wire:model="showForm" title="…">
    Pe telefon apare ca panou care urcă de jos; pe ecrane mari, centrată.
--}}
<div
    x-data="{ show: @entangle($attributes->wire('model')) }"
    x-show="show"
    x-on:keydown.escape.window="show = false"
    x-effect="document.body.classList.toggle('overflow-hidden', show)"
    x-cloak
    class="fixed inset-0 z-50 flex items-end justify-center sm:items-center sm:p-4"
    role="dialog" aria-modal="true"
>
    <div x-show="show" x-transition.opacity class="absolute inset-0 bg-gray-900/50" x-on:click="show = false"></div>

    <div
        x-show="show"
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="translate-y-full sm:translate-y-4 sm:opacity-0"
        x-transition:enter-end="translate-y-0 sm:opacity-100"
        x-transition:leave="transition ease-in duration-150"
        x-transition:leave-start="translate-y-0 sm:opacity-100"
        x-transition:leave-end="translate-y-full sm:translate-y-4 sm:opacity-0"
        class="relative flex max-h-[92dvh] w-full flex-col rounded-t-2xl bg-surface shadow-xl sm:rounded-2xl {{ $widths[$maxWidth] ?? $widths['lg'] }}"
    >
        <div class="mx-auto mt-2 h-1.5 w-10 rounded-full bg-gray-300 sm:hidden"></div>

        <header class="flex items-center justify-between gap-4 border-b border-line px-5 py-4">
            <h2 class="text-base font-semibold text-ink">{{ $title }}</h2>
            <button type="button" x-on:click="show = false" class="-m-2 rounded-lg p-2 text-ink-muted hover:bg-gray-100" aria-label="Închide">
                <x-icon name="x" />
            </button>
        </header>

        <div class="overflow-y-auto px-5 py-4">
            {{ $slot }}
        </div>

        @isset($footer)
            <footer class="flex flex-col-reverse gap-2 border-t border-line px-5 py-4 pb-[calc(1rem+env(safe-area-inset-bottom))] sm:flex-row sm:justify-end sm:pb-4">
                {{ $footer }}
            </footer>
        @endisset
    </div>
</div>
