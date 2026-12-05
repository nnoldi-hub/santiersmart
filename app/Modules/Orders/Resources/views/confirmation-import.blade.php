@use('App\Shared\Support\Format')
@use('App\Modules\Suppliers\Matching\MatchResult')
<div>
    <div class="mb-5 sm:mb-6">
        <a href="{{ route('orders.show', $order->id) }}" wire:navigate class="text-sm font-medium text-ink-muted hover:text-ink">← Comanda {{ $order->number }}</a>
        <h1 class="mt-1 text-xl font-semibold tracking-tight sm:text-2xl">Import confirmare {{ $order->supplier?->name }}</h1>
        <p class="mt-1 text-sm text-ink-muted">Încarcă fișierul primit de la furnizor (cod / EAN / denumire, cantitate confirmată, termen). Liniile se potrivesc automat cu comanda.</p>
    </div>

    <ol class="mb-5 flex items-center gap-2 text-sm">
        @foreach ([1 => 'Fișier', 2 => 'Coloane', 3 => 'Potrivire'] as $n => $label)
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
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <x-input label="Data primirii confirmării" type="date" wire:model="received_on" />
                </div>
                <div class="mt-4">
                    @if ($inboxName)
                        <p class="mb-2 rounded-lg bg-green-50 px-3 py-2 text-sm text-green-800">✓ Fișier primit pe email: <strong>{{ $inboxName }}</strong> – e deja încărcat, apasă „Continuă”.</p>
                    @endif
                    <x-file-upload wire:model="file" label="Alege fișierul de confirmare" accept=".xlsx,.xls,.csv" hint="Excel (.xlsx, .xls) sau CSV · prima foaie" />
                    <div wire:loading wire:target="file" class="mt-2 text-sm text-ink-muted">Se încarcă fișierul…</div>
                </div>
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
                            <label class="block text-sm font-medium text-ink" for="cm-{{ $field }}">{{ $label }}</label>
                            <select id="cm-{{ $field }}" wire:model="mapping.{{ $field }}" @class(['form-control', 'form-control-error' => $errors->has("mapping.$field")])>
                                <option value="">— nu există —</option>
                                @foreach ($headers as $index => $header)<option value="{{ $index }}">{{ $header }}</option>@endforeach
                            </select>
                            @error("mapping.$field") <p class="text-sm text-red-600">{{ $message }}</p> @enderror
                        </div>
                    @endforeach
                </div>
                <p class="mt-4 text-sm text-ink-muted">Dacă fișierul are doar cod și termen, liniile se consideră confirmate integral, cu termenul din fișier.</p>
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
                <x-button type="submit" wire:loading.attr="disabled" wire:target="buildPreview">Potrivește liniile</x-button>
            </div>
        </form>
    @endif

    @if ($step === 3)
        <div class="space-y-5">
            <div class="grid grid-cols-3 gap-3">
                <x-stat-card label="Potrivite automat" :value="$counts['match']" icon="check-circle" tone="green" />
                <x-stat-card label="De verificat" :value="$counts['review']" icon="warning" :tone="$counts['review'] ? 'amber' : 'neutral'" hint="alege linia corectă" />
                <x-stat-card label="Se aplică" :value="$counts['chosen']" icon="check" tone="brand" />
            </div>

            <x-card :padding="false">
                <div class="divide-y divide-line">
                    @foreach ($preview as $index => $item)
                        <div wire:key="cr-{{ $item['row'] }}" @class(['grid gap-3 p-4 sm:px-5 lg:grid-cols-12 lg:items-center', 'bg-amber-50/40' => $item['status'] === 'review'])>
                            <div class="lg:col-span-5">
                                <p class="font-medium text-ink">{{ $item['name'] ?? $item['code'] ?? $item['ean'] }}</p>
                                <p class="text-xs text-ink-muted">
                                    rândul {{ $item['row'] }}
                                    @if ($item['code']) · cod {{ $item['code'] }} @endif
                                    @if ($item['ean']) · EAN {{ $item['ean'] }} @endif
                                </p>
                                @if ($item['message'])<p class="mt-1 text-xs text-ink-muted">{{ $item['message'] }}</p>@endif
                            </div>
                            <div class="text-sm lg:col-span-2">
                                <span class="font-medium tabular-nums">{{ $item['quantity'] !== null ? Format::qty($item['quantity']) : 'integral' }}</span>
                                <span class="text-ink-muted">· {{ $item['delivery_date'] ? \Carbon\Carbon::parse($item['delivery_date'])->format('d.m.Y') : 'fără termen' }}</span>
                            </div>
                            <div class="lg:col-span-5">
                                <div class="flex items-center gap-2">
                                    <select wire:model.live="choices.{{ $index }}" class="form-control">
                                        <option value="">— ignoră rândul —</option>
                                        @foreach ($item['candidates'] as $c)<option value="{{ $c['id'] }}">{{ $c['label'] }}</option>@endforeach
                                    </select>
                                    @if ($item['status'] === 'match')
                                        <x-status-badge color="green" class="shrink-0">{{ MatchResult::methodLabel($item['method']) }}</x-status-badge>
                                    @elseif ($item['method'])
                                        <x-status-badge color="amber" class="shrink-0">{{ MatchResult::methodLabel($item['method']) }} {{ round($item['score'] * 100) }}%</x-status-badge>
                                    @else
                                        <x-status-badge color="gray" class="shrink-0">negăsit</x-status-badge>
                                    @endif
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </x-card>

            <p class="text-sm text-ink-muted">Alegerile făcute manual se salvează în catalogul furnizorului: la următoarea confirmare aceste produse se potrivesc automat.</p>

            <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                <x-button variant="secondary" wire:click="back">Înapoi la coloane</x-button>
                <x-button icon="check" wire:click="apply" wire:loading.attr="disabled" wire:target="apply" :disabled="$counts['chosen'] === 0">
                    Aplică confirmarea ({{ $counts['chosen'] }} {{ $counts['chosen'] === 1 ? 'rând' : 'rânduri' }})
                </x-button>
            </div>
        </div>
    @endif
</div>
