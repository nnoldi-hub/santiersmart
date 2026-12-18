<div>
    @if ($proposed)
        <div class="mb-5 flex items-start gap-3 rounded-xl border border-green-200 bg-green-50 p-3 text-sm text-green-900">
            <x-icon name="check-circle" class="mt-0.5 size-5 shrink-0" />
            <span>Am trimis propunerea administratorului, la clopoțel. Decizia e a lui.</span>
        </div>
    @elseif ($suggestion)
        <section class="mb-5 rounded-xl border border-brand-200 bg-brand-50/60 p-4 shadow-xs sm:p-5" wire:key="sug-{{ $suggestion['module'] }}">
            <div class="flex items-start gap-3">
                <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-brand-100 text-brand-700"><x-icon name="sparkles" class="size-5" /></span>
                <div class="min-w-0 flex-1">
                    <p class="text-xs font-medium uppercase tracking-wide text-brand-700">Sugestie · {{ $suggestion['label'] }}</p>
                    <h2 class="mt-0.5 text-base font-semibold text-ink">{{ $suggestion['title'] }}</h2>
                    <p class="mt-1 text-sm text-ink">{{ $suggestion['message'] }}</p>
                    @if ($isAdmin && $suggestion['proposed_by'])
                        <p class="mt-1 text-sm text-ink-muted">Propus de {{ $suggestion['proposed_by'] }}.</p>
                    @endif

                    <div class="mt-3 flex flex-wrap items-center gap-2">
                        @if ($isAdmin)
                            <x-button wire:click="accept('{{ $suggestion['module'] }}')" wire:loading.attr="disabled">{{ $suggestion['cta'] }}</x-button>
                            <x-button variant="secondary" wire:click="later('{{ $suggestion['module'] }}')">Mai târziu</x-button>
                            <x-button variant="ghost" wire:click="decline('{{ $suggestion['module'] }}')">Nu mă interesează</x-button>
                        @else
                            <x-button wire:click="propose('{{ $suggestion['module'] }}')" wire:loading.attr="disabled">Propune administratorului</x-button>
                            <span class="text-sm text-ink-muted">Modulele le pornește administratorul firmei.</span>
                        @endif
                    </div>
                    @if ($isAdmin)
                        <p class="mt-2 text-xs text-ink-muted">Se oprește oricând din Setări firmă; datele rămân.</p>
                    @endif
                </div>
            </div>
        </section>
    @endif
</div>
