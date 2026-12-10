<div>
    <x-page-header title="Abonament" :subtitle="$tenant->name" />

    @if ($status === 'proba')
        <x-card class="mb-5 border-blue-200 bg-blue-50/50">
            <p class="text-sm text-blue-900">Ești în perioada de probă gratuită: mai ai <strong>{{ $days }} {{ $days === 1 ? 'zi' : 'zile' }}</strong> (până pe {{ $tenant->trial_ends_at->format('d.m.Y') }}).</p>
        </x-card>
    @elseif ($status === 'activ')
        <x-card class="mb-5 border-green-200 bg-green-50/50">
            <p class="text-sm text-green-900">Abonament activ până pe <strong>{{ $paidUntil->format('d.m.Y') }}</strong>.</p>
        </x-card>
    @else
        <x-card class="mb-5 border-amber-200 bg-amber-50/60">
            <p class="text-sm text-amber-900"><strong>Perioada {{ $paidUntil ? 'abonamentului' : 'de probă' }} s-a încheiat.</strong> Datele firmei sunt păstrate; după plata abonamentului totul revine exact cum era.</p>
        </x-card>
    @endif

    <div class="grid grid-cols-1 gap-5 lg:grid-cols-2">
        <x-card title="Planuri">
            <ul class="space-y-3">
                @foreach ($plans as $p)
                    <li class="rounded-lg border border-line p-3">
                        <p class="font-medium text-ink">{{ $p['name'] }} · {{ $p['price'] ? $p['price'].' lei / lună + TVA' : 'preț la cerere' }}</p>
                        <p class="text-sm text-ink-muted">{{ $p['for'] }}</p>
                    </li>
                @endforeach
            </ul>
            <p class="mt-3 text-sm text-ink-muted">Plata se face prin transfer bancar, pe baza facturii. La plata anuală, 2 luni gratuite.</p>
        </x-card>

        @can('manage-company')
            <x-card title="Cere abonamentul" description="Primești factura pe email; după plată abonamentul se activează.">
                @if ($requestedAt)
                    <p class="mb-3 rounded-lg bg-gray-50 p-3 text-sm text-ink-muted">Ai trimis o cerere pe {{ \Illuminate\Support\Carbon::parse($requestedAt)->format('d.m.Y H:i') }}. Te contactăm în curând{{ $contact ? ' (sau scrie la '.$contact.')' : '' }}.</p>
                @endif
                <form wire:submit="request" class="space-y-4">
                    <x-select label="Plan" wire:model="plan" :options="collect($plans)->pluck('name', 'name')->all()" />
                    <x-select label="Plată" wire:model="period" :options="['lunar' => 'Lunar', 'anual' => 'Anual (2 luni gratuite)']" />
                    <div>
                        <label class="mb-1 block text-sm font-medium text-ink">Date de facturare</label>
                        <textarea wire:model="billingDetails" rows="4" class="form-control" placeholder="Denumire, CUI, Nr. Reg. Com., adresă"></textarea>
                        @error('billingDetails') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div class="flex justify-end"><x-button type="submit" icon="send">Trimite cererea</x-button></div>
                </form>
            </x-card>
        @endcan
    </div>
</div>
