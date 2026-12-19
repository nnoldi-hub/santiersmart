<div>
    <x-page-header title="Platformă" subtitle="Toate firmele din aplicație. Vizibil doar pentru administratorii aplicației (SITESUPPLY_PLATFORM_ADMINS).">
        <x-slot:actions>
            <x-button variant="secondary" icon="sparkles" wire:click="createDemo" wire:loading.attr="disabled" wire:target="createDemo">
                <span wire:loading.remove wire:target="createDemo">Firmă demo</span><span wire:loading wire:target="createDemo">Se creează…</span>
            </x-button>
            <x-button icon="plus" wire:click="$set('showForm', true)">Firmă nouă</x-button>
        </x-slot:actions>
    </x-page-header>

    <x-card :padding="false">
        <ul class="divide-y divide-line">
            @foreach ($tenants as $row)
                @php $t = $row['tenant']; @endphp
                <li wire:key="t-{{ $t->id }}" class="flex flex-col gap-3 px-4 py-3 sm:flex-row sm:items-center sm:justify-between sm:px-5">
                    <div class="min-w-0">
                        <p class="font-medium text-ink">
                            {{ $t->name }} <span class="font-normal text-ink-muted">#{{ $t->id }}</span>
                            @if ($t->id === $myTenantId)<x-status-badge color="blue" class="ml-1">firma ta</x-status-badge>@endif
                            @if ($row['demo'])<x-status-badge color="brand" class="ml-1">demo</x-status-badge>@endif
                            @if ($row['health'])<x-status-badge :color="$row['health'][0]" class="ml-1">{{ $row['health'][1] }}</x-status-badge>@endif
                            @unless ($t->is_active)<x-status-badge color="red" class="ml-1">suspendată</x-status-badge>@endunless
                            @switch ($row['billing'])
                                @case('proba')<x-status-badge color="blue" class="ml-1">{{ \App\Modules\Billing\Support\Billing::launch() ? 'lansare' : 'probă' }} · {{ $row['days'] }} zile</x-status-badge>@break
                                @case('activ')<x-status-badge color="green" class="ml-1">abonament · {{ $row['days'] }} zile</x-status-badge>@break
                                @case('expirat')<x-status-badge color="amber" class="ml-1">{{ \App\Modules\Billing\Support\Billing::launch() ? 'gratuit încheiat (nu e blocată)' : 'expirat' }}</x-status-badge>@break
                            @endswitch
                            @if ($row['requested'])<x-status-badge color="brand" class="ml-1">cere abonament: {{ $row['requested'] }}</x-status-badge>@endif
                        </p>
                        <p class="text-sm text-ink-muted">
                            {{ $row['users'] }} utilizatori · {{ $row['sites'] }} șantiere ({{ $row['active_sites'] }} active{{ $row['tier'] ? ' → '.($row['tier']['from'] ? 'de la ' : '').$row['tier']['monthly'].' lei/lună' : '' }}{{ $row['locked'] ? ', preț de lansare blocat' : '' }}) · {{ $row['orders'] }} comenzi ({{ $row['orders30'] }} în 30 de zile)
                            · ultima săptămână: {{ $row['activity'][0] }} comenzi, {{ $row['activity'][1] }} recepții
                            @if ($row['last_work']) · ultima comandă / recepție {{ \Illuminate\Support\Carbon::parse($row['last_work'])->diffForHumans() }} @endif
                            · creată {{ $t->created_at?->format('d.m.Y') }}
                            @if ($row['last_login']) · ultima conectare {{ \Illuminate\Support\Carbon::parse($row['last_login'])->diffForHumans() }} @endif
                        </p>
                    </div>
                    <div class="flex shrink-0 gap-2">
                        @if ($t->is_active && $t->id !== $myTenantId)
                            <form method="POST" action="{{ route('platform.enter', $t->id) }}">
                                @csrf
                                <x-button type="submit" size="sm" icon="arrow-right">Intră</x-button>
                            </form>
                        @endif
                        @if ($row['billing'] !== 'negestionat')
                            <div x-data="{ open: false }" class="relative">
                                <x-button size="sm" variant="secondary" x-on:click="open = !open">Abonament</x-button>
                                <div x-show="open" x-cloak x-on:click.outside="open = false" class="absolute right-0 z-30 mt-2 w-60 rounded-xl border border-line bg-white p-1 shadow-lg">
                                    <button type="button" wire:click="activate({{ $t->id }}, 1)" x-on:click="open = false" class="block w-full rounded-lg px-3 py-2 text-left text-sm hover:bg-gray-50">Plată primită: +1 lună</button>
                                    <button type="button" wire:click="activate({{ $t->id }}, 12)" x-on:click="open = false" class="block w-full rounded-lg px-3 py-2 text-left text-sm hover:bg-gray-50">Plată primită: +12 luni</button>
                                    <button type="button" wire:click="extendTrial({{ $t->id }}, 14)" x-on:click="open = false" class="block w-full rounded-lg px-3 py-2 text-left text-sm hover:bg-gray-50">Prelungește proba cu 14 zile</button>
                                </div>
                            </div>
                        @endif
                        @if ($row['demo'])
                            <x-button size="sm" variant="ghost" wire:click="deleteDemo({{ $t->id }})" wire:confirm="Ștergi firma demo cu toate datele ei?">Șterge demo</x-button>
                        @elseif ($t->id !== $myTenantId)
                            <x-button size="sm" variant="ghost" wire:click="toggleActive({{ $t->id }})"
                                      wire:confirm="{{ $t->is_active ? 'Suspenzi firma? Utilizatorii ei nu se mai pot conecta.' : 'Reactivezi firma?' }}">{{ $t->is_active ? 'Suspendă' : 'Reactivează' }}</x-button>
                        @endif
                    </div>
                </li>
            @endforeach
        </ul>
    </x-card>

    <x-modal wire:model="showForm" title="Firmă nouă">
        <form id="tenant-form" wire:submit="create" class="space-y-4">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <x-input label="Denumirea firmei" wire:model="company" />
                <x-input label="CUI (opțional)" wire:model="cui" />
                <x-input label="Administrator – nume" wire:model="admin_name" />
                <x-input label="Administrator – email" type="email" wire:model="admin_email" placeholder="ex. adresa+test@gmail.com" />
                <x-input label="Parolă (min. 8 caractere)" type="password" wire:model="admin_password" />
            </div>
            <p class="text-xs text-ink-muted">Firma pornește cu toate modulele oprite. După creare apeși „Intră” ca să lucrezi în ea ca administratorul ei.</p>
        </form>
        <x-slot:footer>
            <x-button variant="secondary" x-on:click="show = false">Renunță</x-button>
            <x-button type="submit" form="tenant-form">Creează firma</x-button>
        </x-slot:footer>
    </x-modal>
</div>
