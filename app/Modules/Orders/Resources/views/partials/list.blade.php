@use('App\Shared\Support\Format')
{{-- Listă de comenzi refolosită în pagina Comenzi și în pagina șantierului. Așteaptă: $orders, $showSite --}}
<x-data-table :empty="$orders->isEmpty()" empty-title="Nicio comandă" empty-text="Comenzile apar aici după ce le creezi manual sau le imporți din Excel.">
    <x-slot:head>
        <th>Comandă</th>
        @if ($showSite)<th>Șantier</th>@endif
        <th>Furnizor</th>
        <th>Data</th>
        <th>Status</th>
        <th class="w-44">Linii livrate</th>
    </x-slot:head>

    @foreach ($orders as $order)
        @php $p = $order->lineProgress(); @endphp
        <tr wire:key="o-{{ $order->id }}" class="cursor-pointer hover:bg-gray-50" onclick="Livewire.navigate('{{ route('orders.show', $order->id) }}')">
            <td>
                <a href="{{ route('orders.show', $order->id) }}" wire:navigate class="font-medium text-ink hover:text-brand-700">{{ $order->number }}</a>
                @if ($order->source === 'import')<span class="ml-1 text-xs text-ink-muted">Excel</span>@elseif ($order->source === 'aviz')<span class="ml-1 text-xs text-amber-700">din aviz</span>@endif
            </td>
            @if ($showSite)<td class="text-ink-muted">{{ $order->site?->name }}@if ($order->site?->relationLoaded('procurers') && $order->site->procurers->isNotEmpty())<span class="block text-xs">{{ $order->site->procurers->pluck('name')->implode(', ') }}</span>@endif</td>@endif
            <td>{{ $order->supplier?->name }}</td>
            <td class="whitespace-nowrap text-ink-muted">{{ Format::date($order->order_date) }}</td>
            <td><x-status-badge :color="$order->status->color()" dot>{{ $order->status->label() }}</x-status-badge></td>
            <td>
                <div class="flex items-center gap-2">
                    <div class="h-2 flex-1 overflow-hidden rounded-full bg-gray-100">
                        <div @class(['h-full rounded-full', 'bg-green-500' => $p['percent'] === 100, 'bg-brand-500' => $p['percent'] < 100]) style="width: {{ $p['percent'] }}%"></div>
                    </div>
                    <span class="text-xs tabular-nums text-ink-muted">{{ $p['done'] }}/{{ $p['total'] }}</span>
                </div>
            </td>
        </tr>
    @endforeach

    <x-slot:cards>
        @foreach ($orders as $order)
            @php $p = $order->lineProgress(); @endphp
            <a href="{{ route('orders.show', $order->id) }}" wire:navigate wire:key="oc-{{ $order->id }}" class="block p-4">
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <p class="font-medium text-ink">{{ $order->number }} <span class="font-normal text-ink-muted">· {{ $order->supplier?->name }}</span></p>
                        <p class="truncate text-sm text-ink-muted">{{ $showSite ? $order->site?->name.' · ' : '' }}@if ($showSite && $order->site?->relationLoaded('procurers') && $order->site->procurers->isNotEmpty()){{ $order->site->procurers->pluck('name')->implode(', ') }} · @endif{{ Format::date($order->order_date) }}</p>
                    </div>
                    <x-status-badge :color="$order->status->color()" dot>{{ $order->status->label() }}</x-status-badge>
                </div>
                <div class="mt-2 flex items-center gap-2">
                    <div class="h-2 flex-1 overflow-hidden rounded-full bg-gray-100">
                        <div @class(['h-full rounded-full', 'bg-green-500' => $p['percent'] === 100, 'bg-brand-500' => $p['percent'] < 100]) style="width: {{ $p['percent'] }}%"></div>
                    </div>
                    <span class="text-xs tabular-nums text-ink-muted">{{ $p['done'] }}/{{ $p['total'] }} linii</span>
                </div>
            </a>
        @endforeach
    </x-slot:cards>
</x-data-table>
