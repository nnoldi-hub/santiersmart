@use('App\Shared\Support\Format')
@use('App\Modules\Deliveries\Models\DeliveryDraft')
@use('App\Modules\Suppliers\Matching\MatchResult')
<div @if ($draft->isPending()) wire:poll.2s="refreshDraft" @endif>
    <div class="mb-5 flex flex-col gap-2 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <a href="{{ route('sites.show', $draft->site_id) }}" wire:navigate class="text-sm font-medium text-ink-muted hover:text-ink">← {{ $draft->site?->name }}</a>
            <div class="mt-1 flex flex-wrap items-center gap-2">
                <h1 class="text-xl font-semibold tracking-tight sm:text-2xl">Verificare aviz</h1>
                <x-status-badge :color="$draft->statusColor()" dot>{{ $draft->statusLabel() }}</x-status-badge>
            </div>
            @if ($draft->ocr_driver === 'demo')
                <p class="mt-1 text-xs text-amber-700">Mod demo: datele sunt simulate din comenzile deschise (nu din poză).</p>
            @endif
        </div>
        @if ($draft->status !== DeliveryDraft::CONFIRMED)
            <x-button variant="ghost" size="sm" wire:click="discard" wire:confirm="Ștergi această ciornă și poza?" class="text-red-600">Șterge ciorna</x-button>
        @endif
    </div>

    <div class="grid grid-cols-1 gap-5 lg:grid-cols-5 lg:items-start">
        {{-- Documentul --}}
        <div class="lg:sticky lg:top-6 lg:col-span-2">
            <x-card :padding="false">
                @if ($isImage)
                    <a href="{{ route('deliveries.drafts.file', $draft->id) }}" target="_blank" class="block">
                        <img src="{{ route('deliveries.drafts.file', $draft->id) }}" alt="Aviz" class="max-h-[70dvh] w-full rounded-xl object-contain">
                    </a>
                @else
                    <div class="p-6 text-center">
                        <x-icon name="document" class="mx-auto size-10 text-ink-muted" />
                        <a href="{{ route('deliveries.drafts.file', $draft->id) }}" target="_blank" class="mt-2 inline-block text-sm font-medium text-brand-700 hover:underline">Deschide PDF-ul</a>
                    </div>
                @endif
            </x-card>
        </div>

        <div class="space-y-5 lg:col-span-3">
            @if ($draft->isPending())
                <x-card>
                    <div class="flex items-center gap-3">
                        <svg class="size-6 animate-spin text-brand-600" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3" class="opacity-25"/><path d="M22 12a10 10 0 0 0-10-10" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg>
                        <div>
                            <p class="font-medium">Citim avizul…</p>
                            <p class="text-sm text-ink-muted">Durează de obicei câteva secunde. Pagina se actualizează singură.</p>
                        </div>
                    </div>
                    @if ($draft->status === DeliveryDraft::QUEUED && $draft->created_at->lt(now()->subMinute()))
                        <p class="mt-3 rounded-lg bg-amber-50 p-3 text-xs text-amber-800">Dacă rămâne „În așteptare”, verifică să ruleze <code>php artisan queue:work</code> (sau setează QUEUE_CONNECTION=sync în .env pentru dezvoltare).</p>
                    @endif
                </x-card>
            @else
                @if ($draft->status === DeliveryDraft::FAILED)
                    <div class="rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-900">
                        <p class="font-semibold">Avizul nu a putut fi citit automat.</p>
                        <p class="mt-1">{{ \Illuminate\Support\Str::limit($draft->error, 200) }}</p>
                        <div class="mt-3 flex gap-2">
                            <x-button size="sm" variant="secondary" wire:click="retry">Încearcă din nou</x-button>
                            <span class="self-center text-xs">sau completează manual mai jos</span>
                        </div>
                    </div>
                @endif

                <form wire:submit="save" class="space-y-5">
                    <x-card title="Aviz">
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                            <div class="space-y-1.5">
                                <label class="block text-sm font-medium text-ink" for="rd-supplier">Furnizor</label>
                                <select id="rd-supplier" wire:model.live="supplier_id" @class(['form-control', 'form-control-error' => $errors->has('supplier_id')])>
                                    <option value="">Alege furnizorul</option>
                                    @foreach ($suppliers as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
                                </select>
                                @if (($draft->extracted['supplier_name'] ?? null))
                                    <p class="text-xs text-ink-muted">Pe aviz: {{ $draft->extracted['supplier_name'] }}</p>
                                @endif
                                @error('supplier_id') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
                            </div>
                            <div @class(['rounded-lg' => true, 'ring-2 ring-amber-300 ring-offset-2' => $proposal['header_low']['number'] ?? false])>
                                <x-input label="Nr. aviz" wire:model="number" required />
                            </div>
                            <div @class(['rounded-lg' => true, 'ring-2 ring-amber-300 ring-offset-2' => $proposal['header_low']['date'] ?? false])>
                                <x-input label="Data recepției" type="date" wire:model="delivery_date" />
                            </div>
                        </div>
                    </x-card>

                    <x-card title="Cantități primite" description="Valorile citite de pe aviz sunt precompletate. Verifică-le cu marfa descărcată." :padding="false">
                        @if (! $supplier_id)
                            <x-empty-state icon="truck" title="Alege furnizorul" text="Apar liniile din comenzile deschise ale acestui furnizor pe șantier." />
                        @elseif ($lines->isEmpty())
                            <x-empty-state icon="inbox" title="Nicio comandă deschisă la acest furnizor" text="Dacă marfa a venit fără comandă în aplicație, adaug-o mai jos la „Marfă fără comandă”." />
                        @else
                            <div class="divide-y divide-line">
                                @foreach ($lines as $line)
                                    @php
                                        $low = isset($lowLines[$line->id]);
                                        $qv = \App\Shared\Support\NumberParser::parse($quantities[$line->id] ?? '') ?? 0;
                                    @endphp
                                    <div wire:key="rl-{{ $line->id }}" @class(['flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:px-5', 'bg-amber-50/60' => $low])>
                                        <div class="min-w-0 flex-1">
                                            <p class="font-medium text-ink">{{ $line->product?->name }}</p>
                                            <p class="text-sm text-ink-muted">{{ $line->order?->number }} · rest <strong class="text-ink">{{ Format::qty($line->remainingQuantity()) }} {{ $line->unit->label() }}</strong></p>
                                            @if ($low)<p class="mt-1 text-xs font-medium text-amber-700">Citire nesigură – verifică cantitatea.</p>@endif
                                            @if ($qv > $line->remainingQuantity())<p class="mt-1 text-xs font-medium text-amber-700">Mai mult decât restul comandat (+{{ Format::qty($qv - $line->remainingQuantity()) }}).</p>@endif
                                        </div>
                                        <div class="flex items-center gap-2">
                                            <button type="button" wire:click="fillRemaining({{ $line->id }})" class="whitespace-nowrap rounded-lg border border-line px-3 py-2.5 text-sm font-medium text-ink-muted hover:bg-gray-50">= rest</button>
                                            <div class="relative w-36">
                                                <input type="text" inputmode="decimal" wire:model.live.debounce.400ms="quantities.{{ $line->id }}" placeholder="0"
                                                       @class(['form-control pr-14 text-right text-base font-medium', 'border-amber-400' => $low, 'form-control-error' => $errors->has('quantities.'.$line->id)])>
                                                <span class="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 text-sm text-ink-muted">{{ $line->unit->label() }}</span>
                                            </div>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </x-card>

                    @if ($unmatched->isNotEmpty() && $supplier_id && $lines->isNotEmpty())
                        <x-card title="Rânduri de pe aviz nerecunoscute" description="Alege linia de comandă căreia îi corespunde fiecare rând. Alegerea se ține minte pentru avizele următoare." :padding="false">
                            <div class="divide-y divide-line">
                                @foreach ($unmatched as $item)
                                    <div wire:key="um-{{ $item['index'] }}" class="grid grid-cols-1 gap-2 p-4 sm:grid-cols-2 sm:items-center sm:px-5">
                                        <div>
                                            <p class="text-sm font-medium text-ink">{{ $item['description'] ?? $item['code'] ?? '—' }}</p>
                                            <p class="text-xs text-ink-muted">{{ $item['code'] ? 'cod '.$item['code'].' · ' : '' }}{{ $item['quantity'] !== null ? Format::qty($item['quantity']).' '.($item['unit'] ?? '') : 'fără cantitate' }}</p>
                                        </div>
                                        <select wire:model.live="assignments.{{ $item['index'] }}" class="form-control" @disabled(isset($assignments[$item['index']]) && $assignments[$item['index']] !== '')>
                                            <option value="">— nu e pe comenzi / ignoră —</option>
                                            @foreach ($lines as $line)<option value="{{ $line->id }}">{{ $line->product?->name }} ({{ $line->order?->number }})</option>@endforeach
                                        </select>
                                    </div>
                                @endforeach
                            </div>
                        </x-card>
                    @endif

                    @if ($supplier_id)
                        @include('deliveries::partials.unordered', ['unmatched' => $unmatched->filter(fn ($i) => ($assignments[$i['index']] ?? '') === '')])
                    @endif

                    <x-card title="Observații">
                        <textarea wire:model="notes" rows="2" class="form-control" placeholder="Marfă deteriorată, lipsuri …"></textarea>
                    </x-card>

                    <div class="sticky bottom-[calc(4rem+env(safe-area-inset-bottom))] z-20 -mx-4 border-t border-line bg-canvas/95 px-4 py-3 backdrop-blur sm:static sm:mx-0 sm:border-0 sm:bg-transparent sm:p-0">
                        <div class="flex items-center justify-between gap-3 sm:justify-end">
                            <span class="text-sm text-ink-muted">{{ $filledCount }} {{ $filledCount === 1 ? 'linie' : 'linii' }}</span>
                            <x-button type="submit" size="lg" icon="check" wire:loading.attr="disabled" wire:target="save" :disabled="$filledCount === 0">Confirm recepția</x-button>
                        </div>
                    </div>
                </form>
            @endif
        </div>
    </div>
</div>
