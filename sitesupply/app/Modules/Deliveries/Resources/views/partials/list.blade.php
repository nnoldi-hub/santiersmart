@use('App\Shared\Support\Format')
{{-- Listă de recepții. Așteaptă: $deliveries (cu lines_count), $showSite --}}
<x-data-table :empty="$deliveries->isEmpty()" empty-title="Nicio recepție" empty-text="Recepțiile apar aici după ce înregistrezi primul aviz.">
    <x-slot:head>
        <th>Aviz</th>
        <th>Data</th>
        @if ($showSite)<th>Șantier</th>@endif
        <th>Furnizor</th>
        <th class="text-right">Linii</th>
        <th>Recepționat de</th>
        <th></th>
    </x-slot:head>

    @foreach ($deliveries as $d)
        <tr wire:key="d-{{ $d->id }}" class="cursor-pointer hover:bg-gray-50" onclick="Livewire.navigate('{{ route('deliveries.show', $d->id) }}')">
            <td><a href="{{ route('deliveries.show', $d->id) }}" wire:navigate class="font-medium text-ink hover:text-brand-700">{{ $d->number }}</a></td>
            <td class="whitespace-nowrap text-ink-muted">{{ Format::date($d->delivery_date) }}</td>
            @if ($showSite)<td class="text-ink-muted">{{ $d->site?->name }}</td>@endif
            <td>{{ $d->supplier?->name }}</td>
            <td class="text-right tabular-nums">{{ $d->lines_count }}</td>
            <td class="text-ink-muted">{{ $d->receiver?->name ?? '—' }}</td>
            <td class="text-right">@if ($d->attachment_path)<x-icon name="camera" class="inline size-5 text-ink-muted" />@endif</td>
        </tr>
    @endforeach

    <x-slot:cards>
        @foreach ($deliveries as $d)
            <a href="{{ route('deliveries.show', $d->id) }}" wire:navigate wire:key="dc-{{ $d->id }}" class="flex items-center justify-between gap-3 p-4">
                <div class="min-w-0">
                    <p class="font-medium text-ink">Aviz {{ $d->number }} <span class="font-normal text-ink-muted">· {{ $d->supplier?->name }}</span></p>
                    <p class="truncate text-sm text-ink-muted">{{ Format::date($d->delivery_date) }}{{ $showSite ? ' · '.$d->site?->name : '' }} · {{ $d->lines_count }} linii</p>
                </div>
                @if ($d->attachment_path)<x-icon name="camera" class="size-5 shrink-0 text-ink-muted" />@endif
            </a>
        @endforeach
    </x-slot:cards>
</x-data-table>
