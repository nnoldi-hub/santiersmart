<div>
    <ul class="divide-y divide-line">
        @foreach ($phases as $i => $phase)
            <li wire:key="wp-{{ $phase->id }}" class="flex items-center gap-2 py-2">
                <div class="flex flex-col">
                    <button type="button" wire:click="move({{ $phase->id }}, -1)" class="px-1 text-xs leading-none text-ink-muted hover:text-ink" @disabled($loop->first) title="Mai sus">▲</button>
                    <button type="button" wire:click="move({{ $phase->id }}, 1)" class="px-1 text-xs leading-none text-ink-muted hover:text-ink" @disabled($loop->last) title="Mai jos">▼</button>
                </div>
                <input type="text" wire:model="names.{{ $phase->id }}" wire:keydown.enter="rename({{ $phase->id }})" wire:blur="rename({{ $phase->id }})"
                       @class(['form-control flex-1 py-1.5', 'text-ink-muted line-through' => ! $phase->is_active])>
                <button type="button" wire:click="toggle({{ $phase->id }})"
                        class="whitespace-nowrap rounded-md border border-line px-2 py-1.5 text-xs font-medium {{ $phase->is_active ? 'text-ink-muted hover:bg-gray-50' : 'text-green-700 hover:bg-green-50' }}">
                    {{ $phase->is_active ? 'Ascunde' : 'Reactivează' }}
                </button>
            </li>
        @endforeach
    </ul>
    <form wire:submit="add" class="mt-3 flex gap-2">
        <input type="text" wire:model="newName" placeholder="Etapă nouă, ex. Instalații gaz" class="form-control flex-1">
        <x-button type="submit" icon="plus" size="sm">Adaugă</x-button>
    </form>
    @error('newName') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
</div>
