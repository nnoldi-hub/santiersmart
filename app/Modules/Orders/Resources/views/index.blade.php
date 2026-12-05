<div>
    <x-page-header title="Comenzi" subtitle="Toate comenzile către furnizori și stadiul livrărilor.">
        <x-slot:actions>
            @can('manage-orders')
                <x-button variant="secondary" icon="download" :href="route('orders.import')" wire:navigate>Import Excel</x-button>
                <x-button icon="plus" :href="route('orders.create')" wire:navigate>Comandă nouă</x-button>
            @endcan
        </x-slot:actions>
    </x-page-header>

    <div class="mb-4 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-5">
        <div class="relative">
            <x-icon name="search" class="pointer-events-none absolute left-3 top-1/2 size-5 -translate-y-1/2 text-gray-400" />
            <input type="search" wire:model.live.debounce.300ms="search" placeholder="Nr. comandă" class="form-control pl-10">
        </div>
        <select wire:model.live="site" class="form-control">
            <option value="">Toate șantierele</option>
            @foreach ($sites as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
        </select>
        <select wire:model.live="supplier" class="form-control">
            <option value="">Toți furnizorii</option>
            @foreach ($suppliers as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
        </select>
        @if ($responsibles)
            <select wire:model.live="resp" class="form-control">
                <option value="">Toți responsabilii</option>
                @foreach ($responsibles as $id => $name)<option value="{{ $id }}">Aprovizionare: {{ $name }}</option>@endforeach
                @can('view-all-sites')<option value="0">Fără responsabil</option>@endcan
            </select>
        @endif
        <select wire:model.live="status" class="form-control">
            <option value="">Toate statusurile</option>
            @foreach ($statuses as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
        </select>
    </div>

    @include('orders::partials.list', ['orders' => $orders, 'showSite' => true])

    @if ($orders->hasPages())
        <div class="mt-4">{{ $orders->links() }}</div>
    @endif

</div>
