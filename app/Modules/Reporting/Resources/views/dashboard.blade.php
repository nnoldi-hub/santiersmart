@use('App\Shared\Support\Format')
<div>
    <x-page-header :title="'Bună, '.explode(' ', auth()->user()->name)[0].'!'" :subtitle="$tenant->name.' · '.$stats['active_sites'].' '.($stats['active_sites'] === 1 ? 'șantier activ' : 'șantiere active')" />

    {{-- Telefon: scurtăturile esențiale, mari, sus pe pagină --}}
    <x-quick-actions :limit="4" class="mb-5 sm:hidden" />

    @foreach ($covering as $d)
        <div class="mb-4 flex items-start gap-3 rounded-xl border border-blue-200 bg-blue-50 p-3 text-sm text-blue-900">
            <x-icon name="users" class="mt-0.5 size-5 shrink-0" />
            <span>Îl înlocuiești pe <strong>{{ $d->owner->name }}</strong> până pe {{ $d->ends_on->format('d.m.Y') }}: vezi și lucrezi și pe șantierele lui.@if ($d->note) <em>„{{ $d->note }}”</em>@endif</span>
        </div>
    @endforeach

    @if ($unassignedSites > 0)
        <a href="{{ route('sites.index', ['resp' => 0]) }}" wire:navigate class="mb-4 flex items-start gap-3 rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">
            <x-icon name="warning" class="mt-0.5 size-5 shrink-0" />
            <span><strong>{{ $unassignedSites }}</strong> {{ $unassignedSites === 1 ? 'șantier activ nu are' : 'șantiere active nu au' }} responsabil de aprovizionare – nu le vede nimeni de la aprovizionare. Apasă ca să le repartizezi.</span>
        </a>
    @endif

    @if ($noOwnSites)
        <x-card class="mb-5">
            <p class="text-sm text-ink">Nu ești trecut încă responsabil pe niciun șantier.</p>
            <p class="mt-1 text-sm text-ink-muted">Creează un șantier nou (devine automat al tău) sau roagă administratorul să te treacă la „Responsabili aprovizionare” pe șantierele tale.</p>
        </x-card>
    @endif

    @if ($onboarding)
        @php $doneCount = collect($onboarding)->where('done', true)->count(); $nextIndex = collect($onboarding)->search(fn ($s) => ! $s['done']); @endphp
        <x-card class="mb-5" title="Primii pași" :description="$doneCount.' din '.count($onboarding).' gata · până la prima situație Comandat / Livrat / Rest'">
            <div class="mb-4 h-2 overflow-hidden rounded-full bg-gray-100">
                <div class="h-full rounded-full bg-brand-600 transition-all" style="width: {{ round($doneCount / count($onboarding) * 100) }}%"></div>
            </div>
            <ol class="space-y-3">
                @foreach ($onboarding as $i => $step)
                    <li class="flex items-start gap-3 {{ $step['done'] ? 'opacity-60' : '' }}">
                        @if ($step['done'])
                            <span class="flex size-7 shrink-0 items-center justify-center rounded-full bg-green-100 text-green-700"><x-icon name="check" class="size-4" /></span>
                        @else
                            <span class="flex size-7 shrink-0 items-center justify-center rounded-full text-sm font-semibold {{ $i === $nextIndex ? 'bg-brand-600 text-white' : 'bg-brand-100 text-brand-700' }}">{{ $i + 1 }}</span>
                        @endif
                        <div class="min-w-0">
                            <p class="font-medium {{ $step['done'] ? 'line-through' : '' }}">{{ $step['label'] }}</p>
                            @unless ($step['done'])
                                <p class="text-sm text-ink-muted">{{ $step['hint'] }}</p>
                                @can($step['can'])<a href="{{ $step['url'] }}" @if ($step['can'] !== 'receive-deliveries') wire:navigate @endif class="text-sm font-medium text-brand-700 hover:underline">{{ $step['link'] }} →</a>@endcan
                            @endunless
                        </div>
                    </li>
                @endforeach
            </ol>
            <div class="mt-4 flex flex-wrap items-center justify-between gap-2 border-t border-line pt-3 text-sm">
                <a href="{{ route('help') }}" wire:navigate class="font-medium text-brand-700 hover:underline">Ghid pas cu pas în Ajutor →</a>
                @can('manage-company')<button type="button" wire:click="hideOnboarding" class="text-ink-muted hover:text-ink">Ascunde</button>@endcan
            </div>
        </x-card>
    @endif

    @if ($isEmpty)
        {{-- firmă nouă: indicatorii apar după primul șantier --}}
    @else
        <div class="grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4">
            <x-stat-card label="Comenzi deschise" :value="$stats['open_orders']" icon="document" tone="brand" :href="route('orders.index')"
                         :hint="$unconfirmedOrders ? $unconfirmedOrders.' fără confirmare' : null" />
            <x-stat-card label="Comenzi complete" :value="$stats['completed_orders']" icon="check-circle" tone="green" :href="route('orders.index', ['status' => 'livrata'])" />
            <x-stat-card label="Întârzieri" :value="$stats['overdue_lines']" icon="warning" :tone="$stats['overdue_lines'] ? 'red' : 'neutral'"
                         :hint="$stats['overdue_5'] ? $stats['overdue_5'].' peste 5 zile' : null" />
            <x-stat-card label="Valoare nelivrată" :value="Format::money($stats['value_remaining'])" icon="truck" :hint="$stats['pending_lines'].' linii de livrat'" />
        </div>

        <div class="mt-5 grid grid-cols-1 gap-5 lg:grid-cols-5 lg:items-start">
            <x-card title="Livrări întârziate" description="Linii cu data necesară depășită și rest de livrat" :padding="false" class="lg:col-span-3">
                @if ($overdue->isEmpty())
                    <x-empty-state icon="check-circle" title="Nicio întârziere" text="Toate liniile cu dată necesară sunt în termen." />
                @else
                    <ul class="divide-y divide-line">
                        @foreach ($overdue as $line)
                            <li wire:key="ov-{{ $line->id }}">
                                <a href="{{ route('orders.show', $line->order_id) }}" wire:navigate class="flex items-center justify-between gap-3 px-4 py-3 hover:bg-gray-50 sm:px-5">
                                    <div class="min-w-0">
                                        <p class="truncate font-medium text-ink">{{ $line->product?->name }}</p>
                                        <p class="truncate text-sm text-ink-muted">{{ $line->order?->site?->name }} · {{ $line->order?->supplier?->name }} · rest {{ Format::qty($line->remainingQuantity()) }} {{ $line->unit->label() }}</p>
                                    </div>
                                    <x-status-badge :color="$line->daysOverdue() >= 5 ? 'red' : 'amber'" dot>{{ $line->daysOverdue() }} {{ $line->daysOverdue() === 1 ? 'zi' : 'zile' }}</x-status-badge>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-card>

            @if ($risks->isNotEmpty())
                <x-card title="Riscuri de întârziere" description="Termenul confirmat de furnizor e după data necesară sau a trecut" :padding="false" class="lg:col-span-3 lg:row-start-2">
                    <ul class="divide-y divide-line">
                        @foreach ($risks as $line)
                            <li wire:key="rk-{{ $line->id }}">
                                <a href="{{ route('orders.show', $line->order_id) }}" wire:navigate class="flex items-center justify-between gap-3 px-4 py-3 hover:bg-gray-50 sm:px-5">
                                    <div class="min-w-0">
                                        <p class="truncate font-medium text-ink">{{ $line->product?->name }}</p>
                                        <p class="truncate text-sm text-ink-muted">{{ $line->order?->site?->name }} · {{ $line->order?->supplier?->name }} · necesar {{ Format::date($line->needed_by) }}</p>
                                    </div>
                                    @if ($line->isSupplierLate())
                                        <x-status-badge color="red" dot>termen depășit</x-status-badge>
                                    @else
                                        <x-status-badge color="amber" dot>confirmat {{ Format::date($line->confirmed_date) }}</x-status-badge>
                                    @endif
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </x-card>
            @endif

            <div class="space-y-5 lg:col-span-2 lg:row-span-2 lg:row-start-1 lg:col-start-4">
                <x-card title="De făcut în aprovizionare" description="Ce trebuie comandat, ce livrări vin, mementouri" :padding="false">
                    <x-slot:actions><a href="{{ route('planning.index') }}" wire:navigate class="text-sm font-medium text-brand-700 hover:underline">Planificare</a></x-slot:actions>
                    @if ($upcoming->isEmpty())
                        <p class="px-5 py-4 text-sm text-ink-muted">Nimic urgent în următoarele zile.</p>
                    @else
                        <ul class="divide-y divide-line">
                            @foreach ($upcoming as $event)
                                <li wire:key="up-{{ $event['key'] }}">
                                    <a href="{{ $event['url'] }}" wire:navigate class="flex items-start justify-between gap-3 px-4 py-3 hover:bg-gray-50 sm:px-5">
                                        <span class="min-w-0">
                                            <span class="block truncate text-sm font-medium text-ink">{{ $event['title'] }}</span>
                                            <span class="block truncate text-xs text-ink-muted">{{ $event['subtitle'] }}</span>
                                        </span>
                                        <span @class(['shrink-0 text-sm tabular-nums', 'font-medium text-red-600' => $event['overdue'], 'text-ink-muted' => ! $event['overdue']])>
                                            {{ $event['date']->isToday() ? 'azi' : ($event['date']->isTomorrow() ? 'mâine' : $event['date']->format('d.m')) }}
                                        </span>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </x-card>

                <x-card title="Șantiere active" :padding="false">
                    <x-slot:actions><a href="{{ route('sites.index') }}" wire:navigate class="text-sm font-medium text-brand-700 hover:underline">Toate</a></x-slot:actions>
                    <ul class="divide-y divide-line">
                        @forelse ($sites as $site)
                            <li wire:key="ds-{{ $site->id }}">
                                <a href="{{ route('sites.show', $site->id) }}" wire:navigate class="flex items-center justify-between gap-3 px-4 py-3 hover:bg-gray-50 sm:px-5">
                                    <div class="min-w-0">
                                        <p class="truncate font-medium text-ink">{{ $site->name }}</p>
                                        @if ($site->client)<p class="truncate text-sm text-ink-muted">{{ $site->client }}</p>@endif
                                    </div>
                                    <span class="shrink-0 text-sm text-ink-muted"><strong class="text-ink">{{ $site->open_orders_count }}</strong> deschise</span>
                                </a>
                            </li>
                        @empty
                            <li class="px-5 py-4 text-sm text-ink-muted">Niciun șantier activ.</li>
                        @endforelse
                    </ul>
                </x-card>

                <x-card title="Ultimele recepții" :padding="false">
                    <ul class="divide-y divide-line">
                        @forelse ($recentDeliveries as $d)
                            <li wire:key="rd-{{ $d->id }}">
                                <a href="{{ route('deliveries.show', $d->id) }}" wire:navigate class="block px-4 py-3 hover:bg-gray-50 sm:px-5">
                                    <p class="font-medium text-ink">Aviz {{ $d->number }} <span class="font-normal text-ink-muted">· {{ $d->supplier?->name }}</span></p>
                                    <p class="text-sm text-ink-muted">{{ Format::date($d->delivery_date) }} · {{ $d->site?->name }} · {{ $d->lines_count }} linii</p>
                                </a>
                            </li>
                        @empty
                            <li class="px-5 py-4 text-sm text-ink-muted">Nicio recepție încă.</li>
                        @endforelse
                    </ul>
                </x-card>
            </div>
        </div>
    @endif
</div>
