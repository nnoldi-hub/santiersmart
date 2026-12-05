@use('App\Shared\Support\Format')
<div>
    <div class="mb-5 sm:mb-6">
        <a href="{{ $site_id ? route('sites.show', $site_id) : route('deliveries.index') }}" wire:navigate class="text-sm font-medium text-ink-muted hover:text-ink">← Înapoi</a>
        <h1 class="mt-1 text-xl font-semibold tracking-tight sm:text-2xl">Recepție nouă</h1>
        <p class="mt-1 text-sm text-ink-muted">
            Înregistrează marfa primită pe baza avizului de însoțire.
            <a href="{{ route('deliveries.capture', array_filter(['site' => $site_id])) }}" class="font-medium text-brand-700 hover:underline">Sau fotografiază avizul și îl citim automat.</a>
        </p>
    </div>

    <form wire:submit="save" class="space-y-5">
        <x-card title="Aviz">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div class="space-y-1.5">
                    <label class="block text-sm font-medium text-ink" for="f-site">Șantier</label>
                    <select id="f-site" wire:model.live="site_id" @class(['form-control', 'form-control-error' => $errors->has('site_id')])>
                        <option value="">Alege șantierul</option>
                        @foreach ($sites as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
                    </select>
                    @error('site_id') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
                </div>
                <div class="space-y-1.5">
                    <label class="block text-sm font-medium text-ink" for="f-supplier">Furnizor</label>
                    <select id="f-supplier" wire:model.live="supplier_id" @disabled(! $site_id) @class(['form-control', 'form-control-error' => $errors->has('supplier_id')])>
                        <option value="">{{ $site_id && empty($suppliers) ? 'Nicio comandă deschisă' : 'Alege furnizorul' }}</option>
                        @foreach ($suppliers as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
                    </select>
                    @error('supplier_id') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
                </div>
                <x-input label="Nr. aviz" wire:model="number" placeholder="ex. 4501234" required />
                <x-input label="Data recepției" type="date" wire:model="delivery_date" />
            </div>

            <div class="mt-4 grid grid-cols-1 gap-4 lg:grid-cols-2">
                <x-file-upload wire:model="attachment" label="Fotografiază avizul (opțional)" camera accept="image/*,application/pdf" hint="Poză sau PDF · maxim 10 MB" />
                <div class="space-y-1.5">
                    <label class="block text-sm font-medium text-ink" for="f-dnotes">Observații</label>
                    <textarea id="f-dnotes" wire:model="notes" rows="4" class="form-control" placeholder="Marfă deteriorată, lipsuri, cine a predat …"></textarea>
                </div>
            </div>
        </x-card>

        <x-card title="Cantități primite" :padding="false">
            <x-slot:actions>
                @if ($lines->isNotEmpty())
                    <x-button variant="ghost" size="sm" icon="check" wire:click="fillAll">Tot restul</x-button>
                @endif
            </x-slot:actions>

            @error('quantities') <p class="mx-4 mt-4 rounded-lg bg-red-50 p-3 text-sm text-red-700 sm:mx-5">{{ $message }}</p> @enderror

            @if (! $site_id || ! $supplier_id)
                <x-empty-state icon="truck" title="Alege șantierul și furnizorul" text="Apar aici liniile din comenzile deschise, cu cantitatea rămasă de livrat." />
            @elseif ($lines->isEmpty())
                <x-empty-state icon="inbox" title="Nicio comandă deschisă la acest furnizor" text="Dacă marfa a venit fără comandă în aplicație, adaug-o mai jos la „Marfă fără comandă”." />
            @else
                <div class="divide-y divide-line">
                    @foreach ($lines as $line)
                        @php $q = $quantities[$line->id] ?? ''; $qv = (float) str_replace(',', '.', $q); @endphp
                        <div wire:key="dl-{{ $line->id }}" class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:px-5">
                            <div class="min-w-0 flex-1">
                                <p class="font-medium text-ink">{{ $line->product?->name }}</p>
                                <p class="text-sm text-ink-muted">
                                    {{ $line->order?->number }} · comandat {{ Format::qty($line->quantity) }}, livrat {{ Format::qty($line->deliveredQuantity()) }}
                                    · <strong class="text-ink">rest {{ Format::qty($line->remainingQuantity()) }} {{ $line->unit->label() }}</strong>
                                </p>
                                @if ($qv > $line->remainingQuantity())
                                    <p class="mt-1 text-xs font-medium text-amber-700">Atenție: mai mult decât restul comandat (+{{ Format::qty($qv - $line->remainingQuantity()) }}).</p>
                                @endif
                            </div>
                            <div class="flex items-center gap-2">
                                <button type="button" wire:click="fillRemaining({{ $line->id }})" class="whitespace-nowrap rounded-lg border border-line px-3 py-2.5 text-sm font-medium text-ink-muted hover:bg-gray-50 hover:text-ink">= rest</button>
                                <div class="relative w-36">
                                    <input type="text" inputmode="decimal" wire:model.live.debounce.400ms="quantities.{{ $line->id }}" placeholder="0"
                                           @class(['form-control pr-14 text-right text-base font-medium', 'form-control-error' => $errors->has('quantities.'.$line->id)])>
                                    <span class="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 text-sm text-ink-muted">{{ $line->unit->label() }}</span>
                                </div>
                            </div>
                            @error('quantities.'.$line->id) <p class="text-sm text-red-600">{{ $message }}</p> @enderror
                        </div>
                    @endforeach
                </div>
            @endif
        </x-card>

        @if ($site_id && $supplier_id)
            @include('deliveries::partials.unordered')
        @endif

        <div class="sticky bottom-[calc(4rem+env(safe-area-inset-bottom))] z-20 -mx-4 border-t border-line bg-canvas/95 px-4 py-3 backdrop-blur sm:static sm:mx-0 sm:border-0 sm:bg-transparent sm:p-0">
            <div class="flex items-center justify-between gap-3 sm:justify-end">
                <span class="text-sm text-ink-muted">{{ $filledCount }} {{ $filledCount === 1 ? 'linie completată' : 'linii completate' }}</span>
                <x-button type="submit" size="lg" icon="check" wire:loading.attr="disabled" wire:target="save" :disabled="$filledCount === 0">
                    Confirmă recepția
                </x-button>
            </div>
        </div>
    </form>
</div>
