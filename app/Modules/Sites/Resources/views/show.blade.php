@use('App\Shared\Support\Format')
<div>
    {{-- Antet --}}
    <div class="mb-5 flex flex-col gap-4 sm:mb-6 lg:flex-row lg:items-end lg:justify-between">
        <div class="min-w-0">
            <a href="{{ route('sites.index') }}" wire:navigate class="text-sm font-medium text-ink-muted hover:text-ink">← Șantiere</a>
            <div class="mt-1 flex flex-wrap items-center gap-2">
                <h1 class="truncate text-xl font-semibold tracking-tight sm:text-2xl">{{ $site->name }}</h1>
                <x-status-badge :color="$site->status->color()" dot>{{ $site->status->label() }}</x-status-badge>
                @if ($health['score'] !== null)
                    <span x-data="{ open: false }" class="relative">
                        <button type="button" x-on:click="open = !open" class="cursor-pointer">
                            <x-status-badge :color="$health['color']" dot>Scor {{ $health['score'] }}% · {{ $health['label'] }}</x-status-badge>
                        </button>
                        <div x-show="open" x-cloak x-on:click.outside="open = false" x-transition
                             class="absolute left-0 z-30 mt-2 w-72 rounded-xl border border-line bg-white p-3 text-sm shadow-lg">
                            <p class="font-medium text-ink">De ce {{ $health['score'] }}%?</p>
                            @if ($health['reasons'])
                                <ul class="mt-1 list-disc space-y-0.5 pl-5 text-ink-muted">
                                    @foreach ($health['reasons'] as $reason)<li>{{ $reason }}</li>@endforeach
                                </ul>
                            @else
                                <p class="mt-1 text-ink-muted">Nicio întârziere, niciun risc, totul comandat la timp.</p>
                            @endif
                            <p class="mt-2 text-xs text-ink-muted">Scorul scade pentru materiale întârziate sau în risc, materiale necomandate la timp, comenzi neconfirmate și recepții fără factură.</p>
                        </div>
                    </span>
                @endif
                @if ($hasTestData)
                    @can('manage-suppliers')
                        <span class="text-sm text-ink-muted">Ai date de test pe acest șantier ·
                            <button type="button" wire:click="deleteTestData" wire:confirm="Ștergi comenzile de test și furnizorul de test? Comenzile cu recepții sau facturi rămân." class="font-medium text-brand-700 hover:underline">Șterge-le</button>
                        </span>
                    @endcan
                @endif
            </div>
            <p class="mt-1 text-sm text-ink-muted">
                {{ collect([$site->client, collect([$site->address, $site->city])->filter()->implode(', '), $site->manager ? 'Responsabil: '.$site->manager->name : null, $site->procurers->isNotEmpty() ? 'Aprovizionare: '.$site->procurers->pluck('name')->implode(', ') : null])->filter()->implode(' · ') }}
            </p>
        </div>
        <div class="flex flex-wrap gap-2">
            @can('receive-deliveries')
                <x-button :href="route('deliveries.capture', ['site' => $site->id])" icon="camera" class="flex-1 sm:flex-none">Recepție din poză</x-button>
                <x-button variant="secondary" :href="route('deliveries.create', ['site' => $site->id])" wire:navigate icon="truck" class="flex-1 sm:flex-none">Recepție manuală</x-button>
            @endcan
            @can('manage-orders')
                <x-button variant="secondary" :href="route('orders.create', ['site' => $site->id])" wire:navigate icon="plus" class="flex-1 sm:flex-none">Comandă</x-button>
            @endcan
        </div>
    </div>

    {{-- Indicatori --}}
    <div class="grid grid-cols-2 gap-3 xl:grid-cols-4">
        <x-stat-card label="De comandat" :value="$totals['to_order_items']" icon="document" :tone="$totals['to_order_items'] ? 'brand' : 'neutral'"
                     :hint="$totals['required_items'] ? 'din '.$totals['required_items'].' materiale în necesar' : 'adaugă necesarul'" />
        <x-stat-card label="De recepționat" :value="$totals['to_receive_items']" icon="truck" tone="amber" :hint="$stats['open_orders'].' comenzi deschise'" />
        <x-stat-card label="Întârzieri" :value="$totals['overdue_items']" icon="warning" :tone="$totals['overdue_items'] ? 'red' : 'neutral'" />
        <x-stat-card label="Valoare nelivrată" :value="Format::money($totals['value_remaining'])" icon="cube" />
    </div>

    {{-- Tab-uri --}}
    <div class="mt-6 flex gap-1 overflow-x-auto border-b border-line">
        @foreach (['materiale' => 'Situație materiale', 'comenzi' => 'Comenzi', 'receptii' => 'Recepții'] + (\App\Shared\Support\Features::enabled('stoc') ? ['stoc' => 'Stoc'] : []) as $key => $label)
            <button type="button" wire:click="$set('tab', '{{ $key }}')"
                @class(['-mb-px whitespace-nowrap border-b-2 px-4 py-2.5 text-sm font-medium transition',
                        'border-brand-600 text-brand-700' => $tab === $key,
                        'border-transparent text-ink-muted hover:text-ink' => $tab !== $key])>
                {{ $label }}
            </button>
        @endforeach
    </div>

    <div class="mt-4">
        @if ($tab === 'materiale')
            {{-- Bara de acțiuni pe necesar --}}
            <div class="mb-3 flex flex-col gap-3 lg:flex-row lg:items-center">
                <div class="relative flex-1">
                    <x-icon name="search" class="pointer-events-none absolute left-3 top-1/2 size-5 -translate-y-1/2 text-gray-400" />
                    <input type="search" wire:model.live.debounce.300ms="search" placeholder="Caută material" class="form-control pl-10">
                </div>
                <div class="flex gap-1 overflow-x-auto rounded-lg bg-gray-100 p-1 text-sm">
                    @foreach (['toate' => 'Toate', 'de_comandat' => 'De comandat', 'de_receptionat' => 'De recepționat', 'complete' => 'Complete'] as $key => $label)
                        <button type="button" wire:click="$set('filter', '{{ $key }}')"
                            @class(['whitespace-nowrap rounded-md px-3 py-1.5 font-medium transition',
                                    'bg-white text-ink shadow-xs' => $filter === $key, 'text-ink-muted hover:text-ink' => $filter !== $key])>{{ $label }}</button>
                    @endforeach
                </div>
                @can('manage-sites')
                    <div class="flex gap-2">
                        <x-button variant="secondary" icon="download" :href="route('sites.requirements.import', $site->id)" wire:navigate class="flex-1 lg:flex-none">Import necesar</x-button>
                        <x-button icon="plus" wire:click="addRequirement" class="flex-1 lg:flex-none">Adaugă în necesar</x-button>
                    </div>
                @endcan
            </div>

            @can('manage-orders')
                @if ($totals['to_order_items'] > 0)
                    <div class="mb-3 flex flex-col gap-2 rounded-xl border border-brand-200 bg-brand-50/60 p-3 text-sm sm:flex-row sm:items-center sm:justify-between">
                        <span class="text-brand-900">
                            @if (count($selected))
                                <strong>{{ count($selected) }}</strong> {{ count($selected) === 1 ? 'material bifat' : 'materiale bifate' }} pentru comandă.
                            @else
                                Bifează materialele de comandat și creează comanda direct din necesar.
                            @endif
                        </span>
                        <div class="flex flex-wrap gap-2">
                            <x-button variant="ghost" size="sm" wire:click="selectAllToOrder">Bifează tot ce e de comandat</x-button>
                            @if (\App\Shared\Support\Features::enabled('oferte'))
                                <x-button size="sm" variant="secondary" icon="clipboard" wire:click="quoteSelected" :disabled="count($selected) === 0">Solicită ofertă</x-button>
                            @endif
                            <x-button size="sm" icon="plus" wire:click="orderSelected" :disabled="count($selected) === 0">Comandă selecția</x-button>
                        </div>
                    </div>
                @endif
            @endcan

            <x-data-table :empty="$materials->isEmpty()" empty-title="Niciun material"
                          empty-text="Adaugă necesarul de materiale al șantierului (manual sau din Excel) sau o comandă trimisă.">
                <x-slot:head>
                    @can('manage-orders')<th class="w-8"></th>@endcan
                    <th>Material</th>
                    <th class="text-right">Necesar</th>
                    <th class="text-right">Comandat</th>
                    <th class="text-right">Recepționat</th>
                    <th class="text-right">De comandat</th>
                    <th class="text-right">De recepționat</th>
                    <th>Așteptat</th>
                    @can('manage-sites')<th></th>@endcan
                </x-slot:head>

                @foreach ($materials as $m)
                    <tr wire:key="m-{{ $m['key'] }}" @class(['bg-brand-50/30' => in_array($m['key'], $selected, true)])>
                        @can('manage-orders')
                            <td>
                                @if ($m['to_order'] > 0)
                                    <input type="checkbox" wire:model.live="selected" value="{{ $m['key'] }}" class="size-4 rounded border-gray-300 text-brand-600 focus:ring-brand-500" aria-label="Bifează pentru comandă">
                                @endif
                            </td>
                        @endcan
                        <td>
                            <p class="font-medium text-ink">{{ $m['name'] }}</p>
                            <p class="text-xs text-ink-muted">
                                {{ $m['code'] }}
                                @if ($m['outside_plan'])<span class="text-amber-700">· comandat în afara necesarului</span>@endif
                                @if ($m['over_ordered'] > 0)<span class="text-amber-700">· +{{ Format::qty($m['over_ordered']) }} peste necesar</span>@endif
                            </p>
                        </td>
                        <td class="whitespace-nowrap text-right tabular-nums">
                            @if ($m['required'] !== null){{ Format::qty($m['required']) }} <span class="text-ink-muted">{{ $m['unit']->label() }}</span>@else<span class="text-ink-muted">—</span>@endif
                            @if ($m['required_by'])<p class="text-xs text-ink-muted">până la {{ Format::date($m['required_by']) }}</p>@endif
                        </td>
                        <td class="whitespace-nowrap text-right tabular-nums">{{ Format::qty($m['ordered']) }}@if ($m['required'] === null) <span class="text-ink-muted">{{ $m['unit']->label() }}</span>@endif</td>
                        <td class="whitespace-nowrap text-right tabular-nums">{{ Format::qty($m['delivered']) }}</td>
                        <td @class(['whitespace-nowrap text-right tabular-nums font-semibold', 'text-brand-700' => $m['to_order'] > 0, 'text-ink-muted font-normal' => $m['to_order'] == 0])>
                            {{ $m['required'] !== null ? Format::qty($m['to_order']) : '—' }}
                            @if ($m['to_order'] > 0 && $m['order_by'])
                                <p @class(['text-xs font-medium', 'text-red-600' => $m['order_by']->lt(today()), 'text-ink-muted' => ! $m['order_by']->lt(today())])>
                                    comandă până la {{ Format::date($m['order_by']) }}
                                </p>
                            @endif
                        </td>
                        <td @class(['whitespace-nowrap text-right tabular-nums font-semibold', 'text-amber-700' => $m['remaining'] > 0, 'text-ink-muted font-normal' => $m['remaining'] == 0])>
                            {{ Format::qty($m['remaining']) }}
                        </td>
                        <td class="whitespace-nowrap">
                            @if ($m['remaining'] > 0)
                                @if ($m['overdue'])
                                    <x-status-badge color="red" dot>Întârziat</x-status-badge>
                                @elseif ($m['expected'])
                                    <span @class(['text-sm', 'font-medium text-red-600' => $m['risk'], 'text-ink' => ! $m['risk']])>{{ Format::date($m['expected']) }}</span>
                                    <p class="text-xs text-ink-muted">{{ $m['next_confirmed'] ? 'confirmat de furnizor' : 'data necesară' }}</p>
                                @else
                                    <span class="text-xs text-ink-muted">fără termen</span>
                                @endif
                            @elseif ($m['ordered'] > 0 && $m['to_order'] == 0)
                                <x-status-badge color="green" dot>Complet</x-status-badge>
                            @elseif ($m['ordered'] > 0)
                                <x-status-badge color="blue" dot>Recepționat</x-status-badge>
                            @else
                                <span class="text-xs text-ink-muted">necomandat</span>
                            @endif
                        </td>
                        @can('manage-sites')
                            <td class="whitespace-nowrap text-right">
                                @if ($m['requirement_id'])
                                    <x-button variant="ghost" size="sm" icon="pencil" wire:click="editRequirement({{ $m['requirement_id'] }})" aria-label="Editează necesarul" />
                                @else
                                    <x-button variant="ghost" size="sm" wire:click="addToPlan({{ $m['product_id'] }}, '{{ $m['unit']->value }}', '{{ $m['ordered'] }}')">+ necesar</x-button>
                                @endif
                            </td>
                        @endcan
                    </tr>
                @endforeach

                <x-slot:cards>
                    @foreach ($materials as $m)
                        <div wire:key="mc-{{ $m['key'] }}" class="p-4">
                            <div class="mb-2 flex items-start justify-between gap-2">
                                <div class="flex min-w-0 items-start gap-3">
                                    @can('manage-orders')
                                        @if ($m['to_order'] > 0)
                                            <input type="checkbox" wire:model.live="selected" value="{{ $m['key'] }}" class="mt-1 size-5 rounded border-gray-300 text-brand-600 focus:ring-brand-500">
                                        @endif
                                    @endcan
                                    <div class="min-w-0">
                                        <p class="font-medium text-ink">{{ $m['name'] }}</p>
                                        @if ($m['outside_plan'])<p class="text-xs text-amber-700">în afara necesarului</p>@endif
                                    </div>
                                </div>
                                @if ($m['remaining'] > 0 && $m['overdue'])
                                    <x-status-badge color="red" dot>Întârziat</x-status-badge>
                                @elseif ($m['ordered'] > 0 && $m['to_order'] == 0 && $m['remaining'] == 0)
                                    <x-status-badge color="green" dot>Complet</x-status-badge>
                                @endif
                            </div>
                            <dl class="grid grid-cols-3 gap-2 text-center text-xs">
                                <div class="rounded-lg bg-gray-50 p-2"><dt class="text-ink-muted">Necesar</dt><dd class="mt-0.5 text-sm font-semibold tabular-nums">{{ $m['required'] !== null ? Format::qty($m['required']) : '—' }}</dd></div>
                                <div class="rounded-lg bg-gray-50 p-2"><dt class="text-ink-muted">Comandat</dt><dd class="mt-0.5 text-sm font-semibold tabular-nums">{{ Format::qty($m['ordered']) }}</dd></div>
                                <div class="rounded-lg bg-gray-50 p-2"><dt class="text-ink-muted">Recepționat</dt><dd class="mt-0.5 text-sm font-semibold tabular-nums">{{ Format::qty($m['delivered']) }}</dd></div>
                                <div @class(['rounded-lg p-2', 'bg-brand-50' => $m['to_order'] > 0, 'bg-gray-50' => $m['to_order'] == 0])><dt class="text-ink-muted">De comandat</dt><dd class="mt-0.5 text-sm font-semibold tabular-nums">{{ $m['required'] !== null ? Format::qty($m['to_order']) : '—' }}</dd></div>
                                <div @class(['rounded-lg p-2', 'bg-amber-50' => $m['remaining'] > 0, 'bg-gray-50' => $m['remaining'] == 0])><dt class="text-ink-muted">De recepț.</dt><dd class="mt-0.5 text-sm font-semibold tabular-nums">{{ Format::qty($m['remaining']) }}</dd></div>
                                <div class="rounded-lg bg-gray-50 p-2"><dt class="text-ink-muted">Așteptat</dt><dd class="mt-0.5 text-sm font-semibold">{{ $m['remaining'] > 0 && $m['expected'] ? $m['expected']->format('d.m') : '—' }}</dd></div>
                            </dl>
                            <div class="mt-2 flex items-center justify-between text-xs text-ink-muted">
                                <span>{{ $m['unit']->label() }}</span>
                                @can('manage-sites')
                                    @if ($m['requirement_id'])
                                        <button type="button" wire:click="editRequirement({{ $m['requirement_id'] }})" class="font-medium text-brand-700">Editează necesarul</button>
                                    @endif
                                @endcan
                            </div>
                        </div>
                    @endforeach
                </x-slot:cards>
            </x-data-table>

            <p class="mt-3 text-xs text-ink-muted">
                <strong>De comandat</strong> = necesar − comandat · <strong>De recepționat</strong> = comandat − recepționat ·
                <strong>Așteptat</strong> = termenul confirmat de furnizor, altfel data necesară de pe comandă. Ciornele și comenzile anulate nu se numără.
            </p>
        @elseif ($tab === 'comenzi')
            @include('orders::partials.list', ['orders' => $orders, 'showSite' => false])
        @elseif ($tab === 'stoc' && \App\Shared\Support\Features::enabled('stoc'))
            <livewire:inventory.site-stock :site-id="$site->id" :key="'stock-'.$site->id" />
        @else
            @include('deliveries::partials.list', ['deliveries' => $deliveries, 'showSite' => false])
        @endif
    </div>

    @can('receive-deliveries')
        <a href="{{ route('deliveries.capture', ['site' => $site->id]) }}"
           class="fixed bottom-[calc(4.5rem+env(safe-area-inset-bottom))] right-4 z-30 inline-flex min-h-12 items-center gap-2 rounded-full bg-brand-600 px-5 text-sm font-semibold text-white shadow-lg shadow-brand-600/30 sm:hidden">
            <x-icon name="camera" class="size-5" /> Recepție
        </a>
    @endcan

    @can('manage-sites')
        <x-modal wire:model="showRequirementForm" :title="$editingRequirementId ? 'Editează necesarul' : 'Adaugă în necesar'">
            <form id="req-form" wire:submit="saveRequirement" class="space-y-4">
                @if ($newProductMode)
                    <div class="space-y-4 rounded-lg border border-line p-3">
                        <div class="flex items-center justify-between">
                            <p class="text-sm font-medium">Material nou în catalog</p>
                            <button type="button" wire:click="$set('newProductMode', false)" class="text-sm text-ink-muted hover:text-ink">Alege din catalog</button>
                        </div>
                        <x-input label="Denumire" wire:model="newProduct.name" placeholder="Ciment 40 kg" />
                        <x-input label="Cod (opțional)" wire:model="newProduct.code" />
                    </div>
                @else
                    <div class="space-y-1.5">
                        <div class="flex items-center justify-between">
                            <label class="block text-sm font-medium text-ink" for="req-product">Material</label>
                            @unless ($editingRequirementId)
                                <button type="button" wire:click="$set('newProductMode', true)" class="text-sm font-medium text-brand-700 hover:underline">+ Material nou</button>
                            @endunless
                        </div>
                        <select id="req-product" wire:model.live="requirement.product_id" @class(['form-control', 'form-control-error' => $errors->has('requirement.product_id')])>
                            <option value="">Alege materialul…</option>
                            @foreach ($products as $p)<option value="{{ $p->id }}">{{ $p->code ? $p->code.' · ' : '' }}{{ $p->name }}</option>@endforeach
                        </select>
                        @error('requirement.product_id') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
                    </div>
                @endif

                <div class="grid grid-cols-2 gap-4">
                    <x-input label="Cantitate necesară" type="number" step="any" inputmode="decimal" wire:model="requirement.quantity" />
                    <x-select label="UM" wire:model="requirement.unit" :options="$units" />
                </div>
                <x-input label="Necesar pe șantier până la" type="date" wire:model="requirement.needed_by" hint="Se completează automat ca dată necesară când comanzi din necesar." />
                <x-select label="Etapă / lucrare" wire:model="requirement.work_phase_id" :options="\App\Modules\Reporting\Models\WorkPhase::options()" placeholder="— fără etapă —" />
                <x-input label="Observații" wire:model="requirement.notes" placeholder="etaj 1-3, faza structură …" />
            </form>
            <x-slot:footer>
                @if ($editingRequirementId)
                    <x-button variant="ghost" class="text-red-600 sm:mr-auto" wire:click="deleteRequirement({{ $editingRequirementId }})" wire:confirm="Scoți materialul din necesar? Comenzile existente rămân neschimbate.">Scoate din necesar</x-button>
                @endif
                <x-button variant="secondary" x-on:click="show = false">Renunță</x-button>
                <x-button type="submit" form="req-form" wire:loading.attr="disabled" wire:target="saveRequirement">Salvează</x-button>
            </x-slot:footer>
        </x-modal>
    @endcan
</div>
