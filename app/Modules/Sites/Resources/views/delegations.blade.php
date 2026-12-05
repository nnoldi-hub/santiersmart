<div>
    <x-card :title="$all ? 'Înlocuiri (concedii, boală)' : 'Înlocuitor când sunt plecat'"
            :description="$all ? 'Cine lucrează temporar pe șantierele altcuiva.' : 'Cât timp lipsești, înlocuitorul vede și lucrează pe șantierele tale (comenzi, recepții, facturi). La final accesul se oprește singur.'">
        @if ($items->isEmpty())
            <p class="text-sm text-ink-muted">Nicio înlocuire.</p>
        @else
            <ul class="divide-y divide-line">
                @foreach ($items as $d)
                    @php
                        $active = $d->isActive();
                        $upcoming = ! $d->stopped_at && $d->starts_on->gt(today());
                        $isMine = $d->owner_id === auth()->id();
                    @endphp
                    <li wire:key="del-{{ $d->id }}" class="flex flex-col gap-2 py-3 sm:flex-row sm:items-center sm:justify-between">
                        <div class="min-w-0 text-sm">
                            <p class="font-medium text-ink">
                                @if ($all)
                                    {{ $d->delegate->name }} îl înlocuiește pe {{ $d->owner->name }}
                                @elseif ($isMine)
                                    {{ $d->delegate->name }} te înlocuiește
                                @else
                                    Îl înlocuiești pe {{ $d->owner->name }}
                                @endif
                            </p>
                            <p class="text-ink-muted">
                                {{ $d->starts_on->format('d.m.Y') }} – {{ $d->ends_on->format('d.m.Y') }}
                                @if ($d->note) · {{ $d->note }} @endif
                            </p>
                        </div>
                        <div class="flex shrink-0 items-center gap-2">
                            @if ($active)
                                <x-status-badge color="green" dot>Activă</x-status-badge>
                            @elseif ($upcoming)
                                <x-status-badge color="blue">Programată</x-status-badge>
                            @else
                                <x-status-badge color="gray">{{ $d->stopped_at ? 'Oprită' : 'Încheiată' }}</x-status-badge>
                            @endif
                            @if ($active || $upcoming)
                                <x-button size="sm" variant="ghost" wire:click="stop({{ $d->id }})" wire:confirm="Oprești înlocuirea acum?">Oprește</x-button>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
        <x-slot:footer>
            <x-button icon="plus" wire:click="open" class="w-full sm:w-auto">{{ $all ? 'Înlocuire nouă' : 'Las pe cineva în locul meu' }}</x-button>
        </x-slot:footer>
    </x-card>

    <x-modal wire:model="showForm" :title="$all ? 'Înlocuire nouă' : 'Cine te înlocuiește?'">
        <form id="delegation-form" wire:submit="save" class="space-y-4">
            @if ($all)
                <x-select label="Cine pleacă" wire:model="owner_id" :options="$people->pluck('name', 'id')->all()" placeholder="Alege…" />
            @endif
            <x-select label="Înlocuitor" wire:model="delegate_id" :options="($all ? $people : $people->where('id', '!=', auth()->id()))->pluck('name', 'id')->all()" placeholder="Alege…" />
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <x-input label="De la" type="date" wire:model="starts_on" />
                <x-input label="Până la (inclusiv)" type="date" wire:model="ends_on" />
            </div>
            <x-input label="Mesaj pentru înlocuitor (opțional)" wire:model="note" placeholder="ex. concediu, urmează livrarea de BCA pe 12" />
            <p class="text-xs text-ink-muted">Înlocuitorul primește atenționare și vede șantierele tale doar în perioada aleasă. Tu le vezi în continuare. Poți opri oricând.</p>
        </form>
        <x-slot:footer>
            <x-button variant="secondary" x-on:click="show = false">Renunță</x-button>
            <x-button type="submit" form="delegation-form">Salvează</x-button>
        </x-slot:footer>
    </x-modal>
</div>
