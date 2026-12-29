@use('App\Shared\Support\Format')
@use('App\Modules\Orders\Enums\OrderStatus')
<div>
    <div class="mb-5 flex flex-col gap-4 sm:mb-6 lg:flex-row lg:items-end lg:justify-between">
        <div class="min-w-0">
            <a href="{{ route('sites.show', $order->site_id) }}" wire:navigate class="text-sm font-medium text-ink-muted hover:text-ink">← {{ $order->site?->name }}</a>
            <div class="mt-1 flex flex-wrap items-center gap-2">
                <h1 class="text-xl font-semibold tracking-tight sm:text-2xl">Comanda {{ $order->number }}</h1>
                <x-status-badge :color="$order->status->color()" dot>{{ $order->status->label() }}</x-status-badge>
            </div>
            <p class="mt-1 text-sm text-ink-muted">
                {{ $order->supplier?->name }}@if ($order->supplier?->setting('test')) <x-status-badge color="brand">TEST</x-status-badge>@endif · {{ Format::date($order->order_date) }}
                @if ($order->supplier_reference) · Ref. {{ $order->supplier_reference }} @endif
                @if ($order->creator) · creată de {{ $order->creator->name }} @endif
            </p>
            @if ($order->emailed_at)
                <p class="mt-1 text-xs text-ink-muted">Trimisă pe email la {{ $order->emailed_to }} · {{ $order->emailed_at->format('d.m.Y H:i') }}
                    @if ($order->confirmation_reminders) · {{ $order->confirmation_reminders }} {{ $order->confirmation_reminders === 1 ? 'reamintire' : 'reamintiri' }} de confirmare @endif
                </p>
            @endif
            @if ($order->supplier && $order->status->isEditable() && ($anafWarning = \App\Shared\Anaf\SupplierStatus::warning($order->supplier)) && $anafWarning['level'] === 'red')
                <p class="mt-2 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-800">⚠ {{ $anafWarning['text'] }}</p>
            @endif
        </div>

        <div class="flex flex-wrap gap-2">
            <div x-data="{ open: false }" class="relative">
                <x-button variant="secondary" icon="download" x-on:click="open = !open">Export</x-button>
                <div x-show="open" x-cloak x-on:click.outside="open = false" x-transition
                     class="absolute right-0 z-30 mt-2 w-48 rounded-xl border border-line bg-white p-1 shadow-lg">
                    <a href="{{ route('orders.export', [$order->id, 'pdf']) }}" class="flex rounded-lg px-3 py-2 text-sm hover:bg-gray-50">PDF (de trimis furnizorului)</a>
                    <a href="{{ route('orders.export', [$order->id, 'xlsx']) }}" class="flex rounded-lg px-3 py-2 text-sm hover:bg-gray-50">Excel (.xlsx)</a>
                </div>
            </div>
            @if ($order->status->acceptsDeliveries())
                @can('receive-deliveries')
                    <x-button icon="truck" :href="route('deliveries.create', ['site' => $order->site_id, 'supplier' => $order->supplier_id])" wire:navigate class="flex-1 sm:flex-none">Recepție nouă</x-button>
                @endcan
            @endif
            @can('manage-orders')
                @if (in_array($order->status, [OrderStatus::Draft, OrderStatus::Sent, OrderStatus::Partial], true))
                    <x-button icon="send" wire:click="openSend" class="flex-1 sm:flex-none">{{ $order->emailed_at ? 'Retrimite furnizorului' : 'Trimite furnizorului' }}</x-button>
                @endif
                @if ($order->status === OrderStatus::Draft)
                    <x-button variant="secondary" icon="check" wire:click="markSent" class="flex-1 sm:flex-none">Marchează trimisă</x-button>
                @endif
                @if ($order->status->isEditable())
                    <div x-data="{ open: false }" class="relative flex-1 sm:flex-none">
                        <x-button variant="secondary" icon="check-circle" x-on:click="open = !open" class="w-full">Confirmare furnizor</x-button>
                        <div x-show="open" x-cloak x-on:click.outside="open = false" x-transition
                             class="absolute right-0 z-30 mt-2 w-64 rounded-xl border border-line bg-white p-1 shadow-lg">
                            <button type="button" wire:click="openConfirm" x-on:click="open = false" class="flex w-full flex-col rounded-lg px-3 py-2 text-left hover:bg-gray-50">
                                <span class="text-sm font-medium">Completează manual</span>
                                <span class="text-xs text-ink-muted">cantități și termene pe fiecare linie</span>
                            </button>
                            <a href="{{ route('orders.confirmation-import', $order->id) }}" wire:navigate class="flex w-full flex-col rounded-lg px-3 py-2 text-left hover:bg-gray-50">
                                <span class="text-sm font-medium">Importă din Excel</span>
                                <span class="text-xs text-ink-muted">fișierul primit de la furnizor</span>
                            </a>
                            <a href="{{ route('replies.create', ['comanda' => $order->id]) }}" wire:navigate class="flex w-full flex-col rounded-lg px-3 py-2 text-left hover:bg-gray-50">
                                <span class="text-sm font-medium">Lipește răspunsul scris</span>
                                <span class="text-xs text-ink-muted">email / WhatsApp – citit automat, verifici și aplici</span>
                            </a>
                        </div>
                    </div>
                    <x-button variant="secondary" icon="pencil" :href="route('orders.edit', $order->id)" wire:navigate class="flex-1 sm:flex-none">Editează</x-button>
                @endif
                <div x-data="{ open: false }" class="relative">
                    <x-button variant="secondary" icon="dots" x-on:click="open = !open" aria-label="Mai multe acțiuni" />
                    <div x-show="open" x-cloak x-on:click.outside="open = false" x-transition
                         class="absolute right-0 z-30 mt-2 w-56 rounded-xl border border-line bg-white p-1 shadow-lg">
                        @if (in_array($order->status, [OrderStatus::Draft, OrderStatus::Sent, OrderStatus::Partial], true))
                            <button type="button" wire:click="cancel" wire:confirm="Anulezi comanda? Restul nelivrat nu va mai apărea în situații."
                                    class="flex w-full rounded-lg px-3 py-2 text-left text-sm hover:bg-gray-50">Anulează comanda</button>
                        @endif
                        @if ($order->status === OrderStatus::Cancelled)
                            <button type="button" wire:click="reopen" class="flex w-full rounded-lg px-3 py-2 text-left text-sm hover:bg-gray-50">Redeschide comanda</button>
                        @endif
                        <button type="button" wire:click="delete" wire:confirm="Ștergi definitiv comanda {{ $order->number }}?"
                                class="flex w-full rounded-lg px-3 py-2 text-left text-sm text-red-600 hover:bg-red-50">Șterge comanda</button>
                    </div>
                </div>
            @endcan
        </div>
    </div>

    @foreach ($pendingReplies as $pr)
        <a href="{{ route('replies.show', $pr->id) }}" wire:navigate class="mb-4 flex items-start gap-3 rounded-xl border border-blue-200 bg-blue-50 p-4 text-sm text-blue-900 hover:bg-blue-100">
            <x-icon name="envelope" class="mt-0.5 size-5 shrink-0" />
            <span><strong>Răspuns de la furnizor de verificat</strong> ({{ $pr->created_at->format('d.m H:i') }})@if (! empty($pr->proposal['summary'])): {{ $pr->proposal['summary'] }}@endif – deschide, verifică și aplică.</span>
        </a>
    @endforeach

    @if ($order->status === OrderStatus::Draft)
        <div class="mb-4 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
            Comanda e <strong>ciornă</strong>: nu apare încă în situația șantierului și nu acceptă recepții. Marchează-o „trimisă” după ce o transmiți furnizorului.
        </div>
    @endif

    @if ($risks->isNotEmpty())
        <div class="mb-4 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-900">
            <p class="mb-2 flex items-center gap-2 font-semibold"><x-icon name="warning" class="size-5" /> Riscuri pe această comandă</p>
            <ul class="space-y-1">
                @foreach ($risks as $line)
                    <li>
                        <strong>{{ $line->product?->name }}</strong>:
                        @if ($line->isSupplierLate())
                            termenul confirmat ({{ Format::date($line->confirmed_date) }}) a trecut și mai sunt {{ Format::qty($line->remainingQuantity()) }} {{ $line->unit->label() }} de livrat.
                        @elseif ($line->hasDateRisk())
                            furnizorul a confirmat {{ Format::date($line->confirmed_date) }}, dar e nevoie pe șantier din {{ Format::date($line->needed_by) }} (+{{ $line->riskDays() }} {{ $line->riskDays() === 1 ? 'zi' : 'zile' }}).
                        @else
                            {{ mb_strtolower($line->confirmation_status->label()) }}: {{ Format::qty($line->confirmed_quantity ?? 0) }} din {{ Format::qty($line->quantity) }} {{ $line->unit->label() }}.
                        @endif
                    </li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="grid grid-cols-2 gap-3 xl:grid-cols-4">
        <x-stat-card label="Linii livrate integral" :value="$progress['done'].' / '.$progress['total']" icon="check-circle" tone="green" />
        <x-stat-card label="Recepții" :value="$deliveries->count()" icon="truck" tone="brand" />
        <x-stat-card label="Valoare comandă" :value="$total ? Format::money($total) : '—'" icon="document" />
        <x-stat-card label="Valoare nelivrată" :value="$total ? Format::money($remainingValue) : '—'" icon="cube" tone="amber" />
    </div>

    <div class="mt-5">
        <x-data-table :empty="$order->lines->isEmpty()">
            <x-slot:head>
                <th>Produs</th>
                <th class="text-right">Comandat</th>
                <th class="text-right">Livrat</th>
                <th class="text-right">Rest</th>
                <th class="text-right">Facturat</th>
                <th class="w-44">Progres</th>
                <th>Confirmare</th>
                <th class="text-right">Preț</th>
                <th>Necesar</th>
            </x-slot:head>

            @foreach ($order->lines as $line)
                @php $over = $line->overDelivered(); @endphp
                <tr wire:key="l-{{ $line->id }}">
                    <td>
                        <p class="font-medium text-ink">{{ $line->product?->name }}</p>
                        @if ($line->product?->code)<p class="text-xs text-ink-muted">{{ $line->product->code }}</p>@endif
                    </td>
                    <td class="whitespace-nowrap text-right tabular-nums">{{ Format::qty($line->quantity) }} <span class="text-ink-muted">{{ $line->unit->label() }}</span></td>
                    <td class="text-right tabular-nums">{{ Format::qty($line->deliveredQuantity()) }}</td>
                    <td @class(['text-right tabular-nums font-semibold', 'text-green-600' => $line->remainingQuantity() == 0])>
                        {{ Format::qty($line->remainingQuantity()) }}
                        @if ($over > 0)<p class="text-xs font-medium text-red-600">+{{ Format::qty($over) }} peste</p>@endif
                    </td>
                    @php $inv = (float) ($invoiced[$line->id] ?? 0); @endphp
                    <td @class(['text-right tabular-nums', 'font-semibold text-red-600' => $inv > $line->deliveredQuantity() + 0.001, 'text-ink-muted' => $inv == 0])>
                        {{ Format::qty($inv) }}
                        @if ($inv > $line->deliveredQuantity() + 0.001)<p class="text-xs font-medium">peste recepționat</p>@endif
                    </td>
                    <td><x-quantity-progress :ordered="$line->quantity" :delivered="$line->deliveredQuantity()" compact /></td>
                    <td class="whitespace-nowrap">
                        <x-status-badge :color="$line->confirmation_status->color()">{{ $line->confirmation_status->label() }}</x-status-badge>
                        @if ($line->confirmed_date)
                            <p @class(['mt-0.5 text-xs', 'font-medium text-red-600' => $line->hasDateRisk() || $line->isSupplierLate(), 'text-ink-muted' => ! $line->hasDateRisk() && ! $line->isSupplierLate()])>
                                termen {{ Format::date($line->confirmed_date) }}
                            </p>
                        @endif
                        @if ($line->isShortConfirmed())
                            <p class="mt-0.5 text-xs text-ink-muted">{{ Format::qty($line->confirmed_quantity ?? 0) }} din {{ Format::qty($line->quantity) }}</p>
                        @endif
                    </td>
                    <td class="whitespace-nowrap text-right tabular-nums text-ink-muted">{{ $line->unit_price !== null ? Format::money($line->unit_price, false) : '—' }}</td>
                    <td class="whitespace-nowrap">
                        @if ($line->remainingQuantity() == 0)
                            <x-status-badge color="green" dot>Complet</x-status-badge>
                        @elseif ($line->isOverdue() && $order->status->isOpen())
                            <x-status-badge color="red" dot>Întârziat {{ $line->daysOverdue() }} {{ $line->daysOverdue() === 1 ? 'zi' : 'zile' }}</x-status-badge>
                        @else
                            <span class="text-ink-muted">{{ Format::date($line->needed_by) }}</span>
                        @endif
                    </td>
                </tr>
            @endforeach

            <x-slot:cards>
                @foreach ($order->lines as $line)
                    <div wire:key="lc-{{ $line->id }}" class="p-4">
                        <div class="mb-2 flex items-start justify-between gap-2">
                            <p class="font-medium text-ink">{{ $line->product?->name }}</p>
                            @if ($line->remainingQuantity() == 0)
                                <x-status-badge color="green" dot>Complet</x-status-badge>
                            @elseif ($line->isOverdue() && $order->status->isOpen())
                                <x-status-badge color="red" dot>Întârziat</x-status-badge>
                            @elseif ($line->needed_by)
                                <span class="text-xs text-ink-muted">până la {{ Format::date($line->needed_by) }}</span>
                            @endif
                        </div>
                        <x-quantity-progress :ordered="$line->quantity" :delivered="$line->deliveredQuantity()" :unit="$line->unit->label()" />
                        <div class="mt-2 flex flex-wrap items-center gap-2 text-xs">
                            <x-status-badge :color="$line->confirmation_status->color()">{{ $line->confirmation_status->label() }}</x-status-badge>
                            @if ($line->confirmed_date)
                                <span @class(['font-medium text-red-600' => $line->hasDateRisk() || $line->isSupplierLate(), 'text-ink-muted' => ! $line->hasDateRisk() && ! $line->isSupplierLate()])>termen {{ Format::date($line->confirmed_date) }}</span>
                            @endif
                        </div>
                    </div>
                @endforeach
            </x-slot:cards>
        </x-data-table>
    </div>

    <div class="mt-6">
        <h2 class="mb-3 text-base font-semibold">Recepții pe această comandă</h2>
        @if ($deliveries->isEmpty())
            <x-card :padding="false"><x-empty-state icon="truck" title="Nicio recepție încă" text="Când vine marfa pe șantier, înregistrează avizul cu „Recepție nouă”." /></x-card>
        @else
            <div class="space-y-2">
                @foreach ($deliveries as $d)
                    <a href="{{ route('deliveries.show', $d->id) }}" wire:navigate wire:key="d-{{ $d->id }}"
                       class="flex items-center justify-between gap-3 rounded-xl border border-line bg-surface p-4 shadow-xs hover:border-brand-300">
                        <div class="min-w-0">
                            <p class="font-medium text-ink">Aviz {{ $d->number }}</p>
                            <p class="text-sm text-ink-muted">{{ Format::date($d->delivery_date) }} · {{ $d->lines->count() }} {{ $d->lines->count() === 1 ? 'linie' : 'linii' }} · {{ $d->receiver?->name ?? '—' }}</p>
                        </div>
                        @if ($d->attachment_path)<x-icon name="camera" class="size-5 text-ink-muted" />@endif
                    </a>
                @endforeach
            </div>
        @endif
    </div>

    @if ($invoices->isNotEmpty())
        <div class="mt-6">
            <h2 class="mb-3 text-base font-semibold">Facturi pe această comandă</h2>
            <div class="space-y-2">
                @foreach ($invoices as $inv)
                    <a href="{{ route('invoices.show', $inv->id) }}" wire:navigate wire:key="oi-{{ $inv->id }}"
                       class="flex items-center justify-between gap-3 rounded-xl border border-line bg-surface p-4 shadow-xs hover:border-brand-300">
                        <div class="min-w-0">
                            <p class="font-medium text-ink">{{ $inv->type === 'storno' ? 'Storno' : 'Factura' }} {{ $inv->number }}</p>
                            <p class="text-sm text-ink-muted">{{ Format::date($inv->issue_date) }} · {{ Format::money($inv->total) }}</p>
                        </div>
                        <x-status-badge :color="$inv->status->color()" dot>{{ $inv->status->label() }}</x-status-badge>
                    </a>
                @endforeach
            </div>
        </div>
    @endif

    @if ($confirmations->isNotEmpty())
        <div class="mt-6">
            <h2 class="mb-3 text-base font-semibold">Confirmări de la furnizor</h2>
            <div class="space-y-2">
                @foreach ($confirmations as $c)
                    <div wire:key="cf-{{ $c->id }}" class="flex items-center justify-between gap-3 rounded-xl border border-line bg-surface p-4 shadow-xs">
                        <div class="min-w-0">
                            <p class="font-medium text-ink">{{ $c->source === 'import' ? 'Import Excel' : 'Completată manual' }} · {{ Format::date($c->received_on) }}</p>
                            <p class="truncate text-sm text-ink-muted">{{ $c->lines_count }} {{ $c->lines_count === 1 ? 'linie' : 'linii' }} · {{ $c->creator?->name ?? '—' }}@if ($c->notes) · {{ $c->notes }}@endif</p>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    @can('manage-orders')
        <x-modal wire:model="showSend" title="Trimite comanda furnizorului" max-width="2xl">
            <form id="send-form" wire:submit="sendToSupplier" class="space-y-4">
                <x-input label="Către" wire:model="sendTo" placeholder="comenzi@furnizor.ro" hint="Mai multe adrese: separate prin virgulă." />
                <x-input label="Copie (CC)" wire:model="sendCc" />
                <x-input label="Subiect" wire:model="sendSubject" />
                <div class="space-y-1.5">
                    <label for="send-message" class="block text-sm font-medium text-ink">Mesaj</label>
                    <textarea id="send-message" wire:model="sendMessage" rows="10" class="form-control text-sm"></textarea>
                </div>
                <p class="flex items-center gap-2 text-sm text-ink-muted"><x-icon name="document" class="size-4" /> Atașat: comanda-{{ $order->number }}.pdf</p>
                <label class="flex items-start gap-2 text-sm text-ink">
                    <input type="checkbox" wire:model="sendSheet" class="mt-0.5 size-4 rounded border-gray-300 text-brand-600">
                    <span>Atașează și fișa Excel de confirmare <span class="text-ink-muted">(furnizorul completează cantitatea, prețul și termenul și o trimite înapoi; se preia exact, linie cu linie)</span></span>
                </label>
            </form>
            <x-slot:footer>
                <x-button variant="secondary" x-on:click="show = false">Renunță</x-button>
                <x-button type="submit" form="send-form" icon="send" wire:loading.attr="disabled" wire:target="sendToSupplier">Trimite</x-button>
            </x-slot:footer>
        </x-modal>

        <x-modal wire:model="showConfirm" title="Confirmare furnizor" max-width="2xl">
            <form id="confirm-form" wire:submit="saveConfirmation" class="space-y-4">
                <div class="flex flex-col gap-2 rounded-lg bg-gray-50 p-3 sm:flex-row sm:items-end">
                    <div class="flex-1 space-y-1.5">
                        <label class="block text-sm font-medium text-ink" for="common-date">Același termen pentru toate liniile</label>
                        <input id="common-date" type="date" wire:model="commonDate" class="form-control">
                    </div>
                    <x-button variant="secondary" wire:click="applyCommonDate">Aplică</x-button>
                </div>

                <div class="divide-y divide-line rounded-lg border border-line">
                    @foreach ($order->lines as $line)
                        <div wire:key="cfr-{{ $line->id }}" class="grid grid-cols-1 gap-3 p-3 sm:grid-cols-12 sm:items-center">
                            <div class="sm:col-span-5">
                                <p class="text-sm font-medium text-ink">{{ $line->product?->name }}</p>
                                <p class="text-xs text-ink-muted">comandat {{ Format::qty($line->quantity) }} {{ $line->unit->label() }} · necesar {{ Format::date($line->needed_by) }}</p>
                            </div>
                            <div class="sm:col-span-3">
                                <div class="relative">
                                    <input type="number" step="any" min="0" inputmode="decimal" wire:model="confirmRows.{{ $line->id }}.quantity"
                                           @class(['form-control pr-12 text-right', 'form-control-error' => $errors->has('confirmRows.'.$line->id.'.quantity')])>
                                    <span class="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 text-xs text-ink-muted">{{ $line->unit->label() }}</span>
                                </div>
                                @error('confirmRows.'.$line->id.'.quantity') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                            </div>
                            <div class="sm:col-span-4">
                                <input type="date" wire:model="confirmRows.{{ $line->id }}.date" class="form-control" title="Termen confirmat">
                            </div>
                        </div>
                    @endforeach
                </div>
                <p class="text-xs text-ink-muted">Cantitatea 0 marchează produsul ca indisponibil. Un termen după data necesară apare ca risc pe șantier și pe dashboard.</p>
            </form>
            <x-slot:footer>
                <x-button variant="secondary" x-on:click="show = false">Renunță</x-button>
                <x-button type="submit" form="confirm-form" wire:loading.attr="disabled" wire:target="saveConfirmation">Salvează confirmarea</x-button>
            </x-slot:footer>
        </x-modal>
    @endcan

    @if ($order->notes)
        <x-card title="Observații" class="mt-6"><p class="whitespace-pre-line text-sm text-ink">{{ $order->notes }}</p></x-card>
    @endif
</div>
