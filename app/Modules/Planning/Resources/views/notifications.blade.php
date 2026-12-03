<div>
    <x-page-header title="Atenționări" subtitle="Generate automat în fiecare dimineață din planificarea aprovizionării.">
        <x-slot:actions>
            <x-button variant="secondary" wire:click="markAllRead">Marchează toate citite</x-button>
            <x-button :href="route('planning.index')" wire:navigate icon="clipboard">Planificare</x-button>
        </x-slot:actions>
    </x-page-header>

    <label class="mb-3 flex items-center gap-2 text-sm text-ink-muted">
        <input type="checkbox" wire:model.live="onlyUnread" class="size-4 rounded border-gray-300 text-brand-600 focus:ring-brand-500"> Doar necitite
    </label>

    <x-card :padding="false">
        @if ($items->isEmpty())
            <x-empty-state icon="check-circle" title="Nicio atenționare" text="Atenționările apar aici când trebuie comandat ceva, vine o livrare sau întârzie una." />
        @else
            <ul class="divide-y divide-line">
                @foreach ($items as $n)
                    <li wire:key="n-{{ $n->id }}" @class(['flex items-start gap-3 px-4 py-3 sm:px-5', 'bg-brand-50/40' => ! $n->read_at])>
                        <a href="{{ $n->data['url'] ?? route('planning.index') }}" wire:navigate wire:click="markRead('{{ $n->id }}')" class="min-w-0 flex-1">
                            <p class="font-medium text-ink">{{ $n->data['title'] ?? '' }}</p>
                            <p class="text-sm text-ink-muted">{{ $n->data['body'] ?? '' }}</p>
                        </a>
                        <span class="shrink-0 text-xs text-ink-muted">{{ $n->created_at->format('d.m H:i') }}</span>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-card>
    @if ($items->hasPages())<div class="mt-4">{{ $items->links() }}</div>@endif
</div>
