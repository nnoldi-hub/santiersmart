<div>
    <x-page-header title="Furnizori" subtitle="Firmele de la care comanzi materiale.">
        <x-slot:actions>
            <x-button icon="plus" wire:click="create">Furnizor nou</x-button>
        </x-slot:actions>
    </x-page-header>

    <x-data-table :empty="$suppliers->isEmpty()" :paginator="$suppliers" empty-title="Niciun furnizor" empty-text="Adaugă furnizorii (Dedeman, Leroy Merlin, furnizori locali) ca să poți crea comenzi.">
        <x-slot:toolbar>
            <div class="relative flex-1">
                <x-icon name="search" class="pointer-events-none absolute left-3 top-1/2 size-5 -translate-y-1/2 text-gray-400" />
                <input type="search" wire:model.live.debounce.300ms="search" placeholder="Caută după nume, CUI, persoană de contact" class="form-control pl-10">
            </div>
        </x-slot:toolbar>

        <x-slot:head>
            <th>Furnizor</th>
            <th>Contact</th>
            <th class="text-right">Comenzi deschise</th>
            <th>Status</th>
            <th class="text-right">Acțiuni</th>
        </x-slot:head>

        @foreach ($suppliers as $s)
            <tr wire:key="s-{{ $s->id }}" @class(['opacity-60' => ! $s->is_active])>
                <td>
                    <a href="{{ route('suppliers.show', $s->id) }}" wire:navigate class="font-medium text-ink hover:text-brand-700">{{ $s->name }}</a>
                    @if ($s->cui)<p class="text-xs text-ink-muted">CUI {{ $s->cui }}</p>@endif
                    @if ($anafWarning = \App\Shared\Anaf\SupplierStatus::warning($s))<x-status-badge :color="$anafWarning['level']" class="mt-1" :title="$anafWarning['text']">{{ $anafWarning['short'] }}</x-status-badge>@endif
                </td>
                <td class="text-ink-muted">
                    <p>{{ $s->contact_person ?: '—' }}</p>
                    <p class="text-xs">{{ collect([$s->phone, $s->email])->filter()->implode(' · ') }}</p>
                </td>
                <td class="text-right tabular-nums">{{ $s->open_orders_count }}</td>
                <td>
                    @if ($s->is_active)
                        <x-status-badge color="green" dot>Activ</x-status-badge>
                    @else
                        <x-status-badge color="gray" dot>Inactiv</x-status-badge>
                    @endif
                </td>
                <td class="whitespace-nowrap text-right">
                    <x-button variant="ghost" size="sm" :href="route('suppliers.show', $s->id)" wire:navigate>Catalog</x-button>
                    <x-button variant="secondary" size="sm" icon="pencil" wire:click="edit({{ $s->id }})">Editează</x-button>
                </td>
            </tr>
        @endforeach

        <x-slot:cards>
            @foreach ($suppliers as $s)
                <a href="{{ route('suppliers.show', $s->id) }}" wire:navigate wire:key="sc-{{ $s->id }}" @class(['flex w-full items-center justify-between gap-3 p-4 text-left', 'opacity-60' => ! $s->is_active])>
                    <div class="min-w-0">
                        <p class="truncate font-medium text-ink">{{ $s->name }}</p>
                        <p class="truncate text-sm text-ink-muted">{{ collect([$s->contact_person, $s->phone])->filter()->implode(' · ') ?: 'Fără date de contact' }}</p>
                    </div>
                    <span class="shrink-0 text-sm text-ink-muted"><strong class="text-ink">{{ $s->open_orders_count }}</strong> deschise</span>
                </a>
            @endforeach
        </x-slot:cards>
    </x-data-table>


    <x-modal wire:model="showForm" :title="$editingId ? 'Editează furnizorul' : 'Furnizor nou'" max-width="xl">
        <form id="supplier-form" wire:submit="save" class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <x-input label="Denumire" wire:model="form.name" placeholder="Dedeman" class="sm:col-span-2" required />
            <div class="space-y-1.5">
                <x-input label="CUI" wire:model="form.cui" placeholder="ex. 18166720" />
                @if (\App\Shared\Anaf\AnafClient::enabled())
                    <button type="button" wire:click="fillFromAnaf" wire:loading.attr="disabled" wire:target="fillFromAnaf" class="text-sm font-medium text-brand-700 hover:underline">
                        <span wire:loading.remove wire:target="fillFromAnaf">Completează de la ANAF</span><span wire:loading wire:target="fillFromAnaf">Caut la ANAF…</span>
                    </button>
                @endif
            </div>
            <x-input label="Persoană de contact" wire:model="form.contact_person" />
            <x-input label="Telefon" type="tel" wire:model="form.phone" inputmode="tel" />
            <x-input label="Email" type="email" wire:model="form.email" inputmode="email" />
            <x-input label="Adresă" wire:model="form.address" />
            <x-input label="Timp de livrare obișnuit (zile)" type="number" min="0" wire:model="form.lead_time_days" hint="Pentru estimarea livrării când comanda nu are termen." />
            <div class="space-y-1.5 sm:col-span-2">
                <label class="block text-sm font-medium text-ink" for="f-snotes">Observații</label>
                <textarea id="f-snotes" wire:model="form.notes" rows="2" class="form-control"></textarea>
            </div>
            @if ($editingId)
                <div class="sm:col-span-2"><x-toggle wire:model="form.is_active" label="Furnizor activ" description="Furnizorii inactivi nu mai apar la comenzi noi." /></div>
            @endif
        </form>
        <x-slot:footer>
            <x-button variant="secondary" x-on:click="show = false">Renunță</x-button>
            <x-button type="submit" form="supplier-form" wire:loading.attr="disabled" wire:target="save">Salvează</x-button>
        </x-slot:footer>
    </x-modal>
</div>
