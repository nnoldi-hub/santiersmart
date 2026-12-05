<div>
    <x-page-header title="Rapoarte" subtitle="Achiziții, situația pe etape, furnizori și consum, pe perioada aleasă.">
        <x-slot:actions>
            <x-button variant="secondary" icon="download" :href="route('reports.export', $exportQuery + ['format' => 'xlsx'])">Excel</x-button>
            <x-button variant="secondary" icon="document" :href="route('reports.export', $exportQuery + ['format' => 'pdf'])" target="_blank">PDF</x-button>
        </x-slot:actions>
    </x-page-header>

    <div class="mb-4 flex gap-1 overflow-x-auto rounded-lg bg-gray-100 p-1 text-sm">
        @foreach ($reports as $key => $label)
            <button type="button" wire:click="$set('tab', '{{ $key }}')"
                    @class(['whitespace-nowrap rounded-md px-3 py-1.5 font-medium transition', 'bg-white text-ink shadow-xs' => $tab === $key, 'text-ink-muted hover:text-ink' => $tab !== $key])>{{ $label }}</button>
        @endforeach
    </div>

    <x-card class="mb-5">
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-5">
            @if ($tab !== 'santier')
                <x-input label="De la" type="date" wire:model.live="from" />
                <x-input label="Până la" type="date" wire:model.live="to" />
            @endif
            <x-select label="Șantier" wire:model.live="site" :options="$sites->all()" :placeholder="$tab === 'santier' ? 'Alege șantierul' : 'Toate șantierele'" />
            <x-select label="Etapă / lucrare" wire:model.live="phase" :options="$phases" placeholder="Toate etapele" />
            @if ($tab === 'achizitii')
                <x-select label="Furnizor" wire:model.live="supplier" :options="$suppliers->all()" placeholder="Toți furnizorii" />
            @endif
        </div>
        @if ($tab !== 'santier')
            <div class="mt-3 flex flex-wrap gap-2 text-sm">
                @foreach (['luna' => 'Luna aceasta', 'luna_trecuta' => 'Luna trecută', 'trimestru' => 'Trimestrul acesta', 'an' => 'Anul acesta', 'tot' => 'Tot'] as $k => $l)
                    <button type="button" wire:click="preset('{{ $k }}')" class="rounded-full border border-line bg-white px-3 py-1 font-medium text-ink-muted hover:border-brand-300 hover:text-ink">{{ $l }}</button>
                @endforeach
            </div>
        @endif
    </x-card>

    <div class="mb-3 flex flex-col gap-2 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <h2 class="text-lg font-semibold">{{ $doc['title'] }}</h2>
            <p class="text-sm text-ink-muted">{{ $doc['subtitle'] ?? '' }}</p>
        </div>
        @if ($tab === 'santier' && $site !== '' && $canPlan)
            <x-button size="sm" variant="secondary" icon="calendar" wire:click="openPlan">Planificare etape</x-button>
        @endif
    </div>

    <div wire:loading.class="opacity-60" class="transition">
        @include('reporting::partials.document', ['doc' => $doc])
    </div>

    <x-modal wire:model="showPlan" title="Planificare etape pe șantier" max-width="2xl">
        <p class="mb-3 text-sm text-ink-muted">Perioada și (opțional) bugetul de materiale pentru fiecare etapă. Lasă gol etapele care nu se fac pe acest șantier.</p>
        <div class="max-h-[60dvh] space-y-3 overflow-y-auto pr-1">
            @foreach ($phases as $id => $name)
                <div wire:key="plan-{{ $id }}" class="grid grid-cols-2 gap-2 rounded-lg border border-line p-3 sm:grid-cols-4 sm:items-end">
                    <p class="col-span-2 text-sm font-medium sm:col-span-1 sm:self-center">{{ $name }}</p>
                    <x-input label="Început" type="date" wire:model="plan.{{ $id }}.starts_on" />
                    <x-input label="Sfârșit" type="date" wire:model="plan.{{ $id }}.ends_on" />
                    <x-input label="Buget (lei)" inputmode="decimal" wire:model="plan.{{ $id }}.budget" />
                    @error("plan.$id.ends_on") <p class="col-span-2 text-xs text-red-600 sm:col-span-4">{{ $message }}</p> @enderror
                </div>
            @endforeach
        </div>
        <x-slot:footer>
            <x-button variant="secondary" x-on:click="show = false">Renunță</x-button>
            <x-button wire:click="savePlan" wire:loading.attr="disabled" wire:target="savePlan">Salvează</x-button>
        </x-slot:footer>
    </x-modal>
</div>
