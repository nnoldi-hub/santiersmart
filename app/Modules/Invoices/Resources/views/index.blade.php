@use('App\Shared\Support\Format')
<div>
    <x-page-header title="Facturi" subtitle="Încarcă facturile XML (e-Factura) și vezi ce s-a facturat față de ce s-a recepționat și comandat.">
        <x-slot:actions>
            @can('manage-invoices')
                <x-button icon="download" wire:click="openUpload">Încarcă facturi XML</x-button>
            @endcan
        </x-slot:actions>
    </x-page-header>

    @if ($withDifferences > 0)
        <button type="button" wire:click="$set('status', 'diferente')" class="mb-4 flex w-full items-center gap-3 rounded-xl border border-red-200 bg-red-50 p-3 text-left text-sm text-red-900">
            <x-icon name="warning" class="size-5 shrink-0" />
            <span><strong>{{ $withDifferences }}</strong> {{ $withDifferences === 1 ? 'factură are' : 'facturi au' }} diferențe față de recepții sau comenzi. Apasă ca să le vezi.</span>
        </button>
    @endif

    <x-data-table :empty="$invoices->isEmpty()" :paginator="$invoices" empty-title="Nicio factură" empty-text="Descarcă facturile din SPV (XML sau ZIP) și încarcă-le aici.">
        <x-slot:toolbar>
            <div class="relative flex-1">
                <x-icon name="search" class="pointer-events-none absolute left-3 top-1/2 size-5 -translate-y-1/2 text-gray-400" />
                <input type="search" wire:model.live.debounce.300ms="search" placeholder="Nr. factură, furnizor, nr. comandă" class="form-control pl-10">
            </div>
            <select wire:model.live="supplier" class="form-control sm:w-48">
                <option value="">Toți furnizorii</option>
                @foreach ($suppliers as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
            </select>
            <select wire:model.live="status" class="form-control sm:w-44">
                <option value="">Toate</option>
                @foreach ($statuses as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
            </select>
        </x-slot:toolbar>

        <x-slot:head>
            <th>Factură</th><th>Data</th><th>Furnizor</th><th>Comandă</th><th class="text-right">Total</th><th>Verificare</th>
        </x-slot:head>

        @foreach ($invoices as $inv)
            <tr wire:key="inv-{{ $inv->id }}" class="cursor-pointer hover:bg-gray-50" onclick="Livewire.navigate('{{ route('invoices.show', $inv->id) }}')">
                <td>
                    <a href="{{ route('invoices.show', $inv->id) }}" wire:navigate class="font-medium text-ink hover:text-brand-700">{{ $inv->number }}</a>
                    @if ($inv->isCreditNote())<x-status-badge color="amber" class="ml-1">storno</x-status-badge>@endif
                    <p class="text-xs text-ink-muted">{{ $inv->lines_count }} linii</p>
                </td>
                <td class="whitespace-nowrap text-ink-muted">{{ Format::date($inv->issue_date) }}</td>
                <td>{{ $inv->supplier?->name ?? $inv->supplier_name }}</td>
                <td class="whitespace-nowrap">{{ $inv->order?->number ?? ($inv->order_reference ?: '—') }}</td>
                <td class="whitespace-nowrap text-right tabular-nums">{{ Format::money($inv->total) }}</td>
                <td>
                    <x-status-badge :color="$inv->status->color()" dot>{{ $inv->status->label() }}</x-status-badge>
                    @if ($inv->issues_count)<p class="text-xs text-red-600">{{ $inv->issues_count }} {{ $inv->issues_count === 1 ? 'diferență' : 'diferențe' }}</p>@endif
                </td>
            </tr>
        @endforeach

        <x-slot:cards>
            @foreach ($invoices as $inv)
                <a href="{{ route('invoices.show', $inv->id) }}" wire:navigate wire:key="invc-{{ $inv->id }}" class="block p-4">
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <p class="font-medium text-ink">{{ $inv->number }} <span class="font-normal text-ink-muted">· {{ $inv->supplier?->name ?? $inv->supplier_name }}</span></p>
                            <p class="text-sm text-ink-muted">{{ Format::date($inv->issue_date) }} · {{ Format::money($inv->total) }}</p>
                        </div>
                        <x-status-badge :color="$inv->status->color()" dot>{{ $inv->status->label() }}</x-status-badge>
                    </div>
                </a>
            @endforeach
        </x-slot:cards>
    </x-data-table>

    @can('manage-invoices')
        <x-modal wire:model="showUpload" title="Încarcă facturi XML" max-width="xl">
            <form id="inv-upload" wire:submit="upload" class="space-y-4">
                <p class="text-sm text-ink-muted">Descarcă facturile din SPV / e-Factura și încarcă aici fișierele <strong>.xml</strong> sau arhivele <strong>.zip</strong> (poți alege mai multe deodată).</p>
                <label class="flex cursor-pointer flex-col items-center justify-center gap-2 rounded-xl border-2 border-dashed border-line bg-gray-50/60 px-4 py-6 text-center hover:border-brand-400">
                    <x-icon name="document" class="size-8 text-ink-muted" />
                    <span class="text-sm font-medium">Alege fișierele</span>
                    <span class="text-xs text-ink-muted">XML sau ZIP · maxim 50 de fișiere</span>
                    <input type="file" wire:model="files" multiple accept=".xml,.zip" class="sr-only">
                </label>
                <div wire:loading wire:target="files" class="text-sm text-ink-muted">Se încarcă fișierele…</div>
                @if (count($files))<p class="text-sm">{{ count($files) }} {{ count($files) === 1 ? 'fișier ales' : 'fișiere alese' }}</p>@endif
                @error('files') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
                @error('files.*') <p class="text-sm text-red-600">{{ $message }}</p> @enderror

                @if ($results)
                    <ul class="divide-y divide-line rounded-lg border border-line text-sm">
                        @foreach ($results as $r)
                            <li class="flex items-start gap-2 p-3">
                                <span class="{{ $r['ok'] ? 'text-green-600' : 'text-red-600' }}"><x-icon :name="$r['ok'] ? 'check-circle' : 'warning'" class="size-5" /></span>
                                <div class="min-w-0">
                                    <p class="truncate font-medium">{{ $r['file'] }}</p>
                                    <p class="text-ink-muted">
                                        {{ $r['message'] }}
                                        @if (! empty($r['invoice_id']))<a href="{{ route('invoices.show', $r['invoice_id']) }}" wire:navigate class="font-medium text-brand-700 hover:underline">Deschide</a>@endif
                                    </p>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </form>
            <x-slot:footer>
                <x-button variant="secondary" x-on:click="show = false">Închide</x-button>
                <x-button type="submit" form="inv-upload" wire:loading.attr="disabled" wire:target="upload,files">Încarcă</x-button>
            </x-slot:footer>
        </x-modal>
    @endcan
</div>
