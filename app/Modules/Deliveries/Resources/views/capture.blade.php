@component('layouts.app', ['title' => 'Recepție din poză'])
    <div class="mx-auto max-w-xl">
        <div class="mb-5">
            <a href="{{ route('deliveries.index') }}" wire:navigate class="text-sm font-medium text-ink-muted hover:text-ink">← Recepții</a>
            <h1 class="mt-1 text-xl font-semibold tracking-tight sm:text-2xl">Recepție din poză</h1>
            <p class="mt-1 text-sm text-ink-muted">
                Fotografiază avizul. {{ $ocrEnabled ? 'Îl citim automat ('.$ocrName.') și îți propunem cantitățile.' : 'Poza se atașează recepției; cantitățile le completezi tu.' }}
            </p>
        </div>

        <div x-data="sitesupplyCapture({ url: @js(route('deliveries.drafts.store')), site: @js($selectedSite) })" class="space-y-4">
            {{-- Stare conexiune / coadă --}}
            <div x-show="!online" x-cloak class="flex items-start gap-3 rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">
                <x-icon name="warning" class="size-5 shrink-0" />
                <span>Nu ai conexiune. Poți fotografia în continuare: pozele se trimit automat când revine semnalul.</span>
            </div>
            <div x-show="pending > 0" x-cloak class="flex items-start gap-3 rounded-xl border border-blue-200 bg-blue-50 p-3 text-sm text-blue-900">
                <x-icon name="download" class="size-5 shrink-0" />
                <span><strong x-text="pending"></strong> <span x-text="pending === 1 ? 'aviz așteaptă' : 'avize așteaptă'"></span> să fie trimise. Se trimit singure când ai semnal.</span>
            </div>
            <div x-show="saved" x-cloak class="flex items-start gap-3 rounded-xl border border-green-200 bg-green-50 p-3 text-sm text-green-900">
                <x-icon name="check-circle" class="size-5 shrink-0" />
                <span>Poza a fost salvată pe telefon. Poți fotografia următorul aviz.</span>
            </div>

            <x-card>
                <div class="space-y-4">
                    <div class="space-y-1.5">
                        <label class="block text-sm font-medium text-ink" for="cap-site">Șantier</label>
                        <select id="cap-site" x-model="siteId" class="form-control">
                            <option value="">Alege șantierul</option>
                            @foreach ($sites as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach
                        </select>
                    </div>

                    <div class="space-y-1.5">
                        <label class="block text-sm font-medium text-ink" for="cap-supplier">Furnizor <span class="font-normal text-ink-muted">(opțional – îl recunoaștem de pe aviz)</span></label>
                        <select id="cap-supplier" x-model="supplierId" class="form-control">
                            <option value="">Recunoaște automat</option>
                            @foreach ($suppliers as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach
                        </select>
                    </div>

                    <label class="flex cursor-pointer flex-col items-center justify-center gap-3 overflow-hidden rounded-2xl border-2 border-dashed border-brand-300 bg-brand-50/50 px-4 py-8 text-center transition hover:bg-brand-50">
                        <template x-if="preview">
                            <img :src="preview" alt="Previzualizare aviz" class="max-h-72 rounded-lg object-contain shadow">
                        </template>
                        <template x-if="!preview">
                            <span class="flex flex-col items-center gap-2">
                                <span class="flex size-16 items-center justify-center rounded-full bg-brand-600 text-white shadow-lg shadow-brand-600/30">
                                    <x-icon name="camera" class="size-8" />
                                </span>
                                <span class="text-base font-semibold text-ink" x-text="file ? file.name : 'Fotografiază avizul'"></span>
                                <span class="text-xs text-ink-muted">sau alege o poză / un PDF</span>
                            </span>
                        </template>
                        <input x-ref="photo" type="file" accept="image/*,application/pdf" capture="environment" class="sr-only" x-on:change="pick($event)">
                    </label>

                    <p class="text-xs text-ink-muted">Sfat: avizul întreg în cadru, pe o suprafață plană, fără umbre. Textul trebuie să se citească ușor pe ecran.</p>

                    <p x-show="error" x-cloak x-text="error" class="rounded-lg bg-red-50 p-3 text-sm text-red-700"></p>
                </div>

                <x-slot:footer>
                    <button type="button" x-on:click="submit()" :disabled="sending"
                            class="inline-flex min-h-12 w-full items-center justify-center gap-2 rounded-lg bg-brand-600 px-5 text-base font-semibold text-white shadow-xs hover:bg-brand-700 disabled:opacity-50">
                        <x-icon name="check" class="size-5" />
                        <span x-text="sending ? 'Se trimite…' : (online ? 'Trimite avizul' : 'Salvează pe telefon')"></span>
                    </button>
                </x-slot:footer>
            </x-card>

            <p class="text-center text-sm text-ink-muted">
                Preferi să introduci cantitățile direct?
                <a href="{{ route('deliveries.create', array_filter(['site' => $selectedSite])) }}" wire:navigate class="font-medium text-brand-700 hover:underline">Recepție manuală</a>
            </p>
        </div>

        @if ($drafts->isNotEmpty())
            <div class="mt-8">
                <h2 class="mb-3 text-base font-semibold">Avize în lucru</h2>
                <div class="space-y-2">
                    @foreach ($drafts as $d)
                        <a href="{{ route('deliveries.drafts.show', $d->id) }}" wire:navigate class="flex items-center justify-between gap-3 rounded-xl border border-line bg-surface p-4 shadow-xs hover:border-brand-300">
                            <div class="min-w-0">
                                <p class="truncate font-medium text-ink">{{ $d->site?->name }}</p>
                                <p class="text-sm text-ink-muted">{{ $d->created_at->format('d.m.Y H:i') }}</p>
                            </div>
                            <x-status-badge :color="$d->statusColor()" dot>{{ $d->statusLabel() }}</x-status-badge>
                        </a>
                    @endforeach
                </div>
            </div>
        @endif
    </div>
@endcomponent
