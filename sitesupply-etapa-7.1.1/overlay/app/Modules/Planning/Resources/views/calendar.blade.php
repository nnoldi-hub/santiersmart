@php
    $months = ['ianuarie', 'februarie', 'martie', 'aprilie', 'mai', 'iunie', 'iulie', 'august', 'septembrie', 'octombrie', 'noiembrie', 'decembrie'];
    $chip = [
        'red' => 'bg-red-100 text-red-800', 'brand' => 'bg-brand-100 text-brand-800', 'green' => 'bg-green-100 text-green-800',
        'blue' => 'bg-blue-100 text-blue-800', 'amber' => 'bg-amber-100 text-amber-800', 'gray' => 'bg-gray-100 text-gray-700',
    ];
    $dot = [
        'red' => 'bg-red-500', 'brand' => 'bg-brand-500', 'green' => 'bg-green-500',
        'blue' => 'bg-blue-500', 'amber' => 'bg-amber-500', 'gray' => 'bg-gray-400',
    ];
@endphp
<div>
    <x-page-header title="Planificare" subtitle="Ce trebuie comandat și până când, ce livrări vin și mementourile tale.">
        <x-slot:actions>
            <x-button icon="plus" wire:click="newReminder">Memento nou</x-button>
        </x-slot:actions>
    </x-page-header>

    {{-- Bara de control --}}
    <div class="mb-4 flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
        <div class="flex gap-1 rounded-lg bg-gray-100 p-1 text-sm">
            @foreach (['agenda' => 'Agendă', 'luna' => 'Lună'] as $key => $label)
                <button type="button" wire:click="$set('mode', '{{ $key }}')"
                        @class(['flex-1 rounded-md px-4 py-1.5 font-medium transition lg:flex-none', 'bg-white text-ink shadow-xs' => $mode === $key, 'text-ink-muted hover:text-ink' => $mode !== $key])>{{ $label }}</button>
            @endforeach
        </div>
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
            <select wire:model.live="site" class="form-control sm:w-56">
                <option value="">Toate șantierele</option>
                @foreach ($sites as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
            </select>
            <div class="flex flex-wrap gap-2 text-sm">
                @foreach ($typeLabels as $key => $label)
                    <label class="flex cursor-pointer items-center gap-1.5 rounded-full border border-line bg-white px-3 py-1.5 has-[:checked]:border-brand-400 has-[:checked]:bg-brand-50">
                        <input type="checkbox" wire:model.live="types" value="{{ $key }}" class="size-3.5 rounded border-gray-300 text-brand-600 focus:ring-brand-500">
                        {{ $label }}
                    </label>
                @endforeach
            </div>
        </div>
    </div>

    @if ($mode === 'agenda')
        <div class="space-y-5">
            @php $empty = collect($agenda)->every(fn ($items) => $items->isEmpty()); @endphp
            @if ($empty)
                <x-card :padding="false"><x-empty-state icon="check-circle" title="Nimic de planificat" text="Adaugă necesarul de materiale pe șantiere (cu data necesară) sau un memento." /></x-card>
            @endif
            @foreach ($agenda as $section => $items)
                @continue($items->isEmpty())
                <x-card :padding="false" :class="$section === 'Întârziate' ? 'border-red-200' : ''">
                    <div class="flex items-center justify-between border-b border-line px-4 py-3 sm:px-5">
                        <h2 @class(['text-base font-semibold', 'text-red-700' => $section === 'Întârziate'])>{{ $section }}</h2>
                        <span class="text-sm text-ink-muted">{{ $items->count() }}</span>
                    </div>
                    <div class="divide-y divide-line">
                        @foreach ($items as $event)
                            <div wire:key="ag-{{ $event['key'] }}">@include('planning::partials.event', ['event' => $event])</div>
                        @endforeach
                    </div>
                </x-card>
            @endforeach
        </div>
    @else
        <x-card :padding="false">
            <div class="flex items-center justify-between border-b border-line px-4 py-3">
                <button type="button" wire:click="previousMonth" class="rounded-lg px-3 py-1.5 text-sm font-medium hover:bg-gray-100">←</button>
                <div class="flex items-center gap-3">
                    <h2 class="text-base font-semibold capitalize">{{ $months[$monthDate->month - 1] }} {{ $monthDate->year }}</h2>
                    <button type="button" wire:click="goToday" class="rounded-md border border-line px-2 py-0.5 text-xs font-medium hover:bg-gray-50">Azi</button>
                </div>
                <button type="button" wire:click="nextMonth" class="rounded-lg px-3 py-1.5 text-sm font-medium hover:bg-gray-100">→</button>
            </div>

            <div class="grid grid-cols-7 border-b border-line bg-gray-50 text-center text-xs font-medium uppercase text-ink-muted">
                @foreach (['Lu', 'Ma', 'Mi', 'Jo', 'Vi', 'Sâ', 'Du'] as $d)<div class="py-2">{{ $d }}</div>@endforeach
            </div>

            <div class="grid grid-cols-7">
                @foreach ($weeks as $week)
                    @foreach ($week as $day)
                        @php
                            $key = $day->toDateString();
                            $items = $byDay[$key] ?? collect();
                            $inMonth = $day->month === $monthDate->month;
                        @endphp
                        <button type="button" wire:click="selectDay('{{ $key }}')" wire:key="d-{{ $key }}"
                                @class(['min-h-16 border-b border-r border-line p-1 text-left align-top transition sm:min-h-24 sm:p-1.5',
                                        'bg-gray-50/70 text-ink-muted' => ! $inMonth,
                                        'ring-2 ring-inset ring-brand-500' => $selectedDay === $key,
                                        'hover:bg-brand-50/40' => $selectedDay !== $key])>
                            <span @class(['inline-flex size-6 items-center justify-center rounded-full text-xs font-medium',
                                          'bg-brand-600 text-white' => $day->isToday()])>{{ $day->day }}</span>
                            {{-- telefon: puncte; desktop: etichete --}}
                            <div class="mt-0.5 flex flex-wrap gap-0.5 sm:hidden">
                                @foreach ($items->take(4) as $e)<span class="size-1.5 rounded-full {{ $dot[$e['color']] ?? $dot['gray'] }}"></span>@endforeach
                            </div>
                            <div class="mt-0.5 hidden space-y-0.5 sm:block">
                                @foreach ($items->take(3) as $e)
                                    <p class="truncate rounded px-1 py-0.5 text-[11px] leading-tight {{ $chip[$e['color']] ?? $chip['gray'] }}">{{ $e['title'] }}</p>
                                @endforeach
                                @if ($items->count() > 3)<p class="px-1 text-[11px] text-ink-muted">+{{ $items->count() - 3 }}</p>@endif
                            </div>
                        </button>
                    @endforeach
                @endforeach
            </div>
        </x-card>

        @if ($selectedDay)
            <x-card :padding="false" class="mt-4">
                <div class="flex items-center justify-between border-b border-line px-4 py-3 sm:px-5">
                    <h2 class="text-base font-semibold">{{ \Carbon\Carbon::parse($selectedDay)->format('d.m.Y') }}</h2>
                    <x-button size="sm" variant="secondary" icon="plus" wire:click="newReminder('{{ $selectedDay }}')">Memento în această zi</x-button>
                </div>
                @if ($dayEvents->isEmpty())
                    <p class="px-5 py-4 text-sm text-ink-muted">Nimic planificat în această zi.</p>
                @else
                    <div class="divide-y divide-line">
                        @foreach ($dayEvents as $event)
                            <div wire:key="de-{{ $event['key'] }}">@include('planning::partials.event', ['event' => $event])</div>
                        @endforeach
                    </div>
                @endif
            </x-card>
        @endif
    @endif

    <p class="mt-4 text-xs text-ink-muted">
        <strong>De comandat</strong>: data necesară din necesarul șantierului minus timpul de livrare al materialului
        (implicit {{ config('sitesupply.planning.default_lead_time_days') }} zile). <strong>Livrări</strong>: termenul confirmat de furnizor, altfel data necesară de pe comandă.
        Atenționările automate se trimit în fiecare dimineață (clopoțelul din meniu și email).
    </p>

    <x-modal wire:model="showReminder" :title="$editingReminderId ? 'Editează mementoul' : 'Memento nou'">
        <form id="reminder-form" wire:submit="saveReminder" class="space-y-4">
            <x-input label="Ce trebuie făcut" wire:model="reminder.title" placeholder="Sună la Dedeman pentru termenul la BCA" required />
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <x-input label="Data" type="date" wire:model="reminder.due_on" />
                <x-select label="Pentru" wire:model="reminder.assigned_to" :options="$users->all()" placeholder="— eu —" />
            </div>
            <x-select label="Șantier" wire:model="reminder.site_id" :options="$sites->all()" placeholder="— general —" />
            <div class="space-y-1.5">
                <label class="block text-sm font-medium text-ink" for="rem-notes">Detalii</label>
                <textarea id="rem-notes" wire:model="reminder.notes" rows="3" class="form-control"></textarea>
            </div>
        </form>
        <x-slot:footer>
            @if ($editingReminderId)
                <x-button variant="ghost" class="text-red-600 sm:mr-auto" wire:click="deleteReminder({{ $editingReminderId }})" wire:confirm="Ștergi mementoul?">Șterge</x-button>
                <x-button variant="secondary" icon="check" wire:click="completeReminder({{ $editingReminderId }})">Rezolvat</x-button>
            @endif
            <x-button variant="secondary" x-on:click="show = false">Renunță</x-button>
            <x-button type="submit" form="reminder-form" wire:loading.attr="disabled" wire:target="saveReminder">Salvează</x-button>
        </x-slot:footer>
    </x-modal>
</div>
