<div>
    <div class="mb-5 sm:mb-6">
        <a href="{{ $order ? route('orders.show', $order->id) : route('orders.index') }}" wire:navigate class="text-sm font-medium text-ink-muted hover:text-ink">← Înapoi</a>
        <h1 class="mt-1 text-xl font-semibold tracking-tight sm:text-2xl">{{ $order ? 'Editează comanda '.$order->number : 'Comandă nouă' }}</h1>
        @if ($fromRequirements)
            <p class="mt-2 rounded-lg bg-brand-50 p-3 text-sm text-brand-900">Liniile sunt precompletate cu ce mai e de comandat din necesarul șantierului. Alege furnizorul, ajustează cantitățile și prețurile, apoi salvează.</p>
        @elseif (! $order)
            {{-- scurtătură evidentă spre import: card pe toată lățimea (pe telefon mai ales) --}}
            <a href="{{ route('orders.import', array_filter(['site' => $site_id])) }}" wire:navigate
               class="mt-3 flex items-center gap-3 rounded-xl border-2 border-dashed border-green-300 bg-green-50 p-3 text-left transition active:scale-[0.99] hover:border-green-400 hover:bg-green-100 sm:max-w-xl">
                <span class="flex size-11 shrink-0 items-center justify-center rounded-lg bg-green-600 text-white">
                    <x-icon name="download" class="size-6" />
                </span>
                <span class="min-w-0 flex-1">
                    <span class="block font-semibold text-green-900">Ai comanda în Excel? Import-o</span>
                    <span class="block text-sm text-green-800">Lista de la furnizor (ex. Dedeman) intră cu toate liniile, fără să le scrii de mână.</span>
                </span>
                <span class="shrink-0 text-xl text-green-700" aria-hidden="true">›</span>
            </a>
        @endif
    </div>

    <x-product-list :products="$products" />

    <form wire:submit="save" class="space-y-5">
        <x-card title="Date comandă">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <x-select label="Șantier" wire:model="site_id" :options="$sites" placeholder="Alege șantierul" />
                <x-select label="Furnizor" wire:model="supplier_id" :options="$suppliers" placeholder="Alege furnizorul" />
                <x-input label="Data comenzii" type="date" wire:model="order_date" />
                <x-input label="Nr. ofertă / ref. furnizor" wire:model="supplier_reference" />
                <x-select label="Etapă / lucrare" wire:model="work_phase_id" :options="\App\Modules\Reporting\Models\WorkPhase::options()" placeholder="— fără etapă —" />
            </div>
            @if (empty($sites) || empty($suppliers))
                <p class="mt-3 rounded-lg bg-amber-50 p-3 text-sm text-amber-800">
                    @if (empty($sites)) Nu ai niciun șantier activ. <a class="font-medium underline" href="{{ route('sites.index', ['nou' => 1]) }}" wire:navigate>Creează un șantier</a>. @endif
                    @if (empty($suppliers)) Nu ai niciun furnizor. @can('manage-suppliers')<a class="font-medium underline" href="{{ route('suppliers.index') }}" wire:navigate>Adaugă un furnizor</a>.@endcan @endif
                </p>
            @endif
        </x-card>

        <x-card title="Produse comandate" :padding="false">
            <x-slot:actions>
                <span class="text-sm text-ink-muted">{{ count($lines) }} {{ count($lines) === 1 ? 'linie' : 'linii' }}</span>
            </x-slot:actions>

            @error('lines') <p class="mx-4 mt-4 rounded-lg bg-red-50 p-3 text-sm text-red-700 sm:mx-5">{{ $message }}</p> @enderror

            <div class="divide-y divide-line">
                @foreach ($lines as $i => $line)
                    @php
                        $locked = $line['id'] && isset($deliveredByLine[$line['id']]);
                        $lineProduct = $line['product_id'] ? $products->firstWhere('id', (int) $line['product_id']) : null;
                    @endphp
                    <div wire:key="line-{{ $line['id'] ?? 'new' }}-{{ $i }}" class="grid grid-cols-1 gap-3 p-4 sm:px-5 lg:grid-cols-12 lg:items-start">
                        <div class="lg:col-span-4">
                            <label class="mb-1 block text-xs font-medium text-ink-muted lg:sr-only">Produs</label>
                            <div class="flex gap-2">
                                <div class="min-w-0 flex-1">
                                    <x-product-picker wire:model.live="lines.{{ $i }}.product_id"
                                                      :label="$lineProduct ? ($lineProduct->code ? $lineProduct->code.' · ' : '').$lineProduct->name : ''"
                                                      :disabled="$locked" :invalid="$errors->has('lines.'.$i.'.product_id')" />
                                </div>
                                @unless ($locked)
                                    <button type="button" wire:click="openProductForm({{ $i }})" class="shrink-0 rounded-lg border border-line px-3 text-ink-muted hover:bg-gray-50 hover:text-ink" title="Produs nou">
                                        <x-icon name="plus" class="size-5" />
                                    </button>
                                @endunless
                            </div>
                            @error("lines.$i.product_id") <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                            @if ($locked) <p class="mt-1 text-xs text-ink-muted">Are recepții – produsul nu se mai poate schimba.</p> @endif
                        </div>

                        <div class="grid grid-cols-2 gap-3 lg:col-span-3">
                            <div>
                                <label class="mb-1 block text-xs font-medium text-ink-muted lg:sr-only">Cantitate</label>
                                <input type="number" step="any" min="0" inputmode="decimal" wire:model="lines.{{ $i }}.quantity" placeholder="Cantitate"
                                       @class(['form-control text-right', 'form-control-error' => $errors->has("lines.$i.quantity")])>
                                @error("lines.$i.quantity") <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                            </div>
                            <div>
                                <label class="mb-1 block text-xs font-medium text-ink-muted lg:sr-only">UM</label>
                                <select wire:model="lines.{{ $i }}.unit" class="form-control">
                                    @foreach ($units as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                                </select>
                            </div>
                        </div>

                        <div class="grid grid-cols-2 gap-3 lg:col-span-4">
                            <div>
                                <label class="mb-1 block text-xs font-medium text-ink-muted lg:sr-only">Preț unitar</label>
                                <input type="number" step="any" min="0" inputmode="decimal" wire:model="lines.{{ $i }}.unit_price" placeholder="Preț (lei)" class="form-control text-right">
                                @error("lines.$i.unit_price") <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                            </div>
                            <div>
                                <label class="mb-1 block text-xs font-medium text-ink-muted lg:sr-only">Necesar pe șantier</label>
                                <input type="date" wire:model="lines.{{ $i }}.needed_by" class="form-control" title="Data necesară pe șantier">
                            </div>
                        </div>

                        <div class="flex justify-end lg:col-span-1">
                            <button type="button" wire:click="removeLine({{ $i }})" @disabled($locked || count($lines) === 1)
                                    class="rounded-lg p-2.5 text-ink-muted hover:bg-red-50 hover:text-red-600 disabled:opacity-30 disabled:hover:bg-transparent" title="Șterge linia">
                                <x-icon name="x" class="size-5" />
                            </button>
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="hidden border-t border-line px-5 py-2 text-xs text-ink-muted lg:grid lg:grid-cols-12 lg:gap-3">
                <span class="lg:col-span-4">Produs</span><span class="lg:col-span-3">Cantitate · UM</span><span class="lg:col-span-4">Preț unitar · Necesar pe șantier</span>
            </div>

            @if ($missingPrices > 0)
                <p class="border-t border-line bg-amber-50/60 px-5 py-2 text-sm text-amber-900">{{ $missingPrices }} {{ $missingPrices === 1 ? 'linie nu are' : 'linii nu au' }} preț. Fără preț, rapoartele de valoare (cheltuieli pe șantier, pe etape) nu sunt complete – trece-l acum sau se va lua automat de pe factură.</p>
            @endif

            <x-slot:footer>
                <x-button variant="secondary" icon="plus" wire:click="addLine" class="w-full sm:mr-auto sm:w-auto">Adaugă linie</x-button>
            </x-slot:footer>
        </x-card>

        <x-card title="Observații">
            <textarea wire:model="notes" rows="3" class="form-control" placeholder="Instrucțiuni de livrare, persoană de contact pe șantier …"></textarea>
        </x-card>

        <div class="sticky bottom-[calc(4rem+env(safe-area-inset-bottom))] z-20 -mx-4 flex flex-col-reverse gap-2 border-t border-line bg-canvas/95 px-4 py-3 backdrop-blur sm:static sm:mx-0 sm:flex-row sm:justify-end sm:border-0 sm:bg-transparent sm:p-0">
            @if ($isDraft)
                <x-button variant="secondary" wire:click="save(false)" wire:loading.attr="disabled" wire:target="save">Salvează ca ciornă</x-button>
                <x-button wire:click="save(true)" wire:loading.attr="disabled" wire:target="save" icon="check">Salvează și marchează trimisă</x-button>
            @else
                <x-button type="submit" wire:loading.attr="disabled" wire:target="save" icon="check">Salvează modificările</x-button>
            @endif
        </div>
    </form>

    <x-modal wire:model="showProductForm" title="Produs nou">
        <form id="quick-product" wire:submit="createProduct" class="space-y-4">
            <x-input label="Denumire" wire:model="newProduct.name" placeholder="Ciment 40 kg" required />
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <x-input label="Cod" wire:model="newProduct.code" />
                <x-select label="Unitate de măsură" wire:model="newProduct.unit" :options="$units" />
            </div>
        </form>
        <x-slot:footer>
            <x-button variant="secondary" x-on:click="show = false">Renunță</x-button>
            <x-button type="submit" form="quick-product" wire:loading.attr="disabled" wire:target="createProduct">Adaugă produsul</x-button>
        </x-slot:footer>
    </x-modal>
</div>
