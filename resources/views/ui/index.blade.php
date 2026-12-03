@component('layouts.app', ['title' => 'Design system'])
    <x-page-header title="Design system" subtitle="Componentele reutilizabile ale aplicației. Fiecare ecran nou se construiește din ele.">
        <x-slot:actions>
            <x-button variant="secondary" icon="download">Secundar</x-button>
            <x-button icon="plus">Acțiune principală</x-button>
        </x-slot:actions>
    </x-page-header>

    <div class="space-y-6">
        <x-card title="Butoane" description="x-button · variant: primary, secondary, danger, ghost · size: sm, md, lg">
            <div class="flex flex-wrap gap-3">
                <x-button>Primar</x-button>
                <x-button variant="secondary">Secundar</x-button>
                <x-button variant="danger">Șterge</x-button>
                <x-button variant="ghost">Ghost</x-button>
                <x-button size="sm" icon="pencil" variant="secondary">Mic</x-button>
                <x-button size="lg" icon="camera">Recepție nouă</x-button>
                <x-button disabled>Dezactivat</x-button>
            </div>
        </x-card>

        <x-card title="Indicatori" description="x-stat-card · tone: neutral, brand, green, amber, red">
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
                <x-stat-card label="Comenzi deschise" value="37" icon="document" tone="brand" />
                <x-stat-card label="Comenzi complete" value="154" icon="check-circle" tone="green" />
                <x-stat-card label="Întârzieri" value="8" icon="warning" tone="red" hint="3 peste 5 zile" />
                <x-stat-card label="Valoare nelivrată" value="35.200 lei" icon="truck" />
            </div>
        </x-card>

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
            <x-card title="Badge-uri de status" description="x-status-badge · color + dot">
                <div class="flex flex-wrap gap-2">
                    <x-status-badge color="gray" dot>Draft</x-status-badge>
                    <x-status-badge color="blue" dot>Trimis</x-status-badge>
                    <x-status-badge color="amber" dot>Livrat parțial</x-status-badge>
                    <x-status-badge color="green" dot>Livrat integral</x-status-badge>
                    <x-status-badge color="red" dot>Întârziat 5 zile</x-status-badge>
                    <x-status-badge color="brand">Administrator</x-status-badge>
                </div>
            </x-card>

            <x-card title="Progres cantitate" description="x-quantity-progress · Comandat / Livrat / Rest">
                <div class="space-y-4">
                    <x-quantity-progress :ordered="100" :delivered="0" unit="saci" />
                    <x-quantity-progress :ordered="100" :delivered="50" unit="saci" />
                    <x-quantity-progress :ordered="200" :delivered="200" unit="plăci" />
                    <x-quantity-progress :ordered="50" :delivered="55" unit="buc" />
                </div>
            </x-card>
        </div>

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
            <x-card title="Formular" description="x-input, x-select, x-toggle · erori afișate automat">
                <div class="space-y-4">
                    <x-input label="Denumire șantier" name="demo_name" placeholder="Bloc Militari" />
                    <x-input label="Cantitate" name="demo_qty" type="number" inputmode="decimal" hint="În unitatea de măsură a produsului" />
                    <x-select label="Unitate de măsură" name="demo_unit" :options="['buc' => 'Bucăți', 'sac' => 'Saci', 'm2' => 'm²']" />
                    <x-toggle label="Notificări email" description="Primește un rezumat zilnic" checked />
                </div>
            </x-card>

            <x-card title="Încărcare fișier" description="x-file-upload · pe telefon poate deschide direct camera">
                <x-file-upload label="Fotografiază avizul" camera />
            </x-card>
        </div>

        <x-data-table>
            <x-slot:head>
                <th>Produs</th><th class="text-right">Comandat</th><th class="text-right">Livrat</th><th class="text-right">Rest</th><th>Status</th>
            </x-slot:head>
            @foreach ([['Ciment 40 kg', 100, 80, 'amber', 'Parțial'], ['Rigips 12,5 mm', 200, 200, 'green', 'Complet'], ['Adeziv gresie', 50, 20, 'amber', 'Parțial']] as [$p, $o, $d, $c, $s])
                <tr>
                    <td class="font-medium">{{ $p }}</td>
                    <td class="text-right tabular-nums">{{ $o }}</td>
                    <td class="text-right tabular-nums">{{ $d }}</td>
                    <td class="text-right tabular-nums font-medium">{{ $o - $d }}</td>
                    <td><x-status-badge :color="$c" dot>{{ $s }}</x-status-badge></td>
                </tr>
            @endforeach
            <x-slot:cards>
                @foreach ([['Ciment 40 kg', 100, 80], ['Rigips 12,5 mm', 200, 200], ['Adeziv gresie', 50, 20]] as [$p, $o, $d])
                    <div class="p-4">
                        <p class="mb-2 font-medium">{{ $p }}</p>
                        <x-quantity-progress :ordered="$o" :delivered="$d" />
                    </div>
                @endforeach
            </x-slot:cards>
        </x-data-table>

        <x-card title="Stare goală" description="x-empty-state" :padding="false">
            <x-empty-state title="Nicio comandă încă" text="Importă primul Excel de comandă ca să vezi situația pe șantier.">
                <x-button icon="plus" size="sm">Importă Excel</x-button>
            </x-empty-state>
        </x-card>
    </div>

    <x-fab label="Acțiune" icon="plus" />
@endcomponent
