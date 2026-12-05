<div>
    <x-page-header title="Șantiere" subtitle="Toate lucrările firmei și situația aprovizionării pe fiecare.">
        <x-slot:actions>
            @can('manage-sites')
                <x-button icon="plus" wire:click="create">Șantier nou</x-button>
            @endcan
        </x-slot:actions>
    </x-page-header>

    <div class="mb-4 flex flex-col gap-3 sm:flex-row">
        <div class="relative flex-1">
            <x-icon name="search" class="pointer-events-none absolute left-3 top-1/2 size-5 -translate-y-1/2 text-gray-400" />
            <input type="search" wire:model.live.debounce.300ms="search" placeholder="Caută după nume, beneficiar, localitate" class="form-control pl-10">
        </div>
        @if ($seesAll && $buyers->isNotEmpty())
            <select wire:model.live="resp" class="form-control sm:w-56">
                <option value="">Toți responsabilii</option>
                @foreach ($buyers as $b)<option value="{{ $b->id }}">Aprovizionare: {{ $b->name }}</option>@endforeach
                <option value="0">Fără responsabil aprovizionare</option>
            </select>
        @endif
        <select wire:model.live="status" class="form-control sm:w-48">
            <option value="">Toate statusurile</option>
            @foreach ($statuses as $value => $label)
                <option value="{{ $value }}">{{ $label }}</option>
            @endforeach
        </select>
    </div>

    @if ($sites->isEmpty())
        <x-card :padding="false">
            <x-empty-state icon="building" title="Niciun șantier" text="Creează primul șantier ca să poți adăuga comenzi și recepții.">
                @can('manage-sites')
                    <x-button icon="plus" size="sm" wire:click="create">Șantier nou</x-button>
                @endcan
            </x-empty-state>
        </x-card>
    @else
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3">
            @foreach ($sites as $site)
                <div wire:key="site-{{ $site->id }}" class="flex flex-col rounded-xl border border-line bg-surface p-4 shadow-xs transition hover:border-brand-300 hover:shadow-sm">
                    <a href="{{ route('sites.show', $site->id) }}" wire:navigate class="flex-1">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="truncate font-semibold text-ink">{{ $site->name }}</p>
                                <p class="truncate text-sm text-ink-muted">{{ $site->client ?: 'Fără beneficiar' }}</p>
                            </div>
                            <x-status-badge :color="$site->status->color()" dot>{{ $site->status->label() }}</x-status-badge>
                        </div>
                        <dl class="mt-3 space-y-1 text-sm">
                            @if ($site->city || $site->address)
                                <div class="flex gap-2 text-ink-muted"><x-icon name="building" class="size-4 shrink-0 mt-0.5" /><span class="truncate">{{ collect([$site->address, $site->city])->filter()->implode(', ') }}</span></div>
                            @endif
                            @if ($site->manager)
                                <div class="flex gap-2 text-ink-muted"><x-icon name="user-circle" class="size-4 shrink-0 mt-0.5" /><span class="truncate">{{ $site->manager->name }}</span></div>
                            @endif
                            <div class="flex gap-2 text-ink-muted"><x-icon name="truck" class="size-4 shrink-0 mt-0.5" />
                                <span @class(['truncate', 'text-amber-700' => $site->procurers->isEmpty()])>{{ $site->procurers->isEmpty() ? 'Fără responsabil aprovizionare' : 'Aprovizionare: '.$site->procurers->pluck('name')->implode(', ') }}</span>
                            </div>
                        </dl>
                    </a>
                    <div class="mt-4 flex items-center justify-between border-t border-line pt-3 text-sm">
                        <span class="text-ink-muted"><strong class="font-semibold text-ink tabular-nums">{{ $site->open_orders_count }}</strong> comenzi deschise</span>
                        @can('manage-sites')
                            <button type="button" wire:click="edit({{ $site->id }})" class="rounded-lg px-2 py-1 font-medium text-ink-muted hover:bg-gray-100 hover:text-ink">Editează</button>
                        @endcan
                    </div>
                </div>
            @endforeach
        </div>

        @if ($sites->hasPages())
            <div class="mt-4">{{ $sites->links() }}</div>
        @endif
    @endif

    @can('manage-sites')

        <x-modal wire:model="showForm" :title="$editingId ? 'Editează șantierul' : 'Șantier nou'" max-width="2xl">
            <form id="site-form" wire:submit="save" class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <x-input label="Denumire" wire:model="form.name" placeholder="Bloc Militari" class="sm:col-span-2" required />
                <x-input label="Cod intern" wire:model="form.code" placeholder="S-001" />
                <x-input label="Beneficiar" wire:model="form.client" />
                <x-input label="Adresă" wire:model="form.address" class="sm:col-span-2" />
                <x-input label="Localitate" wire:model="form.city" />
                <x-input label="Județ" wire:model="form.county" />

                <x-select label="Responsabil șantier (șef de lucrări)" wire:model="form.manager_id" :options="$users->pluck('name', 'id')->all()" placeholder="— fără —" />
                <x-select label="Status" wire:model="form.status" :options="$statuses" />

                <x-input label="Data începerii" type="date" wire:model="form.start_date" />
                <x-input label="Data finalizării (estimată)" type="date" wire:model="form.end_date" />

                <div class="space-y-2 sm:col-span-2">
                    <span class="block text-sm font-medium text-ink">Responsabili aprovizionare <span class="font-normal text-ink-muted">(cel mult 2)</span></span>
                    @if ($buyers->isEmpty())
                        <p class="text-sm text-ink-muted">Nu există utilizatori cu rolul „Aprovizionare”.</p>
                    @else
                        <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                            @foreach ($buyers as $b)
                                <label wire:key="pb-{{ $b->id }}" class="flex items-center gap-3 rounded-lg border border-line px-3 py-2.5 text-sm has-[:checked]:border-brand-500 has-[:checked]:bg-brand-50/50">
                                    <input type="checkbox" wire:model="procurers" value="{{ $b->id }}" class="size-4 rounded border-gray-300 text-brand-600 focus:ring-brand-500">
                                    {{ $b->name }}@if ($b->id === auth()->id()) <span class="text-ink-muted">(tu)</span>@endif
                                </label>
                            @endforeach
                        </div>
                        <p class="text-xs text-ink-muted">Doar ei (și administratorul) văd comenzile, recepțiile și facturile acestui șantier. Când unul e plecat, își poate lăsa un înlocuitor din Profil.</p>
                        @error('procurers') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
                    @endif
                </div>

                <div class="space-y-2 sm:col-span-2">
                    <span class="block text-sm font-medium text-ink">Șefi de șantier cu acces</span>
                    @if ($siteManagers->isEmpty())
                        <p class="text-sm text-ink-muted">Nu există utilizatori cu rolul „Șef de șantier”. Îi poți invita din pagina Utilizatori.</p>
                    @else
                        <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                            @foreach ($siteManagers as $sm)
                                <label wire:key="sm-{{ $sm->id }}" class="flex items-center gap-3 rounded-lg border border-line px-3 py-2.5 text-sm has-[:checked]:border-brand-500 has-[:checked]:bg-brand-50/50">
                                    <input type="checkbox" wire:model="members" value="{{ $sm->id }}" class="size-4 rounded border-gray-300 text-brand-600 focus:ring-brand-500">
                                    {{ $sm->name }}
                                </label>
                            @endforeach
                        </div>
                        <p class="text-xs text-ink-muted">Șefii de șantier văd și pot face recepții doar pe șantierele bifate aici (sau unde sunt responsabili).</p>
                    @endif
                </div>

                <div class="space-y-1.5 sm:col-span-2">
                    <label class="block text-sm font-medium text-ink" for="f-notes">Observații</label>
                    <textarea id="f-notes" wire:model="form.notes" rows="3" class="form-control"></textarea>
                </div>
            </form>

            <x-slot:footer>
                <x-button variant="secondary" x-on:click="show = false">Renunță</x-button>
                <x-button type="submit" form="site-form" wire:loading.attr="disabled" wire:target="save">Salvează</x-button>
            </x-slot:footer>
        </x-modal>
    @endcan
</div>
