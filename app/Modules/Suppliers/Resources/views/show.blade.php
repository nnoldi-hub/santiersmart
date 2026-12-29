@use('App\Shared\Support\Format')
<div>
    <div class="mb-5 sm:mb-6">
        <a href="{{ route('suppliers.index') }}" wire:navigate class="text-sm font-medium text-ink-muted hover:text-ink">← Furnizori</a>
        <div class="mt-1 flex flex-wrap items-center gap-2">
            <h1 class="text-xl font-semibold tracking-tight sm:text-2xl">{{ $supplier->name }}</h1>
            @unless ($supplier->is_active)<x-status-badge color="gray">Inactiv</x-status-badge>@endunless
            @if ($supplier->setting('test'))<x-status-badge color="brand">TEST</x-status-badge>@endif
        </div>
        @if ($supplier->setting('test'))
            <div class="mt-3 flex flex-col gap-3 rounded-lg border border-brand-200 bg-brand-50 px-4 py-3 text-sm sm:flex-row sm:items-center sm:justify-between">
                <p class="text-ink">Furnizor creat la pornire, cu emailul tău, ca să vezi ce primește un furnizor. Comenzile lui nu au prețuri, deci nu intră în costuri, dar apar în scorul șantierului până le ștergi.</p>
                @can('manage-suppliers')
                    <x-button variant="secondary" wire:click="deleteTestData" wire:confirm="Ștergi furnizorul de test și comenzile lui de test? Comenzile cu recepții sau facturi rămân." class="shrink-0">Șterge datele de test</x-button>
                @endcan
            </div>
        @endif
        @if ($anafWarning = \App\Shared\Anaf\SupplierStatus::warning($supplier))
            <p @class(['mt-2 rounded-lg border px-3 py-2 text-sm', 'border-red-200 bg-red-50 text-red-800' => $anafWarning['level'] === 'red', 'border-amber-200 bg-amber-50 text-amber-900' => $anafWarning['level'] !== 'red'])>⚠ {{ $anafWarning['text'] }}</p>
        @endif
        <p class="mt-1 text-sm text-ink-muted">
            {{ collect([$supplier->cui ? 'CUI '.$supplier->cui : null, $supplier->contact_person, $supplier->phone, $supplier->email])->filter()->implode(' · ') ?: 'Fără date de contact' }}
            · {{ $stats['open_orders'] }} comenzi deschise · {{ $stats['catalog_size'] }} produse în catalog
        </p>
    </div>

    <div class="flex gap-1 overflow-x-auto border-b border-line">
        @foreach (['catalog' => 'Catalog echivalențe', 'comenzi' => 'Comenzi'] as $key => $label)
            <button type="button" wire:click="$set('tab', '{{ $key }}')"
                @class(['-mb-px whitespace-nowrap border-b-2 px-4 py-2.5 text-sm font-medium transition',
                        'border-brand-600 text-brand-700' => $tab === $key, 'border-transparent text-ink-muted hover:text-ink' => $tab !== $key])>
                {{ $label }}
            </button>
        @endforeach
    </div>

    <div class="mt-4">
        @if ($tab === 'catalog')
            <p class="mb-3 text-sm text-ink-muted">
                Cum se numesc produsele tale la {{ $supplier->name }}. Se completează singur când alegi manual o potrivire la importul unei confirmări;
                aici poți adăuga coduri, EAN-uri și conversii (ex. furnizorul livrează la palet, tu urmărești saci: factor 40).
            </p>

            <x-data-table :empty="$catalog->isEmpty()" :paginator="$catalog" empty-title="Catalog gol" empty-text="Echivalențele apar aici după primul import de confirmare sau le poți adăuga manual.">
                <x-slot:toolbar>
                    <div class="relative flex-1">
                        <x-icon name="search" class="pointer-events-none absolute left-3 top-1/2 size-5 -translate-y-1/2 text-gray-400" />
                        <input type="search" wire:model.live.debounce.300ms="search" placeholder="Caută cod, EAN sau denumire" class="form-control pl-10">
                    </div>
                    <x-button icon="plus" wire:click="create" class="shrink-0">Echivalență nouă</x-button>
                </x-slot:toolbar>

                <x-slot:head>
                    <th>Produsul nostru</th>
                    <th>Cod furnizor</th>
                    <th>EAN</th>
                    <th>Denumire la furnizor</th>
                    <th>Conversie</th>
                    <th></th>
                </x-slot:head>

                @foreach ($catalog as $sp)
                    <tr wire:key="sp-{{ $sp->id }}">
                        <td>
                            <p class="font-medium text-ink">{{ $sp->product?->name }}</p>
                            @if ($sp->product?->code)<p class="text-xs text-ink-muted">{{ $sp->product->code }}</p>@endif
                        </td>
                        <td class="whitespace-nowrap">{{ $sp->supplier_code ?: '—' }}</td>
                        <td class="whitespace-nowrap text-ink-muted">{{ $sp->ean ?: '—' }}</td>
                        <td class="text-ink-muted">
                            {{ $sp->supplier_name ?: '—' }}
                            @if ($sp->source === 'invatat')<x-status-badge color="blue" class="ml-1">învățat</x-status-badge>@endif
                        </td>
                        <td class="whitespace-nowrap text-ink-muted">
                            @if ((float) $sp->conversion_factor !== 1.0)
                                1 {{ $sp->supplier_unit?->label() ?? 'UM' }} = {{ Format::qty($sp->conversion_factor) }} {{ $sp->product?->unit?->label() }}
                            @else — @endif
                        </td>
                        <td class="whitespace-nowrap text-right">
                            <x-button variant="ghost" size="sm" icon="pencil" wire:click="edit({{ $sp->id }})" aria-label="Editează" />
                            <x-button variant="ghost" size="sm" icon="x" wire:click="delete({{ $sp->id }})" wire:confirm="Ștergi această echivalență?" aria-label="Șterge" />
                        </td>
                    </tr>
                @endforeach

                <x-slot:cards>
                    @foreach ($catalog as $sp)
                        <button type="button" wire:key="spc-{{ $sp->id }}" wire:click="edit({{ $sp->id }})" class="block w-full p-4 text-left">
                            <p class="font-medium text-ink">{{ $sp->product?->name }}</p>
                            <p class="text-sm text-ink-muted">{{ collect([$sp->supplier_code ? 'cod '.$sp->supplier_code : null, $sp->ean ? 'EAN '.$sp->ean : null, $sp->supplier_name])->filter()->implode(' · ') }}</p>
                        </button>
                    @endforeach
                </x-slot:cards>
            </x-data-table>
        @else
            @include('orders::partials.list', ['orders' => $orders, 'showSite' => true])
        @endif
    </div>

    <x-modal wire:model="showForm" :title="$editingId ? 'Editează echivalența' : 'Echivalență nouă'" max-width="xl">
        <form id="sp-form" wire:submit="save" class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div class="space-y-1.5 sm:col-span-2">
                <label class="block text-sm font-medium text-ink" for="sp-product">Produsul nostru</label>
                <select id="sp-product" wire:model="form.product_id" @class(['form-control', 'form-control-error' => $errors->has('form.product_id')])>
                    <option value="">Alege produsul…</option>
                    @foreach ($products as $p)<option value="{{ $p->id }}">{{ $p->code ? $p->code.' · ' : '' }}{{ $p->name }} ({{ $p->unit->label() }})</option>@endforeach
                </select>
                @error('form.product_id') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
            </div>
            <x-input label="Cod la furnizor" wire:model="form.supplier_code" />
            <x-input label="EAN / cod de bare" wire:model="form.ean" inputmode="numeric" />
            <x-input label="Denumire la furnizor" wire:model="form.supplier_name" class="sm:col-span-2" />
            <x-select label="UM la furnizor" wire:model="form.supplier_unit" :options="$units" placeholder="aceeași" />
            <x-input label="Factor de conversie" type="number" step="any" wire:model="form.conversion_factor" hint="1 UM furnizor = X UM produs" />
            <x-input label="Ultimul preț (lei)" type="number" step="any" wire:model="form.last_price" />
        </form>
        <x-slot:footer>
            <x-button variant="secondary" x-on:click="show = false">Renunță</x-button>
            <x-button type="submit" form="sp-form" wire:loading.attr="disabled" wire:target="save">Salvează</x-button>
        </x-slot:footer>
    </x-modal>
</div>
