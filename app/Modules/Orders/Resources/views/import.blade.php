@use('App\Shared\Support\Format')
<div>
    <div class="mb-5 sm:mb-6">
        <a href="{{ route('orders.index') }}" wire:navigate class="text-sm font-medium text-ink-muted hover:text-ink">← Comenzi</a>
        <h1 class="mt-1 text-xl font-semibold tracking-tight sm:text-2xl">Import comandă din Excel</h1>
        <p class="mt-1 text-sm text-ink-muted">Încarcă Excel-ul comenzii; aplicația recunoaște coloanele și creează comanda cu toate liniile.</p>
    </div>

    {{-- Pași --}}
    <ol class="mb-5 flex items-center gap-2 text-sm">
        @foreach ([1 => 'Fișier', 2 => 'Coloane', 3 => 'Verificare'] as $n => $label)
            <li class="flex items-center gap-2">
                <span @class(['flex size-7 items-center justify-center rounded-full text-xs font-semibold',
                              'bg-brand-600 text-white' => $step === $n,
                              'bg-green-100 text-green-700' => $step > $n,
                              'bg-gray-100 text-ink-muted' => $step < $n])>
                    @if ($step > $n)<x-icon name="check" class="size-4" />@else{{ $n }}@endif
                </span>
                <span @class(['font-medium', 'text-ink' => $step >= $n, 'text-ink-muted' => $step < $n])>{{ $label }}</span>
                @if ($n < 3)<span class="mx-1 h-px w-6 bg-line sm:w-10"></span>@endif
            </li>
        @endforeach
    </ol>

    {{-- ============ PASUL 1 ============ --}}
    @if ($step === 1)
        <form wire:submit="analyze" class="max-w-3xl">
            <x-card>
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <x-select label="Șantier" wire:model="site_id" :options="$sites" placeholder="Alege șantierul" />
                    <x-select label="Furnizor" wire:model="supplier_id" :options="$suppliers" placeholder="Alege furnizorul" />
                    <x-input label="Data comenzii" type="date" wire:model="order_date" />
                </div>
                <div class="mt-4 sm:w-1/2">
                    <x-select label="Etapă / lucrare (opțional)" wire:model="work_phase_id" :options="\App\Modules\Reporting\Models\WorkPhase::options()" placeholder="— după secțiunile din fișier —"
                              hint="Titlurile de secțiune din Excel (ex. ELECTRICE, CANALIZARE) se potrivesc automat cu etapele; aici alegi etapa pentru restul liniilor." />
                </div>

                <div class="mt-4">
                    @if ($inboxName)
                        <p class="mb-2 rounded-lg bg-green-50 px-3 py-2 text-sm text-green-800">✓ Fișier primit pe email: <strong>{{ $inboxName }}</strong> – e deja încărcat, apasă „Continuă”.</p>
                    @endif
                    <x-file-upload wire:model="file" label="Alege fișierul Excel" accept=".xlsx,.xls,.csv" hint="Excel (.xlsx, .xls) sau CSV · maxim 10 MB · prima foaie" />
                    <div wire:loading wire:target="file" class="mt-2 text-sm text-ink-muted">Se încarcă fișierul…</div>
                </div>

                <p class="mt-4 text-sm text-ink-muted">
                    Nu ai un format anume? <a href="{{ route('orders.template') }}" class="font-medium text-brand-700 hover:underline">Descarcă modelul Excel</a>
                    (coloane: Cod, Denumire, Cantitate, UM, Preț unitar, Data necesară).
                </p>

                <x-slot:footer>
                    <x-button type="submit" wire:loading.attr="disabled" wire:target="analyze" class="w-full sm:w-auto">
                        <span wire:loading.remove wire:target="analyze">Continuă</span>
                        <span wire:loading wire:target="analyze">Se citește fișierul…</span>
                    </x-button>
                </x-slot:footer>
            </x-card>
        </form>
    @endif

    {{-- ============ PASUL 2 ============ --}}
    @if ($step === 2)
        <form wire:submit="buildPreview" class="space-y-5">
            <x-card title="Ce conține fiecare coloană?" :description="$originalName.' · '.$totalRows.' rânduri'.($totalRows > count($rows) ? ' (se importă primele '.count($rows).')' : '')">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    @foreach ($fields as $field => $label)
                        <div class="space-y-1.5">
                            <label class="block text-sm font-medium text-ink" for="map-{{ $field }}">
                                {{ $label }} @if ($field === 'quantity')<span class="text-red-500">*</span>@endif
                            </label>
                            <select id="map-{{ $field }}" wire:model="mapping.{{ $field }}" @class(['form-control', 'form-control-error' => $errors->has("mapping.$field")])>
                                <option value="">— nu există —</option>
                                @foreach ($headers as $index => $header)
                                    <option value="{{ $index }}">{{ $header }}</option>
                                @endforeach
                            </select>
                            @error("mapping.$field") <p class="text-sm text-red-600">{{ $message }}</p> @enderror
                        </div>
                    @endforeach
                </div>
                <p class="mt-4 text-sm text-ink-muted">Am completat automat ce am recunoscut. Produsele se potrivesc după cod, apoi după denumire; cele negăsite se adaugă în catalog.</p>
            </x-card>

            <x-card title="Primele rânduri din fișier" :padding="false">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-line text-sm">
                        <thead class="bg-gray-50/80 text-left text-xs font-medium uppercase tracking-wide text-ink-muted">
                            <tr>@foreach ($headers as $header)<th class="whitespace-nowrap px-4 py-2.5">{{ $header }}</th>@endforeach</tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            @foreach ($sampleRows as $row)
                                <tr>@foreach ($row as $cell)<td class="whitespace-nowrap px-4 py-2.5">{{ is_float($cell) ? Format::qty($cell) : $cell }}</td>@endforeach</tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-card>

            <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                <x-button variant="secondary" wire:click="restart">Alt fișier</x-button>
                <x-button type="submit" wire:loading.attr="disabled" wire:target="buildPreview">Verifică liniile</x-button>
            </div>
        </form>
    @endif

    {{-- ============ PASUL 3 ============ --}}
    @if ($step === 3)
        <div class="space-y-5">
            <div class="grid grid-cols-3 gap-3">
                <x-stat-card label="Produse găsite" :value="$counts['match']" icon="check-circle" tone="green" />
                <x-stat-card label="Produse noi" :value="$counts['new']" icon="plus" tone="brand" hint="se adaugă în catalog" />
                <x-stat-card label="Rânduri cu erori" :value="$counts['error']" icon="warning" :tone="$counts['error'] ? 'red' : 'neutral'" hint="nu se importă" />
            </div>

            <x-data-table :empty="empty($preview)" empty-title="Niciun rând de importat">
                <x-slot:head>
                    <th>Rând</th><th>Produs</th><th class="text-right">Cantitate</th><th>UM</th><th class="text-right">Preț</th><th>Necesar</th><th>Status</th>
                </x-slot:head>
                @foreach ($preview as $item)
                    <tr wire:key="pv-{{ $item['row'] }}" @class(['bg-red-50/50' => $item['status'] === 'error'])>
                        <td class="text-ink-muted">{{ $item['row'] }}</td>
                        <td>
                            <p class="font-medium text-ink">{{ $item['name'] ?? '—' }}</p>
                            @if ($item['code'])<p class="text-xs text-ink-muted">{{ $item['code'] }}</p>@endif
                        </td>
                        <td class="text-right tabular-nums">{{ $item['quantity'] !== null ? Format::qty($item['quantity']) : '—' }}</td>
                        <td>{{ $item['unit'] }}</td>
                        <td class="text-right tabular-nums text-ink-muted">{{ $item['unit_price'] !== null ? Format::money($item['unit_price'], false) : '—' }}</td>
                        <td class="whitespace-nowrap text-ink-muted">{{ $item['needed_by'] ? \Carbon\Carbon::parse($item['needed_by'])->format('d.m.Y') : '—' }}</td>
                        <td>
                            @if ($item['status'] === 'match') <x-status-badge color="green" dot>Găsit</x-status-badge>
                            @elseif ($item['status'] === 'new') <x-status-badge color="brand" dot>Produs nou</x-status-badge>
                            @else <x-status-badge color="red" dot>Eroare</x-status-badge>
                            @endif
                            @if ($item['message'])<p class="mt-1 text-xs text-ink-muted">{{ $item['message'] }}</p>@endif
                        </td>
                    </tr>
                @endforeach
                <x-slot:cards>
                    @foreach ($preview as $item)
                        <div wire:key="pvc-{{ $item['row'] }}" @class(['p-4', 'bg-red-50/50' => $item['status'] === 'error'])>
                            <div class="flex items-start justify-between gap-2">
                                <p class="font-medium text-ink">{{ $item['name'] ?? $item['code'] ?? '—' }}</p>
                                @if ($item['status'] === 'match') <x-status-badge color="green">Găsit</x-status-badge>
                                @elseif ($item['status'] === 'new') <x-status-badge color="brand">Nou</x-status-badge>
                                @else <x-status-badge color="red">Eroare</x-status-badge>
                                @endif
                            </div>
                            <p class="text-sm text-ink-muted">{{ $item['quantity'] !== null ? Format::qty($item['quantity']) : '—' }} {{ $item['unit'] }} · rândul {{ $item['row'] }}</p>
                            @if ($item['message'])<p class="mt-1 text-xs text-ink-muted">{{ $item['message'] }}</p>@endif
                        </div>
                    @endforeach
                </x-slot:cards>
            </x-data-table>

            <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                <x-button variant="secondary" wire:click="back">Înapoi la coloane</x-button>
                @if ($counts['match'] + $counts['new'] > 0)
                    <x-button variant="secondary" wire:click="import(false)" wire:loading.attr="disabled" wire:target="import">Creează ca ciornă</x-button>
                    <x-button icon="check" wire:click="import(true)" wire:loading.attr="disabled" wire:target="import">
                        Creează comanda ({{ $counts['match'] + $counts['new'] }} linii)
                    </x-button>
                @endif
            </div>
        </div>
    @endif
</div>
