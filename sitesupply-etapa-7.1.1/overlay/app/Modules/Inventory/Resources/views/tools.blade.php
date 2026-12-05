@use('App\Shared\Support\Format')
<div>
    <x-page-header title="Scule și echipamente" subtitle="Cine are ce sculă sau echipament, pe ce șantier și de când.">
        @if ($canEdit)
            <x-slot:actions><x-button icon="plus" wire:click="newTool">Sculă nouă</x-button></x-slot:actions>
        @endif
    </x-page-header>

    <div class="mb-4 flex flex-col gap-3 sm:flex-row">
        <div class="relative sm:w-80">
            <x-icon name="search" class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-gray-400" />
            <input type="search" wire:model.live.debounce.300ms="search" placeholder="Caută după denumire, cod, categorie…" class="form-control pl-9">
        </div>
        <select wire:model.live="status" class="form-control sm:w-56">
            <option value="">Toate</option><option value="folosinta">Date în folosință</option><option value="liber">Libere (în depozit)</option>
        </select>
    </div>

    <x-card :padding="false">
        @if ($tools->isEmpty())
            <x-empty-state icon="cube" title="Nicio sculă în evidență" text="Adaugă sculele și echipamentele (bormașini, schele, nivele laser …) ca să știi la cine sunt." />
        @else
            <ul class="divide-y divide-line">
                @foreach ($tools as $t)
                    <li wire:key="tool-{{ $t->id }}" class="flex flex-col gap-3 px-4 py-3 sm:flex-row sm:items-center sm:justify-between sm:px-5">
                        <div class="min-w-0">
                            <p class="font-medium text-ink">{{ $t->name }} @if ($t->code)<span class="text-sm font-normal text-ink-muted">· {{ $t->code }}</span>@endif</p>
                            @if ($t->current)
                                <p class="text-sm text-amber-800">La <strong>{{ $t->current->holder }}</strong>{{ $t->current->site ? ' · '.$t->current->site->name : '' }} · din {{ Format::date($t->current->given_on) }} ({{ (int) $t->current->given_on->diffInDays(today()) }} zile)</p>
                            @else
                                <p class="text-sm text-green-700">Liberă (în depozit){{ $t->category ? ' · '.$t->category : '' }}</p>
                            @endif
                            @if ($t->assignments->count() > ($t->current ? 1 : 0))
                                <details class="mt-1 text-xs text-ink-muted">
                                    <summary class="cursor-pointer">Istoric</summary>
                                    <ul class="mt-1 space-y-0.5">
                                        @foreach ($t->assignments as $a)
                                            <li>{{ $a->holder }}{{ $a->site ? ' · '.$a->site->name : '' }}: {{ Format::date($a->given_on) }} → {{ $a->returned_on ? Format::date($a->returned_on) : 'acum' }}</li>
                                        @endforeach
                                    </ul>
                                </details>
                            @endif
                        </div>
                        @if ($canEdit)
                            <div class="flex shrink-0 flex-wrap gap-2">
                                @if ($t->current)
                                    <x-button size="sm" variant="secondary" wire:click="returnTool({{ $t->id }})">Returnată</x-button>
                                    <x-button size="sm" variant="ghost" wire:click="openAssign({{ $t->id }})">Mută la altcineva</x-button>
                                @else
                                    <x-button size="sm" wire:click="openAssign({{ $t->id }})">Dă în folosință</x-button>
                                @endif
                                <x-button size="sm" variant="ghost" icon="pencil" wire:click="editTool({{ $t->id }})" />
                            </div>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </x-card>

    <x-modal wire:model="showTool" :title="$editingId ? 'Editează scula' : 'Sculă nouă'">
        <form id="tool-form" wire:submit="saveTool" class="space-y-4">
            <x-input label="Denumire" wire:model="tool.name" placeholder="Bormașină rotopercutor Bosch" required />
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <x-input label="Cod / nr. inventar / serie" wire:model="tool.code" />
                <x-input label="Categorie" wire:model="tool.category" placeholder="Electrice, Schele, Măsură …" />
            </div>
            <x-input label="Observații" wire:model="tool.notes" />
        </form>
        <x-slot:footer>
            @if ($editingId)
                <x-button variant="ghost" class="text-red-600 sm:mr-auto" wire:click="deleteTool({{ $editingId }})" wire:confirm="Scoți scula din evidență? Istoricul rămâne.">Scoate din evidență</x-button>
            @endif
            <x-button variant="secondary" x-on:click="show = false">Renunță</x-button>
            <x-button type="submit" form="tool-form">Salvează</x-button>
        </x-slot:footer>
    </x-modal>

    @if ($assignTool)
        <div class="fixed inset-0 z-50 flex items-end justify-center sm:items-center sm:p-4">
            <div class="absolute inset-0 bg-gray-900/50" wire:click="$set('assignToolId', null)"></div>
            <form wire:submit="saveAssign" class="relative w-full space-y-4 rounded-t-2xl bg-white p-5 shadow-xl sm:max-w-lg sm:rounded-2xl">
                <h2 class="text-lg font-semibold">Dă în folosință: {{ $assignTool->name }}</h2>
                <x-input label="Cine o preia (persoană / echipă)" wire:model="assign.holder" placeholder="ex. Echipa instalatori – Ionel" required />
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <x-select label="Șantier" wire:model="assign.site_id" :options="$sites->all()" placeholder="— fără șantier —" />
                    <x-input label="Data" type="date" wire:model="assign.given_on" />
                </div>
                <x-input label="Observații" wire:model="assign.notes" placeholder="stare, accesorii …" />
                <div class="flex justify-end gap-2">
                    <x-button variant="secondary" wire:click="$set('assignToolId', null)">Renunță</x-button>
                    <x-button type="submit" icon="check">Salvează</x-button>
                </div>
            </form>
        </div>
    @endif
</div>
