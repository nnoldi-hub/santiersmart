@use('App\Shared\Support\Format')
<div>
    <div class="mb-5 sm:mb-6">
        <a href="{{ route('products.index') }}" wire:navigate class="text-sm font-medium text-ink-muted hover:text-ink">← Materiale</a>
        <h1 class="mt-1 text-xl font-semibold tracking-tight sm:text-2xl">Import materiale din Excel</h1>
        <p class="mt-1 text-sm text-ink-muted">Materialele cu același cod (sau aceeași denumire) se actualizează, cele noi se adaugă.</p>
    </div>

    @if ($step === 1)
        <form wire:submit="analyze" class="max-w-2xl">
            <x-card>
                <x-file-upload wire:model="file" label="Alege fișierul Excel" accept=".xlsx,.xls,.csv" hint="Coloane recunoscute: Cod, Denumire, Categorie, UM, Preț, Specificații" />
                <div wire:loading wire:target="file" class="mt-2 text-sm text-ink-muted">Se încarcă fișierul…</div>
                <p class="mt-4 text-sm text-ink-muted">Sfat: exportă întâi lista actuală („Export Excel”), modific-o și importă-o înapoi.</p>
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
                            <label class="block text-sm font-medium text-ink" for="pm-{{ $field }}">{{ $label }} @if ($field === 'name')<span class="text-red-500">*</span>@endif</label>
                            <select id="pm-{{ $field }}" wire:model="mapping.{{ $field }}" @class(['form-control', 'form-control-error' => $errors->has("mapping.$field")])>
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
                <x-button type="submit" wire:loading.attr="disabled" wire:target="buildPreview">Verifică</x-button>
            </div>
        </form>
    @endif

    @if ($step === 3)
        <div class="space-y-5">
            <div class="grid grid-cols-3 gap-3">
                <x-stat-card label="Materiale noi" :value="$counts['new']" icon="plus" tone="brand" />
                <x-stat-card label="De actualizat" :value="$counts['update']" icon="pencil" tone="green" />
                <x-stat-card label="Rânduri cu erori" :value="$counts['error']" icon="warning" :tone="$counts['error'] ? 'red' : 'neutral'" hint="fără denumire" />
            </div>

            <label class="flex items-center gap-2 text-sm">
                <input type="checkbox" wire:model="updatePrices" class="size-4 rounded border-gray-300 text-brand-600 focus:ring-brand-500">
                Actualizează și prețurile de referință
            </label>

            <x-data-table :empty="empty($preview)">
                <x-slot:head><th>Rând</th><th>Cod</th><th>Denumire</th><th>Categorie</th><th>UM</th><th class="text-right">Preț</th><th>Status</th></x-slot:head>
                @foreach (array_slice($preview, 0, 300) as $item)
                    <tr wire:key="pi-{{ $item['row'] }}" @class(['bg-red-50/50' => $item['status'] === 'error'])>
                        <td class="text-ink-muted">{{ $item['row'] }}</td>
                        <td class="text-ink-muted">{{ $item['code'] ?? '—' }}</td>
                        <td class="font-medium">{{ $item['name'] ?? '—' }}</td>
                        <td class="text-ink-muted">{{ $item['category'] ?? '—' }}</td>
                        <td>{{ $item['unit'] }}@if ($item['unit_note'])<p class="text-xs text-amber-700">{{ $item['unit_note'] }}</p>@endif</td>
                        <td class="text-right tabular-nums">{{ $item['reference_price'] !== null ? Format::money($item['reference_price'], false) : '—' }}</td>
                        <td>
                            @if ($item['status'] === 'new')<x-status-badge color="brand" dot>Nou</x-status-badge>
                            @elseif ($item['status'] === 'update')<x-status-badge color="green" dot>Actualizare</x-status-badge>
                            @else<x-status-badge color="red" dot>Fără denumire</x-status-badge>@endif
                        </td>
                    </tr>
                @endforeach
                <x-slot:cards>
                    @foreach (array_slice($preview, 0, 300) as $item)
                        <div wire:key="pic-{{ $item['row'] }}" class="p-4">
                            <p class="font-medium">{{ $item['name'] ?? '—' }}</p>
                            <p class="text-sm text-ink-muted">{{ collect([$item['code'], $item['unit'], $item['status'] === 'new' ? 'nou' : ($item['status'] === 'update' ? 'actualizare' : 'eroare')])->filter()->implode(' · ') }}</p>
                        </div>
                    @endforeach
                </x-slot:cards>
            </x-data-table>
            @if (count($preview) > 300)<p class="text-sm text-ink-muted">Se afișează primele 300 de rânduri din {{ count($preview) }}; se importă toate.</p>@endif

            <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                <x-button variant="secondary" wire:click="$set('step', 2)">Înapoi la coloane</x-button>
                <x-button icon="check" wire:click="import" wire:loading.attr="disabled" wire:target="import">Importă ({{ $counts['new'] + $counts['update'] }})</x-button>
            </div>
        </div>
    @endif
</div>
