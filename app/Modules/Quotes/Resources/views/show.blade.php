@use('App\Shared\Support\Format')
<div>
    <a href="{{ route('quotes.index') }}" wire:navigate class="mb-2 inline-block text-sm text-ink-muted hover:text-ink">← Oferte</a>
    <x-page-header :title="'Cererea '.$request->number"
                   :subtitle="collect([$request->site?->name, $request->respond_by ? 'răspuns până pe '.$request->respond_by->format('d.m.Y') : null, $request->creator ? 'de '.$request->creator->name : null])->filter()->implode(' · ')">
        <x-slot:actions>
            <x-status-badge :color="$request->statusColor()">{{ $request->statusLabel() }}</x-status-badge>
            @if ($request->isOpen())
                <x-button variant="secondary" size="sm" wire:click="setStatus('inchisa')" wire:confirm="Închizi cererea? Furnizorii nu mai pot trimite sau modifica oferte.">Închide</x-button>
                <x-button variant="ghost" size="sm" wire:click="setStatus('anulata')" wire:confirm="Anulezi cererea?">Anulează</x-button>
            @elseif (in_array($request->status, ['inchisa', 'anulata'], true))
                <x-button variant="secondary" size="sm" wire:click="setStatus('trimisa')">Redeschide</x-button>
            @endif
        </x-slot:actions>
    </x-page-header>

    @foreach ($pendingReplies as $pr)
        <a href="{{ route('replies.show', $pr->id) }}" wire:navigate class="mb-4 flex items-start gap-3 rounded-xl border border-blue-200 bg-blue-50 p-4 text-sm text-blue-900 hover:bg-blue-100">
            <x-icon name="envelope" class="mt-0.5 size-5 shrink-0" />
            <span><strong>Răspuns scris de la {{ $pr->supplier?->name }} de verificat</strong>@if (! empty($pr->proposal['summary'])): {{ $pr->proposal['summary'] }}@endif – deschide, verifică și aplică.</span>
        </a>
    @endforeach

    {{-- Furnizorii invitați --}}
    <x-card title="Furnizori invitați" class="mb-5" :padding="false">
        <ul class="divide-y divide-line">
            @foreach ($c['invitations'] as $inv)
                <li wire:key="inv-{{ $inv->id }}" class="flex flex-col gap-2 px-4 py-3 sm:flex-row sm:items-center sm:justify-between sm:px-5"
                    x-data="{ copied: false }">
                    <div class="min-w-0 text-sm">
                        <p class="font-medium text-ink">{{ $inv->supplier?->name }} <x-status-badge :color="$inv->statusColor()" class="ml-1">{{ $inv->statusLabel() }}</x-status-badge></p>
                        <p class="truncate text-ink-muted">
                            {{ $inv->email ?: 'fără email' }}
                            @if ($inv->responded_at) · răspuns {{ $inv->responded_at->format('d.m H:i') }} @elseif ($inv->viewed_at) · a deschis linkul {{ $inv->viewed_at->format('d.m H:i') }} @endif
                            @if ($inv->valid_until) · valabilă până pe {{ $inv->valid_until->format('d.m.Y') }} @endif
                        </p>
                        @if ($inv->notes)<p class="text-ink-muted">„{{ $inv->notes }}”</p>@endif
                    </div>
                    @if ($request->isOpen())
                        <div class="flex shrink-0 gap-2">
                            <x-button size="sm" variant="ghost" icon="clipboard"
                                      x-on:click="navigator.clipboard.writeText(@js($inv->url())); copied = true; setTimeout(() => copied = false, 2000)">
                                <span x-text="copied ? 'Copiat ✓' : 'Copiază linkul'">Copiază linkul</span>
                            </x-button>
                            @if ($inv->status !== 'raspuns')
                                <x-button size="sm" variant="ghost" :href="$inv->whatsappUrl($company)" target="_blank" rel="noopener">WhatsApp</x-button>
                            @endif
                            <x-button size="sm" variant="ghost" :href="route('replies.create', ['invitatie' => $inv->id])" wire:navigate title="Furnizorul a răspuns pe email / WhatsApp, nu pe link">Lipește răspunsul</x-button>
                            @if ($inv->email && $inv->status !== 'raspuns')
                                <x-button size="sm" variant="secondary" wire:click="resend({{ $inv->id }})">{{ $inv->emailed_at ? 'Reamintește' : 'Trimite' }}</x-button>
                            @endif
                        </div>
                    @endif
                </li>
            @endforeach
        </ul>
    </x-card>

    {{-- Tabelul comparativ --}}
    <x-card :padding="false" title="Comparație" description="Verde = cel mai mic preț pe linie. Alege câștigătorul pe fiecare linie (sau tot de la un furnizor).">
        <div class="overflow-x-auto">
            <table class="w-full min-w-[640px] text-sm">
                <thead class="bg-gray-50 text-left text-xs uppercase tracking-wide text-ink-muted">
                    <tr>
                        <th class="px-4 py-2.5 sm:px-5">Material</th>
                        <th class="px-3 py-2.5 text-right">Cantitate</th>
                        @foreach ($c['invitations'] as $inv)
                            <th class="px-3 py-2.5 text-right normal-case tracking-normal"><span class="font-semibold text-ink">{{ $inv->supplier?->name }}</span></th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @foreach ($c['rows'] as $row)
                        @php $line = $row['line']; @endphp
                        <tr wire:key="row-{{ $line->id }}">
                            <td class="px-4 py-3 sm:px-5">
                                <p class="font-medium text-ink">{{ $line->product?->name }}</p>
                                @if ($last = $lastPaid[$line->product_id] ?? null)
                                    <p class="text-xs text-ink-muted">ultimul plătit: <span class="tabular-nums">{{ Format::money($last['price']) }}</span> · {{ $last['supplier'] }} · {{ \Illuminate\Support\Carbon::parse($last['date'])->format('d.m.Y') }}</p>
                                @endif
                                @if ($line->needed_by)<p class="text-xs text-ink-muted">necesar până pe {{ $line->needed_by->format('d.m.Y') }}</p>@endif
                            </td>
                            <td class="whitespace-nowrap px-3 py-3 text-right tabular-nums">{{ Format::qty($line->quantity) }} {{ $line->unit->label() }}</td>
                            @foreach ($c['invitations'] as $inv)
                                @php $cell = $row['cells'][$inv->id] ?? null; $isBest = $row['best'] === $inv->id; @endphp
                                <td @class(['px-3 py-3 text-right align-top', 'bg-green-50' => $isBest])>
                                    @if ($cell && isset($cell['price']))
                                        <label class="flex cursor-pointer flex-col items-end gap-0.5">
                                            <span class="flex items-center gap-2">
                                                @if ($request->isOpen())
                                                    <input type="radio" wire:model.live="winners.{{ $line->id }}" value="{{ $inv->id }}" class="size-4 border-gray-300 text-brand-600">
                                                @elseif ((int) ($winners[$line->id] ?? 0) === $inv->id)
                                                    <span class="text-green-700">✓</span>
                                                @endif
                                                <span @class(['tabular-nums font-semibold', 'text-green-800' => $isBest])>{{ Format::money($cell['price'], false) }}</span>
                                            </span>
                                            <span class="text-xs tabular-nums text-ink-muted">= {{ Format::money($cell['value']) }}</span>
                                            @if ($cell['days'] !== null)
                                                <span @class(['text-xs', 'font-medium text-blue-700' => $row['fastest'] === $inv->id, 'text-ink-muted' => $row['fastest'] !== $inv->id])>{{ $cell['days'] }} {{ $cell['days'] == 1 ? 'zi' : 'zile' }}{{ $row['fastest'] === $inv->id ? ' · cel mai rapid' : '' }}</span>
                                            @endif
                                            @if ($cell['notes'])<span class="max-w-40 truncate text-xs text-ink-muted" title="{{ $cell['notes'] }}">{{ $cell['notes'] }}</span>@endif
                                        </label>
                                    @elseif ($cell)
                                        <span class="text-xs text-ink-muted">nu are</span>
                                    @else
                                        <span class="text-ink-muted">—</span>
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
                <tfoot class="border-t-2 border-line bg-gray-50 text-sm">
                    <tr>
                        <td class="px-4 py-3 font-medium sm:px-5" colspan="2">Total linii ofertate<br><span class="text-xs font-normal text-ink-muted">+ transport = total</span></td>
                        @foreach ($c['invitations'] as $inv)
                            @php $t = $c['totals'][$inv->id]; @endphp
                            <td class="px-3 py-3 text-right align-top">
                                @if ($t['covered'] > 0)
                                    <p class="tabular-nums">{{ Format::money($t['lines']) }}</p>
                                    <p class="text-xs tabular-nums text-ink-muted">+ {{ Format::money($t['transport']) }}</p>
                                    <p class="font-semibold tabular-nums">{{ Format::money($t['total']) }}</p>
                                    <p class="text-xs text-ink-muted">{{ $t['covered'] }} din {{ count($c['rows']) }} linii</p>
                                    @if ($request->isOpen())
                                        <button type="button" wire:click="pickAll({{ $inv->id }})" class="mt-1 text-xs font-medium text-brand-700 hover:underline">Tot de la el</button>
                                    @endif
                                @else
                                    <span class="text-xs text-ink-muted">{{ $inv->status === 'refuzat' ? 'nu ofertează' : 'fără ofertă încă' }}</span>
                                @endif
                            </td>
                        @endforeach
                    </tr>
                </tfoot>
            </table>
        </div>
    </x-card>

    @if ($request->isOpen())
        <x-card class="mt-5">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div class="text-sm">
                    <p class="font-medium text-ink">Alese: {{ $chosenCount }} din {{ count($c['rows']) }} linii · {{ Format::money($chosenTotal) }} cu transport</p>
                    <p class="text-ink-muted">„Acceptă” creează câte o comandă (ciornă) pe fiecare furnizor ales, cu prețurile din ofertă. Liniile fără câștigător nu se comandă.</p>
                    <label class="mt-2 flex items-center gap-2 text-ink">
                        <input type="checkbox" wire:model="notifyOthers" class="size-4 rounded border-gray-300 text-brand-600">
                        Trimite un email de mulțumire furnizorilor care n-au câștigat
                    </label>
                    @error('winners') <p class="mt-1 text-red-600">{{ $message }}</p> @enderror
                    @foreach ($errors->getMessages() as $key => $messages)
                        @if (str_starts_with($key, 'winners.'))<p class="mt-1 text-red-600">{{ $messages[0] }}</p>@endif
                    @endforeach
                </div>
                <div class="flex shrink-0 flex-col gap-2 sm:items-end">
                    <x-button variant="secondary" wire:click="pickCheapest">Cel mai ieftin pe fiecare linie</x-button>
                    <x-button icon="check-circle" wire:click="accept" :disabled="$chosenCount === 0"
                              wire:confirm="Creez comenzile (ciorne) pentru furnizorii aleși? Cererea se închide.">Acceptă și creează comenzile</x-button>
                </div>
            </div>
        </x-card>
    @elseif ($request->orders->isNotEmpty())
        <x-card title="Comenzi create din această cerere" class="mt-5">
            <ul class="space-y-1 text-sm">
                @foreach ($request->orders as $o)
                    <li><a href="{{ route('orders.show', $o->id) }}" wire:navigate class="font-medium text-brand-700 hover:underline">{{ $o->number }}</a>
                        · {{ $c['invitations']->firstWhere('supplier_id', $o->supplier_id)?->supplier?->name }} · {{ $o->status->label() }}</li>
                @endforeach
            </ul>
        </x-card>
    @endif
</div>
