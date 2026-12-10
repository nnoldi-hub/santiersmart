@use('App\Shared\Support\Format')
@php
    $th = function (string $column, string $label, string $class = '') use ($sort, $direction) {
        $active = $sort === $column;
        $arrow = $active ? ($direction === 'asc' ? '↑' : '↓') : '';
        return '<th class="'.$class.'"><button type="button" wire:click="sortBy(\''.$column.'\')" class="inline-flex items-center gap-1 uppercase tracking-wide hover:text-ink '.($active ? 'text-ink' : '').'">'.e($label).' <span class="text-brand-600">'.$arrow.'</span></button></th>';
    };
@endphp
<div>
    <x-page-header title="Materiale" :subtitle="$total.' materiale în baza de date. Folosite la necesar, comenzi și recepții.'">
        <x-slot:actions>
            <x-button variant="secondary" icon="download" :href="route('products.export', array_filter(['q' => $search, 'category' => $category, 'status' => $status]))">Export Excel</x-button>
            <x-button variant="secondary" icon="download" :href="route('products.import')" wire:navigate>Import Excel</x-button>
            <x-button icon="plus" wire:click="create">Material nou</x-button>
        </x-slot:actions>
    </x-page-header>

    @if ($offerStarter)
        <x-card class="mb-5 border-brand-200 bg-brand-50/40">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <p class="font-medium text-ink">Pornești cu catalogul de bază?</p>
                    <p class="text-sm text-ink-muted">{{ $starterCount }} materiale uzuale (ciment, BCA, oțel-beton, polistiren, gips-carton, țevi, cabluri…), pe categorii, cu unități de măsură. Fără prețuri; le modifici sau ștergi oricând.</p>
                </div>
                <div class="flex shrink-0 gap-2">
                    <x-button variant="secondary" size="sm" wire:click="dismissStarter">Nu, mulțumesc</x-button>
                    <x-button size="sm" icon="plus" wire:click="installStarter" wire:loading.attr="disabled">Adaugă materialele</x-button>
                </div>
            </div>
        </x-card>
    @endif

    <x-data-table :empty="$products->isEmpty()" :paginator="$products" empty-title="Niciun material găsit" empty-text="Schimbă căutarea sau filtrele, adaugă un material sau importă lista din Excel.">
        <x-slot:toolbar>
            <div class="relative flex-1">
                <x-icon name="search" class="pointer-events-none absolute left-3 top-1/2 size-5 -translate-y-1/2 text-gray-400" />
                <input type="search" wire:model.live.debounce.300ms="search" placeholder="Caută după denumire, cod, categorie, specificații" class="form-control pl-10" autofocus>
            </div>
            <select wire:model.live="category" class="form-control sm:w-48">
                <option value="">Toate categoriile</option>
                @foreach ($categories as $c)<option value="{{ $c }}">{{ $c }}</option>@endforeach
                <option value="-">Fără categorie</option>
            </select>
            <select wire:model.live="status" class="form-control sm:w-36">
                <option value="active">Active</option>
                <option value="inactive">Inactive</option>
                <option value="toate">Toate</option>
            </select>
            <select wire:model.live="perPage" class="form-control sm:w-24" title="Rânduri pe pagină">
                <option value="25">25</option><option value="50">50</option><option value="100">100</option>
            </select>
        </x-slot:toolbar>

        <x-slot:head>
            {!! $th('code', 'Cod') !!}
            {!! $th('name', 'Denumire') !!}
            {!! $th('category', 'Categorie') !!}
            {!! $th('unit', 'UM') !!}
            {!! $th('reference_price', 'Preț ref.', 'text-right') !!}
            {!! $th('order_lines_count', 'Comenzi', 'text-right') !!}
            <th class="text-right">Acțiuni</th>
        </x-slot:head>

        @foreach ($products as $p)
            <tr wire:key="p-{{ $p->id }}" @class(['opacity-60' => ! $p->is_active])>
                <td class="whitespace-nowrap text-ink-muted">{{ $p->code ?: '—' }}</td>
                <td>
                    <p class="font-medium text-ink">{{ $p->name }}</p>
                    @if ($p->description)<p class="max-w-md truncate text-xs text-ink-muted">{{ $p->description }}</p>@endif
                </td>
                <td class="text-ink-muted">{{ $p->category ?: '—' }}</td>
                <td>{{ $p->unit->label() }}</td>
                <td class="whitespace-nowrap text-right tabular-nums">{{ $p->reference_price !== null ? Format::money($p->reference_price, false) : '—' }}</td>
                <td class="text-right tabular-nums">{{ $p->order_lines_count }}</td>
                <td class="whitespace-nowrap text-right">
                    <x-button variant="ghost" size="sm" wire:click="duplicate({{ $p->id }})" title="Duplică">Duplică</x-button>
                    <x-button variant="secondary" size="sm" icon="pencil" wire:click="edit({{ $p->id }})">Editează</x-button>
                </td>
            </tr>
        @endforeach

        <x-slot:cards>
            <div class="flex gap-2 overflow-x-auto px-4 py-2 text-xs">
                <span class="self-center text-ink-muted">Sortare:</span>
                @foreach (['name' => 'Denumire', 'code' => 'Cod', 'category' => 'Categorie', 'reference_price' => 'Preț', 'order_lines_count' => 'Folosire'] as $col => $label)
                    <button type="button" wire:click="sortBy('{{ $col }}')" @class(['whitespace-nowrap rounded-full border px-3 py-1', 'border-brand-500 bg-brand-50 text-brand-700' => $sort === $col, 'border-line text-ink-muted' => $sort !== $col])>
                        {{ $label }} @if ($sort === $col){{ $direction === 'asc' ? '↑' : '↓' }}@endif
                    </button>
                @endforeach
            </div>
            @foreach ($products as $p)
                <button type="button" wire:key="pc-{{ $p->id }}" wire:click="edit({{ $p->id }})" @class(['flex w-full items-center justify-between gap-3 p-4 text-left', 'opacity-60' => ! $p->is_active])>
                    <div class="min-w-0">
                        <p class="truncate font-medium text-ink">{{ $p->name }}</p>
                        <p class="truncate text-sm text-ink-muted">{{ collect([$p->code, $p->category])->filter()->implode(' · ') ?: 'Fără cod' }}</p>
                    </div>
                    <div class="shrink-0 text-right text-sm">
                        <p class="text-ink-muted">{{ $p->unit->label() }}</p>
                        @if ($p->reference_price !== null)<p class="font-medium tabular-nums">{{ Format::money($p->reference_price, false) }}</p>@endif
                    </div>
                </button>
            @endforeach
        </x-slot:cards>
    </x-data-table>


    <x-modal wire:model="showForm" :title="$editingId ? 'Editează materialul' : 'Material nou'">
        <form id="product-form" wire:submit="save" class="space-y-4">
            <x-input label="Denumire" wire:model="form.name" placeholder="Ciment 40 kg" required />
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <x-input label="Cod intern" wire:model="form.code" placeholder="123" hint="Folosit la potrivirea automată din Excel." />
                <x-select label="Unitate de măsură" wire:model="form.unit" :options="$units" />
            </div>
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div class="space-y-1.5">
                    <label class="block text-sm font-medium text-ink" for="f-cat">Categorie</label>
                    <input id="f-cat" list="categories-list" wire:model="form.category" class="form-control" placeholder="Lianți, Gips-carton …">
                    <datalist id="categories-list">@foreach ($categories as $c)<option value="{{ $c }}">@endforeach</datalist>
                </div>
                <x-input label="Preț de referință (lei, fără TVA)" type="number" step="any" wire:model="form.reference_price" hint="Se completează automat în comenzi." />
            </div>
            <div class="space-y-2 rounded-lg border border-line p-3">
                <div class="flex items-center justify-between gap-2">
                    <p class="text-sm font-medium text-ink">Conversii de unități</p>
                    <x-button size="sm" variant="ghost" icon="plus" wire:click="addConversion">Adaugă</x-button>
                </div>
                <p class="text-xs text-ink-muted">Ex.: 1 palet = 40 saci. Se folosesc la recepție când avizul vine în altă unitate. Tona ↔ kg și mc ↔ litri se știu deja.</p>
                @foreach ($conversions as $i => $c)
                    <div wire:key="conv-{{ $i }}" class="flex items-center gap-2 text-sm">
                        <span>1</span>
                        <select wire:model="conversions.{{ $i }}.from" class="form-control w-28 py-1.5">
                            @foreach ($units as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach
                        </select>
                        <span>=</span>
                        <input type="number" step="any" min="0" wire:model="conversions.{{ $i }}.factor" class="form-control w-24 py-1.5" placeholder="40">
                        <span class="text-ink-muted">{{ $units[$form['unit'] ?? ''] ?? '' }}</span>
                        <button type="button" wire:click="removeConversion({{ $i }})" class="ml-auto text-ink-muted hover:text-red-600" aria-label="Șterge">✕</button>
                    </div>
                    @error('conversions.'.$i.'.factor') <p class="text-xs text-red-600">{{ $message }}</p> @enderror
                @endforeach
            </div>
            <x-input label="Timp de livrare (zile)" type="number" min="0" wire:model="form.lead_time_days"
                     :hint="'De la comandă până pe șantier. Gol = '.config('sitesupply.planning.default_lead_time_days').' zile. Folosit la „comandă până la”.'" />
            <div class="space-y-1.5">
                <label class="block text-sm font-medium text-ink" for="f-desc">Specificații</label>
                <textarea id="f-desc" wire:model="form.description" rows="2" class="form-control" placeholder="Dimensiuni, clasă de rezistență, culoare …"></textarea>
            </div>
            @if ($editingId)
                <x-toggle wire:model="form.is_active" label="Material activ" description="Materialele inactive nu mai apar la comenzi noi." />
            @endif
            @if ($priceHistory->isNotEmpty())
                <div class="rounded-lg border border-line p-3">
                    <p class="text-sm font-medium text-ink">Istoric prețuri</p>
                    <p class="text-xs text-ink-muted">
                        Minim {{ Format::money($priceHistory->min('price')) }} · mediu {{ Format::money($priceHistory->avg('price')) }} · maxim {{ Format::money($priceHistory->max('price')) }} (ultimele {{ $priceHistory->count() }})
                    </p>
                    <ul class="mt-2 divide-y divide-line text-sm">
                        @foreach ($priceHistory as $h)
                            <li class="flex items-center justify-between gap-3 py-1.5">
                                <span class="min-w-0 truncate">
                                    <span class="tabular-nums text-ink-muted">{{ \Illuminate\Support\Carbon::parse($h['date'])->format('d.m.Y') }}</span>
                                    · {{ $h['supplier'] ?? '—' }}
                                    · @if ($h['url'])<a href="{{ $h['url'] }}" wire:navigate class="text-brand-700 hover:underline">{{ $h['kind'] }} {{ $h['ref'] }}</a>@else{{ $h['kind'] }} {{ $h['ref'] }}@endif
                                </span>
                                <span class="shrink-0 font-medium tabular-nums">{{ Format::money($h['price']) }}</span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </form>
        <x-slot:footer>
            <x-button variant="secondary" x-on:click="show = false">Renunță</x-button>
            <x-button type="submit" form="product-form" wire:loading.attr="disabled" wire:target="save">Salvează</x-button>
        </x-slot:footer>
    </x-modal>
</div>
