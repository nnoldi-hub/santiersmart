<div>
    <x-page-header title="Recepții" subtitle="Avizele de marfă primite pe șantiere.">
        <x-slot:actions>
            @can('receive-deliveries')
                <x-button variant="secondary" icon="truck" :href="route('deliveries.create')" wire:navigate>Recepție manuală</x-button>
                <x-button icon="camera" :href="route('deliveries.capture')">Recepție din poză</x-button>
            @endcan
        </x-slot:actions>
    </x-page-header>

    @if ($drafts->isNotEmpty())
        <div class="mb-5">
            <h2 class="mb-2 text-sm font-semibold text-ink">Avize fotografiate, în lucru</h2>
            <div class="grid grid-cols-1 gap-2 sm:grid-cols-2 xl:grid-cols-3">
                @foreach ($drafts as $d)
                    <a href="{{ route('deliveries.drafts.show', $d->id) }}" wire:navigate wire:key="dr-{{ $d->id }}"
                       class="flex items-center justify-between gap-3 rounded-xl border border-line bg-surface p-3 shadow-xs hover:border-brand-300">
                        <div class="min-w-0">
                            <p class="truncate text-sm font-medium text-ink">{{ $d->site?->name }}</p>
                            <p class="text-xs text-ink-muted">{{ $d->created_at->format('d.m.Y H:i') }} · {{ $d->user?->name }}</p>
                        </div>
                        <x-status-badge :color="$d->statusColor()" dot>{{ $d->statusLabel() }}</x-status-badge>
                    </a>
                @endforeach
            </div>
        </div>
    @endif

    <div class="mb-4 grid grid-cols-1 gap-3 sm:grid-cols-3">
        <div class="relative">
            <x-icon name="search" class="pointer-events-none absolute left-3 top-1/2 size-5 -translate-y-1/2 text-gray-400" />
            <input type="search" wire:model.live.debounce.300ms="search" placeholder="Nr. aviz" class="form-control pl-10">
        </div>
        <select wire:model.live="site" class="form-control">
            <option value="">Toate șantierele</option>
            @foreach ($sites as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
        </select>
        <select wire:model.live="supplier" class="form-control">
            <option value="">Toți furnizorii</option>
            @foreach ($suppliers as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
        </select>
    </div>

    @include('deliveries::partials.list', ['deliveries' => $deliveries, 'showSite' => true])

    @if ($deliveries->hasPages())
        <div class="mt-4">{{ $deliveries->links() }}</div>
    @endif

    @can('receive-deliveries')
        <a href="{{ route('deliveries.capture') }}"
           class="fixed bottom-[calc(4.5rem+env(safe-area-inset-bottom))] right-4 z-30 inline-flex min-h-12 items-center gap-2 rounded-full bg-brand-600 px-5 text-sm font-semibold text-white shadow-lg shadow-brand-600/30 sm:hidden">
            <x-icon name="camera" class="size-5" /> Recepție
        </a>
    @endcan
</div>
