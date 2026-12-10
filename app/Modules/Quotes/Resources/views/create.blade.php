<div>
    <a href="{{ route('quotes.index') }}" wire:navigate class="mb-2 inline-block text-sm text-ink-muted hover:text-ink">← Oferte</a>
    <x-page-header title="Cerere de ofertă nouă" subtitle="Fiecare furnizor primește pe email un link unic, fără cont, unde completează prețul și termenul pe fiecare linie." />

    <x-product-list :products="$products" />

    <form wire:submit="save" class="space-y-5">
        <x-card title="Șantier și termen">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <x-select label="Șantier" wire:model="site_id" :options="$sites" placeholder="Alege șantierul" />
                <x-input label="Răspuns până la" type="date" wire:model="respond_by" />
                <div class="sm:col-span-2">
                    <label class="mb-1 block text-sm font-medium text-ink">Mesaj pentru furnizori (opțional)</label>
                    <textarea wire:model="message" rows="2" class="form-control" placeholder="ex. livrare cu macara, descărcare pe palet"></textarea>
                </div>
            </div>
        </x-card>

        <x-card :padding="false" :title="'Materiale ('.count($lines).')'">
            @error('lines') <p class="mx-4 mt-4 rounded-lg bg-red-50 p-3 text-sm text-red-700 sm:mx-5">{{ $message }}</p> @enderror
            <div class="divide-y divide-line">
                @foreach ($lines as $i => $line)
                    @php $p = $products->firstWhere('id', (int) $line['product_id']); @endphp
                    <div wire:key="ql-{{ $i }}" class="grid grid-cols-1 gap-3 p-4 sm:px-5 lg:grid-cols-12 lg:items-start">
                        <div class="lg:col-span-5">
                            <x-product-picker wire:model.live="lines.{{ $i }}.product_id" :label="$p ? ($p->code ? $p->code.' · ' : '').$p->name : ''" :invalid="$errors->has('lines.'.$i.'.product_id')" />
                            @error("lines.$i.product_id") <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                        </div>
                        <div class="grid grid-cols-2 gap-3 lg:col-span-3">
                            <div>
                                <input type="number" step="any" min="0" wire:model="lines.{{ $i }}.quantity" class="form-control" placeholder="Cantitate" aria-label="Cantitate">
                                @error("lines.$i.quantity") <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                            </div>
                            <select wire:model="lines.{{ $i }}.unit" class="form-control" aria-label="UM">
                                @foreach ($units as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach
                            </select>
                        </div>
                        <div class="lg:col-span-3">
                            <input type="date" wire:model="lines.{{ $i }}.needed_by" class="form-control" aria-label="Necesar până la" title="Necesar până la">
                        </div>
                        <div class="flex justify-end lg:col-span-1">
                            <x-button variant="ghost" size="sm" wire:click="removeLine({{ $i }})" aria-label="Scoate linia">✕</x-button>
                        </div>
                    </div>
                @endforeach
            </div>
            <x-slot:footer>
                <x-button variant="secondary" icon="plus" wire:click="addLine">Adaugă material</x-button>
            </x-slot:footer>
        </x-card>

        <x-card title="Furnizori" description="Bifează furnizorii care primesc cererea. Adresa de email se precompletează din fișa furnizorului; fără email, le poți trimite linkul altfel (ex. WhatsApp) din pagina cererii.">
            @error('supplierIds') <p class="mb-3 text-sm text-red-600">{{ $message }}</p> @enderror
            <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                @foreach ($suppliers as $s)
                    <div wire:key="qs-{{ $s->id }}" class="rounded-lg border border-line p-3 has-[:checked]:border-brand-500 has-[:checked]:bg-brand-50/40">
                        <label class="flex items-center gap-3 text-sm font-medium">
                            <input type="checkbox" wire:model.live="supplierIds" value="{{ $s->id }}" class="size-4 rounded border-gray-300 text-brand-600">
                            {{ $s->name }}
                        </label>
                        @if (in_array((string) $s->id, $supplierIds, true))
                            <input type="email" wire:model="emails.{{ $s->id }}" class="form-control mt-2 py-1.5 text-sm" placeholder="email furnizor">
                            @error('emails.'.$s->id) <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                        @endif
                    </div>
                @endforeach
            </div>
        </x-card>

        <div class="flex justify-end">
            <x-button type="submit" icon="send" class="w-full sm:w-auto">Trimite cererea</x-button>
        </div>
    </form>
</div>
