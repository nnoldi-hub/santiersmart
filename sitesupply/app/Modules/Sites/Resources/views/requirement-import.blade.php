@use('App\Shared\Support\Format')
<div>
    <div class="mb-5 sm:mb-6">
        <a href="{{ route('sites.show', $site->id) }}" wire:navigate class="text-sm font-medium text-ink-muted hover:text-ink">← {{ $site->name }}</a>
        <h1 class="mt-1 text-xl font-semibold tracking-tight sm:text-2xl">Import necesar de materiale</h1>
        <p class="mt-1 text-sm text-ink-muted">Încarcă lista de cantități (din deviz sau propria listă). Materialele noi se adaugă în catalog.</p>
    </div>

    <ol class="mb-5 flex items-center gap-2 text-sm">
        @foreach ([1 => 'Fișier', 2 => 'Coloane', 3 => 'Verificare'] as $n => $label)
            <li class="flex items-center gap-2">
                <span @class(['flex size-7 items-center justify-center rounded-full text-xs font-semibold',
                              'bg-brand-600 text-white' => $step === $n, 'bg-green-100 text-green-700' => $step > $n, 'bg-gray-100 text-ink-muted' => $step < $n])>
                    @if ($step > $n)<x-icon name="check" class="size-4" />@else{{ $n }}@endif
                </span>
                <span @class(['font-medium', 'text-ink' => $step >= $n, 'text-ink-muted' => $step < $n])>{{ $label }}</span>
                @if ($n < 3)<span class="mx-1 h-px w-6 bg-line sm:w-10"></span>@endif
            </li>
        @endforeach
    </ol>

    @if ($step === 1)
        <form wire:submit="analyze" class="max-w-2xl">
            <x-card>
                <x-file-upload wire:model="file" label="Alege fișierul Excel cu necesarul" accept=".xlsx,.xls,.csv" hint="Excel (.xlsx, .xls) sau CSV · prima foaie · coloane: Cod, Denumire, Cantitate, UM, Necesar până la" />
                <div wire:loading wire:target="file" class="mt-2 text-sm text-ink-muted">Se încarcă fișierul…</div>
                <p class="mt-4 text-sm text-ink-muted">Poți folosi același <a href="{{ route('orders.template') }}" class="font-medium text-brand-700 hover:underline">model Excel</a> ca la comenzi (coloana de preț se ignoră).</p>
                <x-slot:footer>
                    <x-button type="submit" wire:loading.attr="disabled" wire:target="analyze" class="w-full sm:w-auto">Continuă</x-button>
                </x-slot:footer>
            </x-card>
        </form>
    @endif

    @if ($step === 2)
        <form wire:submit="buildPreview" class="space-y-5">
            <x-card title="Ce conține fiecare coloană?" :description="$originalName.' · '.$totalRows.' rânduri'">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($fields as $field => $label)
                        <div class="space-y-1.5">
                            <label class="block text-sm font-medium text-ink" for="rm-{{ $field }}">{{ $label }} @if ($field === 'quantity')<span class="text-red-500">*</span>@endif</label>
                            <select id="rm-{{ $field }}" wire:model="mapping.{{ $field }}" @class(['form-control', 'form-control-error' => $errors->has("mapping.$field")])>
                                <option value="">— nu există —</option>
                                @foreach ($headers as $index => $header)<option value="{{ $index }}">{{ $header }}</option>@endforeach
                            </select>
                            @error("mapping.$field") <p class="text-sm text-red-600">{{ $message }}</p> @enderror
                        </div>
                    @endforeach
                </div>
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

    @if ($step === 3)
        <div class="space-y-5">
            <div class="grid grid-cols-3 gap-3">
                <x-stat-card label="Materiale găsite" :value="$counts['match']" icon="check-circle" tone="green" />
                <x-stat-card label="Materiale noi" :value="$counts['new']" icon="plus" tone="brand" hint="se adaugă în catalog" />
                <x-stat-card label="Rânduri cu erori" :value="$counts['error']" icon="warning" :tone="$counts['error'] ? 'red' : 'neutral'" hint="nu se importă" />
            </div>

            @if ($existing > 0)
                <x-card title="Șantierul are deja {{ $existing }} materiale în necesar">
                    <div class="space-y-2 text-sm">
                        <label class="flex items-start gap-3">
                            <input type="radio" wire:model="mode" value="inlocuieste" class="mt-0.5 size-4 text-brand-600 focus:ring-brand-500">
                            <span><strong>Înlocuiește cantitățile</strong> – pentru materialele din fișier, necesarul devine cantitatea din fișier (ex. deviz actualizat).</span>
                        </label>
                        <label class="flex items-start gap-3">
                            <input type="radio" wire:model="mode" value="adauga" class="mt-0.5 size-4 text-brand-600 focus:ring-brand-500">
                            <span><strong>Adaugă la necesar</strong> – cantitățile din fișier se adună la cele existente (ex. lucrări suplimentare).</span>
                        </label>
                    </div>
                </x-card>
            @endif

            <x-data-table :empty="empty($preview)" empty-title="Niciun rând de importat">
                <x-slot:head><th>Rând</th><th>Material</th><th class="text-right">Cantitate</th><th>UM</th><th>Necesar până la</th><th>Status</th></x-slot:head>
                @foreach ($preview as $item)
                    <tr wire:key="rp-{{ $item['row'] }}" @class(['bg-red-50/50' => $item['status'] === 'error'])>
                        <td class="text-ink-muted">{{ $item['row'] }}</td>
                        <td><p class="font-medium text-ink">{{ $item['name'] ?? '—' }}</p>@if ($item['code'])<p class="text-xs text-ink-muted">{{ $item['code'] }}</p>@endif</td>
                        <td class="text-right tabular-nums">{{ $item['quantity'] !== null ? Format::qty($item['quantity']) : '—' }}</td>
                        <td>{{ $item['unit'] }}</td>
                        <td class="text-ink-muted">{{ $item['needed_by'] ? \Carbon\Carbon::parse($item['needed_by'])->format('d.m.Y') : '—' }}</td>
                        <td>
                            @if ($item['status'] === 'match') <x-status-badge color="green" dot>Găsit</x-status-badge>
                            @elseif ($item['status'] === 'new') <x-status-badge color="brand" dot>Material nou</x-status-badge>
                            @else <x-status-badge color="red" dot>Eroare</x-status-badge>
                            @endif
                            @if ($item['message'])<p class="mt-1 text-xs text-ink-muted">{{ $item['message'] }}</p>@endif
                        </td>
                    </tr>
                @endforeach
                <x-slot:cards>
                    @foreach ($preview as $item)
                        <div wire:key="rpc-{{ $item['row'] }}" @class(['p-4', 'bg-red-50/50' => $item['status'] === 'error'])>
                            <p class="font-medium text-ink">{{ $item['name'] ?? $item['code'] ?? '—' }}</p>
                            <p class="text-sm text-ink-muted">{{ $item['quantity'] !== null ? Format::qty($item['quantity']) : '—' }} {{ $item['unit'] }} · {{ $item['status'] === 'error' ? $item['message'] : ($item['status'] === 'new' ? 'material nou' : 'găsit') }}</p>
                        </div>
                    @endforeach
                </x-slot:cards>
            </x-data-table>

            <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                <x-button variant="secondary" wire:click="$set('step', 2)">Înapoi la coloane</x-button>
                @if ($counts['match'] + $counts['new'] > 0)
                    <x-button icon="check" wire:click="import" wire:loading.attr="disabled" wire:target="import">Salvează necesarul ({{ $counts['match'] + $counts['new'] }} materiale)</x-button>
                @endif
            </div>
        </div>
    @endif
</div>
