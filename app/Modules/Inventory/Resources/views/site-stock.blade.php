@use('App\Shared\Support\Format')
@use('App\Modules\Inventory\Models\StockMovement')
@php
    $modeLabels = [
        StockMovement::CONSUM => ['Bon de consum', 'Ce s-a dat în folosință pe lucrări', 'Cantitate consumată'],
        StockMovement::TRANSFER_OUT => ['Mutare pe alt șantier', 'Marfa iese de aici și intră pe șantierul ales', 'Cantitate mutată'],
        StockMovement::RETUR => ['Retur la furnizor', 'Marfă refuzată sau în plus, trimisă înapoi', 'Cantitate returnată'],
        StockMovement::INVENTAR => ['Inventar', 'Scrie cât ai numărat pe teren; diferențele corectează stocul', 'Cantitate numărată'],
    ];
    $inputMode = $mode !== null;
@endphp
<div class="space-y-5">
    {{-- Bara de acțiuni --}}
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <p class="text-sm text-ink-muted">
                <strong class="text-ink">{{ $totals['materials'] }}</strong> materiale pe stoc ·
                stoc = recepționat − consumat ± mutat − retur ± inventar
            </p>
        </div>
        @if ($canEdit && ! $inputMode)
            <div class="flex flex-wrap gap-2">
                <x-button size="sm" icon="clipboard" wire:click="open('consum')">Bon de consum</x-button>
                @if ($features['transferuri'])<x-button size="sm" variant="secondary" wire:click="open('transfer_out')">Mutare</x-button>@endif
                @if ($features['retur_inventar'])
                    <x-button size="sm" variant="secondary" wire:click="open('retur')">Retur</x-button>
                    <x-button size="sm" variant="secondary" wire:click="open('inventar')">Inventar</x-button>
                @endif
            </div>
        @endif
    </div>

    {{-- Documentul în lucru --}}
    @if ($inputMode)
        <x-card :title="$modeLabels[$mode][0]" :description="$modeLabels[$mode][1]">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                <x-input label="Data" type="date" wire:model="moved_on" />
                @if ($mode === StockMovement::CONSUM)
                    <x-select label="Lucrare" wire:model="work_category" :options="array_combine($categories, $categories)" placeholder="— alege (opțional) —" />
                    <x-input label="Zonă (opțional)" wire:model="zone" placeholder="ex. Etaj 2, Ap. 5" />
                @elseif ($mode === StockMovement::TRANSFER_OUT)
                    <x-select label="Pe șantierul" wire:model="other_site_id" :options="$otherSites->all()" placeholder="Alege șantierul" />
                @elseif ($mode === StockMovement::RETUR)
                    <x-select label="Furnizor" wire:model="supplier_id" :options="$suppliers->all()" placeholder="Alege furnizorul" />
                @endif
                <div @class(['sm:col-span-3' => $mode === StockMovement::INVENTAR || $mode === StockMovement::CONSUM, 'sm:col-span-1' => in_array($mode, [StockMovement::TRANSFER_OUT, StockMovement::RETUR], true)])>
                    <x-input label="Observații (opțional)" wire:model="notes" />
                </div>
            </div>
            @error('lines') <p class="mt-3 rounded-lg bg-red-50 p-3 text-sm text-red-700">{{ $message }}</p> @enderror
            @if ($mode !== StockMovement::INVENTAR)
                <p class="mt-3 text-xs text-ink-muted">Completează cantitatea doar la materialele care ies; „= tot” pune tot stocul.</p>
            @endif
        </x-card>
    @endif

    <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
        <div class="relative sm:w-80">
            <x-icon name="search" class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-gray-400" />
            <input type="search" wire:model.live.debounce.300ms="search" placeholder="Caută material…" class="form-control pl-9">
        </div>
        @if (! $inputMode)
            <label class="flex items-center gap-2 text-sm text-ink-muted">
                <input type="checkbox" wire:model.live="onlyInStock" class="size-4 rounded border-gray-300 text-brand-600 focus:ring-brand-500"> Doar ce e pe stoc sau consumat
            </label>
        @endif
    </div>

    <x-card :padding="false">
        @if ($rows->isEmpty())
            <x-empty-state icon="cube" title="Nimic pe stoc" text="Stocul se formează din recepții: tot ce se recepționează pe acest șantier intră aici." />
        @else
            {{-- desktop --}}
            <div class="hidden overflow-x-auto md:block">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 text-left text-xs font-medium uppercase tracking-wide text-ink-muted">
                        <tr>
                            <th class="px-4 py-3">Material</th>
                            <th class="px-3 py-3 text-right">Recepționat</th>
                            <th class="px-3 py-3 text-right">Consumat</th>
                            @if ($features['transferuri'])<th class="px-3 py-3 text-right">Mutat</th>@endif
                            @if ($features['retur_inventar'])<th class="px-3 py-3 text-right">Retur</th><th class="px-3 py-3 text-right">Inventar</th>@endif
                            <th class="px-3 py-3 text-right">Stoc</th>
                            @if ($inputMode)<th class="px-4 py-3 text-right">{{ $modeLabels[$mode][2] }}</th>@endif
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($rows as $r)
                            <tr wire:key="st-{{ $r['key'] }}" class="align-middle">
                                <td class="max-w-80 px-4 py-2.5">
                                    <p class="truncate font-medium text-ink" title="{{ $r['name'] }}">{{ $r['name'] }}</p>
                                    @if ($r['code'])<p class="text-xs text-ink-muted">{{ $r['code'] }}</p>@endif
                                </td>
                                <td class="px-3 py-2.5 text-right tabular-nums">{{ Format::qty($r['received']) }}</td>
                                <td class="px-3 py-2.5 text-right tabular-nums">{{ $r['consumed'] ? Format::qty($r['consumed']) : '—' }}</td>
                                @if ($features['transferuri'])<td class="px-3 py-2.5 text-right tabular-nums">{{ $r['transferred'] ? ($r['transferred'] > 0 ? '+' : '').Format::qty($r['transferred']) : '—' }}</td>@endif
                                @if ($features['retur_inventar'])
                                    <td class="px-3 py-2.5 text-right tabular-nums">{{ $r['returned'] ? Format::qty($r['returned']) : '—' }}</td>
                                    <td class="px-3 py-2.5 text-right tabular-nums">{{ $r['adjusted'] ? ($r['adjusted'] > 0 ? '+' : '').Format::qty($r['adjusted']) : '—' }}</td>
                                @endif
                                <td @class(['px-3 py-2.5 text-right font-semibold tabular-nums', 'text-red-600' => $r['stock'] < 0])>{{ Format::qty($r['stock']) }} <span class="font-normal text-ink-muted">{{ $r['unit']->label() }}</span></td>
                                @if ($inputMode)
                                    <td class="px-4 py-2">
                                        <div class="flex items-center justify-end gap-2">
                                            @if ($mode !== StockMovement::INVENTAR)
                                                <button type="button" wire:click="fillAll('{{ $r['key'] }}')" class="rounded-md border border-line px-2 py-1.5 text-xs font-medium text-ink-muted hover:bg-gray-50">= tot</button>
                                            @endif
                                            <input type="text" inputmode="decimal" wire:model="qty.{{ $r['key'] }}" placeholder="0"
                                                   @class(['form-control w-28 text-right', 'form-control-error' => $errors->has('lines.'.$r['key'])])>
                                        </div>
                                        @error('lines.'.$r['key']) <p class="mt-1 text-right text-xs text-red-600">{{ $message }}</p> @enderror
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{-- telefon --}}
            <div class="divide-y divide-line md:hidden">
                @foreach ($rows as $r)
                    <div wire:key="stm-{{ $r['key'] }}" class="p-4">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="truncate font-medium text-ink">{{ $r['name'] }}</p>
                                <p class="text-xs text-ink-muted">intrat {{ Format::qty($r['received']) }} · consumat {{ Format::qty($r['consumed']) }}@if ($r['transferred']) · mutat {{ Format::qty($r['transferred']) }}@endif</p>
                            </div>
                            <p @class(['shrink-0 text-right font-semibold tabular-nums', 'text-red-600' => $r['stock'] < 0])>{{ Format::qty($r['stock']) }}<span class="block text-xs font-normal text-ink-muted">{{ $r['unit']->label() }} pe stoc</span></p>
                        </div>
                        @if ($inputMode)
                            <div class="mt-3 flex items-center gap-2">
                                @if ($mode !== StockMovement::INVENTAR)
                                    <button type="button" wire:click="fillAll('{{ $r['key'] }}')" class="rounded-lg border border-line px-3 py-2.5 text-sm font-medium text-ink-muted">= tot</button>
                                @endif
                                <input type="text" inputmode="decimal" wire:model="qty.{{ $r['key'] }}" placeholder="{{ $modeLabels[$mode][2] }}" class="form-control flex-1 text-right">
                            </div>
                            @error('lines.'.$r['key']) <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                        @endif
                    </div>
                @endforeach
            </div>
        @endif
    </x-card>

    @if ($inputMode)
        <div class="sticky bottom-[calc(4rem+env(safe-area-inset-bottom))] z-20 -mx-4 border-t border-line bg-canvas/95 px-4 py-3 backdrop-blur sm:static sm:mx-0 sm:border-0 sm:bg-transparent sm:p-0">
            <div class="flex justify-end gap-2">
                <x-button variant="secondary" wire:click="close">Renunță</x-button>
                <x-button icon="check" wire:click="save" wire:loading.attr="disabled" wire:target="save">Salvează documentul</x-button>
            </div>
        </div>
    @endif

    {{-- Ultimele documente --}}
    @if (! $inputMode && $documents->isNotEmpty())
        <x-card title="Ultimele mișcări de stoc" :padding="false">
            <ul class="divide-y divide-line">
                @foreach ($documents as $doc => $moves)
                    @php $first = $moves->first(); @endphp
                    <li wire:key="doc-{{ $doc }}" class="flex flex-col gap-2 px-4 py-3 sm:flex-row sm:items-start sm:justify-between sm:px-5">
                        <div class="min-w-0">
                            <p class="font-medium text-ink">
                                {{ $doc }} · {{ $first->typeLabel() }}
                                <span class="font-normal text-ink-muted">· {{ Format::date($first->moved_on) }}</span>
                            </p>
                            <p class="text-sm text-ink-muted">
                                {{ collect([$first->work_category, $first->zone, $first->otherSite ? ($first->type === StockMovement::TRANSFER_IN ? 'de la ' : 'către ').$first->otherSite->name : null, $first->supplier?->name])->filter()->implode(' · ') }}
                            </p>
                            <p class="truncate text-xs text-ink-muted">{{ $moves->map(fn ($m) => $m->product?->name.' '.Format::qty(abs((float) $m->quantity)))->implode(', ') }}</p>
                        </div>
                        @if ($canEdit && $first->type !== StockMovement::TRANSFER_IN)
                            <x-button variant="ghost" size="sm" class="text-red-600" wire:click="cancelDocument('{{ $doc }}')"
                                      wire:confirm="Anulezi documentul {{ $doc }}? Cantitățile revin pe stoc.">Anulează</x-button>
                        @endif
                    </li>
                @endforeach
            </ul>
        </x-card>
    @endif
</div>
