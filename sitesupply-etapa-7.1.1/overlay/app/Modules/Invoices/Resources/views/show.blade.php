@use('App\Shared\Support\Format')
@use('App\Modules\Invoices\Models\InvoiceLine')
@use('App\Modules\Suppliers\Matching\MatchResult')
<div>
    <div class="mb-5 flex flex-col gap-4 sm:mb-6 lg:flex-row lg:items-end lg:justify-between">
        <div class="min-w-0">
            <a href="{{ route('invoices.index') }}" wire:navigate class="text-sm font-medium text-ink-muted hover:text-ink">← Facturi</a>
            <div class="mt-1 flex flex-wrap items-center gap-2">
                <h1 class="text-xl font-semibold tracking-tight sm:text-2xl">{{ $invoice->isCreditNote() ? 'Storno' : 'Factura' }} {{ $invoice->number }}</h1>
                <x-status-badge :color="$invoice->status->color()" dot>{{ $invoice->status->label() }}</x-status-badge>
            </div>
            <p class="mt-1 text-sm text-ink-muted">
                {{ $invoice->supplier?->name ?? $invoice->supplier_name }}@if ($invoice->supplier_cui) · CUI {{ $invoice->supplier_cui }}@endif
                · emisă {{ Format::date($invoice->issue_date) }}@if ($invoice->due_date) · scadentă {{ Format::date($invoice->due_date) }}@endif
            </p>
        </div>
        <div class="flex flex-wrap gap-2">
            @if ($invoice->order)
                <x-button variant="secondary" icon="document" :href="route('orders.show', $invoice->order->id)" wire:navigate>Comanda {{ $invoice->order->number }}</x-button>
            @endif
            @if ($invoice->file_path)
                <x-button variant="secondary" icon="download" :href="route('invoices.file', $invoice->id)">XML</x-button>
            @endif
            @can('manage-invoices')
                <x-button variant="ghost" class="text-red-600" wire:click="delete" wire:confirm="Ștergi factura {{ $invoice->number }} din aplicație?">Șterge</x-button>
            @endcan
        </div>
    </div>

    <div class="grid grid-cols-2 gap-3 xl:grid-cols-4">
        <x-stat-card label="Total factură" :value="Format::money($invoice->total)" icon="document" tone="brand" :hint="'fără TVA '.Format::money($invoice->total_net)" />
        <x-stat-card label="Linii potrivite" :value="$matched.' / '.$invoice->lines->count()" icon="check-circle" :tone="$matched === $invoice->lines->count() ? 'green' : 'amber'" />
        <x-stat-card label="Diferențe" :value="$invoice->issues_count" icon="warning" :tone="$invoice->issues_count ? 'red' : 'green'" />
        <x-stat-card label="Comandă (pe factură)" :value="$invoice->order_reference ?: '—'" icon="truck" />
    </div>

    <div class="mt-5">
        <x-data-table :empty="$invoice->lines->isEmpty()">
            <x-slot:head>
                <th>Pe factură</th>
                <th class="text-right">Facturat</th>
                <th>Linie de comandă</th>
                <th class="text-right">Comandat</th>
                <th class="text-right">Recepționat</th>
                <th class="text-right">Facturat total</th>
                <th>Verificare</th>
            </x-slot:head>

            @foreach ($invoice->lines as $line)
                @php $ol = $line->orderLine; $issues = $line->issues ?? []; @endphp
                <tr wire:key="il-{{ $line->id }}" @class(['align-top', 'bg-red-50/40' => $issues])>
                    <td>
                        <p class="font-medium text-ink">{{ $line->description }}</p>
                        <p class="text-xs text-ink-muted">
                            {{ collect([$line->supplier_code ? 'cod '.$line->supplier_code : null, $line->ean ? 'EAN '.$line->ean : null])->filter()->implode(' · ') }}
                            @if ($line->unit_price !== null) · {{ Format::money($line->unit_price, false) }} lei/{{ $line->unitLabel() }}@endif
                        </p>
                    </td>
                    <td class="whitespace-nowrap text-right tabular-nums">
                        {{ Format::qty($line->quantity) }} <span class="text-ink-muted">{{ $line->unitLabel() }}</span>
                        @if ($ol && $line->matched_quantity !== null && abs((float) $line->matched_quantity - (float) $line->quantity) > 0.001)
                            <p class="text-xs text-ink-muted">= {{ Format::qty($line->matched_quantity) }} {{ $ol->unit->label() }}</p>
                        @endif
                    </td>
                    <td class="min-w-56">
                        @if ($ol)
                            <p class="text-sm font-medium">{{ $ol->product?->name }}</p>
                            <p class="text-xs text-ink-muted">
                                <a href="{{ route('orders.show', $ol->order_id) }}" wire:navigate class="text-brand-700 hover:underline">{{ $ol->order?->number }}</a>
                                · {{ $ol->order?->site?->name }}
                                · {{ MatchResult::methodLabel($line->match_method) }}
                                @if ($ol->unit_price !== null) · comandat la {{ Format::money($ol->unit_price, false) }} lei @endif
                            </p>
                        @endif
                        @can('manage-invoices')
                            <select wire:model.live="assign.{{ $line->id }}" class="form-control mt-1 py-1.5 text-xs">
                                <option value="">{{ $ol ? 'Schimbă linia de comandă…' : 'Alege linia de comandă…' }}</option>
                                @foreach ($candidates as $c)
                                    <option value="{{ $c->id }}">{{ $c->order?->number }} · {{ $c->product?->name }} ({{ Format::qty($c->quantity) }} {{ $c->unit->label() }})</option>
                                @endforeach
                            </select>
                        @endcan
                    </td>
                    <td class="whitespace-nowrap text-right tabular-nums">{{ $ol ? Format::qty($ol->quantity) : '—' }}</td>
                    <td class="whitespace-nowrap text-right tabular-nums">{{ $ol ? Format::qty($ol->deliveredQuantity()) : '—' }}</td>
                    <td @class(['whitespace-nowrap text-right tabular-nums font-semibold', 'text-red-600' => in_array(InvoiceLine::ISSUE_OVER_RECEIVED, $issues, true)])>
                        {{ $ol ? Format::qty($invoiced[$ol->id] ?? 0) : '—' }}
                    </td>
                    <td>
                        @forelse ($issues as $issue)
                            <p class="text-xs font-medium text-red-700">• {{ InvoiceLine::issueLabel($issue) }}</p>
                        @empty
                            <x-status-badge color="green" dot>Corespunde</x-status-badge>
                        @endforelse
                    </td>
                </tr>
            @endforeach

            <x-slot:cards>
                @foreach ($invoice->lines as $line)
                    @php $ol = $line->orderLine; $issues = $line->issues ?? []; @endphp
                    <div wire:key="ilc-{{ $line->id }}" @class(['p-4', 'bg-red-50/40' => $issues])>
                        <p class="font-medium text-ink">{{ $line->description }}</p>
                        <p class="text-xs text-ink-muted">{{ $ol ? $ol->order?->number.' · '.$ol->product?->name : 'nepotrivită' }}</p>
                        <dl class="mt-2 grid grid-cols-3 gap-2 text-center text-xs">
                            <div class="rounded-lg bg-gray-50 p-2"><dt class="text-ink-muted">Comandat</dt><dd class="font-semibold">{{ $ol ? Format::qty($ol->quantity) : '—' }}</dd></div>
                            <div class="rounded-lg bg-gray-50 p-2"><dt class="text-ink-muted">Recepționat</dt><dd class="font-semibold">{{ $ol ? Format::qty($ol->deliveredQuantity()) : '—' }}</dd></div>
                            <div class="rounded-lg bg-gray-50 p-2"><dt class="text-ink-muted">Facturat</dt><dd class="font-semibold">{{ $ol ? Format::qty($invoiced[$ol->id] ?? 0) : Format::qty($line->quantity) }}</dd></div>
                        </dl>
                        @foreach ($issues as $issue)<p class="mt-1 text-xs font-medium text-red-700">• {{ InvoiceLine::issueLabel($issue) }}</p>@endforeach
                        @can('manage-invoices')
                            <select wire:model.live="assign.{{ $line->id }}" class="form-control mt-2 text-sm">
                                <option value="">{{ $ol ? 'Schimbă linia de comandă…' : 'Alege linia de comandă…' }}</option>
                                @foreach ($candidates as $c)<option value="{{ $c->id }}">{{ $c->order?->number }} · {{ $c->product?->name }}</option>@endforeach
                            </select>
                        @endcan
                    </div>
                @endforeach
            </x-slot:cards>
        </x-data-table>
    </div>

    <p class="mt-3 text-xs text-ink-muted">
        <strong>Facturat total</strong> = toate facturile pe acea linie de comandă (stornourile se scad). Se compară cu ce s-a recepționat din avize și cu ce s-a comandat; prețul se compară cu cel din comandă (toleranță 2%).
    </p>
</div>
