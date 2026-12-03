@use('App\Shared\Support\Format')
<div>
    <div class="mb-5 flex flex-col gap-4 sm:mb-6 sm:flex-row sm:items-end sm:justify-between">
        <div class="min-w-0">
            <a href="{{ route('sites.show', $note->site_id) }}" wire:navigate class="text-sm font-medium text-ink-muted hover:text-ink">← {{ $note->site?->name }}</a>
            <h1 class="mt-1 text-xl font-semibold tracking-tight sm:text-2xl">Aviz {{ $note->number }}</h1>
            <p class="mt-1 text-sm text-ink-muted">
                {{ $note->supplier?->name }} · {{ Format::date($note->delivery_date) }} · recepționat de {{ $note->receiver?->name ?? '—' }}
            </p>
        </div>
        <div class="flex flex-wrap gap-2">
            @if ($note->attachment_path)
                <x-button variant="secondary" icon="camera" :href="route('deliveries.document', $note->id)" target="_blank">Vezi avizul</x-button>
            @endif
            @can('manage-orders')
                <x-button variant="secondary" wire:click="delete" wire:confirm="Ștergi această recepție? Cantitățile vor redeveni „de livrat” în comenzi." class="text-red-600">Șterge recepția</x-button>
            @endcan
        </div>
    </div>

    <x-data-table :empty="$note->lines->isEmpty()">
        <x-slot:head>
            <th>Produs</th>
            <th>Comandă</th>
            <th class="text-right">Cantitate primită</th>
        </x-slot:head>
        @foreach ($note->lines as $l)
            <tr wire:key="nl-{{ $l->id }}">
                <td>
                    <p class="font-medium text-ink">{{ $l->orderLine?->product?->name }}</p>
                    @if ($l->orderLine?->product?->code)<p class="text-xs text-ink-muted">{{ $l->orderLine->product->code }}</p>@endif
                </td>
                <td>
                    @if ($l->orderLine?->order)
                        <a href="{{ route('orders.show', $l->orderLine->order->id) }}" wire:navigate class="text-brand-700 hover:underline">{{ $l->orderLine->order->number }}</a>
                    @endif
                </td>
                <td class="whitespace-nowrap text-right font-medium tabular-nums">{{ Format::qty($l->quantity) }} {{ $l->orderLine?->unit->label() }}</td>
            </tr>
        @endforeach
        <x-slot:cards>
            @foreach ($note->lines as $l)
                <div wire:key="nlc-{{ $l->id }}" class="flex items-center justify-between gap-3 p-4">
                    <div class="min-w-0">
                        <p class="font-medium text-ink">{{ $l->orderLine?->product?->name }}</p>
                        <p class="text-sm text-ink-muted">{{ $l->orderLine?->order?->number }}</p>
                    </div>
                    <span class="whitespace-nowrap font-semibold tabular-nums">{{ Format::qty($l->quantity) }} {{ $l->orderLine?->unit->label() }}</span>
                </div>
            @endforeach
        </x-slot:cards>
    </x-data-table>

    @if ($note->notes)
        <x-card title="Observații" class="mt-5"><p class="whitespace-pre-line text-sm">{{ $note->notes }}</p></x-card>
    @endif
</div>
