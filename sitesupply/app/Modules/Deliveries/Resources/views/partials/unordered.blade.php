@use('App\Modules\Catalog\Enums\Unit')
{{-- Marfă fără comandă: $extra (din trait-ul HasUnorderedLines), opțional $unmatched (rânduri OCR nepotrivite) --}}
<script>window.__ssExtraProducts = @js($extraProducts ?? []);</script>
<x-card title="Marfă fără comandă" description="Materiale de pe aviz care nu sunt pe nicio comandă din aplicație. La confirmare se creează automat o comandă „din aviz”." :padding="false">
    <x-slot:actions>
        @if (! empty($unmatched) && count($unmatched))
            <x-button variant="ghost" size="sm" wire:click="addUnmatchedAsExtra">Preia rândurile nerecunoscute</x-button>
        @endif
        <x-button variant="secondary" size="sm" icon="plus" wire:click="addExtra">Adaugă</x-button>
    </x-slot:actions>

    @if (count($extra) === 0)
        <p class="px-4 py-4 text-sm text-ink-muted sm:px-5">Nicio linie. Folosește „Adaugă” pentru marfa care nu a fost comandată prin aplicație.</p>
    @else
        <div class="divide-y divide-line">
            @foreach ($extra as $i => $row)
                <div wire:key="ex-{{ $i }}" class="grid grid-cols-6 gap-2 p-4 sm:grid-cols-12 sm:items-start sm:px-5">
                    <div class="col-span-2 sm:col-span-2">
                        <input type="text" wire:model="extra.{{ $i }}.code" placeholder="Cod" class="form-control">
                    </div>
                    <div class="relative col-span-4 sm:col-span-5" x-data="ssExtraPicker({{ $i }})" x-on:click.outside="open = false" x-on:keydown.escape="open = false">
                        <input type="text" wire:model="extra.{{ $i }}.name" placeholder="Caută materialul sau scrie denumirea" autocomplete="off"
                               x-on:focus="query = $event.target.value; show()"
                               x-on:input="query = $event.target.value; show()"
                               x-on:keydown.down.prevent="move(1)" x-on:keydown.up.prevent="move(-1)"
                               x-on:keydown.enter.prevent="choose(results[highlighted])"
                               @class(['form-control', 'form-control-error' => $errors->has("extra.$i.name")])>
                        @if ($row['product_id'] ?? '')<p class="mt-1 text-xs text-green-700">✓ din catalog</p>@endif
                        @error("extra.$i.name") <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror

                        <ul x-show="open && results.length" x-cloak x-ref="list"
                            class="absolute z-40 mt-1 max-h-72 w-full min-w-72 overflow-y-auto rounded-xl border border-line bg-white p-1 shadow-lg">
                            <template x-for="(p, k) in results" :key="p.id">
                                <li>
                                    <button type="button" x-on:click="choose(p)" x-on:mouseenter="highlighted = k"
                                            :class="k === highlighted ? 'bg-brand-50' : ''"
                                            class="flex w-full items-center justify-between gap-3 rounded-lg px-3 py-2 text-left text-sm">
                                        <span class="min-w-0">
                                            <span class="block truncate font-medium text-ink" x-text="p.name"></span>
                                            <span class="block truncate text-xs text-ink-muted" x-text="[p.code, p.ordered_here ? 'comandat la acest furnizor' : p.category].filter(Boolean).join(' · ')"></span>
                                        </span>
                                        <span class="shrink-0 text-xs text-ink-muted" x-text="p.unit_label"></span>
                                    </button>
                                </li>
                            </template>
                        </ul>
                    </div>
                    <div class="col-span-3 sm:col-span-2">
                        <input type="text" inputmode="decimal" wire:model.live.debounce.400ms="extra.{{ $i }}.quantity" placeholder="Cantitate"
                               @class(['form-control text-right', 'form-control-error' => $errors->has("extra.$i.quantity")])>
                        @error("extra.$i.quantity") <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div class="col-span-2 sm:col-span-2">
                        <select wire:model="extra.{{ $i }}.unit" class="form-control">
                            @foreach (Unit::options() as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                        </select>
                    </div>
                    <div class="col-span-1 flex justify-end sm:col-span-1">
                        <button type="button" wire:click="removeExtra({{ $i }})" class="rounded-lg p-2.5 text-ink-muted hover:bg-red-50 hover:text-red-600" title="Scoate"><x-icon name="x" class="size-5" /></button>
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</x-card>
